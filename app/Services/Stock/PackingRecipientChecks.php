<?php

namespace App\Services\Stock;

use App\Models\Client;
use App\Models\ClientDeliveryRecipient;
use App\Models\GoodsDispatch;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Logistics\ClientLogisticsProfile;
use App\Services\OperationalTasks\TaskAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PackingRecipientChecks
{
    public function __construct(private readonly TaskAccess $access, private readonly ClientLogisticsProfile $profiles) {}

    public function configure(User $user, Warehouse $warehouse, int $recipientId, array $rules): void
    {
        $actor = $this->access->actor($user);
        abort_unless(self::enabled() && $warehouse->client_id && $actor->canAccessRole(Role::ADMINISTRACION)
            && $this->access->allows($actor, $warehouse->client_id, $warehouse->id), 404);
        $client = Client::query()->findOrFail($warehouse->client_id);
        $recipient = $client->deliveryRecipients()->findOrFail($recipientId);
        $this->profiles->resolve($client, warehouse: $warehouse, recipient: $recipient);
        $rules = Arr::sortRecursive($rules);
        $rules['version'] = hash('sha256', json_encode($rules, JSON_THROW_ON_ERROR));
        DB::table('packing_recipient_rules')->upsert([[
            'client_delivery_recipient_id' => $recipient->id, 'warehouse_id' => $warehouse->id,
            'configured_by' => $actor->id, 'rules' => json_encode($rules, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]], ['warehouse_id', 'client_delivery_recipient_id'], ['rules', 'configured_by', 'updated_at']);
    }

    public static function enabled(): bool
    {
        return OrderProcesses::enabled();
    }

    public function policy(MerchandiseRequest $order, object $job): ?array
    {
        if ($job->recipient_rules ?? null) {
            $snapshot = json_decode($job->recipient_rules, true, flags: JSON_THROW_ON_ERROR);
            $recipient = $order->client->deliveryRecipients()->findOrFail($snapshot['recipient_id']);
            $this->assertRecipient($order, $recipient);

            return ['recipient' => $recipient, 'rules' => $snapshot['rules']];
        }
        if (! self::enabled() || ! $order->hasDeliveryAddressOverride()) {
            return null;
        }
        $address = $this->address($order->effectiveDeliveryAddress());
        $recipients = $order->client->deliveryRecipients()->get()->filter(fn ($recipient) => $this->address($recipient->deliveryAddress()) === $address);
        $matches = DB::table('packing_recipient_rules')->where('warehouse_id', $job->warehouse_id)
            ->whereIn('client_delivery_recipient_id', $recipients->modelKeys())->get();
        if ($matches->isEmpty()) {
            return null;
        }
        $this->check($recipients->count() === 1 && $matches->count() === 1, 'Hay más de un destinatario para esta dirección. Corrige el pedido antes de embalar.');

        return ['recipient' => $recipients->sole(), 'rules' => json_decode($matches->sole()->rules, true, flags: JSON_THROW_ON_ERROR)];
    }

    public function preview(MerchandiseRequest $order, object $job, object $parcel): array
    {
        $policy = $this->policy($order, $job);
        abort_unless($policy, 404);

        return $policy + $this->physicalEvaluation($parcel, $policy['rules']);
    }

    private function physicalEvaluation(object $parcel, array $rules): array
    {
        $limits = $rules['maximum'] ?? [];
        $checks = [];
        foreach (['weight_g', 'width_mm', 'length_mm', 'height_mm'] as $field) {
            $value = (int) $parcel->{$field};
            $maximum = $limits[$field] ?? null;
            $checks[$field] = ['value' => $value, 'maximum' => $maximum, 'valid' => $value > 0 && ($maximum === null || $value <= $maximum)];
        }

        return ['checks' => $checks, 'packaging_valid' => empty($rules['packaging']) || in_array($parcel->packaging, $rules['packaging'], true)];
    }

    public function verify(User $user, int $jobId, int $parcelId, array $data): object
    {
        try {
            return DB::transaction(function () use ($user, $jobId, $parcelId, $data): object {
                $actor = $this->access->actor($user);
                $job = DB::table('packing_jobs')->where('id', $jobId)->lockForUpdate()->first();
                abort_unless($job && $this->access->allows($actor, $job->client_id, $job->warehouse_id), 404);
                $parcel = DB::table('packing_parcels')->where('id', $parcelId)->where('packing_job_id', $jobId)
                    ->whereNull('voided_at')->lockForUpdate()->first();
                abort_unless($parcel, 404);
                $order = MerchandiseRequest::query()->where('client_id', $job->client_id)->findOrFail($job->merchandise_request_id);
                $policy = $this->policy($order, $job);
                abort_unless($policy, 404);
                ['recipient' => $recipient, 'rules' => $rules] = $policy;
                $label = mb_strtoupper(trim($data['label']));
                $fingerprint = $this->fingerprint($recipient, $rules);
                $previous = DB::table('packing_recipient_checks')->where('packing_parcel_id', $parcelId)->lockForUpdate()->first();
                if ($previous) {
                    abort_unless($previous->customer_label === $label && hash_equals($previous->profile_fingerprint, $fingerprint)
                        && $this->measurementsMatch($previous, $parcel) && $this->scansMatch($data, $parcel), 409);

                    return $previous;
                }

                abort_unless($job->state !== 'handed', 409, 'El bulto ya está en expedición.');
                $this->check(in_array($rules['channel'], ['b2b', 'fba'], true) && filled($rules['version']),
                    'El destinatario necesita un perfil B2B o FBA versionado.');
                $this->check($this->scansMatch($data, $parcel), 'Coteja el código interno, embalaje, peso y medidas del bulto.');
                $this->check(preg_match('/\A[A-Z0-9][A-Z0-9 ._\-\/]{0,119}\z/D', $label) === 1
                    && $label !== $parcel->code && str_starts_with($label, strtoupper($rules['label_prefix'] ?? '')),
                    'La etiqueta del destinatario no coincide con su regla.');
                $physical = $this->physicalEvaluation($parcel, $rules);
                $this->check($physical['packaging_valid'], 'El tipo de embalaje no está autorizado para este destinatario.');
                $this->check(collect($physical['checks'])->every(fn ($measurement) => $measurement['valid']),
                    'El peso o las medidas no cumplen el límite autorizado.');
                $id = DB::table('packing_recipient_checks')->insertGetId([
                    'packing_parcel_id' => $parcelId, 'client_id' => $job->client_id, 'client_delivery_recipient_id' => $recipient->id,
                    'customer_label' => $label, 'checked_by' => $actor->id, 'profile_fingerprint' => $fingerprint,
                    'snapshot' => json_encode(['channel' => $rules['channel'], 'version' => $rules['version'],
                        'recipient' => $recipient->name, 'address' => $recipient->address, 'measurements' => $this->measurements($parcel)], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);

                if ($job->recipient_rules === null) {
                    DB::table('packing_jobs')->where('id', $jobId)->update([
                        'recipient_rules' => json_encode(['recipient_id' => $recipient->id, 'rules' => $rules], JSON_THROW_ON_ERROR),
                    ]);
                }

                return DB::table('packing_recipient_checks')->where('id', $id)->first();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['label' => 'Esa etiqueta ya está asociada a otro bulto.']);
        }
    }

    public function guardHandoff(object $job): void
    {
        $order = MerchandiseRequest::query()->findOrFail($job->merchandise_request_id);
        if ($policy = $this->policy($order, $job)) {
            $this->assertParcels($job, $policy);
        }
    }

    public function guardDeparture(GoodsDispatch $dispatch): void
    {
        $order = $dispatch->merchandiseRequest;
        if (! $order) {
            return;
        }
        $jobs = DB::table('packing_jobs')->where('goods_dispatch_id', $dispatch->id)
            ->where('client_id', $dispatch->client_id)->where('state', 'handed')->orderBy('id')->lockForUpdate()->get();
        foreach ($jobs as $job) {
            if ($policy = $this->policy($order, $job)) {
                $this->check($this->address($dispatch->effectiveDeliveryAddress()) === $this->address($policy['recipient']->deliveryAddress()),
                    'El destino del albarán debe coincidir con el destinatario verificado en packing.');
                $this->assertParcels($job, $policy);
            }
        }
        if (! self::enabled()) {
            return;
        }

        $dispatch->loadMissing(['lines.allocations.stockPallet.location', 'lines.stockPallet.location']);
        $warehouses = $dispatch->lines->filter(fn ($line) => $line->loadedUnitsTotal() > 0)->flatMap(
            fn ($line) => $line->allocations->isEmpty() ? [$line->stockPallet?->location?->warehouse_id]
                : $line->allocations->map(fn ($allocation) => $allocation->stockPallet?->location?->warehouse_id),
        )->filter()->unique()->diff($jobs->pluck('warehouse_id'));
        foreach ($warehouses as $warehouse) {
            $this->check($this->policy($order, (object) ['warehouse_id' => $warehouse]) === null,
                'El destinatario requiere packing verificado para esta nave.');
        }
    }

    private function assertParcels(object $job, array $policy): void
    {
        ['recipient' => $recipient, 'rules' => $rules] = $policy;
        $parcels = DB::table('packing_parcels as parcel')->leftJoin('packing_recipient_checks as proof', 'proof.packing_parcel_id', '=', 'parcel.id')
            ->where('parcel.packing_job_id', $job->id)->whereNull('parcel.voided_at')
            ->get(['parcel.*', 'proof.profile_fingerprint', 'proof.snapshot', 'proof.client_delivery_recipient_id']);
        $fingerprint = $this->fingerprint($recipient, $rules);
        $this->check($parcels->isNotEmpty() && $parcels->every(fn ($parcel) => $parcel->client_delivery_recipient_id === $recipient->id
            && $parcel->profile_fingerprint === $fingerprint && $this->measurementsMatch($parcel, $parcel)),
            'Verifica todas las etiquetas y medidas de los bultos con el perfil del destinatario antes de expedir.');
    }

    private function assertRecipient(MerchandiseRequest $order, ClientDeliveryRecipient $recipient): void
    {
        $this->check($recipient->client_id === $order->client_id && $this->address($order->effectiveDeliveryAddress()) === $this->address($recipient->deliveryAddress()),
            'El destinatario verificado debe coincidir con la dirección autorizada del pedido.');
    }

    private function measurements(object $parcel): array
    {
        return ['packaging' => $parcel->packaging, 'weight_g' => (int) $parcel->weight_g,
            'width_mm' => (int) $parcel->width_mm, 'length_mm' => (int) $parcel->length_mm, 'height_mm' => (int) $parcel->height_mm];
    }

    private function measurementsMatch(object $proof, object $parcel): bool
    {
        $snapshot = json_decode($proof->snapshot, true, flags: JSON_THROW_ON_ERROR);

        return Arr::sortRecursive($snapshot['measurements']) === Arr::sortRecursive($this->measurements($parcel));
    }

    private function scansMatch(array $data, object $parcel): bool
    {
        return mb_strtoupper(trim($data['internal_code'])) === $parcel->code
            && ['packaging' => $data['packaging'], 'weight_g' => (int) $data['weight_g'], 'width_mm' => (int) $data['width_mm'],
                'length_mm' => (int) $data['length_mm'], 'height_mm' => (int) $data['height_mm']] === $this->measurements($parcel);
    }

    private function fingerprint(ClientDeliveryRecipient $recipient, array $rules): string
    {
        return hash('sha256', json_encode([$recipient->id, $recipient->deliveryAddress(), Arr::sortRecursive($rules)], JSON_THROW_ON_ERROR));
    }

    private function address(string $address): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $address) ?? $address));
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['label' => $message]);
        }
    }
}
