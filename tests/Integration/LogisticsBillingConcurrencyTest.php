<?php

namespace Tests\Integration;

use App\Services\DailyOperations\LogisticsBilling;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\LogisticsBillingFixture;
use Tests\TestCase;

class LogisticsBillingConcurrencyTest extends TestCase
{
    public function test_two_connections_reconcile_and_add_the_same_operation_only_once(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! in_array(DB::connection()->getDatabaseName().':'.config('database.connections.mysql.port'), ['wms_billing_h2_race:33694', 'wms_economy_h2:33728'], true)
            || config('database.connections.mysql.host') !== '127.0.0.1'
            || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Necesita el esquema exclusivo y ficticio de concurrencia U09.');
        }

        ['client' => $client, 'admin' => $user, 'receipt' => $receipt] = LogisticsBillingFixture::make();
        $month = '2026-11-01';
        $pack = DB::table('billing_services')->where('code', 'PACKING')->sole();
        $job = DB::table('packing_jobs')->where('client_id', $client->id)->sole();
        app(LogisticsBilling::class)->addRate($client, $pack, [
            'valid_from' => $month, 'unit' => 'parcel', 'price' => '1', 'minimum' => '0', 'round_step' => '1', 'surcharge' => '0',
        ], $user);
        $service = DB::table('billing_services')->insertGetId([
            'code' => 'EXTRA-'.Str::upper(Str::random(10)), 'name' => 'Manipulación de ensayo', 'source' => 'extra', 'unit' => 'hour',
        ]);
        $key = (string) Str::uuid();
        $extra = ['performed_on' => $month, 'operation_key' => $key, 'quantity' => '1,5', 'reference' => 'PARTE-CARRERA', 'evidence' => 'Ensayo concurrente'];
        $worker = new Process([PHP_BINARY, base_path('tests/Support/LogisticsBillingRaceWorker.php'),
            (string) $client->id, (string) $user->id, (string) $service, $key], base_path(), timeout: 22);
        $billing = app(LogisticsBilling::class);

        DB::beginTransaction();
        try {
            $billing->refresh($client, $month, $user);
            $billing->addExtra($client, DB::table('billing_services')->find($service), $extra, $user);
            $worker->start();
            $deadline = microtime(true) + 10;
            do {
                usleep(50_000);
                $blocking = DB::table('performance_schema.data_lock_waits as waits')->join('performance_schema.data_locks as held',
                    'waits.BLOCKING_ENGINE_LOCK_ID', '=', 'held.ENGINE_LOCK_ID')->where('held.OBJECT_NAME', 'clients')->exists();
            } while (! $blocking && $worker->isRunning() && microtime(true) < $deadline);
            $this->assertTrue($blocking, $worker->getErrorOutput());
            DB::commit();

            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('reconciled', $worker->getOutput());
            $period = DB::table('billing_periods')->where('client_id', $client->id)->sole();
            $operations = DB::table('billing_operations')->where('billing_period_id', $period->id)->pluck('source_key');
            $this->assertCount(35, $operations);
            $this->assertSame(1, $operations->filter(fn ($origin) => $origin === 'receipt:'.$receipt->id)->count());
            $this->assertSame(1, $operations->filter(fn ($origin) => $origin === 'packing:'.$job->id)->count());
            $this->assertSame(1, $operations->filter(fn ($origin) => $origin === 'extra:'.$key)->count());
            $this->assertSame(1, DB::table('audit_logs')->where('client_id', $client->id)->where('event', 'billing.extra_added')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }
}
