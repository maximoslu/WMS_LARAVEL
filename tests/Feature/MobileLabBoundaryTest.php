<?php

namespace Tests\Feature;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Mockery;
use Symfony\Component\HttpFoundation\Request;
use Tests\TestCase;

final class MobileLabBoundaryTest extends TestCase
{
    private function enableMobileLab(bool $hasMarker = true): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        config([
            'mobile.enabled' => true,
            'mobile.lab_id' => 'wms-mobile-lab',
            'database.default' => 'mysql',
            'database.connections.mysql' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => '33191',
                'database' => 'wms_mobile_lab',
                'username' => 'wms_mobile_lab',
            ],
        ]);

        $marker = Mockery::mock(Builder::class);
        $marker->shouldReceive('where')->with('id', 1)->andReturnSelf();
        $marker->shouldReceive('where')->with('lab_id', 'wms-mobile-lab')->andReturnSelf();
        $marker->shouldReceive('whereRaw')->with('server_uuid = @@server_uuid')->andReturnSelf();
        $marker->shouldReceive('exists')->andReturn($hasMarker);
        DB::shouldReceive('table')->with('mobile_lab_boundary')->andReturn($marker);
    }

    protected function tearDown(): void
    {
        // No se necesita un servidor SQL en estos casos de perímetro.
        Request::setTrustedProxies([], 0);

        parent::tearDown();
    }

    public function test_a_disabled_or_nonlocal_environment_responds_without_identifying_the_lab(): void
    {
        $this->getJson('/api/mobile/v1/environment')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->enableMobileLab();

        $this->app->detectEnvironment(fn () => 'production');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on'])
            ->getJson('/api/mobile/v1/environment')->assertNotFound();
    }

    public function test_guard_rejects_a_database_url_and_alternate_mysql_identity(): void
    {
        $this->enableMobileLab();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on']);

        config(['database.connections.mysql.url' => 'mysql://127.0.0.1/wms_wrong']);
        $this->getJson('/api/mobile/v1/environment')->assertNotFound();

        config(['database.connections.mysql.url' => null, 'database.connections.mysql.username' => 'root']);
        $this->getJson('/api/mobile/v1/environment')->assertNotFound();
    }

    public function test_discovery_only_advertises_the_lab_on_the_trusted_tls_boundary(): void
    {
        $this->enableMobileLab();

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/api/mobile/v1/environment')->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])
            ->getJson('/api/mobile/v1/environment', ['X-Forwarded-Proto' => 'https'])->assertNotFound();

        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/api/mobile/v1/environment', ['X-Forwarded-Proto' => 'https']);

        $response->assertOk()->assertExactJson([
            'environment' => 'laboratory',
            'apiRevision' => 1,
            'minimumClientRevision' => 1,
        ])->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Correlation-Id');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control', ''));
    }

    public function test_discovery_and_other_routes_require_current_sql_marker(): void
    {
        $this->enableMobileLab(hasMarker: false);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on'])
            ->withHeader('X-Mobile-Revision', '1');

        $this->getJson('/api/mobile/v1/environment')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson('/api/mobile/v1/auth/sessions', [])->assertNotFound();
        $this->getJson('/api/mobile/v1/stock')->assertNotFound();
        $this->getJson('/api/mobile/v1/receipts/pending')->assertNotFound();
        $this->postJson('/api/mobile/v1/tasks/1/assignment', [])->assertNotFound();
    }

    public function test_revision_and_json_contract_are_checked_before_credentials(): void
    {
        $this->enableMobileLab();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on']);

        $this->postJson('https://localhost:18191/api/mobile/v1/auth/sessions', [])
            ->assertStatus(426)->assertJsonPath('code', 'client_revision_unsupported');
        $this->postJson('https://localhost:18191/api/mobile/v1/auth/sessions', [], ['X-Mobile-Revision' => '1'])
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['invalidFields']);
        $this->post('https://localhost:18191/api/mobile/v1/auth/sessions', [], ['X-Mobile-Revision' => '1'])
            ->assertStatus(415)->assertJsonPath('code', 'content_type_unsupported');
    }

    public function test_only_return_evidence_admits_multipart_inside_the_mobile_perimeter(): void
    {
        $this->enableMobileLab();
        $base = 'https://localhost:18191/api/mobile/v1';
        $line = $base.'/returns/11111111-2222-4333-8444-555555555555/lines/1';
        $server = [
            'HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1',
            'CONTENT_TYPE' => 'multipart/form-data; boundary=mobile-lab-fixture',
            'HTTP_X_MOBILE_REVISION' => '1',
        ];

        $this->call('POST', $line.'/inspect-with-evidence', [], [], [], $server)
            ->assertUnauthorized()->assertJsonPath('code', 'session_revoked');
        $this->call('POST', $line.'/inspect', [], [], [], $server)
            ->assertStatus(415)->assertJsonPath('code', 'content_type_unsupported');
        $this->call('POST', $line.'/inspect-with-evidence', [], [], [], array_replace($server, [
            'CONTENT_TYPE' => 'application/json',
        ]), '{}')->assertStatus(415)->assertJsonPath('code', 'content_type_unsupported');
        $this->call('POST', $line.'/inspect-with-evidence', [], [], [], $server + [
            'CONTENT_LENGTH' => (string) (2 * 1024 * 1024 + 1),
        ])->assertStatus(413)->assertJsonPath('code', 'request_too_large');
        $this->call('POST', $line.'/inspect-with-evidence', [], [], [], array_replace($server, [
            'HTTP_X_MOBILE_REVISION' => '0',
        ]))->assertStatus(426)->assertJsonPath('code', 'client_revision_unsupported');
    }

    public function test_multipart_evidence_without_the_current_sql_marker_remains_hidden(): void
    {
        $this->enableMobileLab(hasMarker: false);
        $this->call('POST', 'https://localhost:18191/api/mobile/v1/returns/11111111-2222-4333-8444-555555555555/lines/1/inspect-with-evidence', [], [], [], [
            'HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1',
            'CONTENT_TYPE' => 'multipart/form-data; boundary=mobile-lab-fixture',
            'HTTP_X_MOBILE_REVISION' => '1',
        ])->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_only_fixed_native_origins_get_cors_headers(): void
    {
        $this->enableMobileLab();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on']);

        $allowed = $this->call('OPTIONS', 'https://localhost:18191/api/mobile/v1/auth/sessions', [], [], [], [
            'HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_ORIGIN' => 'capacitor://localhost',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
        $allowed->assertNoContent()->assertHeader('Access-Control-Allow-Origin', 'capacitor://localhost')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');

        $this->getJson('https://localhost:18191/api/mobile/v1/environment', ['Origin' => 'https://other.invalid'])
            ->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin')->assertJsonPath('code', 'origin_forbidden');

        $this->getJson('https://localhost:18191/api/mobile/v1/me', ['Origin' => 'https://localhost', 'X-Mobile-Revision' => '1'])
            ->assertUnauthorized()->assertHeader('Access-Control-Allow-Origin', 'https://localhost');
    }

    public function test_receipt_check_pdf_exposes_its_safe_filename_to_the_fixed_native_origins(): void
    {
        $this->enableMobileLab();
        config(['mobile.variant' => 'grouped', 'mobile.receipt_check_document' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on']);
        $document = 'https://localhost:18191/api/mobile/v1/tasks/1/receipt-check-document';
        foreach (['https://localhost', 'capacitor://localhost'] as $origin) {
            $this->getJson($document, ['Origin' => $origin, 'X-Mobile-Revision' => '1'])
                ->assertUnauthorized()
                ->assertHeader('Access-Control-Allow-Origin', $origin)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Access-Control-Expose-Headers', 'X-Correlation-Id, Retry-After, Content-Length, Cache-Control, X-Content-Type-Options, Content-Disposition');
        }
        $this->getJson($document, ['Origin' => 'https://other.invalid', 'X-Mobile-Revision' => '1'])
            ->assertForbidden()->assertHeaderMissing('Access-Control-Expose-Headers');
    }

    public function test_dispatch_pdf_exposes_its_safe_filename_only_on_the_document_route(): void
    {
        $this->enableMobileLab();
        config(['mobile.variant' => 'grouped', 'mobile.dispatch_delivery_note' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on']);
        $base = 'https://localhost:18191/api/mobile/v1/shipments/';
        foreach (['https://localhost', 'capacitor://localhost'] as $origin) {
            $headers = ['Origin' => $origin, 'X-Mobile-Revision' => '1'];
            $this->getJson($base.'expedicion-1/delivery-note?clientId=1&warehouseId=1', $headers)
                ->assertUnauthorized()
                ->assertHeader('Access-Control-Allow-Origin', $origin)
                ->assertHeader('Access-Control-Expose-Headers', 'X-Correlation-Id, Retry-After, Content-Length, Cache-Control, X-Content-Type-Options, Content-Disposition');
            $this->getJson($base.'delivery-note-context?clientId=1&warehouseId=1&reference=SAL-1', $headers)
                ->assertUnauthorized()
                ->assertHeader('Access-Control-Expose-Headers', 'X-Correlation-Id, Retry-After, Content-Length, Cache-Control');
        }
    }

    public function test_only_private_evidence_exposes_nosniff_to_the_fixed_native_origins(): void
    {
        $this->enableMobileLab();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on']);
        $evidence = 'https://localhost:18191/api/mobile/v1/returns/11111111-2222-4333-8444-555555555555/lines/1/evidence-content';
        foreach (['https://localhost', 'capacitor://localhost'] as $origin) {
            $this->getJson($evidence, ['Origin' => $origin, 'X-Mobile-Revision' => '1'])
                ->assertUnauthorized()
                ->assertHeader('Access-Control-Allow-Origin', $origin)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Access-Control-Expose-Headers', 'X-Correlation-Id, Retry-After, Content-Length, Cache-Control, X-Content-Type-Options');
        }
        $this->getJson($evidence, ['Origin' => 'https://other.invalid', 'X-Mobile-Revision' => '1'])
            ->assertForbidden()->assertHeaderMissing('Access-Control-Expose-Headers');
        $this->getJson('https://localhost:18191/api/mobile/v1/me', ['Origin' => 'https://localhost', 'X-Mobile-Revision' => '1'])
            ->assertUnauthorized()
            ->assertHeader('Access-Control-Expose-Headers', 'X-Correlation-Id, Retry-After, Content-Length, Cache-Control');
    }
}
