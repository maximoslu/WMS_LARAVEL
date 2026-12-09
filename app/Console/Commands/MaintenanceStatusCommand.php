<?php

namespace App\Console\Commands;

use App\Models\BackupExport;
use App\Services\Backups\BackupService;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MaintenanceStatusCommand extends Command
{
    protected $signature = 'wms:maintenance:status';

    protected $description = 'Consulta versiones, migraciones, colas y copias sin modificar datos ni mostrar secretos.';

    public function handle(Migrator $migrator, BackupService $backups): int
    {
        try {
            $connection = DB::connection();
            $driver = $connection->getDriverName();
            $version = match ($driver) {
                'mysql', 'mariadb' => $connection->selectOne('SELECT VERSION() AS version')->version,
                'sqlite' => $connection->selectOne('SELECT sqlite_version() AS version')->version,
                default => null,
            };
            $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
            $ran = $migrator->getRepository()->getRan();
            $exports = [];

            foreach ([BackupExport::TYPE_DATABASE, BackupExport::TYPE_FULL_SYSTEM] as $type) {
                $query = BackupExport::query()->where('type', $type)->orderByDesc('id');
                $exports[$type] = [
                    'latest_attempt' => $this->backupSummary((clone $query)->first(), $backups),
                    'latest_completed' => $this->backupSummary((clone $query)->where('status', BackupExport::STATUS_COMPLETED)->first(), $backups),
                ];
            }

            $failedDriver = config('queue.failed.driver');
            $this->line(json_encode([
                'checks_completed' => true,
                'checked_at' => now()->toIso8601String(),
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'environment' => app()->environment(),
                'debug' => (bool) config('app.debug'),
                'maintenance_mode' => app()->isDownForMaintenance(),
                'database' => ['driver' => $driver, 'version' => $version],
                'migrations' => [
                    'applied_count' => count($ran),
                    'pending' => array_values(array_diff(array_keys($files), $ran)),
                ],
                'queue' => [
                    'default' => config('queue.default'),
                    'database_jobs' => DB::connection(config('queue.connections.database.connection'))
                        ->table(config('queue.connections.database.table', 'jobs'))->count(),
                    'failed_driver' => $failedDriver,
                    'failed_jobs' => in_array($failedDriver, ['database', 'database-uuids'], true)
                        ? DB::connection(config('queue.failed.database'))->table(config('queue.failed.table', 'failed_jobs'))->count()
                        : null,
                ],
                'backup_exports' => $exports,
                'sensitive_database_dump_enabled' => (bool) config('wms.backups.allow_sensitive_database_dump', false),
                'recovery_note' => 'Export metadata and file existence do not verify integral recovery or an off-server copy.',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            // Database/storage exception messages can contain credentials or private paths.
            $this->line(json_encode([
                'checks_completed' => false,
                'error' => 'Maintenance checks could not complete; investigate privately.',
                'exception_type' => $exception::class,
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::FAILURE;
        }
    }

    private function backupSummary(?BackupExport $backup, BackupService $backups): ?array
    {
        if ($backup === null) {
            return null;
        }

        $safeLocalPath = $backup->disk === config('wms.backups.disk', 'local')
            && $backups->isSafeBackupPath((string) $backup->path);

        return [
            'id' => $backup->id,
            'status' => $backup->status,
            'finished_at' => $backup->finished_at?->toIso8601String(),
            'size_bytes' => $backup->size_bytes,
            'file_exists' => $safeLocalPath ? Storage::disk($backup->disk)->exists($backup->path) : null,
            'format' => $backup->metadata['format'] ?? null,
            'sensitive_columns_redacted' => $backup->metadata['sensitive_columns_redacted'] ?? null,
            'contains_env' => $backup->metadata['contains_env'] ?? null,
        ];
    }
}
