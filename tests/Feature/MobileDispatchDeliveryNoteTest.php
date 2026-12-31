<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\GoodsDispatch;
use App\Models\InventoryMovement;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Support\MobileDispatchDeliveryNoteFixture;
use Tests\TestCase;

final class MobileDispatchDeliveryNoteTest extends TestCase
{
    use RefreshDatabase;

    private const SHIPMENTS = '/api/mobile/v1/shipments/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.dispatch_delivery_note' => true, 'deca.dispatch.enabled' => false]);
        foreach (['almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN, 'administracion' => Role::ADMINISTRACION] as $account => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())
                ->create(['email' => $account.'@mobile-lab.test', 'active' => true]);
        }
    }

    public function test_returns_the_web_pdf_for_an_issued_historic_dispatch_without_writing_inventory(): void
    {
        $fixture = new MobileDispatchDeliveryNoteFixture('RL31DEC32FD');
        $data = $fixture->seed();
        $context = self::SHIPMENTS.'delivery-note-context'.$this->query($data, true);
        $content = self::SHIPMENTS.$data['shipmentId'].'/delivery-note'.$this->query($data);

        $this->getJson($content)->assertUnauthorized();
        $operator = $this->authenticate($data['operatorLogin']);
        $me = collect($this->getJson('/api/mobile/v1/me')->assertOk()->json('capabilities'))->firstWhere('key', 'shipments.delivery-note.read');
        $this->assertSame([$data['clientId']], array_column($me['scopes'], 'clientId'));
        $this->assertSame([$data['warehouseId']], array_column($me['scopes'], 'warehouseId'));
        $contextBody = array_intersect_key($data, array_flip(['shipmentId', 'reference', 'clientId', 'warehouseId'])) + ['status' => 'completed'];
        $this->getJson($context)->assertOk()->assertExactJson($contextBody);
        $this->head($content)->assertStatus(405);
        $this->getJson($context.'&page=1')->assertUnprocessable();
        $this->assertDatabaseMissing('audit_logs', ['event' => 'dispatch_delivery_note_generated']);

        $pdf = $this->get($content)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="albaran-salida.pdf"')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertSame(strlen($pdf->getContent()), (int) $pdf->headers->get('Content-Length'));
        $this->assertTrue(Str::isUuid(AuditLog::query()->where('event', 'dispatch_delivery_note_generated')->sole()->correlation_id));

        $this->authenticate($data['adminLogin']);
        $this->getJson($context)->assertOk()->assertExactJson($contextBody);
        $this->getJson(self::SHIPMENTS.$data['otherShipmentId'].'/delivery-note'.$this->query($data))->assertNotFound();
        $this->authenticate($data['controlLogin']);
        $other = ['clientId' => $data['otherClientId'], 'warehouseId' => $data['otherWarehouseId']];
        $this->getJson(self::SHIPMENTS.'delivery-note-context'.$this->query($other + ['reference' => $data['otherReference']], true))
            ->assertOk()->assertJsonPath('status', 'sent');
        $this->getJson($content)->assertNotFound();
        $this->assertSame(['dispatchDeliveryNotes' => 1, 'dispatchDeliveryNoteMovements' => 0, 'dispatchDeliveryNoteNewJobs' => 0], $fixture->audit($data['baseline']));

        OperationalTaskScope::query()->where('user_id', $operator->id)->where('warehouse_id', $data['warehouseId'])->update(['enabled' => false]);
        $this->authenticate($data['operatorLogin']);
        $this->getJson($content)->assertNotFound();
        config(['mobile.dispatch_delivery_note' => false]);
        $this->authenticate($data['adminLogin']);
        $this->getJson($context)->assertNotFound();
        config(['mobile.dispatch_delivery_note' => true]);
        $this->get($content)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'dispatch_delivery_note_generated', 'source' => 'mobile_lab',
            'user_id' => User::query()->where('email', $data['adminLogin'])->value('id'),
        ]);
        $this->assertSame(['retiredScopes' => 2, 'archivedClients' => 2], $fixture->close());
        $this->getJson($content)->assertNotFound();
    }

    public function test_rejects_pending_and_unproven_origins_crossed_orders_and_external_roles(): void
    {
        $data = (new MobileDispatchDeliveryNoteFixture('RL31DEC32FE'))->seed();
        $this->authenticate($data['adminLogin']);
        $issued = GoodsDispatch::query()->findOrFail(substr($data['shipmentId'], strlen('expedicion-')));
        $path = self::SHIPMENTS.$data['shipmentId'].'/delivery-note'.$this->query($data);
        $order = MerchandiseRequest::factory()->create(['client_id' => $data['otherClientId']]);
        $issued->update(['merchandise_request_id' => $order->id]);
        $this->getJson($path)->assertNotFound();
        $issued->update(['merchandise_request_id' => null, 'status' => GoodsDispatch::STATUS_PREPARING]);
        $this->getJson($path)->assertNotFound();

        $issued->update(['status' => GoodsDispatch::STATUS_COMPLETED, 'dispatch_number' => null]);
        $this->getJson(self::SHIPMENTS.'delivery-note-context'.$this->query(array_replace($data, ['reference' => $issued->dispatchNumber()]), true))
            ->assertOk()->assertJsonPath('shipmentId', $data['shipmentId']);
        $movement = InventoryMovement::query()->where('client_id', $data['clientId'])->sole();
        $elsewhere = Warehouse::factory()->create(['client_id' => $data['clientId']]);
        $movement->replicate()->fill([
            'uuid' => (string) Str::uuid(), 'idempotency_key' => 'synthetic-crossed-origin', 'from_warehouse_id' => $elsewhere->id,
        ])->save();
        $this->getJson($path)->assertNotFound();

        $portal = User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->create(['client_id' => $data['clientId'], 'active' => true]);
        $this->authenticate($portal->email);
        $this->getJson($path)->assertForbidden();
        $this->assertDatabaseMissing('audit_logs', ['event' => 'dispatch_delivery_note_generated']);
    }

    private function query(array $data, bool $reference = false): string
    {
        return '?'.http_build_query(array_intersect_key(
            $data, array_flip($reference ? ['clientId', 'warehouseId', 'reference'] : ['clientId', 'warehouseId']),
        ));
    }

    private function authenticate(string $login): User
    {
        $actor = User::query()->where('email', $login)->sole();
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );
        $this->withToken($session['accessToken']);

        return $actor;
    }
}
