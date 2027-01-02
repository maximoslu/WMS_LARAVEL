<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\StockInventorySession;
use App\Services\Pda\PdaIdentity;
use App\Services\Stock\BlindStockCount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PdaInventoryCountController extends Controller
{
    public function __construct(private readonly PdaIdentity $identity) {}

    public function index(Request $request): View
    {
        $context = $this->context($request);
        $sessions = $this->sessions($context)->where('status', StockInventorySession::STATUS_IN_PROGRESS)
            ->with('client')->withCount(['countLines as pending' => fn (Builder $query) => $this->pending($query, $context['user']->id)])->latest('id')->paginate(20);

        return view('stock.inventory.counts.pda', compact('sessions'));
    }

    public function show(Request $request, int $count): View
    {
        $context = $this->context($request);
        $inventory = $this->sessions($context)->findOrFail($count)->load('client');
        $lines = $this->pending($inventory->countLines()->getQuery(), $context['user']->id)->orderBy('id')->paginate(20);

        return view('stock.inventory.counts.pda', compact('inventory', 'lines'));
    }

    public function read(Request $request, int $count, int $line, BlindStockCount $counts): RedirectResponse
    {
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'round' => ['required', 'integer', 'in:1,2'],
            'location' => ['required', 'string', 'max:100'],
            'item' => ['required', 'string', 'max:191'],
            'label' => ['nullable', 'string', 'max:191'],
            'lot' => ['nullable', 'string', 'max:191'],
            'physical' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'serials' => ['nullable', 'string', 'max:605000'],
        ]);

        $result = DB::transaction(function () use ($request, $count, $line, $counts, $input): string {
            $context = $this->context($request, lock: true);
            $inventory = $this->sessions($context)->findOrFail($count);
            $countLine = $inventory->countLines()->findOrFail($line);

            return $counts->read($context['user'], $inventory, $countLine, $input);
        }, 5);

        return redirect()->route('pda.inventory.show', $count)->with(
            'status', $result === 'stale' ? 'La línea requiere revisión de Administración.' : 'Cantidad física registrada.',
        );
    }

    private function context(Request $request, bool $lock = false): array
    {
        if (($user = $request->user()) && ! $user->isWarehouseOperator()) {
            abort_unless($user->active && $user->hasRole(Role::ALMACEN), 403);

            return ['user' => $user];
        }

        return $this->identity->context($request, $lock);
    }

    private function sessions(array $context): Builder
    {
        return StockInventorySession::query()->where('mode', StockInventorySession::MODE_BLIND)
            ->when($context['user']->client_id !== null, fn (Builder $query) => $query->where('client_id', $context['user']->client_id))
            ->where(fn (Builder $query) => $query->where('counter_id', $context['user']->id)->orWhere('recounter_id', $context['user']->id))
            ->when(isset($context['device']), fn (Builder $query) => $query->where('client_id', $context['client_id'])
                ->where('scope_filters->warehouse_id', $context['warehouse_id']));
    }

    private function pending(Builder $query, int $operator): Builder
    {
        return $query->where(function (Builder $passes) use ($operator): void {
            $passes->where(fn (Builder $first) => $this->pass($first, 'first', 'counter_id', $operator))
                ->orWhere(fn (Builder $second) => $this->pass($second, 'second', 'recounter_id', $operator));
        });
    }

    private function pass(Builder $line, string $state, string $assignment, int $operator): Builder
    {
        return $line->where('state', $state)->whereIn('stock_inventory_session_id', StockInventorySession::query()->where($assignment, $operator)->select('id'));
    }
}
