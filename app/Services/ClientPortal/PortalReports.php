<?php

namespace App\Services\ClientPortal;

use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Notifications\PortalUpdate;
use App\Services\Stock\StockExportService;
use App\Support\ClientPortalActivity;
use App\Support\TodayDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Throwable;

final class PortalReports
{
    public const TYPES = ['stock' => 'Stock', 'movements' => 'Movimientos', 'activity' => 'Actividad'];

    public function __construct(private readonly StockExportService $stock) {}

    public function nextDate(string $frequency, ?CarbonImmutable $today = null): CarbonImmutable
    {
        $today ??= CarbonImmutable::now(TodayDashboard::TIMEZONE);
        $day = match ($frequency) {
            'weekly' => $today->startOfWeek()->addWeek(),
            'monthly' => $today->startOfMonth()->addMonth(),
            default => $today->addDay(),
        };

        return $day->setTime(7, 0)->utc();
    }

    public function generate(User $actor, array $types, ?string $scheduledFor = null): string
    {
        abort_unless($this->eligible($actor) && EnsureClientPortalSelfService::allowsClient($actor->client), 403);
        $uuid = (string) Str::uuid();
        $path = "portal-private/reports/$uuid.xlsx";
        $disk = Storage::disk('local');
        $folder = 'portal-private/reports';
        $disk->makeDirectory($folder);
        $writer = new Writer;
        $today = CarbonImmutable::today(TodayDashboard::TIMEZONE);
        $first = $today->subDays(29);
        $last = $today->addDay();

        try {
            $writer->openToFile($disk->path($path));
            foreach (array_values($types) as $index => $type) {
                $sheet = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $sheet->setName(self::TYPES[$type]);
                $rows = match ($type) {
                    'stock' => $this->stockRows($actor->client_id),
                    'movements' => $this->movementRows($actor->client_id, $first, $last),
                    'activity' => $this->activityRows($actor->client_id, $first, $last),
                };
                foreach ($rows as $values) {
                    $writer->addRow(new Row(array_map(
                        fn ($value) => is_string($value) ? new StringCell($value, null) : Cell::fromValue($value),
                        $values,
                    )));
                }
            }
            $writer->close();
            DB::table('portal_report_runs')->insert([
                'public_id' => $uuid, 'client_id' => $actor->client_id, 'user_id' => $actor->id,
                'path' => $path, 'scheduled_for' => $scheduledFor, 'report_types' => json_encode($types, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $writer->close();
            $disk->delete($path);
            throw $exception;
        }

        return $uuid;
    }

    public function generateDue(): int
    {
        if (! EnsureClientPortalSelfService::enabled()) {
            return 0;
        }

        $count = 0;
        $due = DB::table('portal_report_schedules')->where('next_due_at', '<=', now());
        if (EnsureClientPortalSelfService::pilotMode()) {
            $due->whereIn('client_id', Client::query()->select('id')->where('active', true)
                ->where('portal_self_service_pilot_enabled', true));
        }

        foreach ($due->lazyById(50) as $row) {
            $path = null;
            try {
                $count += DB::transaction(function () use ($row, &$path): int {
                    $schedule = DB::table('portal_report_schedules')->where('id', $row->id)->lockForUpdate()->first();
                    if ($schedule === null || CarbonImmutable::parse($schedule->next_due_at)->isFuture()) {
                        return 0;
                    }

                    if (EnsureClientPortalSelfService::pilotMode()) {
                        $client = Client::query()->lockForUpdate()->find($schedule->client_id);
                        if (! EnsureClientPortalSelfService::allowsClient($client)) {
                            return 0;
                        }
                    }

                    $actor = User::query()->with(['role', 'client'])->find($schedule->user_id);
                    if (! $actor || $actor->client_id !== $schedule->client_id || ! $this->eligible($actor)) {
                        DB::table('portal_report_schedules')->where('id', $row->id)->delete();

                        return 0;
                    }

                    $id = $this->generate($actor, json_decode($schedule->report_types, true, flags: JSON_THROW_ON_ERROR), $schedule->next_due_at);
                    $path = "portal-private/reports/$id.xlsx";
                    DB::table('portal_report_schedules')->where('id', $row->id)->update([
                        'next_due_at' => $this->nextDate($schedule->cadence), 'updated_at' => now(),
                    ]);
                    if ($actor->portal_notices_enabled) {
                        $actor->notify(new PortalUpdate('Informe periódico disponible', 'El informe está en tu área privada.',
                            route('client-portal.reports.index', [], false)));
                    }

                    return 1;
                });
            } catch (Throwable $exception) {
                if ($path !== null) {
                    Storage::disk('local')->delete($path);
                }
                report($exception);
                throw new RuntimeException('Fallo al generar un informe periódico.', previous: $exception);
            }
        }

        return $count;
    }

    private function eligible(User $actor): bool
    {
        return $actor->active && $actor->hasRole(Role::CLIENTE) && $actor->client?->active
            && ($actor->portal_permissions === null || in_array('reports', $actor->portal_permissions, true));
    }

    private function stockRows(int $account): iterable
    {
        yield ['SKU', 'Descripción', 'Lote', 'Unidades', 'Palés'];
        foreach ($this->stock->rows($account) as $stock) {
            yield [$stock['sku'], $stock['description'], $stock['lot'], $stock['quantity'], $stock['total_pallets']];
        }
    }

    private function movementRows(int $account, CarbonImmutable $first, CarbonImmutable $last): iterable
    {
        yield ['Fecha y hora Madrid', 'Movimiento', 'SKU', 'Lote', 'Variación de unidades'];
        foreach (ClientPortalActivity::movements($account)->where('effective_at', '>=', $first->utc())
            ->where('effective_at', '<', $last->utc())->lazyById(500) as $movement) {
            yield [
                $movement->effective_at->timezone(TodayDashboard::TIMEZONE)->format('d/m/Y H:i'),
                $movement->movement_type === InventoryMovement::RECEIPT ? 'Entrada' : 'Salida',
                $movement->sku, $movement->lot, (int) $movement->units_delta,
            ];
        }
    }

    private function activityRows(int $account, CarbonImmutable $first, CarbonImmutable $last): iterable
    {
        yield ['Desde', 'Hasta', 'Pedidos expedidos', 'Entradas confirmadas', 'Incidencias comunicadas'];
        yield [
            $first->toDateString(), $last->subDay()->toDateString(),
            MerchandiseRequest::query()->where('client_id', $account)->where('shipped_at', '>=', $first->utc())
                ->where('shipped_at', '<', $last->utc())->count(),
            GoodsReceipt::query()->where('client_id', $account)->where('status', GoodsReceipt::STATUS_CONFIRMED)
                ->where('confirmed_at', '>=', $first->utc())->where('confirmed_at', '<', $last->utc())->count(),
            ClientPortalActivity::incidents($account)->where('received_at', '>=', $first->toDateString())
                ->where('received_at', '<', $last->toDateString())->count(),
        ];
    }
}
