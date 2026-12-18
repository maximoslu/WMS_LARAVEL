<?php

namespace Tests\Feature;

use App\Models\IntegrationBuyerReturn;
use App\Models\IntegrationConnection;
use App\Models\IntegrationOperation;
use App\Models\Role;
use App\Models\User;
use App\Services\Integrations\BuyerOperationAccess;
use App\Services\Integrations\BuyerReturnReview;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class U08ExtensionJourneysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'integrations.lab_enabled' => true,
            'wms.buyer_portal_enabled' => true,
            'wms.portal_extensions.integrations.enabled' => true,
        ]);
    }

    public function test_stores_contracts_and_sync_are_scoped_and_delegate_cannot_update(): void
    {
        $atlas = ReturnFixture::make();
        $litoral = ReturnFixture::make();
        $mine = $this->shop($atlas, 'atlas-demo');
        $foreign = $this->shop($litoral, 'litoral-demo');
        $role = Role::query()->where('slug', Role::CLIENTE)->firstOrFail();
        $delegate = User::factory()->withRole($role)->for($atlas['client'])->create(['portal_permissions' => ['integrations']]);

        $this->actingAs($atlas['customer'])->get(route('client-portal.integrations.index'))
            ->assertOk()->assertSee('atlas-demo')->assertDontSee('litoral-demo');
        $this->get(route('client-portal.integrations.show', $mine))->assertOk()
            ->assertSee('u10-shop-v1')->assertSee('pedido-atlas-demo')->assertSee('Procesado')
            ->assertDontSee('pedido-litoral-demo')->assertDontSee('Campo interno');
        $this->get(route('client-portal.integrations.show', $foreign))->assertNotFound();
        $payload = ['store_name' => 'Tienda Atlas ficticia', 'sync_enabled' => true];
        $this->put(route('client-portal.integrations.update', $foreign), $payload)->assertNotFound();
        $this->put(route('client-portal.integrations.update', $mine), $payload)
            ->assertRedirect(route('client-portal.integrations.show', $mine));
        $this->assertSame('Tienda Atlas ficticia', $mine->fresh()->store_name);

        $this->actingAs($litoral['customer'])->get(route('client-portal.integrations.show', $mine))->assertNotFound();
        $this->actingAs($delegate)->get(route('client-portal.delegate'))->assertOk()->assertSee('Tiendas e integraciones');
        $this->get(route('client-portal.integrations.show', $mine))->assertOk()
            ->assertSee('Tienda Atlas ficticia')->assertDontSee('Guardar preferencias');
        $this->put(route('client-portal.integrations.update', $mine), $payload)->assertForbidden();

        config(['integrations.lab_enabled' => false]);
        $this->actingAs($atlas['customer'])->get(route('client-portal.integrations.index'))->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Tiendas e integraciones');
    }

    public function test_buyer_access_is_limited_to_the_grant_operation_and_revocable(): void
    {
        $atlas = ReturnFixture::make();
        $litoral = ReturnFixture::make();
        $mine = $this->shop($atlas, 'atlas-demo');
        $foreign = $this->shop($litoral, 'litoral-demo');
        $access = app(BuyerOperationAccess::class);
        $grant = $access->issue($mine, 'pedido-atlas-demo', 'comprador-atlas', 24, true);
        $otherGrant = $access->issue($foreign, 'pedido-litoral-demo', 'comprador-litoral', 24, false);
        $portal = route('buyer-portal.operation');

        $this->get(route('buyer-portal.access'))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($portal)->assertRedirect(route('buyer-portal.access'));
        $this->from(route('buyer-portal.access'))->post(route('buyer-portal.authenticate'), ['buyer_access_code' => 'no-valido'])
            ->assertSessionHasErrors('buyer_access_code')->assertSessionMissing('_old_input.buyer_access_code');
        $this->post(route('buyer-portal.authenticate'), ['buyer_access_code' => $grant['token']])->assertRedirect($portal);
        $this->assertGuest();
        $this->get($portal.'?order_id='.$litoral['order']->id)->assertOk()
            ->assertSee('pedido-atlas-demo')->assertSee($atlas['dispatch']->dispatchNumber())->assertDontSee($grant['token'])
            ->assertDontSee('pedido-litoral-demo')->assertDontSee($litoral['dispatch']->dispatchNumber());
        $this->get('/mi-portal/devoluciones')->assertRedirect(route('login'));

        $store = route('buyer-portal.returns.store');
        $payload = [
            'operation_key' => (string) Str::uuid(), 'shipment_reference' => $atlas['dispatch']->dispatchNumber(),
            'reason' => 'damaged', 'comment' => 'Embalaje ficticio',
        ];
        $this->post($store, array_replace($payload, ['shipment_reference' => $litoral['dispatch']->dispatchNumber()]))->assertNotFound();
        $this->post($store, $payload)->assertRedirect($portal);
        $this->post($store, $payload)->assertRedirect($portal);
        $request = IntegrationBuyerReturn::query()->sole();
        $this->get($portal)->assertOk()->assertSee('Pendiente de revisión')->assertSee($request->public_id);
        $workflow = app(ReturnWorkflow::class);
        $case = $workflow->create($atlas['admin'], ReturnFixture::creation($atlas));
        app(BuyerReturnReview::class)->linkExistingCase($atlas['admin'], $request->public_id, $case->public_id);
        $this->get($portal)->assertOk()->assertSee('Solicitada')->assertDontSee('Pendiente de revisión');
        $workflow->execute($atlas['admin'], $case, 'authorize', ReturnFixture::key() + ['reason' => 'Autorización ficticia']);
        $this->get($portal)->assertOk()->assertSee('Autorizada');
        $this->assertDatabaseCount('inventory_movements', 2);

        $access->revoke($mine, 'pedido-atlas-demo');
        $this->get($portal)->assertRedirect(route('buyer-portal.access'));
        $this->post(route('buyer-portal.authenticate'), ['buyer_access_code' => $otherGrant['token']])->assertRedirect($portal);
        $this->get($portal)->assertOk()->assertSee('pedido-litoral-demo')->assertDontSee('Pendiente de revisión')
            ->assertDontSee('Solicitar devolución')->assertDontSee('pedido-atlas-demo');
        $this->post($store, $payload)->assertForbidden();
        $this->post(route('buyer-portal.logout'))->assertRedirect(route('buyer-portal.access'));
        $this->get($portal)->assertRedirect(route('buyer-portal.access'));
    }

    private function shop(array $fixture, string $code): IntegrationConnection
    {
        $shop = IntegrationConnection::query()->create([
            'client_id' => $fixture['client']->id, 'actor_id' => $fixture['admin']->id,
            'name' => $code, 'token_hash' => hash('sha256', Str::random(50)), 'scopes' => ['buyer.grants', 'orders.write'],
            'webhook_secret' => Str::random(40), 'expires_at' => now()->addDay(), 'provider' => 'shop_lab', 'store_code' => $code,
        ]);
        $shop->operations()->create([
            'kind' => IntegrationOperation::ORDER, 'external_id' => 'pedido-'.$code, 'status' => IntegrationOperation::SUCCEEDED,
            'request_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('c', 64), 'payload' => ['note' => 'Campo interno'],
            'order_id' => $fixture['order']->id, 'available_at' => now(),
        ]);

        return $shop;
    }
}
