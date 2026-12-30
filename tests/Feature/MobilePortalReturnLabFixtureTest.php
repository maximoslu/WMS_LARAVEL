<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\MobilePortalReturnLabFixture;
use Tests\TestCase;

final class MobilePortalReturnLabFixtureTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('selfServiceModes')]
    public function test_fixture_prepares_canonical_returns_and_audits_the_window(bool $pilot): void
    {
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => $pilot]);
        Queue::fake();
        $aurora = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())->create([
            'client_id' => $aurora->id, 'email' => 'aurora@mobile-lab.test', 'active' => true, 'portal_permissions' => null,
        ]);
        User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())
            ->create(['email' => 'administracion@mobile-lab.test', 'active' => true]);
        $fixture = new MobilePortalReturnLabFixture('RL4700000002', $pilot);
        $manifest = $fixture->seed();
        $owner = $this->headers($manifest['ownerLogin']);
        $delegate = $this->headers($manifest['delegateLogin']);
        $control = $this->headers($manifest['controlLogin']);
        $other = $this->headers($manifest['otherLogin']);
        $route = '/api/mobile/v1/portal/returns';

        $this->getJson($route, $control)->assertForbidden();
        foreach ([$owner, $delegate] as $headers) {
            $firstPage = $this->getJson($route.'?limit=6', $headers);
            if ($pilot) {
                $firstPage->assertNotFound();
            } else {
                $firstPage->assertOk()->assertJsonPath('nextPage', 2)->assertJsonCount(6, 'items');
                $this->assertSame(array_slice($manifest['references'], 0, 6), array_column($firstPage->json('items'), 'reference'));
                $this->getJson($route.'?limit=6&page=2', $headers)->assertOk()
                    ->assertJsonCount(1, 'items')->assertJsonPath('items.0.reference', $manifest['references'][6]);
            }
        }
        $foreign = $this->getJson($route, $other);
        if ($pilot) {
            $foreign->assertNotFound();
        } else {
            $foreign->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.reference', $manifest['otherReference']);
        }

        $this->assertSame([
            'returns' => 8, 'lines' => 8, 'newStockWrites' => 0, 'newCaseWrites' => 0, 'newNotices' => 0,
            'sha256' => $manifest['sha256'],
        ], $fixture->audit($manifest['sha256']));
        DB::table('return_cases')->where('external_reference', $manifest['otherReference'])->update(['reason' => 'Cambio sintético']);
        try {
            $fixture->audit($manifest['sha256']);
            $this->fail('El auditor debe detectar una edición sin nuevas filas.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('modificó las devoluciones', $exception->getMessage());
        }
        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 4, 'revokedSessions' => 4], $fixture->close());
        $this->assertTrue($aurora->fresh()->active);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('return_cases', 8);
        $this->getJson($route, $owner)->assertUnauthorized();
    }

    public static function selfServiceModes(): array
    {
        return ['general' => [false], 'piloto' => [true]];
    }

    private function headers(string $login): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $login, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
