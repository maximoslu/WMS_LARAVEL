<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\DailyOperations\BillingAdjustments;
use App\Services\DailyOperations\LogisticsBilling;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class BillingExchangeContractTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n% Documento ficticio OM-002\n%%EOF";

    private User $admin;

    private LogisticsBilling $billing;

    private object $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2027, 1, 3));
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->withRole(Role::query()->where('slug', Role::ADMINISTRACION)->sole())->create();
        $this->billing = app(LogisticsBilling::class);
        DB::table('billing_services')->insert([
            'code' => 'OM002-INTERCAMBIO', 'name' => 'Servicio ficticio para intercambio', 'source' => 'extra', 'unit' => 'service',
        ]);
        $this->service = DB::table('billing_services')->where('code', 'OM002-INTERCAMBIO')->sole();
    }

    public function test_reconciliation_checks_scope_amounts_schema_and_pdf_before_recording_a_document_once(): void
    {
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $otherAdmin = User::factory()->for($other)->withRole($this->admin->role)->create();
        $warehouseUser = User::factory()->withRole(Role::query()->where('slug', Role::ALMACEN)->sole())->create();
        $november = ['client_id' => $client->id, 'month' => '2026-11'];
        $december = ['client_id' => $client->id, 'month' => '2026-12'];
        $otherNovember = ['client_id' => $other->id, 'month' => '2026-11'];

        $this->settle($client, '2026-11-01');
        $this->settle($client, '2026-12-01');
        $this->settle($other, '2026-11-01');

        $this->actingAs($this->admin);
        $export = $this->export($november);
        $otherExport = $this->export($otherNovember);
        $nextExport = $this->export($december);
        $this->assertSame('maximo.billing-settlement.v1', $export['format']);
        $this->assertSame('EUR', $export['currency']);
        $this->assertSame(1000, $export['net_cents']);
        $this->assertSame(1000, array_sum(array_column($export['lines'], 'net_cents')));
        $this->assertSame($export['exchange_id'], $this->export($november)['exchange_id']);
        $this->assertNotSame($export['exchange_id'], $nextExport['exchange_id']);
        $this->assertNotSame($export['exchange_id'], $otherExport['exchange_id']);

        $response = $this->response($export, 'DOC-01');
        $this->actingAs($warehouseUser);
        $this->upload($november, $response)->assertForbidden();
        $this->actingAs($otherAdmin);
        $this->upload($november, $response)->assertNotFound();
        $this->upload($otherNovember, $response)->assertUnprocessable()->assertJsonValidationErrors('exchange_id');

        $this->actingAs($this->admin);
        $this->upload($december, $response)->assertUnprocessable()->assertJsonValidationErrors('exchange_id');
        $this->upload($november, ['format' => 'external.unknown.v2', 'currency' => 'USD'] + $response)
            ->assertUnprocessable()->assertJsonValidationErrors(['format', 'currency']);
        $this->upload($november, ['net_cents' => '1000'] + $response)->assertUnprocessable()->assertJsonValidationErrors('net_cents');
        $this->upload($november, ['net_cents' => 1000.0] + $response)->assertUnprocessable()->assertJsonValidationErrors('net_cents');
        $this->upload($november, ['total_cents' => 1211] + $response)->assertUnprocessable()->assertJsonValidationErrors('net_cents');
        $this->upload($november, ['paid_cents' => 1211] + $response)->assertUnprocessable()->assertJsonValidationErrors('net_cents');
        $this->assertDatabaseCount('billing_external_documents', 0);
        $this->assertSame(0, AuditLog::query()->where('event', 'billing.external_reconciled')->count());

        $this->upload($november, $response)->assertRedirect();
        $this->upload($november, $response)->assertRedirect();
        $this->upload($november, $response, "%PDF-1.4\n% Fichero diferente\n%%EOF")->assertConflict();
        $this->upload($december, ['exchange_id' => $nextExport['exchange_id']] + $response)->assertConflict();
        $this->assertDatabaseCount('billing_external_documents', 1);
        $document = DB::table('billing_external_documents')->sole();
        $this->assertNull($document->shared_at);
        $this->assertSame(hash('sha256', self::PDF), $document->pdf_hash);
        $this->assertSame(1, AuditLog::query()->where('event', 'billing.external_reconciled')->count());
        $this->assertSame(1000, $this->billing->preview($client, '2026-11-01')['total']);
    }

    public function test_negative_settlement_requires_the_prior_document_in_the_same_client_and_replays_idempotently(): void
    {
        $client = Client::factory()->create();
        $other = Client::factory()->create();
        $this->actingAs($this->admin);
        $november = ['client_id' => $client->id, 'month' => '2026-11'];
        $otherNovember = ['client_id' => $other->id, 'month' => '2026-11'];
        $december = ['client_id' => $client->id, 'month' => '2026-12'];

        $original = $this->settle($client, '2026-11-01');
        $this->settle($other, '2026-11-01');
        $this->upload($november, $this->response($this->export($november), 'DOC-01'))->assertRedirect();
        $this->upload($otherNovember, $this->response($this->export($otherNovember), 'DOC-02'))->assertRedirect();

        $linked = DB::table('billing_external_documents')->where('client_id', $client->id)->sole();
        $foreign = DB::table('billing_external_documents')->where('client_id', $other->id)->sole();
        $adjustment = [
            'operation_id' => $original['rows'][0]['id'], 'expected_cents' => 1000, 'quantity' => '0',
            'operation_key' => (string) Str::uuid(), 'reason' => 'Rectificación ficticia, anulación completa de un cargo de laboratorio',
        ];
        app(BillingAdjustments::class)->register($client, '2026-12-01', $adjustment, $this->admin);
        $snapshot = $this->billing->preview($client, '2026-12-01');
        $this->assertSame(-1000, $snapshot['total']);
        $this->billing->close($client, '2026-12-01', $snapshot['review_key'], 'Rectificativa de laboratorio', $this->admin);
        $export = $this->export($december);
        $this->assertSame(-1000, $export['net_cents']);
        $this->assertSame(-1000, $export['lines'][0]['net_cents']);
        $this->assertNull($export['lines'][0]['unit_price_1e4']);
        $response = $this->response($export, 'DOC-03');

        $this->upload($december, $response)->assertUnprocessable()->assertJsonValidationErrors('rectifies');
        $this->upload($december, $response + ['rectifies' => $foreign->public_id])->assertNotFound();
        $this->upload($december, ['tax_cents' => 210, 'total_cents' => -790] + $response + ['rectifies' => $linked->public_id])
            ->assertUnprocessable()->assertJsonValidationErrors('net_cents');
        $this->assertDatabaseCount('billing_external_documents', 2);
        $response['rectifies'] = $linked->public_id;
        $this->upload($december, $response)->assertRedirect();
        $this->upload($december, $response)->assertRedirect();

        $credit = DB::table('billing_external_documents')->where('external_key', 'DOC-03')->sole();
        $this->assertSame((int) $linked->id, (int) $credit->rectifies_id);
        $this->assertSame(-1210, (int) $credit->total_cents);
        $this->assertSame(0, (int) $credit->paid_cents);
        $this->assertNull($credit->shared_at);
        $this->assertDatabaseCount('billing_external_documents', 3);
        $this->assertSame(1000, $this->billing->preview($client, '2026-11-01')['total']);
    }

    private function settle(Client $client, string $month): array
    {
        $this->billing->addRate($client, $this->service, [
            'valid_from' => $month, 'unit' => 'service', 'price' => '10', 'minimum' => '0', 'round_step' => '1', 'surcharge' => '0',
        ], $this->admin);
        $this->billing->addExtra($client, $this->service, [
            'performed_on' => $month, 'operation_key' => (string) Str::uuid(), 'quantity' => '1',
            'reference' => 'Parte OM-002', 'evidence' => 'Evidencia ficticia de intercambio contable',
        ], $this->admin);
        $snapshot = $this->billing->preview($client, $month);
        $this->billing->close($client, $month, $snapshot['review_key'], 'Preliquidación ficticia de intercambio', $this->admin);

        return $snapshot;
    }

    private function export(array $scope): array
    {
        $response = $this->get(route('logistics-billing.exchange', $scope))->assertOk()->assertHeader('Content-Type', 'application/json');

        return json_decode($response->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function response(array $export, string $key): array
    {
        $net = $export['net_cents'];
        $tax = $net < 0 ? -210 : 210;

        return [
            'format' => $export['response_format'], 'exchange_id' => $export['exchange_id'], 'currency' => 'EUR',
            'issuer' => 'Sistema de ensayo', 'external_key' => $key, 'series' => 'LAB', 'number' => $key,
            'issued_on' => '2027-01-02', 'net_cents' => $net, 'tax_cents' => $tax, 'total_cents' => $net + $tax, 'paid_cents' => 0,
        ];
    }

    private function upload(array $scope, array $response, string $pdf = self::PDF): TestResponse
    {
        return $this->withHeader('Accept', 'application/json')->post(route('logistics-billing.exchange.import'), $scope + [
            'response' => UploadedFile::fake()->createWithContent('respuesta.json', json_encode($response, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)),
            'pdf' => UploadedFile::fake()->createWithContent('factura-ensayo.pdf', $pdf),
        ]);
    }
}
