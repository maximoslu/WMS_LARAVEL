<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Services\Audit\AuditLogService;
use App\Services\Integrations\BuyerReturnReview;
use App\Services\Integrations\ClientIntegrationCatalog;
use App\Services\Integrations\IntegrationQueue;
use App\Support\WmsNavigation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class IntegrationAdminController extends Controller
{
    private const PERMISSIONS = [
        'items.read' => 'Consultar artículos',
        'stock.read' => 'Consultar existencias',
        'orders.read' => 'Consultar pedidos',
        'orders.write' => 'Registrar pedidos',
        'shipments.read' => 'Consultar expediciones',
        'transport.write' => 'Simular transporte',
        'buyer.grants' => 'Emitir acceso de comprador por pedido',
        'receipts.read' => 'Consultar entradas',
        'receipts.write' => 'Registrar avisos de entrada',
        'returns.read' => 'Consultar devoluciones',
        'returns.write' => 'Registrar solicitudes de devolución',
        'changes.read' => 'Consultar cambios incrementales',
        'shop.manage' => 'Gestionar tienda de laboratorio',
        'connections.read' => 'Consultar, por cliente, el catálogo de conexiones',
        'webhooks.read' => 'Recibir y consultar eventos',
    ];

    public function index(Request $request): View
    {
        $filter = $request->validate([
            'connection' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in([IntegrationOperation::PENDING, IntegrationOperation::FAILED, IntegrationOperation::SUCCEEDED])],
        ]);
        $connections = $this->connections($request);
        $selected = isset($filter['connection']) ? (clone $connections)->findOrFail($filter['connection']) : null;
        $operations = IntegrationOperation::query()->with('connection.client')
            ->whereIn('connection_id', (clone $connections)->select('id'))
            ->when($selected, fn (Builder $query) => $query->where('connection_id', $selected->id));
        $counts = (clone $operations)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $operations = $operations->when($filter['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();

        return view('integrations.index', [
            'connections' => $connections->with(['client', 'actor.role'])->orderBy('name')->get(),
            'clients' => Client::query()->where('active', true)
                ->when($request->user()->client_id, fn (Builder $query, int $id) => $query->whereKey($id))->orderBy('name')->get(),
            'selected' => $selected, 'counts' => $counts, 'operations' => $operations,
            'permissions' => self::PERMISSIONS, 'filter' => $filter, 'providers' => ClientIntegrationCatalog::PROVIDERS,
            'navigationSections' => WmsNavigation::sectionsForUser($request->user()),
        ]);
    }

    public function store(Request $request, AuditLogService $audit): Response
    {
        $user = $request->user();
        abort_unless($user->active, 403);
        if (is_string($request->input('store_code'))) {
            $request->merge(['store_code' => strtolower($request->input('store_code'))]);
        }

        $data = $request->validate([
            'client_id' => ['required', 'integer', Rule::exists('clients', 'id')->where('active', true)],
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'distinct', Rule::in(IntegrationConnection::SCOPES)],
            'simulate_failure' => ['sometimes', 'boolean'],
            'provider' => ['sometimes', Rule::in(array_keys(ClientIntegrationCatalog::PROVIDERS))],
            'store_code' => ['required_if:provider,shop_lab', 'prohibited_unless:provider,shop_lab', 'nullable', 'string',
                'regex:/\A[a-z0-9._-]{1,80}\z/',
                Rule::unique('integration_connections')->where('client_id', $request->integer('client_id'))],
            'sync_enabled' => ['sometimes', 'boolean', 'prohibited_unless:provider,shop_lab'],
        ]);
        abort_unless($user->client_id === null || (int) $user->client_id === (int) $data['client_id'], 403);

        $token = 'wms_lab_'.bin2hex(random_bytes(32));
        $secret = in_array('webhooks.read', $data['scopes'], true) ? bin2hex(random_bytes(32)) : null;
        $connection = DB::transaction(function () use ($audit, $user, $data, $token, $secret): IntegrationConnection {
            $connection = IntegrationConnection::query()->create([
                ...$data, 'store_name' => isset($data['store_code']) ? $data['name'] : null, 'actor_id' => $user->id, 'token_hash' => hash('sha256', $token),
                'webhook_secret' => $secret, 'expires_at' => now()->addDays(30),
            ]);
            $audit->record(
                event: 'integration_connection_created', module: 'integrations',
                description: 'Conexión de laboratorio creada.', auditable: $connection,
                user: $user, clientId: $connection->client_id, newValues: ['scopes' => $connection->scopes],
            );

            return $connection;
        });

        return response()->view('integrations.credential', [
            ...compact('connection', 'token', 'secret'),
            'navigationSections' => WmsNavigation::sectionsForUser($user),
        ],
            201, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function revoke(Request $request, int $connection, AuditLogService $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $connection, $audit): void {
            $entry = $this->connections($request)->lockForUpdate()->findOrFail($connection);
            if ($entry->revoked_at === null) {
                $entry->update(['revoked_at' => now()]);
                $audit->record(
                    event: 'integration_connection_revoked', module: 'integrations',
                    description: 'Conexión de laboratorio revocada.', auditable: $entry,
                    user: $request->user(), clientId: $entry->client_id,
                );
            }
        });

        return back()->with('status', 'Conexión revocada.');
    }

    public function retry(Request $request, int $operation, IntegrationQueue $queue, AuditLogService $audit): RedirectResponse
    {
        $entry = IntegrationOperation::query()->with('connection')
            ->whereIn('connection_id', $this->connections($request)->select('id'))->findOrFail($operation);
        $retried = DB::transaction(function () use ($request, $entry, $queue, $audit): bool {
            if (! $queue->retry($entry)) {
                return false;
            }

            $audit->record(
                event: 'integration_operation_retried', module: 'integrations',
                description: 'Reintento manual de una operación de laboratorio.', auditable: $entry,
                user: $request->user(), clientId: $entry->connection->client_id,
            );

            return true;
        }, 3);

        return $retried ? back()->with('status', 'Operación devuelta a la cola.')
            : back()->withErrors(['retry' => 'Esta operación no admite otro reintento.']);
    }

    public function linkBuyerReturn(Request $request, BuyerReturnReview $review): RedirectResponse
    {
        $data = $request->validate([
            'buyer_reference' => ['required', 'uuid'],
            'case_reference' => ['required', 'uuid'],
        ]);
        $review->linkExistingCase($request->user(), $data['buyer_reference'], $data['case_reference']);

        return back()->with('status', 'Solicitud vinculada al expediente de devolución.');
    }

    private function connections(Request $request): Builder
    {
        abort_unless($request->user()->active, 403);

        return IntegrationConnection::query()->when($request->user()->client_id, fn (Builder $query, int $id) => $query->where('client_id', $id));
    }
}
