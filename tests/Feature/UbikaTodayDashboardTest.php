<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Client;
use App\Models\GoodsDispatch;
use App\Models\GoodsDispatchLine;
use App\Models\GoodsReceipt;
use App\Models\MerchandiseRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UbikaTodayDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_indicators_match_their_listings_for_client_and_internal_roles(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-07-14 22:30:00', 'UTC'));
        [$own, $other] = Client::factory()->count(2)->create()->all();

        foreach ([$own, $other] as $company) {
            MerchandiseRequest::factory()->for($company)->create();
            MerchandiseRequest::factory()->for($company)->create(['status' => MerchandiseRequest::STATUS_PREPARING, 'prepared_at' => now()]);
            $this->prepare($company, MerchandiseRequest::STATUS_PREPARING, now(), 2);
            $this->prepare($company, MerchandiseRequest::STATUS_PREPARING, null, 2);
            $this->prepare($company, MerchandiseRequest::STATUS_PREPARING, now(), 0);
            GoodsReceipt::factory()->for($company)->create(['has_incident' => true]);
            GoodsReceipt::factory()->for($company)->create(['has_incident' => true, 'status' => GoodsReceipt::STATUS_CANCELLED]);
            GoodsReceipt::factory()->for($company)->create(['has_incident' => false]);

            foreach ([
                [Booking::TYPE_ENTRY, Booking::STATUS_APPROVED, '2026-07-15'],
                [Booking::TYPE_EXIT, Booking::STATUS_PLANNED, '2026-07-21'],
                [Booking::TYPE_MIXED, Booking::STATUS_APPROVED, '2026-07-16'],
                [Booking::TYPE_EXIT, Booking::STATUS_PLANNED, '2026-07-22'],
                [Booking::TYPE_ENTRY, Booking::STATUS_PLANNED, '2026-07-14'],
                [Booking::TYPE_ENTRY, Booking::STATUS_REQUESTED, '2026-07-15'],
            ] as [$type, $status, $date]) {
                Booking::factory()->for($company)->create(['type' => $type, 'status' => $status, 'scheduled_date' => $date]);
            }

            foreach (['2026-07-14 21:59:59', '2026-07-14 22:00:00', '2026-07-15 21:59:59', '2026-07-15 22:00:00', null] as $shippedAt) {
                MerchandiseRequest::factory()->for($company)->create([
                    'status' => MerchandiseRequest::STATUS_SENT, 'shipped_at' => $shippedAt,
                ]);
            }
        }

        foreach ([Role::CLIENTE, Role::ALMACEN, Role::ADMINISTRACION, Role::SUPERADMIN] as $role) {
            $portal = $role === Role::CLIENTE;
            $user = User::factory()->withRole(Role::whereSlug($role)->firstOrFail())->create(['client_id' => $portal ? $own->id : null]);
            $this->actingAs($user);
            $response = $this->get(route('dashboard'))->assertOk()
                ->assertSee('Indicadores operativos de Hoy')->assertSee(route('bookings.calendar'));
            $indicators = $response->viewData('todayIndicators');
            $expected = $portal ? [1, 1, 2, 2, 2, null] : [2, 2, 4, 4, 4, 0, 2];
            $this->assertSame($expected, array_column($indicators, 'count'));

            foreach (['pending' => 'requests', 'prepared' => 'requests', 'shipped' => 'requests', 'arrivals' => 'bookings', 'departures' => 'bookings', 'incidents' => 'receipts'] as $key => $paginator) {
                $indicator = $indicators[$key];
                if ($indicator['url'] === null) {
                    $this->assertTrue($portal && $key === 'incidents');
                    $this->get(route('goods-receipts.index', ['incidents' => 1]))->assertForbidden();

                    continue;
                }

                $response->assertSee($indicator['url']);
                $this->get($indicator['url'])->assertOk()
                    ->assertViewHas($paginator, fn ($rows): bool => $rows->total() === $indicator['count']);
            }
        }
    }

    public function test_missing_company_has_no_operational_counts_and_empty_company_has_zero(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $role = Role::whereSlug(Role::CLIENTE)->firstOrFail();
        $unassigned = User::factory()->withRole($role)->create(['client_id' => null]);
        $assigned = User::factory()->withRole($role)->for(Client::factory())->create();

        $this->actingAs($unassigned)->get(route('dashboard'))->assertOk()
            ->assertViewHas('todayIndicators', [])->assertSee('Los indicadores operativos no están disponibles');
        $this->actingAs($assigned)->get(route('dashboard'))->assertOk()
            ->assertViewHas('todayIndicators', fn (array $indicators): bool => array_column($indicators, 'count') === [0, 0, 0, 0, 0, null]);
    }

    private function prepare(Client $company, string $status, ?Carbon $confirmedAt, int $pallets): void
    {
        $order = MerchandiseRequest::factory()->for($company)->create(['status' => $status]);
        $dispatch = GoodsDispatch::factory()->for($company)->create([
            'merchandise_request_id' => $order->id, 'status' => GoodsDispatch::STATUS_PREPARING,
        ]);
        GoodsDispatchLine::factory()->for($dispatch, 'dispatch')->create(['confirmed_at' => $confirmedAt, 'loaded_pallets' => $pallets]);
    }
}
