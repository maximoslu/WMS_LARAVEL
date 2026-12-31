<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\MerchandiseRequestServiceLevel;
use App\Models\Client;
use App\Models\Item;
use App\Models\MerchandiseRequest;
use App\Models\MobileSession;
use App\Models\Role;
use App\Models\User;
use App\Services\MerchandiseRequests\MerchandiseRequestCreationService;
use App\Support\WmsLineType;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use UnexpectedValueException;

final class MobilePortalOrderCancellationFixture
{
    private const RECEIPTS = 'mobile_portal_order_cancellation_receipts';

    private readonly string $prefix;

    public function __construct(private readonly string $cohort)
    {
        if (preg_match('/\ARL[0-9A-F]{8,12}\z/', $cohort) !== 1) {
            throw new RuntimeException('Cohorte sintética de cancelación inválida.');
        }
        $this->prefix = 'MOB-'.$cohort.'-OC';
    }

    public function queueName(): string
    {
        return 'mobile-portal-order-cancellation-'.strtolower($this->cohort);
    }

    public function seed(): array
    {
        return DB::transaction(function (): array {
            if ($this->clientIds() !== [] || User::query()->whereIn('email', $this->emails())->exists()) {
                throw new RuntimeException('La cancelación requiere una cohorte sintética nueva.');
            }
            $template = User::query()->where('email', 'aurora@mobile-lab.test')->where('active', true)
                ->whereHas('client', fn ($query) => $query->where('code', 'MOB-AURORA')->where('active', true))
                ->whereHas('role', fn ($query) => $query->where('slug', Role::CLIENTE))->sole();
            $a = $this->client('A');
            $b = $this->client('B');
            $owner = $this->account($template, $a, 'owner');
            $delegate = $this->account($template, $a, 'delegate', ['cases']);
            $outside = $this->account($template, $b, 'outside');
            $itemA = $this->item($a, 'A');
            $itemB = $this->item($b, 'B');
            $primary = $this->order($owner, $itemA, 'MAIN');
            $control = $this->order($owner, $itemA, 'CONTROL');
            $control->update(['status' => MerchandiseRequest::STATUS_PREPARING]);
            $other = $this->order($outside, $itemB, 'OTHER');
            $baseline = $this->snapshot($this->clientIds());
            $this->audit($baseline, $primary->getRawOriginal('updated_at'), cancelled: false);

            return [
                'orderId' => 'pedido-'.$primary->id, 'reference' => $primary->referenceCode(), 'clientId' => (string) $a->id,
                'ineligibleOrderId' => 'pedido-'.$control->id, 'ineligibleReference' => $control->referenceCode(),
                'otherOrderId' => 'pedido-'.$other->id, 'otherReference' => $other->referenceCode(), 'otherClientId' => (string) $b->id,
                'ownerLogin' => $owner->email, 'delegateLogin' => $delegate->email, 'otherOwnerLogin' => $outside->email,
                'updatedAt' => $primary->getRawOriginal('updated_at'), 'queue' => $this->queueName(), 'baseline' => $baseline,
            ];
        });
    }

    public function audit(array $baseline, string $previousUpdatedAt, bool $cancelled): array
    {
        $clients = $this->clientIds();
        $order = MerchandiseRequest::query()->whereIn('client_id', $clients)->where('portal_reference', $this->prefix.'-MAIN')->sole();
        $change = $cancelled ? $this->cancelledOrder($order, $previousUpdatedAt) : null;
        $snapshot = $this->snapshot($clients, $change);
        $empty = hash('sha256', '[]');
        $checks = [
            'cohorte.clientes' => count($clients) === 2,
            'cohorte.cuentas' => User::query()->whereIn('client_id', $clients)->whereIn('email', $this->emails())->where('active', true)->count() === 3,
            'cohorte.pedidos' => MerchandiseRequest::query()->whereIn('client_id', $clients)->count() === 3,
            'cohorte.pendientes' => MerchandiseRequest::query()->whereIn('client_id', $clients)
                ->where('status', MerchandiseRequest::STATUS_PENDING)->count() === ($cancelled ? 1 : 2),
            'cohorte.preparacion_control' => MerchandiseRequest::query()->where('client_id', $order->client_id)
                ->where('portal_reference', $this->prefix.'-CONTROL')->where('status', MerchandiseRequest::STATUS_PREPARING)->exists(),
            'base.campos' => count($baseline) === count($snapshot),
        ];
        foreach ([
            'receipts', 'draft_receipts', 'jobs', 'notifications', 'notification_deliveries', 'stock_pallets', 'inventory_movements',
            'stock_reservations', 'stock_reservation_events', 'goods_dispatches', 'goods_receipts', 'guided_pickings',
            'packing_jobs', 'order_process_assignments',
        ] as $key) {
            $checks[$key.'.vacio'] = $snapshot[$key] === $empty;
        }
        foreach ($snapshot as $key => $hash) {
            $checks[$key] = is_string($baseline[$key] ?? null) && hash_equals($baseline[$key], $hash);
        }
        $failed = array_keys(array_filter($checks, static fn (bool $valid): bool => ! $valid));
        if ($failed !== []) {
            throw new UnexpectedValueException('Huellas de cancelación sintética distintas: '.implode(', ', $failed));
        }

        return ['orders' => 3, 'cancelled' => (int) $cancelled, 'receipts' => (int) $cancelled, 'movements' => 0, 'reservations' => 0, 'notices' => 0];
    }

    public function close(): array
    {
        return DB::transaction(function (): array {
            $clients = $this->clientIds();
            $users = User::query()->whereIn('client_id', $clients)->whereIn('email', $this->emails());
            $sessions = MobileSession::query()->whereIn('user_id', (clone $users)->select('id'))
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $retired = $users->where('active', true)->update(['active' => false]);
            $archived = Client::query()->whereKey($clients)->where('active', true)->update(['active' => false, 'portal_self_service_pilot_enabled' => false]);

            return ['retiredClients' => $archived, 'retiredAccounts' => $retired, 'revokedSessions' => $sessions];
        }, 3);
    }

    private function cancelledOrder(MerchandiseRequest $order, string $previousUpdatedAt): array
    {
        $owner = User::query()->where('email', $this->email('owner'))->where('client_id', $order->client_id)->sole();
        $receipt = DB::table(self::RECEIPTS)->where('merchandise_request_id', $order->id)->sole();
        $event = DB::table('audit_logs')->where('id', $receipt->audit_log_id)->sole();
        $before = json_decode($event->old_values ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $after = json_decode($event->new_values ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        if ($order->status !== MerchandiseRequest::STATUS_CANCELLED || $order->cancelled_at === null
            || $order->getRawOriginal('updated_at') < $previousUpdatedAt
            || (int) $receipt->actor_id !== (int) $owner->id || (int) $receipt->client_id !== (int) $order->client_id
            || $receipt->order_reference !== $order->referenceCode()
            || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $receipt->operation_key) !== 1
            || $event->correlation_id !== $receipt->operation_key || $event->module !== 'merchandise_requests'
            || $event->source !== 'mobile' || $event->event !== 'merchandise_request_cancelled'
            || $event->auditable_type !== $order->getMorphClass() || (int) $event->auditable_id !== (int) $order->id
            || (int) $event->client_id !== (int) $order->client_id || (int) $event->user_id !== (int) $owner->id
            || ($before['status'] ?? null) !== MerchandiseRequest::STATUS_PENDING
            || ($after['status'] ?? null) !== MerchandiseRequest::STATUS_CANCELLED || ($after['cancelled_dispatch_ids'] ?? null) !== []) {
            throw new UnexpectedValueException('El pedido, el comprobante y la auditoría de cancelación no concuerdan.');
        }

        return ['orderId' => $order->id, 'previousUpdatedAt' => $previousUpdatedAt, 'operationKey' => $receipt->operation_key, 'eventId' => $event->id];
    }

    private function snapshot(array $clients, ?array $change = null): array
    {
        $users = DB::table('users')->whereIn('client_id', $clients)->orderBy('id')
            ->get(['id', 'client_id', 'role_id', 'active', 'portal_permissions', 'portal_notices_enabled']);
        $orders = DB::table('merchandise_requests')->whereIn('client_id', $clients)->orderBy('id')->get();
        $orderIds = $orders->pluck('id');
        $state = [
            'clients' => DB::table('clients')->whereIn('id', $clients)->orderBy('id')->get(),
            'users' => $users, 'orders' => $orders,
            'lines' => DB::table('merchandise_request_lines')->whereIn('merchandise_request_id', $orderIds)->orderBy('id')->get(),
            'audit' => DB::table('audit_logs')->whereIn('client_id', $clients)->whereNot(fn ($query) => $query
                ->where('module', 'mobile')->where('source', 'mobile_lab')->whereNotNull('user_id')->whereIn('user_id', $users->pluck('id'))
                ->whereIn('event', ['mobile_session_started', 'mobile_session_refreshed', 'mobile_session_revoked']))
                ->when($change !== null, fn ($query) => $query->where('id', '<>', $change['eventId']))->orderBy('id')->get(),
            'receipts' => DB::table(self::RECEIPTS)->whereIn('client_id', $clients)
                ->when($change !== null, fn ($query) => $query->where('operation_key', '<>', $change['operationKey']))
                ->orderBy('operation_key')->get(),
            'draft_receipts' => DB::table('mobile_portal_draft_receipts')->whereIn('client_id', $clients)->orderBy('operation_key')->get(),
            'jobs' => DB::table('jobs')->where('queue', $this->queueName())->orderBy('id')->get(),
            'notifications' => DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
                ->whereIn('notifiable_id', $users->pluck('id'))->orderBy('id')->get(),
            'notification_deliveries' => DB::table('notification_deliveries')
                ->whereIn('source_type', ['merchandise_request', 'merchandise_requests', (new MerchandiseRequest)->getMorphClass()])
                ->whereIn('source_id', $orderIds->map(strval(...)))->orderBy('id')->get(),
        ];
        foreach (['stock_pallets', 'inventory_movements', 'stock_reservations', 'goods_dispatches', 'goods_receipts', 'packing_jobs', 'items'] as $table) {
            $state[$table] = DB::table($table)->whereIn('client_id', $clients)->orderBy('id')->get();
        }
        foreach (['stock_reservation_events', 'guided_pickings', 'order_process_assignments'] as $table) {
            $state[$table] = DB::table($table)->whereIn('merchandise_request_id', $orderIds)->orderBy('id')->get();
        }
        if ($change !== null) {
            $primary = $orders->firstWhere('id', $change['orderId']);
            $primary->status = MerchandiseRequest::STATUS_PENDING;
            $primary->cancelled_at = null;
            $primary->updated_at = $change['previousUpdatedAt'];
        }

        return array_map(static fn ($rows): string => hash('sha256', $rows->toJson(JSON_THROW_ON_ERROR)), $state);
    }

    private function order(User $actor, Item $item, string $label): MerchandiseRequest
    {
        return app(MerchandiseRequestCreationService::class)->create(
            $actor->client_id, $actor, ['portal_reference' => $this->prefix.'-'.$label, 'service_level' => MerchandiseRequestServiceLevel::STANDARD_24H],
            [[
                'item_id' => $item->id, 'stock_pallet_id' => null, 'line_type' => WmsLineType::PALLET, 'stock_peak_index' => null,
                'lot' => null, 'units_per_pallet' => 12, 'units_per_peak' => null,
                'requested_pallets' => 1, 'requested_peaks' => 0, 'requested_units' => 12,
            ]],
            auditSource: 'mobile_lab',
        )->fresh();
    }

    private function item(Client $client, string $side): Item
    {
        return Item::query()->create([
            'client_id' => $client->id, 'sku' => $this->prefix.'-'.$side, 'description' => 'Artículo sintético de cancelación '.$side,
            'active' => true, 'units_per_pallet' => 12,
        ]);
    }

    private function client(string $side): Client
    {
        return Client::query()->create(['code' => $this->prefix.'-'.$side, 'name' => 'Cliente sintético de cancelación '.$side.' '.$this->cohort, 'active' => true]);
    }

    private function account(User $template, Client $client, string $type, ?array $permissions = null): User
    {
        $actor = new User;
        $actor->forceFill([
            'name' => 'Cuenta sintética de cancelación '.$type, 'email' => $this->email($type),
            'client_id' => $client->id, 'role_id' => $template->role_id, 'active' => true, 'portal_notices_enabled' => false,
            'portal_permissions' => $permissions, 'password' => $template->getAuthPassword(),
        ])->save();

        return $actor;
    }

    private function clientIds(): array
    {
        return Client::query()->whereIn('code', [$this->prefix.'-A', $this->prefix.'-B'])->orderBy('id')->pluck('id')->all();
    }

    private function emails(): array
    {
        return array_map($this->email(...), ['owner', 'delegate', 'outside']);
    }

    private function email(string $type): string
    {
        return 'order-cancel-'.strtolower($this->cohort).'-'.$type.'@mobile-lab.test';
    }
}
