<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\MobileSession;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobileExecutiveClientDirectoryAuditException;
use Tests\Support\MobileExecutiveClientDirectoryFixture;
use Tests\TestCase;

final class MobileExecutiveClientDirectoryFixtureTest extends TestCase
{
    private const API = '/api/mobile/v1';

    public function test_the_synthetic_directory_is_scoped_read_only_and_archived(): void
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config(['mobile.variant' => 'grouped', 'mobile.executive_client_directory' => true]);
        $prototypeClient = Client::factory()->create(['active' => true, 'name' => 'Cliente fuera del prefijo de ensayo']);
        $publicAccountFields = array_flip(['id', 'name', 'email', 'role_id', 'client_id', 'active', 'updated_at']);
        $templates = [];
        foreach ([
            'administracion' => Role::ADMINISTRACION, 'direccion' => Role::SUPERADMIN,
            'almacen' => Role::ALMACEN, 'aurora' => Role::CLIENTE,
        ] as $login => $role) {
            $template = User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
                'email' => $login.'@mobile-lab.test', 'client_id' => $role === Role::CLIENTE ? $prototypeClient->id : null,
            ]);
            $templates[$template->id] = array_intersect_key($template->fresh()->getRawOriginal(), $publicAccountFields);
        }

        $fixture = new MobileExecutiveClientDirectoryFixture('RL31DEC77A001');
        $manifest = $fixture->seed();
        $directory = self::API.'/executive/clients?'.http_build_query(['query' => strtolower($manifest['query'])]);
        $admin = $this->headers($manifest['adminLogin']);
        $executive = $this->headers($manifest['executiveLogin']);
        $operator = $this->headers($manifest['operatorLogin']);
        $portal = $this->headers($manifest['portalLogin']);
        foreach ([$admin, $executive] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonFragment(['key' => 'executive.clients.read']);
        }
        foreach ([$operator, $portal] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonMissing(['key' => 'executive.clients.read']);
            $this->getJson($directory, $headers)->assertForbidden()->assertJsonMissingPath('items');
        }
        $this->getJson($directory)->assertUnauthorized();

        $expected = [$manifest['clientA'], $manifest['clientB']];
        $this->getJson($directory, $admin)->assertOk()->assertExactJson(['items' => $expected, 'page' => 1, 'nextPage' => null]);
        $this->getJson($directory.'&limit=1', $admin)->assertOk()
            ->assertExactJson(['items' => [$manifest['clientA']], 'page' => 1, 'nextPage' => 2]);
        $this->getJson($directory.'&limit=1&page=2', $admin)->assertOk()
            ->assertExactJson(['items' => [$manifest['clientB']], 'page' => 2, 'nextPage' => null]);
        $this->getJson($directory.'&limit=1&page=2', $executive)->assertOk()
            ->assertExactJson(['items' => [$manifest['clientB']], 'page' => 2, 'nextPage' => 3]);
        $this->getJson($directory.'&limit=1&page=3', $executive)->assertOk()
            ->assertExactJson(['items' => [$manifest['otherClient']], 'page' => 3, 'nextPage' => null]);
        $this->getJson($directory, $executive)->assertOk()
            ->assertExactJson(['items' => [...$expected, $manifest['otherClient']], 'page' => 1, 'nextPage' => null]);

        $this->assertSame([
            'directoryClients' => 4, 'directoryAccounts' => 4,
            'directoryChanges' => 0, 'directoryMovements' => 0, 'directoryNotices' => 0, 'directoryJobs' => 0,
        ], $fixture->audit($manifest['baseline']));
        $client = Client::query()->findOrFail($manifest['clientA']['clientId']);
        $client->deliveryRecipients()->update(['address' => 'Cambio deliberado del contacto de prueba']);
        try {
            $fixture->audit($manifest['baseline']);
            $this->fail('El auditor debe rechazar cambios de datos privados del directorio.');
        } catch (MobileExecutiveClientDirectoryAuditException $exception) {
            $this->assertStringContainsString('contactos', $exception->getMessage());
        }

        $this->assertSame([
            'retiredAccounts' => 4, 'retiredScopes' => 4, 'retiredWarehouses' => 3, 'retiredClients' => 3, 'archivedClients' => 4,
        ], $fixture->close());
        $this->assertSame(4, MobileSession::query()->whereNotNull('revoked_at')->count());
        foreach ($templates as $id => $state) {
            $this->assertSame($state, array_intersect_key(User::query()->findOrFail($id)->getRawOriginal(), $publicAccountFields));
        }
        $this->assertTrue($prototypeClient->fresh()->active);
        $this->getJson($directory, $admin)->assertUnauthorized();
    }

    private function headers(string $login): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $login, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
