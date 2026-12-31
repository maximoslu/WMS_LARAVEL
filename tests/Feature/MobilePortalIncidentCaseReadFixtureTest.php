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
use Tests\Support\MobileReturnEvidenceFixture;
use Tests\TestCase;

final class MobilePortalIncidentCaseReadFixtureTest extends TestCase
{
    private const API = '/api/mobile/v1';

    private const CASES = self::API.'/portal/incident-cases';

    public function test_reads_only_general_cases_for_the_current_client_and_preserves_every_record(): void
    {
        $fixture = $this->fixture();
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

    public function test_replies_once_as_a_delegate_and_recovers_only_the_actors_original_receipt(): void
    {
        $fixture = $this->fixture(reply: true);
        $manifest = $fixture->seed();
        $before = $manifest['baseline'];
        $owner = $this->headers($manifest['ownerLogin']);
        $delegate = $this->headers($manifest['delegateLogin']);
        $control = $this->headers($manifest['unscopedDelegateLogin']);
        $other = $this->headers($manifest['otherOwnerLogin']);
        $thread = self::CASES.'/'.$manifest['caseId'];
        $resolved = self::CASES.'/'.$manifest['resolvedCaseId'];
        $foreign = self::CASES.'/'.$manifest['otherCaseId'];
        $key = (string) Str::uuid();
        $body = ['body' => $manifest['replyBody']];

        $this->getJson(self::API.'/me', $delegate)->assertOk()->assertJsonFragment([
            'key' => 'portal.incident-cases.reply', 'clientIds' => [$manifest['clientId']],
        ]);
        $this->getJson($thread, $delegate)->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('case.updatedAt', $manifest['updatedAt'])->assertJsonPath('items.1.hasAttachment', true);
        $this->getJson($resolved, $delegate)->assertOk()->assertJsonPath('case.state', 'resolved');
        foreach ([$resolved => 409, $foreign => 404, self::CASES.'/'.$manifest['returnCaseId'] => 404] as $path => $status) {
            $this->postJson($path.'/reply', $body, $delegate + ['Idempotency-Key' => (string) Str::uuid()])->assertStatus($status);
        }
        $this->postJson($thread.'/reply', $body, $control + ['Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
        $this->assertSame(0, $fixture->audit($before)['replyReceipts']);

        $receipt = $this->postJson($thread.'/reply', $body, $delegate + ['Idempotency-Key' => $key])->assertCreated()
            ->assertJsonPath('operationKey', $key)->assertJsonPath('correlationId', $key)
            ->assertJsonPath('caseId', $manifest['caseId'])->assertJsonPath('state', 'completed')->assertJsonMissingPath('body')->json();
        $operation = $thread.'/reply-operations/'.$key;
        $this->getJson($operation, $this->headers($manifest['delegateLogin']))->assertOk()->assertExactJson($receipt);
        $this->getJson($operation, $owner)->assertNotFound();
        $this->getJson($operation, $control)->assertForbidden();
        $this->getJson($operation, $other)->assertNotFound();
        $visible = $this->getJson($thread, $owner)->assertOk()->assertJsonPath('case.state', 'in_progress')->assertJsonCount(3, 'items')
            ->assertJsonPath('items.1.body', $manifest['supervisorMessage'])->assertJsonPath('items.1.hasAttachment', true)
            ->assertJsonPath('items.2.body', $manifest['replyBody'])->assertJsonPath('items.2.origin', 'client')->assertJsonPath('items.2.hasAttachment', false)
            ->assertJsonPath('items.2.createdAt', $receipt['recordedAt'])->assertDontSee($manifest['attachmentName'], false)->json();
        $this->assertGreaterThan($manifest['updatedAt'], $visible['case']['updatedAt']);
        $this->assertSame([
            'cases' => 4, 'generalCases' => 3, 'attachedFiles' => 1, 'domainWrites' => 1, 'notices' => 0, 'stockEffects' => 0,
            'replies' => 1, 'replyReceipts' => 1,
        ], $fixture->audit($before, $manifest['updatedAtSql']));

        $primary = PortalCase::query()->where('public_id', $manifest['caseId'])->sole();
        $updatedAt = $primary->getRawOriginal('updated_at');
        $primary->update(['status' => 'resolved']);
        try {
            $fixture->audit($before, $manifest['updatedAtSql']);
            $this->fail('El auditor debe rechazar un cierre ajeno a la respuesta.');
        } catch (MobilePortalIncidentCaseReadAuditException $exception) {
            $this->assertStringContainsString('cases', $exception->getMessage());
        } finally {
            DB::table('portal_cases')->where('id', $primary->id)->update(['status' => 'in_progress', 'updated_at' => $updatedAt]);
        }
        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 4, 'retiredScopes' => 1, 'revokedSessions' => 5], $fixture->close());
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    public function test_downloads_only_the_authorized_attachment_and_preserves_its_bytes_and_cohort(): void
    {
        $fixture = $this->fixture();
        config(['mobile.portal_case_attachments_read' => true]);
        $manifest = $fixture->seed();
        $owner = $this->headers($manifest['ownerLogin']);
        $delegate = $this->headers($manifest['delegateLogin']);
        $control = $this->headers($manifest['unscopedDelegateLogin']);
        $outside = $this->headers($manifest['otherOwnerLogin']);
        $list = self::CASES.'/'.$manifest['caseId'].'/attachments';
        $path = '/'.$manifest['attachmentId'].'/content';
        $secondary = self::CASES.'/'.$manifest['secondCaseId'].'/attachments';
        $returnCase = self::CASES.'/'.$manifest['returnCaseId'].'/attachments';

        foreach ([$owner, $delegate] as $headers) {
            $this->getJson(self::API.'/me', $headers)->assertOk()->assertJsonFragment([
                'key' => 'portal.incident-cases.attachments.read', 'clientIds' => [$manifest['clientId']],
            ])->assertJsonMissing(['key' => 'portal.incident-cases.reply']);
            $item = $this->getJson($list, $headers)->assertOk()->assertJsonCount(1, 'items')
                ->assertJsonPath('caseId', $manifest['caseId'])->assertJsonPath('nextPage', null)
                ->assertJsonPath('items.0.id', $manifest['attachmentId'])->assertJsonPath('items.0.origin', 'staff')
                ->assertDontSee($manifest['attachmentName'], false)->assertDontSee('portal-private', false)->json('items.0');
            $this->assertEqualsCanonicalizing(['id', 'createdAt', 'origin'], array_keys($item));

            $response = $this->get($list.$path, $headers)->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Length', (string) $manifest['fileBytes'])
                ->assertHeader('Content-Disposition', 'attachment; filename="adjunto.pdf"')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeaderMissing('Location');
            $cacheDirectives = array_map(trim(...), explode(',', (string) $response->headers->get('Cache-Control')));
            $this->assertContains('private', $cacheDirectives);
            $this->assertContains('no-store', $cacheDirectives);
            $this->assertSame(MobileReturnEvidenceFixture::bytes(), $response->getContent());
            $this->assertSame($manifest['fileSha256'], hash('sha256', $response->getContent()));
        }

        $this->getJson($secondary, $delegate)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($secondary.$path, $delegate)->assertNotFound();
        $this->getJson($returnCase, $owner)->assertNotFound();
        $this->getJson($returnCase.$path, $owner)->assertNotFound();
        foreach ([$list, $list.$path] as $url) {
            $this->getJson($url, $control)->assertForbidden();
            $this->getJson($url, $outside)->assertNotFound();
            $this->getJson($url)->assertUnauthorized();
        }
        $this->getJson(self::CASES.'/'.$manifest['otherCaseId'].'/attachments', $outside)->assertOk()->assertJsonCount(0, 'items');

        $this->assertSame([
            'cases' => 4, 'generalCases' => 3, 'attachedFiles' => 1, 'domainWrites' => 0, 'notices' => 0, 'stockEffects' => 0,
        ], $fixture->audit($manifest['baseline']));
        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 4, 'retiredScopes' => 1, 'revokedSessions' => 4], $fixture->close());
        $this->getJson($list.$path, $owner)->assertUnauthorized();
        $attachment = PortalCase::query()->where('public_id', $manifest['caseId'])->sole()->messages()->findOrFail($manifest['attachmentId']);
        $this->assertSame($manifest['fileSha256'], hash('sha256', Storage::disk('local')->get($attachment->attachment_path)));
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    public function test_administration_reads_only_current_scoped_client_cases_without_exposing_attachment_details(): void
    {
        $fixture = $this->fixture(adminRead: true);
        $manifest = $fixture->seed();
        $root = self::API.'/administration/incident-cases';
        $client = '?clientId='.$manifest['clientId'];
        $outside = '?clientId='.$manifest['otherClientId'];
        $thread = $root.'/'.$manifest['caseId'];
        $supervisor = $this->headers($manifest['adminLogin']);
        $control = $this->headers($manifest['unscopedAdminLogin']);
        $owner = $this->headers($manifest['ownerLogin']);
        $warehouse = $this->headers($manifest['warehouseLogin']);

        $this->getJson(self::API.'/me', $supervisor)->assertOk()->assertJsonFragment([
            'key' => 'administration.incident-cases.read', 'clientIds' => [$manifest['clientId']],
        ])->assertJsonMissing(['key' => 'portal.incident-cases.read']);
        $this->getJson(self::API.'/me', $control)->assertOk()->assertJsonMissing(['key' => 'administration.incident-cases.read']);
        $this->getJson($root.$client.'&limit=1', $supervisor)->assertOk()->assertJsonPath('clientId', $manifest['clientId'])
            ->assertJsonPath('items.0.id', $manifest['caseId'])->assertJsonPath('items.0.subject', $manifest['reference'])->assertJsonPath('nextPage', 2);
        $this->getJson($root.$client.'&limit=1&page=2', $supervisor)->assertOk()
            ->assertJsonPath('items.0.id', $manifest['secondCaseId'])->assertJsonPath('nextPage', null);
        $first = $this->getJson($thread.$client.'&limit=1', $supervisor)->assertOk()->assertJsonPath('clientId', $manifest['clientId'])
            ->assertJsonPath('case.id', $manifest['caseId'])->assertJsonPath('items.0.origin', 'client')
            ->assertJsonPath('items.0.body', $manifest['clientMessage'])->assertJsonPath('nextPage', 2)->json('items.0');
        $second = $this->getJson($thread.$client.'&limit=1&page=2', $supervisor)->assertOk()
            ->assertJsonPath('items.0.origin', 'staff')->assertJsonPath('items.0.body', $manifest['supervisorMessage'])->assertJsonPath('nextPage', null)
            ->assertDontSee($manifest['attachmentName'], false)->assertDontSee('portal-private', false)->json('items.0');
        $this->assertEqualsCanonicalizing(['body', 'createdAt', 'origin'], array_keys($first));
        $this->assertEqualsCanonicalizing(['body', 'createdAt', 'origin'], array_keys($second));
        $this->assertLessThan($second['createdAt'], $first['createdAt']);
        foreach ([$root.$outside, $thread.$outside, $root.'/'.$manifest['otherCaseId'].$client, $root.'/'.$manifest['returnCaseId'].$client] as $route) {
            $this->getJson($route, $supervisor)->assertNotFound();
        }
        foreach ([$root.$client, $thread.$client] as $route) {
            $this->getJson($route, $control)->assertNotFound();
            $this->getJson($route, $owner)->assertForbidden();
            $this->getJson($route, $warehouse)->assertForbidden();
            $this->getJson($route)->assertUnauthorized();
        }

        $scope = DB::table('operational_task_scopes')->where('client_id', $manifest['clientId']);
        $this->assertSame(1, $scope->update(['enabled' => false]));
        try {
            $this->getJson(self::API.'/me', $supervisor)->assertOk()->assertJsonMissing(['key' => 'administration.incident-cases.read']);
            $this->getJson($thread.$client, $supervisor)->assertNotFound();
        } finally {
            $scope->update(['enabled' => true]);
        }
        $this->assertSame([
            'cases' => 4, 'generalCases' => 3, 'attachedFiles' => 1, 'domainWrites' => 0, 'notices' => 0, 'stockEffects' => 0,
        ], $fixture->audit($manifest['baseline']));
        $this->assertSame(['retiredClients' => 2, 'retiredAccounts' => 6, 'retiredScopes' => 1, 'revokedSessions' => 3], $fixture->close());
        $this->getJson($thread.$client, $supervisor)->assertUnauthorized();
        $file = PortalCase::query()->where('public_id', $manifest['caseId'])->sole()->messages()->findOrFail($manifest['attachmentId']);
        $this->assertSame($manifest['fileSha256'], hash('sha256', Storage::disk('local')->get($file->attachment_path)));
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    private function fixture(bool $reply = false, bool $adminRead = false): MobilePortalIncidentCaseReadFixture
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
        $cohort = $adminRead ? 'RL31DEC66A001' : ($reply ? 'RL31DEC64A001' : 'RL31DEC63A001');
        $fixture = new MobilePortalIncidentCaseReadFixture($cohort, reply: $reply, adminRead: $adminRead);
        config([
            'mobile.variant' => 'grouped', 'mobile.portal_cases_read' => ! $adminRead, 'mobile.admin_portal_cases_read' => $adminRead,
            'mobile.portal_incident_cases' => false, 'mobile.portal_case_reply' => $reply,
            'wms.client_portal_self_service_enabled' => true, 'wms.client_portal_self_service_pilot_only' => true,
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $template = Client::factory()->create(['active' => true, 'code' => 'MOB-AURORA']);
        User::factory()->withRole(Role::query()->where('slug', Role::CLIENTE)->sole())
            ->create(['email' => 'aurora@mobile-lab.test', 'client_id' => $template->id]);
        User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())
            ->create(['email' => 'administracion@mobile-lab.test']);
        if ($adminRead) {
            User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())
                ->create(['email' => 'almacen@mobile-lab.test']);
        }

        return $fixture;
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
