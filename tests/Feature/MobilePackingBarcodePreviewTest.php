<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Mobile\MobileSessionService;
use App\Services\Stock\PackingStation;
use App\Support\Stock\LogisticBarcode;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobilePackingBarcodePreviewFixture;
use Tests\TestCase;

final class MobilePackingBarcodePreviewTest extends TestCase
{
    use RefreshDatabase;

    private const CAPABILITY = 'packing.barcode.preview';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite()->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        config([
            'mobile.variant' => 'grouped', 'mobile.packing_read' => true, 'mobile.packing_labels_read' => true, 'mobile.packing_barcode_preview' => true,
            'mobile.packing_parcel' => false, 'mobile.packing_confirm' => false, 'wms.picking_laboratory' => true,
        ]);
        foreach (['administracion' => Role::ADMINISTRACION, 'almacen' => Role::ALMACEN, 'almacen2' => Role::ALMACEN] as $actor => $role) {
            User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create(['email' => $actor.'@mobile-lab.test']);
        }
    }

    public function test_active_packed_barcode_has_the_web_geometry_and_no_side_effects(): void
    {
        $fixture = new MobilePackingBarcodePreviewFixture('RL31DEC84A001');
        config([
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => $fixture->queueName(),
        ]);
        $manifest = $fixture->seed();
        $path = $this->path($manifest['jobId'], $manifest['parcelId']);
        $foreign = $this->path($manifest['otherJobId'], $manifest['otherParcelId']);
        $owner = User::query()->where('email', $manifest['actorLogin'])->sole();
        $control = User::query()->where('email', $manifest['controlLogin'])->sole();
        $ownerHeaders = $this->headers($owner);
        $otherHeaders = $this->headers($control);

        $this->getJson($path)->assertUnauthorized();
        $this->getJson('/api/mobile/v1/me', $ownerHeaders)->assertOk()->assertJsonFragment(['key' => self::CAPABILITY]);
        $response = $this->getJson($path, $ownerHeaders)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(632, $response->json('width'));
        $this->assertCount(190, $response->json('bars'));
        $web = $this->actingAs($owner)->get(route('packing.label', [$manifest['jobId'], $manifest['parcelId']]))->assertOk();
        $this->assertSame(1, preg_match('/<svg\b[^>]*aria-label="Code 39: [^"]+"[^>]*>.*?<\/svg>/s', $web->getContent(), $match));
        $svg = simplexml_load_string($match[0]);
        $this->assertNotFalse($svg);
        $bars = [];
        foreach ($svg->rect as $rect) {
            $bars[] = ['x' => (int) $rect['x'], 'width' => (int) $rect['width']];
        }
        $this->assertSame('Code 39: '.$manifest['code'], (string) $svg['aria-label']);
        $this->assertSame('0 0 632 80', (string) $svg['viewBox']);
        $response->assertExactJson([
            'jobId' => $manifest['jobId'], 'parcelId' => $manifest['parcelId'], 'clientId' => $manifest['clientId'],
            'warehouseId' => $manifest['warehouseId'], 'code' => $manifest['code'], 'width' => 632, 'bars' => $bars,
        ]);
        $this->assertSame($manifest['bars'], $bars);
        $this->getJson($this->path($manifest['jobId'], $manifest['voidedParcelId']), $ownerHeaders)->assertNotFound();
        $this->getJson($this->path($manifest['jobId'], $manifest['otherParcelId']), $ownerHeaders)->assertNotFound();
        $this->getJson($foreign, $ownerHeaders)->assertNotFound();
        $this->getJson($path, $otherHeaders)->assertNotFound();
        $this->getJson($foreign, $otherHeaders)->assertOk()->assertJsonPath('parcelId', $manifest['otherParcelId']);
        $this->postJson($path, [], $ownerHeaders)->assertMethodNotAllowed();
        $result = $fixture->audit($manifest['baseline'], $manifest['previewBaseline']);
        $this->assertSame(0, $result['packingBarcodeChanges']);
        $this->assertSame(0, $result['packingBarcodeRecipientChecks']);
        $this->assertSame(0, $result['packingBarcodeNotifications']);
        $this->assertSame(0, $result['packingBarcodeStockMovements']);
        $this->assertSame(['packingLabelsScopesRetired' => 4, 'packingLabelsClientsArchived' => 2], $fixture->close());
        $this->getJson($path, $ownerHeaders)->assertForbidden();
    }

    public function test_preview_respects_current_state_flags_and_canonical_codes(): void
    {
        $manifest = (new MobilePackingBarcodePreviewFixture('RL31DEC84A002'))->seed();
        $owner = User::query()->where('email', $manifest['actorLogin'])->sole();
        $supervisor = User::query()->where('email', 'administracion@mobile-lab.test')->sole();
        $headers = $this->headers($owner);
        $path = $this->path($manifest['jobId'], $manifest['parcelId']);
        $this->getJson($path.'?preview=1', $headers)->assertUnprocessable();
        $this->getJson($this->path($manifest['jobId'], '0001'), $headers)->assertNotFound();
        config(['mobile.packing_barcode_preview' => false]);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson($path, $headers)->assertNotFound();
        config(['mobile.packing_barcode_preview' => true, 'mobile.packing_labels_read' => false]);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonMissing(['key' => self::CAPABILITY]);
        $this->getJson($path, $headers)->assertNotFound();
        config(['mobile.packing_labels_read' => true]);
        $packing = app(PackingStation::class);
        $job = (int) $manifest['jobId'];
        $packing->reopen($supervisor, $job, 'Reapertura de prueba', (string) Str::uuid());
        $this->getJson($path, $headers)->assertNotFound();
        $packing->advance($owner, $job, 'confirm');
        $packing->advance($owner, $job, 'handoff');
        $this->getJson($path, $headers)->assertOk()->assertJsonPath('code', $manifest['code']);
        DB::table('packing_parcels')->where('id', $manifest['parcelId'])->update(['code' => 'NO-CANONICO']);
        $this->getJson($path, $headers)->assertNotFound()->assertJsonPath('code', 'not_found')->assertJsonMissingPath('bars');
    }

    public function test_svg_bytes_match_the_previous_renderer_for_supported_wms_families(): void
    {
        $fixtures = [
            'packingSvg' => ['PKG-0123456789ABCDEF0123456789ABCDEF', 'f0c6b0e01fd9b7572bd70811784df1c2dc535f784f55fc25b6fe1ee18ee40fc7'],
            'svg' => ['WMS-0123456789ABCDEF0123', '057e3aea80303e5cbbd8535f223405cb704d51313817b2ccb46d89f8f65ba879'],
            'toteSvg' => ['CUB-123-45', '86c88b34124435401b406cfe05b048ade694f962a9d6e4f2b6d4dc62fe276396'],
            'locationSvg' => ['A-123-Z', 'edd35d9be4059c58a9077c2110612a04821df5bd75ec6857bd00e791c093d004'],
        ];
        foreach ($fixtures as $method => [$input, $hash]) {
            $this->assertSame($hash, hash('sha256', LogisticBarcode::$method($input)), $method);
        }
    }

    private function path(string $job, string $parcel): string
    {
        return '/api/mobile/v1/tasks/packing/'.$job.'/parcel-labels/'.$parcel.'/barcode';
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web']);

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
