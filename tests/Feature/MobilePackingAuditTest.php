<?php

namespace Tests\Feature;

use App\Http\Middleware\MobileAwareCors;
use App\Http\Middleware\MobileLabRequest;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\MerchandiseRequest;
use App\Models\OperationalTaskScope;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Mobile\MobileSessionService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\MobilePackingLabFixture;
use Tests\TestCase;

final class MobilePackingAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_projects_only_scoped_business_events_with_filters_and_stable_pages(): void
    {
        $this->withoutMiddleware([MobileAwareCors::class, MobileLabRequest::class]);
        $this->seed(RoleSeeder::class);
        $client = Client::factory()->create(['code' => 'MOB-AURORA', 'active' => true]);
        $portal = $this->user('aurora', Role::CLIENTE, $client);
        $operator = $this->user('almacen', Role::ALMACEN);
        $this->user('almacen2', Role::ALMACEN);
        $supervisor = $this->user('administracion', Role::ADMINISTRACION);
        config(['mobile.variant' => 'grouped', 'mobile.packing_read' => true]);

        $fixture = (new MobilePackingLabFixture('RL31DEC325B', confirmation: true))->seed();
        $job = DB::table('packing_jobs')->where('id', $fixture['packingId'])->sole();
        $order = MerchandiseRequest::query()->findOrFail($job->merchandise_request_id);
        $path = '/api/mobile/v1/tasks/packing/'.$job->id.'/audit';
        $headers = $this->headers($supervisor);
        $this->getJson($path, $headers)->assertNotFound();
        config(['mobile.packing_audit_read' => true]);

        DB::table('warehouses')->where('id', $job->warehouse_id)->update(['client_id' => null]);
        $foreign = Client::factory()->create(['active' => true]);
        OperationalTaskScope::query()->create([
            'client_id' => $foreign->id, 'warehouse_id' => $job->warehouse_id, 'user_id' => $supervisor->id, 'enabled' => true,
        ]);
        $this->getJson($path, $headers)->assertNotFound();
        $scope = OperationalTaskScope::query()->create([
            'client_id' => $client->id, 'warehouse_id' => $job->warehouse_id, 'user_id' => $supervisor->id, 'enabled' => true,
        ]);
        $this->getJson('/api/mobile/v1/me', $headers)->assertOk()->assertJsonFragment(['key' => 'packing.audit.read']);
        $this->getJson($path, $this->headers($operator))->assertForbidden();
        $this->getJson($path, $this->headers($portal))->assertForbidden();

        $audit = app(AuditLogService::class);
        $this->freezeSecond();
        $reference = (string) Str::uuid();
        $first = $audit->record('packing.parcel_added', 'packing', 'Descripción reservada de laboratorio',
            auditable: $order, user: $operator, clientId: $client->id, newValues: ['line_id' => 999],
            metadata: ['packing_job_id' => (int) $job->id, 'private_note' => 'Dato interno sintético'],
            correlationId: $reference, source: 'mobile');
        $second = $audit->record('packing.reopened', 'packing', 'Motivo reservado de laboratorio',
            auditable: $order, user: $supervisor, clientId: $client->id,
            metadata: ['packing_job_id' => (int) $job->id, 'private_note' => 'Nota sintética no pública'],
            correlationId: 'legacy-business-reference', source: 'web');
        $audit->record('packing.confirmed', 'packing', 'Otro trabajo', auditable: $order,
            user: $operator, clientId: $client->id, metadata: ['packing_job_id' => (int) $job->id + 1], source: 'mobile');
        $audit->record('packing.handed_off', 'packing', 'Otro cliente', auditable: $order,
            user: $operator, clientId: $foreign->id, metadata: ['packing_job_id' => (int) $job->id], source: 'mobile');
        $differentOrder = MerchandiseRequest::factory()->for($client)->create();
        $audit->record('packing.confirmed', 'packing', 'Otro pedido', auditable: $differentOrder,
            user: $operator, clientId: $client->id, metadata: ['packing_job_id' => (int) $job->id], source: 'mobile');
        $audit->record('security.login', 'auth', 'Evento ajeno al proceso', auditable: $order,
            user: $operator, clientId: $client->id, metadata: ['packing_job_id' => (int) $job->id], source: 'web');

        $stockBefore = DB::table('stock_pallets')->orderBy('id')->get()->toJson();
        $auditCount = AuditLog::query()->count();
        $pair = [
            'jobId' => (string) $job->id, 'clientId' => (string) $client->id,
            'warehouseId' => (string) $job->warehouse_id, 'orderReference' => $order->referenceCode(),
        ];
        $firstItem = ['id' => (string) $first->id, 'event' => 'parcel_registered', 'source' => 'mobile',
            'occurredAt' => now()->utc()->toIso8601ZuluString(), 'reference' => $reference];
        $this->getJson($path.'?limit=1', $headers)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson($pair + ['page' => 1, 'nextPage' => 2, 'items' => [[
                'id' => (string) $second->id, 'event' => 'packing_reopened', 'source' => 'web',
                'occurredAt' => now()->utc()->toIso8601ZuluString(), 'reference' => $second->correlation_id,
            ]]]);
        $this->getJson($path.'?page=2&limit=1', $headers)->assertOk()
            ->assertExactJson($pair + ['page' => 2, 'nextPage' => null, 'items' => [$firstItem]]);
        $this->getJson($path.'?event=parcel_registered', $headers)->assertOk()
            ->assertExactJson($pair + ['page' => 1, 'nextPage' => null, 'items' => [$firstItem]]);
        $this->getJson($path.'?event=security.login', $headers)->assertUnprocessable();
        $this->getJson($path.'?limit=51', $headers)->assertUnprocessable();
        $this->assertSame($auditCount, AuditLog::query()->count());
        $this->assertSame($stockBefore, DB::table('stock_pallets')->orderBy('id')->get()->toJson());
        $scope->update(['enabled' => false]);
        $this->getJson($path, $headers)->assertNotFound();
    }

    private function user(string $name, string $role, ?Client $client = null): User
    {
        return User::factory()->withRole(Role::query()->where('slug', $role)->sole())->create([
            'email' => $name.'@mobile-lab.test', 'client_id' => $client?->id,
        ]);
    }

    private function headers(User $actor): array
    {
        $session = app(MobileSessionService::class)->signIn(
            Request::create('https://localhost:18191'), $actor->email, 'password',
            ['id' => (string) Str::uuid(), 'platform' => 'web'],
        );

        return ['X-Mobile-Revision' => '1', 'Authorization' => 'Bearer '.$session['accessToken']];
    }
}
