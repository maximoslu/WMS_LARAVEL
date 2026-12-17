<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\InventoryMovement;
use App\Models\ReturnCase;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ReturnFixture as Fixture;
use Tests\TestCase;

class ClientReturnRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_submission_reserves_return_allowance_and_replays_same_case_without_stock(): void
    {
        $f = Fixture::make();
        $service = app(ClientReturns::class);
        $dispatch = $f['dispatch']->id;
        $line = $f['original']->id;
        $actor = $f['customer'];
        $key = Str::uuid()->toString();
        $this->assertSame([
            'movement_id' => $line, 'warehouse_id' => $f['warehouse']->id, 'warehouse' => $f['warehouse']->name,
            'sku' => $f['item']->sku, 'lot' => 'LOTE-DEV', 'shipped_units' => 8, 'requestable_units' => 8,
        ], $service->requestOptions($actor, $dispatch)['lines'][0]);
        $request = fn (int $quantity, string $key) => $service->request($actor, $dispatch,
            [['movement_id' => $line, 'quantity' => $quantity]], 'Embalaje', $key, 'RMA-FICTICIO');
        $created = $request(6, $key);
        $this->assertSame('requested', $created['state']);
        $this->assertSame('RMA-FICTICIO', $created['reference']);
        $this->assertSame('requested', $created['communications'][0]['kind']);
        $this->assertSame(6, $created['lines'][0]['expected_units']);
        $this->assertNull($created['lines'][0]['received_units']);
        $this->assertSame($created, $request(6, strtoupper($key)));
        $this->assertSame(2, $service->requestOptions($actor, $dispatch)['lines'][0]['requestable_units']);
        $this->assertSame(1, ReturnCase::count());

        try {
            $request(3, Str::uuid()->toString());
            $this->fail('Se admitió una solicitud por encima del cupo.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines', $exception->errors());
        }

        try {
            $request(5, $key);
            $this->fail('Se reutilizó una clave con otro contenido.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $case = ReturnCase::query()->sole();
        app(ReturnWorkflow::class)->execute($f['admin'], $case, 'decline', Fixture::key() + ['reason' => 'Solicitud retirada']);
        $this->assertSame(8, $service->requestOptions($actor, $dispatch)['lines'][0]['requestable_units']);
        $this->assertSame('declined', $request(6, $key)['state']);
        $this->assertSame(0, GoodsReceipt::count());
        $this->assertSame(1, InventoryMovement::count());
    }

    public function test_request_keeps_ownership_and_validates_the_original_movement_and_quantities(): void
    {
        $own = Fixture::make();
        $foreign = Fixture::make();
        $service = app(ClientReturns::class);
        try {
            $service->request($own['customer'], $foreign['dispatch']->id,
                [['movement_id' => $foreign['original']->id, 'quantity' => 1]], 'Ficticio', Str::uuid()->toString());
            $this->fail('Se aceptó una expedición ajena.');
        } catch (ModelNotFoundException) {
            $this->assertSame(0, ReturnCase::count());
        }

        foreach ([
            [['movement_id' => $foreign['original']->id, 'quantity' => 1]],
            [['movement_id' => $own['original']->id, 'quantity' => 1], ['movement_id' => $own['original']->id, 'quantity' => 2]],
            [['movement_id' => $own['original']->id, 'quantity' => 0]],
        ] as $lines) {
            try {
                $service->request($own['customer'], $own['dispatch']->id, $lines, 'Ficticio', Str::uuid()->toString());
                $this->fail('Se aceptó una línea inválida.');
            } catch (ValidationException) {
                $this->assertSame(0, ReturnCase::count());
            }
        }

        $own['customer']->update(['active' => false]);
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(0);
        $service->requestOptions($own['customer'], $own['dispatch']->id);
    }

    public function test_previous_receipts_reduce_the_available_quantity(): void
    {
        $f = Fixture::make();
        [$case, $line] = Fixture::inspected($f, 3);
        app(ReturnWorkflow::class)->execute($f['admin'], $case, 'decide', Fixture::key() + [
            'line_id' => $line->id, 'outcome' => 'accept', 'location_id' => $f['destination']->id, 'reason' => 'Aceptado',
        ]);
        $portal = app(ClientReturns::class);
        $this->assertSame(5, $portal->requestOptions($f['customer'], $f['dispatch']->id)['lines'][0]['requestable_units']);
        $this->expectException(ValidationException::class);
        $portal->request($f['customer'], $f['dispatch']->id, [['movement_id' => $f['original']->id, 'quantity' => 6]], 'Ficticio', Str::uuid()->toString());
    }
}
