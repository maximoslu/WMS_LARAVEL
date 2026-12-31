<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Client;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\MobilePortalIncidentCaseReadAuditException;
use Tests\Support\MobilePortalIncidentCaseReadFixture;
use Tests\TestCase;

final class MobilePortalIncidentCaseReadFixtureTest extends TestCase
{
    private const API = '/api/mobile/v1';

    private const CASES = self::API.'/portal/incident-cases';

    public function test_reads_only_general_cases_for_the_current_client_and_preserves_every_record(): void
    {
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->seed(RoleSeeder::class);
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        Storage::fake('local');
        Mail::fake();
        Http::preventStrayRequests();
        $fixture = new MobilePortalIncidentCaseReadFixture('RL31DEC63A001');
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_cases_read' => true, 'mobile.portal_incident_cases' => false,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => true,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $template = Client::factory()->create(['active' => true, 'code' => 'MOB-AURORA']);
        User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->create(['email' => 'aurora@mobile-lab.test', 'client_id' => $template->id]);
        User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())
            ->create(['email' => 'administracion@mobile-lab.test']);

        $manifest = $fixture->seed();
        $before = $manifest['baseline'];
        $thread = self::CASES.'/'.$manifest['caseId'];
        $owner = $this->headers($manifest['ownerLogin']);
        $delegate = $this->headers($manifest['delegateLogin']);
        $withoutGrant = $this->headers($manifest['unscopedDelegateLogin']);
        $other = $this->headers($manifest['otherOwnerLogin']);
        foreach ([$owner, $delegate] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonFragment([
                'key' => 'portal.incident-cases.read', 'clientIds' => [$manifest['clientId']],
            ])->assertJsonMissing(['key' => 'portal.incident-cases.create']);
            $this->getJson(self::CASES.'?limit=1', $headers)->assertOk()->assertJsonPath('nextPage', 2)
                ->assertJsonPath('items.0.id', $manifest['caseId'])->assertJsonPath('items.0.subject', $manifest['reference']);
            $this->getJson(self::CASES.'?page=2&limit=1', $headers)->assertOk()->assertJsonPath('nextPage', null)
                ->assertJsonPath('items.0.id', $manifest['secondCaseId']);
            $this->getJson(self::CASES.'/'.$manifest['otherCaseId'], $headers)->assertNotFound();
            $this->getJson(self::CASES.'/'.$manifest['returnCaseId'], $headers)->assertNotFound();
        }
        $fromClient = $this->getJson($thread.'?limit=1', $owner)->assertOk()
            ->assertJsonPath('case.category', 'service')->assertJsonPath('case.state', 'in_progress')
            ->assertJsonPath('items.0.body', $manifest['clientMessage'])->assertJsonPath('items.0.origin', 'client')
            ->assertJsonPath('items.0.hasAttachment', false)->assertJsonPath('nextPage', 2)->json('items.0');
        $fromStaff = $this->getJson($thread.'?page=2&limit=1', $delegate)->assertOk()
            ->assertJsonPath('items.0.body', $manifest['supervisorMessage'])->assertJsonPath('items.0.origin', 'staff')
            ->assertJsonPath('items.0.hasAttachment', true)->assertJsonPath('nextPage', null)
            ->assertDontSee($manifest['attachmentName'], false)->assertDontSee('portal-private', false)->json('items.0');
        $this->assertEqualsCanonicalizing(['body', 'createdAt', 'origin', 'hasAttachment'], array_keys($fromStaff));
        $this->assertLessThan($fromStaff['createdAt'], $fromClient['createdAt']);
        $this->getJson(self::CASES, $withoutGrant)->assertForbidden();
        $this->getJson($thread, $withoutGrant)->assertForbidden();
        $this->getJson($thread, $other)->assertNotFound();
        $this->getJson(self::CASES, $other)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $manifest['otherCaseId']);
        $this->getJson($thread)->assertUnauthorized();

        $this->assertSame([
            'cases' => 4, 'generalCases' => 3, 'attachedFiles' => 1, 'domainWrites' => 0, 'notices' => 0, 'stockEffects' => 0,
        ], $fixture->audit($before));
        $primary = PortalCase::query()->where('public_id', $manifest['caseId'])->sole();
        $attachment = $primary->messages()->where('from_staff', true)->sole();
        $attachment->update(['attachment_name' => 'prueba-no-conciliada.pdf']);
        try {
            $fixture->audit($before);
            $this->fail('El auditor debe rechazar un cambio en el nombre privado.');
        } catch (MobilePortalIncidentCaseReadAuditException $exception) {
            $this->assertStringContainsString('messages', $exception->getMessage());
        } finally {
            $attachment->update(['attachment_name' => $manifest['attachmentName']]);
        }
        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 4, 'retiredScopes' => 1, 'revokedSessions' => 4], $fixture->close());
        Storage::disk('local')->assertExists($attachment->attachment_path);
        $this->getJson($thread, $owner)->assertUnauthorized();
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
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
