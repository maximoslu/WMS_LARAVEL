<?php

namespace App\Services\Search;

use App\Models\LogisticUnit;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\Stock\LotNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\Schema;

class GlobalSearch
{
    public function __construct(
        private readonly ItemSearch $items,
        private readonly LotSearch $lots,
        private readonly LocationSearch $locations,
        private readonly ClientSearch $clients,
        private readonly DocumentSearch $documents,
    ) {}

    public function groups(string $term, User $user): array
    {
        $isClient = $user->hasRole(Role::CLIENTE);
        abort_if($isClient && (int) $user->client_id <= 0, 403);
        $clientId = $isClient ? (int) $user->client_id : null;
        $canSeeClients = ! $isClient && $user->canAccessRole(Role::ADMINISTRACION);

        return array_values(array_filter([
            ['key' => 'items', 'label' => 'Artículos y variantes', 'results' => $this->items->results($term, $clientId)],
            ['key' => 'lots', 'label' => 'Lotes', 'results' => $this->lots->results($term, $clientId)],
            ['key' => 'logistic-units', 'label' => 'Matrículas', 'results' => $this->logisticUnits($term, $clientId)],
            ['key' => 'locations', 'label' => 'Ubicaciones', 'results' => $clientId === null ? $this->locations->results($term, $user) : []],
            ['key' => 'clients', 'label' => 'Clientes', 'results' => $canSeeClients ? $this->clients->results($term) : []],
            ['key' => 'orders', 'label' => 'Pedidos', 'results' => $this->orders($term, $clientId)],
            ['key' => 'documents', 'label' => 'Documentos', 'results' => $this->documents->results($term, $clientId)],
        ], fn (array $group): bool => $group['results'] !== []));
    }

    private function logisticUnits(string $term, ?int $clientId): array
    {
        $code = strtoupper($term);
        if (! preg_match('/\AWMS-[0-9A-F]{1,20}\z/', $code)) {
            return [];
        }

        return LogisticUnit::query()
            ->when($clientId !== null, fn (Builder $query) => $query->where('client_id', $clientId))
            ->where('code', 'like', $code.'%')->orderBy('code')->limit(SearchTerm::LIMIT)->get()
            ->map(fn (LogisticUnit $unit): array => [
                'label' => $unit->code,
                'subtitle' => $unit->statusLabel(),
                'url' => route('traceability.logistic-units.show', $unit, absolute: false),
            ])->all();
    }

    private function orders(string $term, ?int $clientId): array
    {
        $references = ['delivery_reference'];
        if (Schema::hasColumn('merchandise_requests', 'request_code')) {
            $references[] = 'request_code';
        }

        $prefix = $this->escapeLike($term).'%';
        $contains = '%'.$prefix;
        $matchesId = preg_match('/\A(?:(BOR|SOL)-)?([0-9]{1,18})\z/i', $term, $code) === 1;
        $exact = [];
        $exactBindings = [];
        $startsWith = [];
        $prefixBindings = [];

        foreach ($references as $column) {
            $exact[] = "$column = ?";
            $exactBindings[] = $term;
            $startsWith[] = "$column LIKE ? ESCAPE '!'";
            $prefixBindings[] = $prefix;
        }

        if ($matchesId) {
            $kind = strtoupper($code[1]);
            $exact[] = match ($kind) {
                'BOR' => '(id = ? AND status = ?)',
                'SOL' => '(id = ? AND status <> ?)',
                default => 'id = ?',
            };
            $exactBindings[] = (int) $code[2];

            if ($kind !== '') {
                $exactBindings[] = MerchandiseRequest::STATUS_DRAFT;
            }
        }

        $exactSql = implode(' OR ', $exact);
        $prefixSql = implode(' OR ', $startsWith);

        return MerchandiseRequest::query()
            ->when($clientId !== null, fn (Builder $query) => $query->where('client_id', $clientId))
            ->where(function (Builder $query) use ($exactSql, $exactBindings, $prefixSql, $prefixBindings, $references, $term, $contains): void {
                $query->whereRaw($exactSql, $exactBindings)
                    ->orWhereRaw($prefixSql, $prefixBindings);

                if (mb_strlen($term) < 3) {
                    return;
                }

                foreach ($references as $column) {
                    $query->orWhereRaw("$column LIKE ? ESCAPE '!'", [$contains]);
                }

                $lot = LotNormalizer::isNoLotAlias($term)
                    ? '%'.$this->escapeLike(LotNormalizer::NO_LOT).'%'
                    : $contains;

                $query->orWhereHas('lines', function (Builder $lines) use ($contains, $lot): void {
                    // MySQL can otherwise scan the company catalog for every candidate order.
                    $lines->select(new Expression('/*+ JOIN_ORDER(merchandise_request_lines, items) */ 1'))
                        ->join('items', 'items.id', '=', 'merchandise_request_lines.item_id')
                        ->whereColumn('items.client_id', 'merchandise_requests.client_id')
                        ->where(function (Builder $match) use ($contains, $lot): void {
                            $match->whereRaw("items.sku LIKE ? ESCAPE '!'", [$contains])
                                ->orWhereRaw("items.description LIKE ? ESCAPE '!'", [$contains])
                                ->orWhereRaw("merchandise_request_lines.lot LIKE ? ESCAPE '!'", [$lot]);
                        });
                });
            })
            ->orderByRaw("CASE WHEN ($exactSql) THEN 0 WHEN ($prefixSql) THEN 1 ELSE 2 END", [...$exactBindings, ...$prefixBindings])
            ->orderBy('delivery_reference')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'status', ...$references])
            ->map(fn (MerchandiseRequest $order): array => [
                'label' => $order->referenceCode(),
                'subtitle' => $order->delivery_reference,
                'url' => route('merchandise-requests.show', $order, absolute: false),
            ])
            ->all();
    }

    private function escapeLike(string $term): string
    {
        return strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }
}
