<?php

namespace Tests\Feature;

use App\Models\BackupExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaintenanceStatusCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reports_read_only_metadata_without_exposing_secrets_or_job_payloads(): void
    {
        Storage::fake('local');
        config(['app.key' => 'PRIVATE_APP_KEY', 'queue.failed.driver' => 'database-uuids']);
        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => 'PRIVATE_JOB_PAYLOAD', 'attempts' => 0,
            'reserved_at' => null, 'available_at' => time(), 'created_at' => time(),
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => 'test-maintenance-failure', 'connection' => 'database', 'queue' => 'default',
            'payload' => 'PRIVATE_JOB_PAYLOAD', 'exception' => 'PRIVATE_EXCEPTION', 'failed_at' => now(),
        ]);
        Storage::disk('local')->put('backups/test.zip', 'fixture');
        $completed = BackupExport::query()->create([
            'type' => BackupExport::TYPE_FULL_SYSTEM, 'status' => BackupExport::STATUS_COMPLETED,
            'disk' => 'local', 'path' => 'backups/test.zip', 'size_bytes' => 7, 'finished_at' => now(),
            'metadata' => ['format' => 'zip', 'contains_env' => false, 'secret' => 'PRIVATE_METADATA'],
        ]);
        $failed = BackupExport::query()->create([
            'type' => BackupExport::TYPE_FULL_SYSTEM, 'status' => BackupExport::STATUS_FAILED,
            'error_message' => 'PRIVATE_BACKUP_ERROR',
        ]);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->assertSame(0, Artisan::call('wms:maintenance:status'));
        $output = Artisan::output();
        $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

        $this->assertTrue($report['checks_completed']);
        $this->assertSame([], $report['migrations']['pending']);
        $this->assertGreaterThan(0, $report['migrations']['applied_count']);
        $this->assertSame(1, $report['queue']['database_jobs']);
        $this->assertSame(1, $report['queue']['failed_jobs']);
        $this->assertNull($report['backup_exports']['database']['latest_completed']);
        $this->assertSame($failed->id, $report['backup_exports']['full-system']['latest_attempt']['id']);
        $this->assertSame($completed->id, $report['backup_exports']['full-system']['latest_completed']['id']);
        $this->assertTrue($report['backup_exports']['full-system']['latest_completed']['file_exists']);
        $this->assertStringNotContainsString('PRIVATE_', $output);
        $this->assertStringNotContainsString('backups/test.zip', $output);
        foreach ($queries as $sql) {
            $this->assertMatchesRegularExpression('/^\s*(select|pragma)\b/i', $sql);
        }
    }

    public function test_missing_backup_files_are_not_presented_as_recoverable(): void
    {
        Storage::fake('local');
        BackupExport::query()->create([
            'type' => BackupExport::TYPE_DATABASE, 'status' => BackupExport::STATUS_COMPLETED,
            'disk' => 'local', 'path' => 'backups/missing.json.gz',
        ]);

        $this->assertSame(0, Artisan::call('wms:maintenance:status'));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertFalse($report['backup_exports']['database']['latest_completed']['file_exists']);
        $this->assertStringContainsString('do not verify integral recovery', $report['recovery_note']);
    }

    public function test_failures_return_nonzero_without_printing_the_exception_message(): void
    {
        DB::shouldReceive('connection')->once()->andThrow(new \RuntimeException('PRIVATE_DB_PASSWORD'));

        $this->assertSame(1, Artisan::call('wms:maintenance:status'));
        $output = Artisan::output();
        $this->assertFalse(json_decode($output, true, flags: JSON_THROW_ON_ERROR)['checks_completed']);
        $this->assertStringNotContainsString('PRIVATE_DB_PASSWORD', $output);
    }
}
