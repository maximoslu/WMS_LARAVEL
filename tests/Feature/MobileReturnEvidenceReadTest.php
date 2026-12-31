<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\OperationalTaskScope;
use App\Models\ReturnCase;
use App\Models\ReturnLine;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\ReturnFixture;
use Tests\TestCase;

final class MobileReturnEvidenceReadTest extends TestCase
{
    private const API = '/api/mobile/v1';

    private const PDF = "%PDF-1.4\n% Evidencia privada de laboratorio\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->app->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:' || filled(config('database.connections.sqlite.url'))
            || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Este ensayo exige SQLite en memoria con APP_ENV=testing.');
        }
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        config(['mobile.variant' => 'grouped', 'mobile.return_evidence_read' => true]);
        Storage::fake('local');
        Queue::fake();
    }

    public function test_private_evidence_requires_a_live_internal_pair_and_returns_verified_current_bytes(): void
    {
        $fixture = ReturnFixture::make();
        [$case, $line] = ReturnFixture::inspected($fixture, 2, 3);
        $operator = $this->headers($fixture['operator']);
        $admin = $this->headers($fixture['admin']);
        $customer = $this->headers($fixture['customer']);
        $executive = User::factory()->withRole(Role::query()->where('slug', Role::SUPERADMIN)->sole())->create();
        $globalOnly = $this->headers($executive);
        $other = ReturnFixture::make();
        [$otherCase, $otherLine] = ReturnFixture::inspected($other, 2, 3);
        $otherAdmin = $this->headers($other['admin']);
        $path = $this->path($case, $line);
        Queue::fake();

        $this->getJson(self::API.'/me', $operator)->assertOk()->assertJsonFragment([
            'key' => 'returns.evidence.read',
            'scopes' => [[
                'clientId' => (string) $fixture['client']->id, 'clientName' => $fixture['client']->name,
                'warehouseId' => (string) $fixture['warehouse']->id, 'warehouseName' => $fixture['warehouse']->name,
            ]],
        ]);
        $this->getJson(self::API.'/me', $customer)->assertOk()->assertJsonMissing(['key' => 'returns.evidence.read']);
        $this->getJson(self::API.'/me', $globalOnly)->assertOk()->assertJsonMissing(['key' => 'returns.evidence.read']);
        $this->getJson($path, $admin)->assertNotFound();

        $this->record($fixture['operator'], $case, $line, 'original-privado.pdf', self::PDF);
        $firstPath = $line->refresh()->evidence_path;
        $firstHash = $line->evidence_hash;
        $events = $case->events()->count();
        $inventory = DB::table('inventory_movements')->get()->all();
        $stock = DB::table('stock_pallets')->get()->all();
        foreach ([$operator, $admin] as $headers) {
            $this->assertDownload($this->get($path, $headers), self::PDF, 'application/pdf', 'pdf');
        }
        $this->getJson($path)->assertUnauthorized();
        $this->getJson($path, $customer)->assertForbidden();
        $this->getJson($path, $otherAdmin)->assertNotFound();
        $this->getJson($path, $globalOnly)->assertNotFound();
        $this->getJson($this->path($otherCase, $line), $otherAdmin)->assertNotFound();
        $this->getJson($this->path($case, $otherLine), $admin)->assertNotFound();
        $this->assertSame($events, $case->events()->count());
        $this->assertEquals($inventory, DB::table('inventory_movements')->get()->all());
        $this->assertEquals($stock, DB::table('stock_pallets')->get()->all());
        $this->assertDatabaseCount('mobile_operation_receipts', 0);
        Queue::assertNothingPushed();

        config(['mobile.return_evidence_read' => false]);
        $this->getJson($path, $admin)->assertNotFound();
        config(['mobile.return_evidence_read' => true, 'mobile.variant' => 'stable']);
        $this->getJson($path, $admin)->assertNotFound();
        config(['mobile.variant' => 'grouped']);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aezsAAAAASUVORK5CYII=', true);
        $this->record($fixture['operator'], $case, $line, 'nueva-imagen.png', $png);
        $this->assertNotSame($firstPath, $line->refresh()->evidence_path);
        $this->assertDownload($this->get($path, $admin), $png, 'image/png', 'png');

        $disk = Storage::disk('local');
        $disk->put($line->evidence_path, self::PDF);
        $this->getJson($path, $admin)->assertNotFound()->assertJsonPath('code', 'not_found')
            ->assertDontSee($firstPath)->assertDontSee($line->evidence_path)->assertDontSee($firstHash);
        $line->forceFill(['evidence_hash' => $firstHash])->save();
        $this->getJson($path, $admin)->assertNotFound();

        $oversized = str_pad(self::PDF, 10 * 1024 * 1024 + 1, ' ');
        $disk->put($line->evidence_path, $oversized);
        $line->forceFill(['evidence_mime' => 'application/pdf', 'evidence_hash' => hash('sha256', $oversized)])->save();
        $this->getJson($path, $admin)->assertNotFound();
        unset($oversized);

        $disk->delete($line->evidence_path);
        $this->getJson($path, $admin)->assertNotFound();
        $disk->put('unrelated.pdf', self::PDF);
        $line->forceFill(['evidence_path' => 'unrelated.pdf', 'evidence_hash' => $firstHash])->save();
        $this->getJson($path, $admin)->assertNotFound();
        $line->forceFill(['evidence_path' => $firstPath])->save();

        $this->deleteJson(self::API.'/auth/sessions/current', [], $operator)->assertNoContent();
        $this->getJson($path, $operator)->assertUnauthorized();
        $this->assertDownload($this->get($path, $admin), self::PDF, 'application/pdf', 'pdf');
        OperationalTaskScope::query()->where('user_id', $fixture['admin']->id)->update(['enabled' => false]);
        $this->getJson($path, $admin)->assertForbidden();
        $this->getJson(self::API.'/me', $admin)->assertOk()->assertJsonMissing(['key' => 'returns.evidence.read']);
    }

    private function record(User $actor, ReturnCase $case, ReturnLine $line, string $filename, string $bytes): void
    {
        app(ReturnWorkflow::class)->execute($actor, $case, 'inspect', ReturnFixture::key() + [
            'reason' => 'Inspección privada ficticia', 'line_id' => $line->id, 'classification' => 'damaged', 'lot' => 'LOTE-DEV',
        ], UploadedFile::fake()->createWithContent($filename, $bytes));
    }

    private function path(ReturnCase $case, ReturnLine $line): string
    {
        return self::API.'/returns/'.$case->public_id.'/lines/'.$line->id.'/evidence-content';
    }

    private function assertDownload(TestResponse $response, string $bytes, string $mime, string $extension): void
    {
        $response->assertOk()->assertContent($bytes)->assertHeader('Content-Type', $mime)
            ->assertHeader('Content-Length', strlen($bytes))->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'attachment; filename="evidencia.'.$extension.'"');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password', ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
