<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ClientPortalReleaseGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->app->detectEnvironment(static fn (): string => 'production');
        $this->withSession(['_token' => 'csrf-ficticio-om006'])->withHeader('X-CSRF-TOKEN', 'csrf-ficticio-om006');
        Mail::fake();
        Storage::fake('local');
    }

    public function test_default_release_preserves_classic_portal_and_denies_optional_writes(): void
    {
        $client = Client::factory()->create();
        $role = Role::query()->where('slug', Role::CLIENTE)->sole();
        $holder = User::factory()->for($role)->for($client)->create(['portal_team_manager' => true]);

        $this->actingAs($holder)->post(route('client-portal.cases.store'), [
            'category' => 'service', 'subject' => 'Solicitud sintética', 'body' => 'Comprobación de aceptación',
        ])->assertNotFound();
        $this->put(route('client-portal.reports.schedule'), ['cadence' => 'weekly', 'types' => ['stock']])->assertNotFound();
        $this->post(route('client-portal.team.store'), [
            'name' => 'Delegada ficticia', 'email' => 'invitacion-ficticia@example.test',
            'current_password' => 'password', 'actions' => ['reports'],
        ])->assertNotFound();

        $this->get(route('dashboard'))->assertOk()
            ->assertSee(route('merchandise-requests.create'))->assertSee(route('stock.index'))
            ->assertSee(route('client-goods-receipts.index'))->assertSee('Seguimiento de pedidos')
            ->assertDontSee(route('client-portal.cases.index'))->assertDontSee(route('client-portal.orders.index'))
            ->assertDontSee(route('client-portal.reports.index'))->assertDontSee(route('client-portal.team.index'));
        $this->get(route('client-goods-receipts.index'))->assertOk();
        $this->get(route('profile.security.index'))->assertOk();

        $delegate = User::factory()->for($role)->for($client)->create([
            'portal_permissions' => ['cases', 'reports', 'returns'],
        ]);
        $this->actingAs($delegate)->get(route('dashboard'))->assertRedirect(route('client-portal.delegate'));
        $this->get(route('client-portal.delegate'))->assertOk()->assertSee('Acceso delegado')
            ->assertDontSee(route('client-portal.cases.index'))->assertDontSee(route('client-portal.preferences'));
        $this->get(route('merchandise-requests.index'))->assertForbidden();
        $this->get(route('client-portal.reports.index'))->assertNotFound();

        $staffRole = Role::query()->where('slug', Role::ADMINISTRACION)->sole();
        $staff = User::factory()->for($staffRole)->create();
        $this->actingAs($staff)->get(route('portal-admin.cases.index'))->assertNotFound();
        $this->get(route('clients.index'))->assertOk()->assertDontSee('Equipo portal');

        $this->assertDatabaseCount('portal_cases', 0);
        $this->assertDatabaseCount('portal_report_schedules', 0);
        $this->assertDatabaseCount('portal_team_invitations', 0);
        $this->assertDatabaseMissing('users', ['email' => 'invitacion-ficticia@example.test']);
        $this->assertNull($holder->fresh()->portal_permissions);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_default_release_preserves_due_reports_and_pending_invitations_without_consuming_them(): void
    {
        $client = Client::factory()->create();
        $role = Role::query()->where('slug', Role::CLIENTE)->sole();
        $holder = User::factory()->for($role)->for($client)->create();
        $delegate = User::factory()->for($role)->for($client)->create([
            'active' => false, 'portal_permissions' => ['reports'],
        ]);
        $due = now()->subMinute()->toDateTimeString();
        DB::table('portal_report_schedules')->insert([
            'user_id' => $holder->id, 'client_id' => $client->id, 'cadence' => 'weekly',
            'report_types' => json_encode(['stock'], JSON_THROW_ON_ERROR), 'next_due_at' => $due,
        ]);
        $token = str_repeat('T', 64);
        DB::table('portal_team_invitations')->insert([
            'user_id' => $delegate->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
        ]);

        $this->assertSame(0, Artisan::call('wms:portal-reports:generate'));
        $this->assertStringContainsString('Informes generados: 0', Artisan::output());
        $this->assertDatabaseHas('portal_report_schedules', ['user_id' => $holder->id, 'next_due_at' => $due]);
        $this->assertDatabaseCount('portal_report_runs', 0);
        $this->assertDatabaseCount('notifications', 0);

        $url = route('portal-invitation.show', $token);
        $this->get($url)->assertNotFound();
        $this->post($url, ['password' => 'laboratorio-only-77', 'password_confirmation' => 'laboratorio-only-77'])
            ->assertNotFound();
        $this->assertFalse($delegate->fresh()->active);
        $this->assertDatabaseHas('portal_team_invitations', ['user_id' => $delegate->id]);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }
}
