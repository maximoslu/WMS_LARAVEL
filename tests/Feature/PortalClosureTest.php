<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\PortalCase;
use App\Models\Role;
use App\Models\User;
use App\Services\ClientPortal\PortalReports;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class PortalClosureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wms.client_portal_self_service_enabled' => true]);
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    public function test_private_support_case_has_a_reply_assignment_history_and_tenant_safe_attachment(): void
    {
        $atlas = $this->actor();
        $litoral = $this->actor();
        $staff = $this->actor(Role::ADMINISTRACION);
        $this->actingAs($atlas)->post(route('client-portal.cases.store'), [
            'category' => 'service', 'subject' => 'Etiquetado de dos bultos', 'body' => 'Por favor, confirmar.',
            'attachment' => UploadedFile::fake()->createWithContent('solicitud.pdf', "%PDF-1.4\nFicticio\n"),
        ])->assertRedirect();
        $case = PortalCase::query()->sole();
        $message = $case->messages()->sole();
        Storage::disk('local')->assertExists($message->attachment_path);
        $url = route('client-portal.cases.download', [$case->public_id, $message->id]);
        $this->get($url)->assertOk()->assertDownload('solicitud.pdf');
        $this->actingAs($litoral)->get(route('client-portal.cases.index'))
            ->assertOk()->assertDontSee($case->subject);
        $this->get($url)->assertNotFound();
        $this->post(route('client-portal.cases.reply', $case->public_id), ['body' => 'Ajena'])->assertNotFound();
        $this->actingAs($staff)->get(route('portal-admin.cases.index'))->assertOk()->assertSee($case->subject);
        $this->post(route('portal-admin.cases.reply', $case->public_id), [
            'body' => 'Servicio registrado', 'status' => 'resolved', 'assign' => 1,
        ])->assertRedirect();
        $this->assertSame($staff->id, $case->fresh()->assigned_to);
        $this->assertSame('resolved', $case->fresh()->status);
        $this->assertCount(1, $atlas->notifications);
        $this->actingAs($atlas)->get(route('client-portal.cases.show', $case->public_id))
            ->assertOk()->assertSee('Servicio registrado')->assertSee('Resuelta')->assertDontSee($message->attachment_path);
        $this->get(route('client-portal.communications'))->assertOk()->assertSee('Respuesta de Administración');
    }

    public function test_scheduled_reports_are_private_and_retries_create_one_report_with_own_preference(): void
    {
        $atlas = $this->actor();
        $litoral = $this->actor();
        $this->actingAs($atlas)->put(route('client-portal.reports.schedule'), [
            'cadence' => 'weekly', 'types' => ['stock', 'movements', 'activity'],
        ])->assertRedirect();
        $this->put(route('client-portal.preferences'), ['portal_notices_enabled' => 0])->assertRedirect();
        DB::table('portal_report_schedules')->where('user_id', $atlas->id)->update(['next_due_at' => now()->subMinute()]);
        $service = app(PortalReports::class);
        $this->assertSame(1, $service->generateDue());
        $this->assertSame(0, $service->generateDue());
        $report = DB::table('portal_report_runs')->sole();
        $this->assertSame($atlas->client_id, $report->client_id);
        $this->assertDatabaseCount('notifications', 0);
        Storage::disk('local')->assertExists($report->path);
        $url = route('client-portal.reports.download', $report->public_id);
        $this->get($url)->assertOk()->assertDownload('informe-maximo.xlsx');
        $this->actingAs($litoral)->get($url)->assertNotFound();
        $this->get(route('client-portal.reports.index'))->assertOk()->assertDontSee($report->public_id);
        $this->actingAs($atlas)->post(route('client-portal.reports.generate'), ['types' => ['activity']])->assertRedirect();
        $this->assertDatabaseCount('portal_report_runs', 2);
    }

    public function test_invited_delegate_can_only_use_granted_routes_and_can_be_revoked(): void
    {
        $owner = $this->actor();
        $owner->forceFill(['portal_team_manager' => true])->save();
        $foreign = $this->actor();
        $this->actingAs($owner)->post(route('client-portal.team.store'), [
            'name' => 'Delegada ficticia', 'email' => 'delegada@example.test', 'actions' => ['reports'], 'current_password' => 'password',
        ])->assertRedirect()->assertSessionHas('invitation');
        $invitationPath = parse_url(session('invitation'), PHP_URL_PATH);
        $member = User::where('email', 'delegada@example.test')->sole();
        $this->assertFalse($member->active);
        $this->actingAs($foreign)->put(route('client-portal.team.update', $member->id), [
            'operation' => 'revoke', 'current_password' => 'password',
        ])->assertForbidden();
        $foreign->forceFill(['portal_team_manager' => true])->save();
        $this->actingAs($foreign)->put(route('client-portal.team.update', $member->id), [
            'operation' => 'revoke', 'current_password' => 'password',
        ])->assertNotFound();
        auth()->logout();
        $this->get($invitationPath)->assertOk();
        $this->post($invitationPath, ['password' => 'laboratorio-only-77', 'password_confirmation' => 'laboratorio-only-77'])
            ->assertRedirect(route('login'));
        $this->get($invitationPath)->assertNotFound();
        $this->assertTrue($member->fresh()->active);
        $this->post(route('login.store'), ['email' => $member->email, 'password' => 'laboratorio-only-77'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('client-portal.delegate'));
        $this->get(route('client-portal.reports.index'))->assertOk();
        $this->get(route('client-portal.cases.index'))->assertForbidden();
        $this->get(route('stock.index'))->assertForbidden();
        $this->get(route('client-goods-receipts.index'))->assertForbidden();
        $this->actingAs($owner)->put(route('client-portal.team.update', $member->id), [
            'operation' => 'revoke', 'current_password' => 'password',
        ])->assertRedirect();
        $this->actingAs($member->fresh())->get(route('client-portal.reports.index'))->assertForbidden();
    }

    public static function twoFactorRoles(): array
    {
        return ['cliente' => [Role::CLIENTE], 'administración' => [Role::ADMINISTRACION]];
    }

    #[DataProvider('twoFactorRoles')]
    public function test_opt_in_factor_enrollment_recovery_single_use_and_revocation(string $role): void
    {
        $atlas = $this->actor($role);
        $this->actingAs($atlas)->post(route('profile.security.start'), ['password' => 'password'])
            ->assertRedirect(route('profile.security.index'));
        $secret = $this->get(route('profile.security.index'))->assertOk()->viewData('secret');
        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $this->post(route('profile.security.enable'), ['code' => $code])->assertRedirect(route('profile.security.index'));
        $codes = $this->get(route('profile.security.index'))->assertOk()->viewData('recoveryCodes');
        $this->assertCount(8, $codes);
        $this->assertNotSame($secret, DB::table('users')->where('id', $atlas->id)->value('two_factor_secret'));
        $this->assertNull($this->get(route('profile.security.index'))->assertOk()->viewData('recoveryCodes'));

        $this->post(route('logout'))->assertRedirect(route('login'));
        $credentials = ['email' => $atlas->email, 'password' => 'password'];
        $this->post(route('login.store'), $credentials)->assertRedirect(route('login.two-factor'));
        $this->assertGuest();
        $this->post(route('login.two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($atlas);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.store'), $credentials)->assertRedirect(route('login.two-factor'));
        $this->post(route('login.two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('login.two-factor.verify'), ['code' => $codes[1]])->assertRedirect(route('dashboard'));
        $this->post(route('profile.security.disable'), ['password' => 'password', 'code' => $codes[2]])
            ->assertRedirect(route('profile.security.index'));
        $this->assertNull($atlas->fresh()->two_factor_secret);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.store'), $credentials)->assertRedirect(route('dashboard'));
    }

    public function test_future_modules_appear_only_when_installed_enabled_and_authorized(): void
    {
        $atlas = $this->actor();
        $litoral = $this->actor();
        Gate::define('demo-portal-module', fn (User $actor): bool => $actor->id === $atlas->id);
        config()->set('wms.portal_extensions', [
            ['enabled' => true, 'label' => 'Ampliación autorizada', 'route' => 'client-portal.activity.index', 'ability' => 'demo-portal-module'],
            ['enabled' => false, 'label' => 'Ampliación deshabilitada', 'route' => 'client-portal.activity.index', 'ability' => 'demo-portal-module'],
            ['enabled' => true, 'label' => 'Ampliación futura', 'route' => 'routes.future.unpublished', 'ability' => 'demo-portal-module'],
        ]);
        $this->actingAs($atlas)->get(route('dashboard'))->assertOk()
            ->assertSee('Ampliación autorizada')->assertDontSee('Ampliación deshabilitada')->assertDontSee('Ampliación futura');
        $this->actingAs($litoral)->get(route('dashboard'))->assertOk()->assertDontSee('Ampliación autorizada');
    }

    private function actor(string $role = Role::CLIENTE): User
    {
        $factory = User::factory()->withRole(Role::whereSlug($role)->firstOrFail());

        return $role === Role::CLIENTE ? $factory->for(Client::factory())->create() : $factory->create();
    }
}
