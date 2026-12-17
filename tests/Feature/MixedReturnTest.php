<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\Location;
use App\Models\LocationCapacitySetting;
use App\Models\LogisticUnit;
use App\Models\ReceiptQuarantineCase;
use App\Models\ReturnCase;
use App\Models\StockPallet;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use App\Services\Stock\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ReturnFixture as Fixture;
use Tests\TestCase;

class MixedReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_partially_received_portal_return_can_close_with_a_live_hold_and_resolve_it_later(): void
    {
        Storage::fake('local');
        $f = Fixture::make();
        $quarantine = Location::factory()->for($f['warehouse'])->create(['active' => true, 'code' => 'CUARENTENA-U07']);
        LocationCapacitySetting::query()->create([
            'location_id' => $quarantine->id, 'version' => 1, 'facts' => ['use' => ['status' => 'accredited', 'value' => 'quarantine']],
        ]);
        $portal = app(ClientReturns::class);
        $request = $portal->request($f['customer'], $f['dispatch']->id,
            [['movement_id' => $f['original']->id, 'quantity' => 6]], 'Devolución parcial', Str::uuid()->toString());
        $case = ReturnCase::query()->where('public_id', $request['public_id'])->sole();
        $original = $case->lines()->sole();
        $this->act($case, 'authorize', $f['admin']);
        $this->act($case, 'arrive', $f['operator']);
        $this->act($case, 'receive', $f['operator'], ['line_id' => $original->id, 'received' => 5]);

        $split = Fixture::key() + ['line_id' => $original->id, 'expected' => 4, 'received' => 3];
        $this->act($case, 'split', $f['operator'], $split);
        $this->act($case, 'split', $f['operator'], $split);
        $damaged = $case->lines()->whereKeyNot($original->id)->sole();
        $this->assertSame(6, (int) $case->lines()->sum('expected_units'));
        $this->assertSame(5, (int) $case->lines()->sum('received_units'));
        $this->act($case, 'inspect', $f['operator'], ['line_id' => $original->id, 'classification' => 'conforming', 'lot' => 'LOTE-DEV']);
        $this->act($case, 'inspect', $f['operator'], [
            'line_id' => $damaged->id, 'classification' => 'damaged', 'lot' => 'LOTE-DEV',
            'evidence' => UploadedFile::fake()->createWithContent('inspeccion.pdf', "%PDF-1.4\n% inspección"),
        ]);
        $this->assertSame(4, (int) StockPallet::sum('quantity_units'));
        $this->act($case, 'decide', $f['admin'], ['line_id' => $original->id, 'outcome' => 'accept', 'location_id' => $f['destination']->id]);
        $hold = Fixture::key() + ['line_id' => $damaged->id, 'outcome' => 'hold', 'location_id' => $quarantine->id];
        $this->act($case, 'decide', $f['admin'], $hold);
        $this->act($case, 'decide', $f['admin'], $hold);
        $this->act($case, 'close', $f['admin']);
        $this->assertSame('closed', $case->fresh()->state);
        $this->get(route('returns.quality'))->assertOk()->assertSee('Retención abierta');

        $this->get(route('returns.index', ['state' => 'closed']))->assertOk()->assertSee('Resuelta');
        $blocked = StockPallet::query()->findOrFail(ReceiptQuarantineCase::query()->sole()->stock_pallet_id);
        $this->assertSame(0, app(StockAvailability::class)->eligibleUnits($blocked));
        $this->assertSame(9, (int) StockPallet::sum('quantity_units'));
        $this->assertSame(6, (int) StockPallet::where('status', StockPallet::STATUS_AVAILABLE)->sum('quantity_units'));
        $this->assertSame(3, $portal->requestOptions($f['customer'], $f['dispatch']->id)['lines'][0]['requestable_units']);

        $destination = Location::factory()->for($f['warehouse'])->create(['active' => true, 'code' => 'LIB-01']);
        $this->act($case, 'inspect', $f['operator'], ['line_id' => $damaged->id, 'classification' => 'conforming', 'lot' => 'LOTE-DEV']);
        $this->act($case, 'decide', $f['admin'], ['line_id' => $damaged->id, 'outcome' => 'accept', 'location_id' => $destination->id]);
        $this->assertSame('closed', $case->fresh()->state);
        $this->assertSame(3, app(StockAvailability::class)->eligibleUnits($blocked->fresh()));
        $this->assertSame(2, GoodsReceipt::count());
        $this->assertSame(5, (int) InventoryMovement::where('movement_type', InventoryMovement::RECEIPT)->sum('units_delta'));
        $this->assertSame(0, (int) InventoryMovement::whereIn('movement_type', [InventoryMovement::UNBLOCK, InventoryMovement::TRANSFER])->sum('units_delta'));
    }

    public function test_whole_dispatched_label_and_measured_peaks_are_reconciled_without_reactivating_old_label(): void
    {
        $code = 'WMS-112233445566778899AA';
        $f = Fixture::make(label: $code);
        [$case, $line] = Fixture::inspected($f, 8);
        $fields = ['line_id' => $line->id, 'classification' => 'conforming', 'lot' => 'LOTE-DEV', 'units_per_pallet' => 10, 'pallet_count' => 0];
        $this->actingAs($f['operator'])->post(route('returns.act', [$case, 'inspect']),
            Fixture::key() + $fields + ['peak_quantities' => '3, 4', 'reason' => 'Ensayo'])->assertSessionHasErrors('return');
        $this->act($case, 'inspect', $f['operator'], $fields + ['peak_quantities' => '3, 5', 'original_label' => $code]);
        $label = LogisticUnit::query()->sole();
        $label->update(['status' => LogisticUnit::ACTIVE]);
        $decision = ['line_id' => $line->id, 'outcome' => 'accept', 'location_id' => $f['destination']->id];
        $this->actingAs($f['admin'])->post(route('returns.act', [$case, 'decide']),
            Fixture::key() + $decision + ['reason' => 'Ensayo'])->assertSessionHasErrors('return');
        $label->update(['status' => LogisticUnit::DISPATCHED]);
        $this->act($case, 'decide', $f['admin'], $decision);
        $ret = StockPallet::query()->where('location_id', $f['destination']->id)->sole();
        $this->assertSame([3, 5], [$ret->peak_1, $ret->peak_2]);
        $this->assertSame(8, $ret->quantity_units);
        $this->assertSame(LogisticUnit::DISPATCHED, $label->fresh()->status);
        $this->assertSame(0, $ret->logisticUnits()->count());
        $this->assertSame($code, $line->fresh()->observations['original_label']);
    }

    public function test_a_known_expired_return_can_be_held_but_not_released_for_sale(): void
    {
        Storage::fake('local');
        $f = Fixture::make();
        $f['item']->update(['catalog' => ['shelf_life' => ['expiry' => 'required', 'expiry_min_days' => 7]]]);
        [$case, $line] = Fixture::inspected($f, 2);
        $fields = ['line_id' => $line->id, 'lot' => 'LOTE-DEV', 'expiry_date' => today()->subDay()->toDateString()];
        $this->act($case, 'inspect', $f['operator'], $fields + [
            'classification' => 'damaged', 'evidence' => UploadedFile::fake()->createWithContent('caducada.pdf', "%PDF-1.4\n% inspección"),
        ]);
        $this->act($case, 'decide', $f['admin'], ['line_id' => $line->id, 'outcome' => 'hold', 'location_id' => $f['location']->id]);
        $this->act($case, 'inspect', $f['operator'], $fields + ['classification' => 'conforming']);
        $this->actingAs($f['admin'])->post(route('returns.act', [$case, 'decide']), Fixture::key() + [
            'line_id' => $line->id, 'outcome' => 'accept', 'location_id' => $f['destination']->id, 'reason' => 'Ensayo',
        ])->assertSessionHasErrors('return');
        $this->assertSame('held', $line->fresh()->state);
        $this->assertSame(1, GoodsReceipt::count());
    }

    private function act(ReturnCase $case, string $action, User $actor, array $data = []): void
    {
        $this->actingAs($actor)->post(route('returns.act', [$case, $action]), $data + Fixture::key() + ['reason' => 'Prueba ficticia'])
            ->assertRedirect(route('returns.show', $case))->assertSessionHas('status');
    }
}
