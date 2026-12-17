<?php

namespace Tests\Integration;

use App\Models\Client;
use App\Models\GoodsReceipt;
use App\Models\User;
use App\Services\DailyOperations\LogisticsBilling;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LogisticsBillingConcurrencyTest extends TestCase
{
    public function test_two_connections_reconcile_and_add_the_same_operation_only_once(): void
    {
        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'wms_billing_h2_race'
            || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33694
            || config('database.connections.mysql.url')) {
            $this->markTestSkipped('Necesita el esquema exclusivo y ficticio de concurrencia U09.');
        }

        $client = Client::factory()->create();
        $user = User::factory()->create();
        $month = '2026-11-01';
        $receipt = GoodsReceipt::factory()->for($client)->create(['received_at' => $month, 'status' => GoodsReceipt::STATUS_CONFIRMED]);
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
            $this->assertSame(['receipt:'.$receipt->id, 'extra:'.$key],
                DB::table('billing_operations')->where('billing_period_id', $period->id)->orderBy('id')->pluck('source_key')->all());
            $this->assertSame(1, DB::table('audit_logs')->where('client_id', $client->id)->where('event', 'billing.extra_added')->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $worker->stop();
        }
    }
}
