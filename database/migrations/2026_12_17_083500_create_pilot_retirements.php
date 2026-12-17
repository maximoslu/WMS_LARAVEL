<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pilot_retirements')) {
            Schema::create('pilot_retirements', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('client_id');
                $table->unsignedBigInteger('warehouse_id');
                $table->foreign(['client_id', 'warehouse_id'], 'pilot_retirement_closure_fk')
                    ->references(['client_id', 'warehouse_id'])->on('putaway_pilot_closures')->restrictOnDelete();
                $table->string('state', 24);
                $table->unsignedInteger('version');
                $table->json('scope');
                $table->unsignedBigInteger('count_event_id')->nullable();
                $table->unsignedBigInteger('review_event_id')->nullable();
                $table->unsignedBigInteger('approval_event_id')->nullable();
                $table->timestamp('retired_at')->nullable();
                $table->timestamp('reopened_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('pilot_retirement_locations')) {
            Schema::create('pilot_retirement_locations', function (Blueprint $table): void {
                $table->foreignId('pilot_retirement_id')->constrained()->restrictOnDelete();
                $table->foreignId('location_id')->constrained('pilot_protected_locations', 'location_id')->restrictOnDelete();
                $table->primary(['pilot_retirement_id', 'location_id'], 'pilot_retirement_locations_pk');
            });
        }
        if (! Schema::hasTable('pilot_retirement_events')) {
            Schema::create('pilot_retirement_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pilot_retirement_id')->constrained()->restrictOnDelete();
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
                $table->uuid('operation_key')->unique();
                $table->string('action', 24);
                $table->char('fingerprint', 64);
                $table->json('evidence');
                $table->json('result');
                $table->timestamp('created_at');
            });
        }

        foreach (['pilot_active_locations' => 'retired_at', 'pilot_location_write_guards' => 'reopened_at'] as $view => $transition) {
            if ($this->objectMissing('view', $view)) {
                DB::statement("CREATE VIEW $view AS SELECT p.* FROM pilot_protected_locations p WHERE NOT EXISTS (
                    SELECT 1 FROM pilot_retirement_locations l JOIN pilot_retirements r ON r.id = l.pilot_retirement_id
                    WHERE l.location_id = p.location_id AND r.client_id = p.client_id AND r.warehouse_id = p.warehouse_id
                    AND r.$transition IS NOT NULL)");
            }
        }

        $this->replaceTriggers(retirement: true);
    }

    public function down(): void
    {
        if (DB::table('pilot_retirements')->exists()) {
            throw new LogicException('La reversión requiere conservar el expediente y sus comprobantes de retirada.');
        }

        $this->replaceTriggers(retirement: false);
        DB::statement('DROP VIEW IF EXISTS pilot_location_write_guards');
        DB::statement('DROP VIEW IF EXISTS pilot_active_locations');
        Schema::dropIfExists('pilot_retirement_events');
        Schema::dropIfExists('pilot_retirement_locations');
        Schema::dropIfExists('pilot_retirements');
    }

    private function replaceTriggers(bool $retirement): void
    {
        $mysql = DB::getDriverName() === 'mysql';
        $previous = require __DIR__.'/2026_12_16_153700_protect_pilot_locations.php';
        $installed = [];
        foreach ($previous->rules($mysql, $retirement) as [$table, $event, $condition]) {
            if ($table === 'pilot_protected_locations') {
                continue;
            }
            $suffix = $table.'_'.strtolower($event);
            $name = ($retirement ? 'pilot_v2_' : 'pilot_').$suffix;
            if ($this->objectMissing('trigger', $name)) {
                $sql = $mysql
                    ? "CREATE TRIGGER $name BEFORE $event ON $table FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'WMS_PILOT_LOCATION_PROTECTED'; END IF; END"
                    : "CREATE TRIGGER $name BEFORE $event ON $table FOR EACH ROW WHEN $condition BEGIN SELECT RAISE(ABORT, 'WMS_PILOT_LOCATION_PROTECTED'); END";
                DB::unprepared($sql);
            }
            $installed[] = ($retirement ? 'pilot_' : 'pilot_v2_').$suffix;
        }

        // MySQL commits DDL. Keep the old guard until every new guard is installed.
        foreach ($installed as $old) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$old);
        }
    }

    private function objectMissing(string $type, string $name): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            return ! DB::table('sqlite_master')->where('type', $type)->where('name', $name)->exists();
        }

        $database = DB::connection()->getDatabaseName();

        return $type === 'view'
            ? ! DB::table('information_schema.VIEWS')->where('TABLE_SCHEMA', $database)->where('TABLE_NAME', $name)->exists()
            : ! DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA', $database)->where('TRIGGER_NAME', $name)->exists();
    }
};
