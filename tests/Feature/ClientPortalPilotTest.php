<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientPortal\PortalReports;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ClientPortalPilotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
        Mail::fake();
        config([
            'wms.client_portal_self_service_enabled' => true,
            'wms.client_portal_self_service_pilot_only' => true,
        ]);
    }

    public function test_pilot_authorizes_only_one_client_without_changing_classic_portal(): void
    {
        $manager = $this->actor(Role::ADMINISTRACION);
        $atlas = Client::factory()->create();
        $litoral = Client::factory()->create();
        $atlasOwner = $this->actor(Role::CLIENTE, $atlas);
        $litoralOwner = $this->actor(Role::CLIENTE, $litoral);
        $scopedManager = $this->actor(Role::ADMINISTRACION, $litoral);
        $atlasUrl = route('clients.portal-pilot.update', $atlas);

        $this->actingAs($atlasOwner)->get(route('client-portal.cases.index'))->assertNotFound();
        $this->actingAs($scopedManager)->patch($atlasUrl, ['enabled' => 1, 'current_password' => 'password'])
            ->assertNotFound();
        $this->actingAs($manager)->patch($atlasUrl, ['enabled' => 1, 'current_password' => 'incorrecta'])
            ->assertSessionHasErrors('current_password');
        $this->patch($atlasUrl, ['enabled' => 1, 'current_password' => 'password'])
            ->assertRedirect(route('clients.edit', $atlas));
        $this->assertTrue($atlas->fresh()->portal_self_service_pilot_enabled);
        $this->assertFalse($litoral->fresh()->portal_self_service_pilot_enabled);
        $this->assertDatabaseHas('audit_logs', ['event' => 'portal_pilot_enabled', 'client_id' => $atlas->id]);

        $cases = route('client-portal.cases.index');
        $this->actingAs($atlasOwner->fresh())->get($cases)->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee($cases);
        $this->actingAs($litoralOwner)->get($cases)->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee($cases)->assertSee(route('stock.index'));
        $this->get(route('client-goods-receipts.index'))->assertOk();

        config(['wms.client_billing_enabled' => true]);
        $this->get(route('client-portal.billing.index'))->assertForbidden();
        $this->actingAs($atlasOwner->fresh())->get(route('client-portal.billing.index'))->assertOk();

        $this->actingAs($manager)->patch($atlasUrl, ['enabled' => 0])
            ->assertRedirect(route('clients.edit', $atlas));
        $this->assertDatabaseHas('audit_logs', ['event' => 'portal_pilot_disabled', 'client_id' => $atlas->id]);
        $this->actingAs($atlasOwner->fresh())->get($cases)->assertNotFound();
        $this->get(route('client-portal.billing.index'))->assertForbidden();
        $this->get(route('stock.index'))->assertOk();
    }

    public function test_master_switch_vetoes_even_a_previously_enabled_client(): void
    {
        $client = Client::factory()->create(['portal_self_service_pilot_enabled' => true]);
        $owner = $this->actor(Role::CLIENTE, $client);
        $manager = $this->actor(Role::ADMINISTRACION);
        config(['wms.client_portal_self_service_enabled' => false]);

        $this->actingAs($owner)->get(route('client-portal.cases.index'))->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('client-portal.cases.index'));
        $this->actingAs($manager)->get(route('portal-admin.team.index', $client))->assertNotFound();
        $this->patch(route('clients.portal-pilot.update', $client), [
            'enabled' => 1, 'current_password' => 'password',
        ])->assertNotFound();
        $this->patch(route('clients.portal-pilot.update', $client), ['enabled' => 0])
            ->assertRedirect(route('clients.edit', $client));
        $this->assertFalse($client->fresh()->portal_self_service_pilot_enabled);
    }

    public function test_disabled_pilot_keeps_reports_due_and_invitations_pending(): void
    {
        $atlas = Client::factory()->create(['portal_self_service_pilot_enabled' => true]);
        $litoral = Client::factory()->create();
        $manager = $this->actor(Role::ADMINISTRACION);
        $enabled = $this->actor(Role::CLIENTE, $atlas);
        $paused = $this->actor(Role::CLIENTE, $litoral);
        $disabledMember = $this->actor(Role::CLIENTE, $litoral, ['active' => false, 'portal_permissions' => ['reports']]);
        $due = now()->subMinute()->toDateTimeString();
        foreach ([$enabled, $paused] as $user) {
            DB::table('portal_report_schedules')->insert([
                'user_id' => $user->id, 'client_id' => $user->client_id, 'cadence' => 'weekly',
                'report_types' => json_encode(['activity'], JSON_THROW_ON_ERROR), 'next_due_at' => $due,
            ]);
        }
        $token = str_repeat('D', 64);
        DB::table('portal_team_invitations')->insert([
            'user_id' => $disabledMember->id, 'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->get(route('portal-invitation.show', $token))->assertNotFound();
        $this->assertFalse($disabledMember->fresh()->active);
        $this->assertDatabaseHas('portal_team_invitations', ['user_id' => $disabledMember->id]);
        $service = app(PortalReports::class);
        $this->assertSame(1, $service->generateDue());
        $report = DB::table('portal_report_runs')->sole();
        $this->assertSame($atlas->id, $report->client_id);
        Storage::disk('local')->assertExists($report->path);
        $this->assertDatabaseHas('portal_report_schedules', ['user_id' => $paused->id, 'next_due_at' => $due]);
        $this->actingAs($manager)->get(route('portal-admin.team.index', $litoral))->assertNotFound();
        $this->get(route('portal-admin.team.index', $atlas))->assertOk();
        $this->patch(route('clients.portal-pilot.update', $atlas), ['enabled' => 0])->assertRedirect();

        DB::table('portal_report_schedules')->where('user_id', $enabled->id)->update(['next_due_at' => $due]);
        $this->assertSame(0, $service->generateDue());
        $this->assertDatabaseHas('portal_report_schedules', ['user_id' => $enabled->id, 'next_due_at' => $due]);
        $this->assertDatabaseCount('portal_report_runs', 1);
        $this->actingAs($enabled->fresh())->get(route('client-portal.reports.download', $report->public_id))
            ->assertNotFound();
        Storage::disk('local')->assertExists($report->path);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_invitation_remains_usable_after_an_intentional_pause_and_reactivation(): void
    {
        $client = Client::factory()->create(['portal_self_service_pilot_enabled' => true]);
        $manager = $this->actor(Role::ADMINISTRACION);
        $member = $this->actor(Role::CLIENTE, $client, ['active' => false, 'portal_permissions' => ['reports']]);
        $token = str_repeat('P', 64);
        DB::table('portal_team_invitations')->insert([
            'user_id' => $member->id, 'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $invitation = route('portal-invitation.show', $token);
        $participant = ['password' => 'laboratorio-only-77', 'password_confirmation' => 'laboratorio-only-77'];
        $this->get($invitation)->assertOk();
        $pilot = route('clients.portal-pilot.update', $client);
        $this->actingAs($manager)->patch($pilot, ['enabled' => 0])->assertRedirect();
        auth()->logout();
        $this->get($invitation)->assertNotFound();
        $this->post($invitation, $participant)->assertNotFound();
        $this->assertDatabaseHas('portal_team_invitations', ['user_id' => $member->id]);
        $this->assertFalse($member->fresh()->active);

        $this->actingAs($manager)->patch($pilot, ['enabled' => 1, 'current_password' => 'password'])
            ->assertRedirect();
        auth()->logout();
        $this->post($invitation, $participant)->assertRedirect(route('login'));
        $this->assertTrue($member->fresh()->active);
        $this->assertDatabaseMissing('portal_team_invitations', ['user_id' => $member->id]);
    }

    private function actor(string $role, ?Client $client = null, array $attributes = []): User
    {
        $model = Role::query()->where('slug', $role)->sole();

        return User::factory()->for($model)->create($attributes + ['client_id' => $client?->id]);
    }
}
