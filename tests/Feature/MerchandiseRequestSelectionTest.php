<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MerchandiseRequestSelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_reconciles_a_discontinuous_selection_against_the_current_office_export(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $this->travelTo(now()->startOfSecond());
        $client = Client::factory()->create(['active' => true, 'name' => '@Cliente de ensayo']);
        $admin = $this->staff(Role::ADMINISTRACION);
        $first = $this->order($client, $admin);
        $skipped = $this->order($client, $admin);
        $last = $this->order($client, $admin);
        $foreign = $this->order(Client::factory()->create(), $admin);
        $scope = ['client_id' => $client->id];
        $this->actingAs($admin)->get(route('merchandise-requests.index', $scope))
            ->assertOk()->assertSee('Revisar selección CSV');

        $this->post($this->route('preview'), $scope + ['order_ids' => [$first->id, $last->id]])
            ->assertRedirect($this->route('review'));
        $review = $this->get($this->route('review'))->assertOk()
            ->assertSee($first->referenceCode())->assertSee($last->referenceCode())
            ->assertDontSee($skipped->referenceCode())->assertDontSee($foreign->referenceCode());
        $review->assertHeader('Cache-Control', 'no-store, private');
        $token = $review->viewData('selection')['token'];

        $csv = $this->post($this->route('download'), ['token' => $token])
            ->assertOk()->assertDownload('pedidos-seleccionados.csv')->streamedContent();
        $filtered = $this->get(route('merchandise-requests.index', $scope + ['export' => 'csv']))
            ->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $all = array_values(array_filter(explode("\n", $filtered)));
        $expected = array_values(array_filter($all, fn ($row) => ! str_contains($row, $skipped->referenceCode().';')));
        $this->assertSame($expected, array_values(array_filter(explode("\n", $csv))));
        $this->assertStringContainsString("'@Cliente de ensayo", $csv);
        $this->assertDatabaseCount('merchandise_requests', 4);
        $this->assertDatabaseCount('stock_reservations', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('goods_dispatches', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_selection_rejects_mixed_clients_repeated_ids_and_overflow(): void
    {
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['active' => true]);
        $other = Client::factory()->create(['active' => true]);
        $admin = $this->staff(Role::ADMINISTRACION);
        $mine = $this->order($client, $admin);
        $foreign = $this->order($other, $admin);
        $scope = ['client_id' => $client->id];

        $this->actingAs($admin)
            ->postJson($this->route('preview'), $scope + ['order_ids' => [$mine->id, $foreign->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('order_ids');
        $this->postJson($this->route('preview'), $scope + ['order_ids' => [$mine->id, $mine->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('order_ids.0');
        $this->postJson($this->route('preview'), $scope + ['order_ids' => range(1, 51)])
            ->assertUnprocessable()->assertJsonValidationErrors('order_ids');
        $this->actingAs($this->staff(Role::ADMINISTRACION, $client))
            ->postJson($this->route('preview'), ['client_id' => $other->id, 'order_ids' => [$foreign->id]])
            ->assertNotFound();
        foreach ([Role::ALMACEN, Role::CLIENTE] as $role) {
            $this->actingAs($this->staff($role, $client))->postJson($this->route('preview'), $scope + ['order_ids' => [$mine->id]])
                ->assertForbidden();
        }
    }

    public function test_changed_or_removed_orders_require_review_of_the_whole_selection(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create(['active' => true]);
        $admin = $this->staff(Role::ADMINISTRACION, $client);
        $first = $this->order($client, $admin);
        $last = $this->order($client, $admin);
        $this->actingAs($admin)->post($this->route('preview'), ['client_id' => $client->id, 'order_ids' => [$first->id, $last->id]])
            ->assertRedirect($this->route('review'));
        $token = $this->get($this->route('review'))->viewData('selection')['token'];

        $last->update(['status' => MerchandiseRequest::STATUS_CANCELLED]);
        $this->post($this->route('download'), ['token' => $token])->assertRedirect($this->route('review'))->assertSessionHasErrors('order_ids');
        $review = $this->get($this->route('review'))->assertOk()->assertSee($last->statusLabel());
        $newToken = $review->viewData('selection')['token'];
        $this->assertNotSame($token, $newToken);
        $this->post($this->route('download'), ['token' => $token])->assertConflict();
        $this->post($this->route('download'), ['token' => $newToken])->assertDownload('pedidos-seleccionados.csv');

        $first->delete();
        $this->post($this->route('download'), ['token' => $newToken])
            ->assertRedirect(route('merchandise-requests.index', ['client_id' => $client->id]))->assertSessionHasErrors('order_ids');
        $this->post($this->route('download'), ['token' => $newToken])->assertConflict();
    }

    public function test_review_tokens_belong_to_the_active_account_and_expire(): void
    {
        $this->withoutVite()->seed(RoleSeeder::class);
        $client = Client::factory()->create(['active' => true]);
        $admin = $this->staff(Role::ADMINISTRACION);
        $order = $this->order($client, $admin);
        $this->actingAs($admin)->post($this->route('preview'), ['client_id' => $client->id, 'order_ids' => [$order->id]]);
        $token = $this->get($this->route('review'))->viewData('selection')['token'];
        $this->post($this->route('download'), ['token' => (string) Str::uuid()])->assertConflict();

        $this->actingAs($this->staff(Role::ADMINISTRACION))->post($this->route('download'), ['token' => $token])->assertConflict();
        $this->actingAs($admin)->travel(16)->minutes();
        $this->post($this->route('download'), ['token' => $token])->assertConflict();
    }

    private function order(Client $client, User $creator): MerchandiseRequest
    {
        return MerchandiseRequest::factory()->for($client)->create(['requested_by' => $creator->id]);
    }

    private function staff(string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())
            ->create(['active' => true, 'client_id' => $client?->id]);
    }

    private function route(string $action): string
    {
        return route('merchandise-requests.selection.'.$action);
    }
}
