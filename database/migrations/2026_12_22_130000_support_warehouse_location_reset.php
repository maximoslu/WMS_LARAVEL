<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UNIQUE = 'locations_warehouse_code_catalog_unique';

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE stock_pallets ADD COLUMN unlocated_warehouse_id INTEGER REFERENCES warehouses(id) ON DELETE RESTRICT');
            Schema::table('stock_pallets', fn (Blueprint $table) => $table->index('unlocated_warehouse_id'));
        } else {
            Schema::table('stock_pallets', function (Blueprint $table): void {
                $table->foreignId('unlocated_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            });
        }
        Schema::table('locations', function (Blueprint $table): void {
            $table->unsignedBigInteger('catalog_version')->default(0);
            $table->unique(['warehouse_id', 'code', 'catalog_version'], self::UNIQUE);
        });
        Schema::table('locations', fn (Blueprint $table) => $table->dropUnique(['warehouse_id', 'code']));

        foreach (['insert', 'update'] as $event) {
            $trigger = 'stock_pallets_catalog_'.$event;
            if (DB::getDriverName() === 'mysql') {
                $body = "BEGIN
                    DECLARE catalog BIGINT UNSIGNED DEFAULT 0;
                    IF NEW.location_id IS NOT NULL THEN
                        SELECT catalog_version INTO catalog FROM locations WHERE id = NEW.location_id FOR SHARE;
                        IF catalog <> 0 THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'WMS_LOCATION_RETIRED';
                        END IF;
                    END IF;
                END";
            } else {
                $body = "WHEN EXISTS (SELECT 1 FROM locations WHERE id = NEW.location_id AND catalog_version <> 0)
                    BEGIN SELECT RAISE(ABORT, 'WMS_LOCATION_RETIRED'); END";
            }
            DB::unprepared("CREATE TRIGGER $trigger BEFORE $event ON stock_pallets FOR EACH ROW $body");
        }
    }

    public function down(): void
    {
        if (DB::table('locations')->where('catalog_version', '<>', 0)->exists()
            || DB::table('stock_pallets')->whereNotNull('unlocated_warehouse_id')->exists()) {
            throw new LogicException('Conserva el esquema después de un reinicio de ubicaciones.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS stock_pallets_catalog_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS stock_pallets_catalog_update');
        Schema::table('locations', fn (Blueprint $table) => $table->unique(['warehouse_id', 'code']));
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropUnique(self::UNIQUE);
            $table->dropColumn('catalog_version');
        });
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('stock_pallets', fn (Blueprint $table) => $table->dropIndex(['unlocated_warehouse_id']));
            DB::statement('ALTER TABLE stock_pallets DROP COLUMN unlocated_warehouse_id');
        } else {
            Schema::table('stock_pallets', fn (Blueprint $table) => $table->dropConstrainedForeignId('unlocated_warehouse_id'));
        }
    }
};
