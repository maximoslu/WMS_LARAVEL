<?php

namespace App\Http\Controllers;

use App\Enums\MerchandiseManagementMode;
use App\Http\Middleware\EnsureClientPortalSelfService;
use App\Http\Requests\StoreClientDispatchEmailRecipientRequest;
use App\Http\Requests\StoreClientPreparationEmailRecipientRequest;
use App\Http\Requests\StoreClientReceiptEmailRecipientRequest;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\StoreClientStockAlertEmailRecipientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Models\Client;
use App\Models\ClientDispatchEmailRecipient;
use App\Models\ClientPreparationEmailRecipient;
use App\Models\ClientReceiptEmailRecipient;
use App\Models\ClientStockAlertEmailRecipient;
use App\Models\Role;
use App\Services\Audit\AuditLogService;
use App\Services\Logistics\ClientLogisticsProfile;
use App\Services\Stock\OrderProcesses;
use App\Services\Stock\PickingWaves;
use App\Services\Stock\PutawayPilot;
use App\Support\OperationalTable;
use App\Support\WmsNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientController extends Controller
{
    public function index(Request $request): View|StreamedResponse
    {
        $search = trim((string) $request->string('search'));

        $scope = Client::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('delivery_city', 'like', '%'.$search.'%')
                        ->orWhere('delivery_country', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name');
        $list = new OperationalTable($scope, $request, ['active' => 'Activos', 'inactive' => 'Inactivos'], [
            'name-asc' => ['Nombre A–Z', 'name', 'asc'],
            'name-desc' => ['Nombre Z–A', 'name', 'desc'],
            'code' => ['Código', 'code', 'asc'],
        ], 'active', 'active', ['active' => 1, 'inactive' => 0]);
        if ($request->query('export') === 'csv') {
            return $list->csv('clientes-filtrados.csv', ['Código', 'Nombre', 'Población', 'País', 'Estado'],
                fn (Client $row): array => [$row->code, $row->name, $row->delivery_city, $row->delivery_country, $row->active ? 'Activo' : 'Inactivo']);
        }

        return view('clients.index', [
            'clients' => $list->query()->paginate(20)->withQueryString(),
            'operationalTable' => $list,
            'operationalCounts' => $list->counts(),
            'filters' => [
                'status' => $list->status,
                'search' => $search,
            ],
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function create(Request $request, ClientLogisticsProfile $logistics): View
    {
        $client = new Client(['active' => true, 'delivery_country' => 'Espana']);

        return view('clients.create', [
            'client' => $client,
            'logisticsCapabilities' => $this->logisticsCapabilities($client, $logistics),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function store(StoreClientRequest $request, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $audit): void {
            $client = Client::query()->create($this->payload(
                $request->validated(),
                defaultStorageOccupancyVisibility: true,
                defaultStockTotalVisibility: true,
                defaultSendOrderPreparationPdf: false,
                defaultAllowOrderLineRequiredUnits: false,
            ) + $this->preparation($request->validated(), new Client));
            $audit->record(
                event: 'client_created',
                module: 'clients',
                description: 'Cliente creado.',
                auditable: $client,
                user: $request->user(),
                clientId: $client->id,
                newValues: $client->toArray(),
            );
        });

        return redirect()
            ->route('clients.index')
            ->with('status', 'Cliente creado correctamente.');
    }

    public function edit(Request $request, Client $client, ClientLogisticsProfile $logistics): View
    {
        abort_if($request->user()->client_id !== null && (int) $request->user()->client_id !== $client->id, 403);

        return view('clients.edit', [
            'client' => $client,
            'logisticsCapabilities' => $this->logisticsCapabilities($client, $logistics),
            'receiptEmailRecipients' => $client->receiptEmailRecipients()->orderBy('email')->get(),
            'dispatchEmailRecipients' => $client->dispatchEmailRecipients()->orderBy('email')->get(),
            'preparationEmailRecipients' => $client->preparationEmailRecipients()->orderBy('email')->get(),
            'stockAlertEmailRecipients' => $client->stockAlertEmailRecipients()->orderBy('email')->get(),
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function storeReceiptEmailRecipient(StoreClientReceiptEmailRecipientRequest $request, Client $client, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $client, $audit): void {
            $recipient = $client->receiptEmailRecipients()->create($request->validated());
            $audit->record(event: 'receipt_email_added', module: 'clients', description: 'Destinatario de albaranes de entrada anadido.', auditable: $client, subject: $recipient, user: $request->user(), clientId: $client->id, newValues: $recipient->toArray());
        });

        return redirect()
            ->route('clients.edit', $client)
            ->with('status', 'Email para albaranes anadido correctamente.');
    }

    public function destroyReceiptEmailRecipient(Request $request, Client $client, ClientReceiptEmailRecipient $clientReceiptEmailRecipient, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()?->canAccessRole(Role::ADMINISTRACION), 403);
        abort_unless((int) $clientReceiptEmailRecipient->client_id === (int) $client->id, 404);

        DB::transaction(function () use ($request, $client, $clientReceiptEmailRecipient, $audit): void {
            $old = $clientReceiptEmailRecipient->toArray();
            $clientReceiptEmailRecipient->delete();
            $audit->record(event: 'receipt_email_removed', module: 'clients', description: 'Destinatario de albaranes de entrada eliminado.', auditable: $client, user: $request->user(), clientId: $client->id, oldValues: $old);
        });

        return redirect()
            ->route('clients.edit', $client)
            ->with('status', 'Email para albaranes eliminado correctamente.');
    }

    public function storeDispatchEmailRecipient(StoreClientDispatchEmailRecipientRequest $request, Client $client, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $client, $audit): void {
            $recipient = $client->dispatchEmailRecipients()->create($request->validated());
            $audit->record(event: 'dispatch_email_added', module: 'clients', description: 'Destinatario de albaranes de salida anadido.', auditable: $client, subject: $recipient, user: $request->user(), clientId: $client->id, newValues: $recipient->toArray());
        });

        return redirect()
            ->route('clients.edit', $client)
            ->with('status', 'Email para albaranes de salida anadido correctamente.');
    }

    public function destroyDispatchEmailRecipient(Request $request, Client $client, ClientDispatchEmailRecipient $clientDispatchEmailRecipient, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()?->canAccessRole(Role::ADMINISTRACION), 403);
        abort_unless((int) $clientDispatchEmailRecipient->client_id === (int) $client->id, 404);

        DB::transaction(function () use ($request, $client, $clientDispatchEmailRecipient, $audit): void {
            $old = $clientDispatchEmailRecipient->toArray();
            $clientDispatchEmailRecipient->delete();
            $audit->record(event: 'dispatch_email_removed', module: 'clients', description: 'Destinatario de albaranes de salida eliminado.', auditable: $client, user: $request->user(), clientId: $client->id, oldValues: $old);
        });

        return redirect()
            ->route('clients.edit', $client)
            ->with('status', 'Email para albaranes de salida eliminado correctamente.');
    }

    public function storePreparationEmailRecipient(StoreClientPreparationEmailRecipientRequest $request, Client $client, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $client, $audit): void {
            $recipient = $client->preparationEmailRecipients()->create($request->validated());
            $audit->record(event: 'preparation_email_added', module: 'clients', description: 'Destinatario de preparacion de pedidos anadido.', auditable: $client, subject: $recipient, user: $request->user(), clientId: $client->id, newValues: $recipient->toArray());
        });

        return redirect()
            ->route('clients.edit', $client)
            ->with('status', 'Email para preparación de pedidos añadido correctamente.');
    }

    public function destroyPreparationEmailRecipient(Request $request, Client $client, ClientPreparationEmailRecipient $clientPreparationEmailRecipient, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()?->canAccessRole(Role::ADMINISTRACION), 403);
        abort_unless((int) $clientPreparationEmailRecipient->client_id === (int) $client->id, 404);

        DB::transaction(function () use ($request, $client, $clientPreparationEmailRecipient, $audit): void {
            $old = $clientPreparationEmailRecipient->toArray();
            $clientPreparationEmailRecipient->delete();
            $audit->record(event: 'preparation_email_removed', module: 'clients', description: 'Destinatario de preparacion de pedidos eliminado.', auditable: $client, user: $request->user(), clientId: $client->id, oldValues: $old);
        });

        return redirect()
            ->route('clients.edit', $client)
            ->with('status', 'Email para preparación de pedidos eliminado correctamente.');
    }

    public function storeStockAlertEmailRecipient(
        StoreClientStockAlertEmailRecipientRequest $request,
        Client $client,
        AuditLogService $audit,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $client, $audit): void {
            $recipient = $client->stockAlertEmailRecipients()->create($request->validated());
            $audit->record(
                event: 'stock_alert_email_added',
                module: 'clients',
                description: 'Destinatario de avisos de stock anadido.',
                auditable: $client,
                subject: $recipient,
                user: $request->user(),
                clientId: $client->id,
                newValues: ['email' => $recipient->email, 'active' => $recipient->active],
            );
        });

        return to_route('clients.edit', $client)->with('status', 'Email para avisos de stock anadido correctamente.');
    }

    public function destroyStockAlertEmailRecipient(
        Request $request,
        Client $client,
        ClientStockAlertEmailRecipient $clientStockAlertEmailRecipient,
        AuditLogService $audit,
    ): RedirectResponse {
        abort_unless($request->user()?->canAccessRole(Role::ADMINISTRACION), 403);
        abort_unless((int) $clientStockAlertEmailRecipient->client_id === (int) $client->id, 404);
        DB::transaction(function () use ($request, $client, $clientStockAlertEmailRecipient, $audit): void {
            $old = ['email' => $clientStockAlertEmailRecipient->email, 'active' => $clientStockAlertEmailRecipient->active];
            $clientStockAlertEmailRecipient->delete();
            $audit->record(
                event: 'stock_alert_email_removed',
                module: 'clients',
                description: 'Destinatario de avisos de stock eliminado.',
                auditable: $client,
                user: $request->user(),
                clientId: $client->id,
                oldValues: $old,
            );
        });

        return to_route('clients.edit', $client)->with('status', 'Email para avisos de stock eliminado correctamente.');
    }

    public function update(UpdateClientRequest $request, Client $client, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $client, $audit): void {
            $client = Client::query()->lockForUpdate()->findOrFail($client->id);
            $old = $client->toArray();
            $client->update($this->payload(
                $request->validated(),
                defaultStorageOccupancyVisibility: false,
                defaultStockTotalVisibility: false,
                defaultSendOrderPreparationPdf: false,
                defaultAllowOrderLineRequiredUnits: false,
            ) + $this->preparation($request->validated(), $client));
            $audit->record(event: 'client_updated', module: 'clients', description: 'Cliente actualizado.', auditable: $client, user: $request->user(), clientId: $client->id, oldValues: $old, newValues: $client->fresh()->toArray());
        });

        return redirect()
            ->route('clients.index')
            ->with('status', 'Cliente actualizado correctamente.');
    }

    public function updatePortalPilot(Request $request, Client $client, AuditLogService $audit): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor?->active && $actor->canAccessRole(Role::ADMINISTRACION)
            && ($actor->client_id === null || $actor->client_id === $client->id), 404);

        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = (bool) $data['enabled'];
        if ($enabled) {
            abort_unless(EnsureClientPortalSelfService::enabled() && EnsureClientPortalSelfService::pilotMode(), 404);
            $request->validate(['current_password' => ['required', 'current_password']]);
        }

        DB::transaction(function () use ($client, $audit, $actor, $enabled): void {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);
            abort_if($enabled && ! $locked->active, 409);
            if ($locked->portal_self_service_pilot_enabled === $enabled) {
                return;
            }

            $locked->forceFill(['portal_self_service_pilot_enabled' => $enabled])->save();
            $audit->record(
                event: $enabled ? 'portal_pilot_enabled' : 'portal_pilot_disabled',
                module: 'clients',
                description: $enabled ? 'Piloto de autoservicio activado.' : 'Piloto de autoservicio retirado.',
                auditable: $locked,
                user: $actor,
                clientId: $locked->id,
                oldValues: ['portal_self_service_pilot_enabled' => ! $enabled],
                newValues: ['portal_self_service_pilot_enabled' => $enabled],
            );
        });

        return to_route('clients.edit', $client)->with('status',
            $enabled ? 'Piloto de autoservicio activado para este cliente.' : 'Piloto de autoservicio retirado para este cliente.');
    }

    public function toggleActive(Request $request, Client $client, AuditLogService $audit): RedirectResponse
    {
        $old = ['active' => $client->active];
        DB::transaction(function () use ($request, $client, $audit, $old): void {
            $client->update(['active' => ! $client->active]);
            $audit->record(event: $client->active ? 'client_activated' : 'client_deactivated', module: 'clients', description: $client->active ? 'Cliente activado.' : 'Cliente desactivado.', auditable: $client, user: $request->user(), clientId: $client->id, oldValues: $old, newValues: ['active' => $client->active]);
        });

        return redirect()
            ->route('clients.index')
            ->with('status', $client->active
                ? 'Cliente activado correctamente.'
                : 'Cliente desactivado correctamente.');
    }

    private function logisticsCapabilities(Client $client, ClientLogisticsProfile $logistics): array
    {
        return $logistics->resolve($client)['capabilities'] + [
            'putaway' => app(PutawayPilot::class)->enabled(),
            'waves_available' => PickingWaves::enabled(),
            'order_processes' => OrderProcesses::enabled(),
        ];
    }

    private function preparation(array $validated, Client $client): array
    {
        $mode = $validated['merchandise_management_mode'] ?? $client->merchandise_management_mode?->value;
        $submitted = $validated['logistics_preparation'] ?? null;
        $rule = $submitted['rule'] ?? $client->logistics_preparation['rule'] ?? 'legacy';
        if ($mode === MerchandiseManagementMode::Units->value && in_array($rule, ['whole_pallets', 'round_up', 'round_down'], true)) {
            throw ValidationException::withMessages(['logistics_preparation.rule' => 'Una regla de palés no es compatible con un cliente exclusivamente por unidades.']);
        }
        if ($submitted === null) {
            return [];
        }

        if (in_array($rule, ['whole_pallets', 'round_up', 'round_down'], true) && $submitted['allow_fractioning']) {
            throw ValidationException::withMessages(['logistics_preparation.allow_fractioning' => 'Los palés completos no permiten fraccionamiento.']);
        }

        return ['logistics_preparation' => $rule === 'legacy' ? null : [
            'rule' => $rule,
            'allow_fractioning' => (bool) $submitted['allow_fractioning'],
            'max_difference_units' => (int) ($submitted['max_difference_units'] ?? 0),
        ]];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function payload(
        array $validated,
        bool $defaultStorageOccupancyVisibility,
        bool $defaultStockTotalVisibility,
        bool $defaultSendOrderPreparationPdf,
        bool $defaultAllowOrderLineRequiredUnits,
    ): array {
        return [
            ...array_intersect_key($validated, ['stock_rotation_policy' => true, 'merchandise_management_mode' => true, 'allow_unit_stock_deficit' => true]),
            'name' => $validated['name'],
            'code' => strtoupper(trim((string) $validated['code'])),
            'delivery_address' => $validated['delivery_address'] ?? null,
            'delivery_postal_code' => $validated['delivery_postal_code'] ?? null,
            'delivery_city' => $validated['delivery_city'] ?? null,
            'delivery_province' => $validated['delivery_province'] ?? null,
            'delivery_country' => $validated['delivery_country'] ?? null,
            'active' => (bool) ($validated['active'] ?? false),
            'show_storage_occupancy_to_client' => (bool) ($validated['show_storage_occupancy_to_client'] ?? $defaultStorageOccupancyVisibility),
            'show_stock_total_to_client' => (bool) ($validated['show_stock_total_to_client'] ?? $defaultStockTotalVisibility),
            'send_order_preparation_pdf_to_client' => (bool) ($validated['send_order_preparation_pdf_to_client'] ?? $defaultSendOrderPreparationPdf),
            'allow_order_line_required_units' => (bool) ($validated['allow_order_line_required_units'] ?? $defaultAllowOrderLineRequiredUnits),
        ];
    }
}
