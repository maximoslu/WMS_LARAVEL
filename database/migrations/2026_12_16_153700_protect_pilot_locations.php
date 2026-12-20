<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MESSAGE = 'WMS_PILOT_LOCATION_PROTECTED';

    public function up(): void
    {
        $mysql = DB::getDriverName() === 'mysql';
        if (! $mysql && DB::getDriverName() !== 'sqlite') {
            throw new LogicException('La protección piloto requiere SQLite o MySQL.');
        }

        Schema::create('pilot_protected_locations', function (Blueprint $table): void {
            $table->foreignId('location_id')->primary()->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->boolean('product_units_reconciled')->default(false);
        });
        Schema::create('pilot_replenishment_routes', function (Blueprint $table): void {
            $table->foreignId('waiting_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignId('destination_location_id')->constrained('pilot_protected_locations', 'location_id', 'pilot_replenishment_destination_fk')->restrictOnDelete();
            $table->primary(['waiting_location_id', 'destination_location_id']);
        });
        Schema::create('pilot_guided_moves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operational_task_step_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('stock_pallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('origin_location_id')->nullable()->constrained('pilot_protected_locations', 'location_id')->restrictOnDelete();
            $table->foreignId('waiting_location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->foreignId('destination_location_id')->constrained('pilot_protected_locations', 'location_id')->restrictOnDelete();
            $table->unsignedInteger('expected_units');
            $table->string('destination_type', 80);
            $table->unsignedBigInteger('writer_connection')->nullable();
            $table->uuid('operation_key')->nullable()->unique();
            $table->char('confirmed_assignment_hash', 64)->nullable();
            $table->foreignId('inventory_movement_id')->nullable()->constrained()->restrictOnDelete();
        });

        foreach ($this->rules($mysql) as [$table, $event, $condition]) {
            $name = $this->triggerName($table, $event);
            $sql = $mysql
                ? "CREATE TRIGGER $name BEFORE $event ON $table FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '".self::MESSAGE."'; END IF; END"
                : "CREATE TRIGGER $name BEFORE $event ON $table FOR EACH ROW WHEN $condition BEGIN SELECT RAISE(ABORT, '".self::MESSAGE."'); END";
            DB::unprepared($sql);
        }
    }

    public function down(): void
    {
        if (DB::table('pilot_protected_locations')->exists()) {
            throw new LogicException('Debe retirarse el perímetro activo mediante un procedimiento autorizado antes de revertir la migración.');
        }

        foreach ($this->rules(DB::getDriverName() === 'mysql') as [$table, $event]) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$this->triggerName($table, $event));
        }

        Schema::dropIfExists('pilot_guided_moves');
        Schema::dropIfExists('pilot_replenishment_routes');
        Schema::dropIfExists('pilot_protected_locations');
    }

    private function triggerName(string $table, string $event): string
    {
        return 'pilot_'.$table.'_'.strtolower($event);
    }

    public function rules(bool $mysql, bool $retirement = false): array
    {
        $connectionId = $mysql ? 'CONNECTION_ID()' : '0';
        $same = $mysql ? '<=>' : 'IS';
        $fixed = array_diff(Schema::getColumnListing('stock_pallets'), ['location_id', 'location_text', 'updated_at']);
        $unchanged = implode(' AND ', array_map(fn (string $column): string => "OLD.$column $same NEW.$column", $fixed));
        $guards = $retirement ? 'pilot_location_write_guards' : 'pilot_protected_locations';
        $active = $retirement ? 'pilot_active_locations' : 'pilot_protected_locations';
        $activePermit = $retirement ? "AND EXISTS (SELECT 1 FROM $active pa WHERE pa.location_id = g.destination_location_id)
            AND (g.origin_location_id IS NULL OR EXISTS (SELECT 1 FROM $active pa WHERE pa.location_id = g.origin_location_id))" : '';
        $held = fn (string $ids): string => "EXISTS (SELECT 1 FROM pilot_guided_moves h
            WHERE h.stock_pallet_id IN ($ids) AND h.waiting_location_id IS NOT NULL AND h.inventory_movement_id IS NULL)";
        $permittedMove = "EXISTS (SELECT 1 FROM pilot_guided_moves g JOIN locations d ON d.id = g.destination_location_id
            WHERE g.stock_pallet_id = OLD.id AND (
                (g.waiting_location_id IS NULL AND g.origin_location_id = OLD.location_id)
                OR (g.origin_location_id IS NULL AND g.waiting_location_id = OLD.location_id
                    AND EXISTS (SELECT 1 FROM pilot_replenishment_routes r
                        JOIN $active p ON p.location_id = r.destination_location_id
                        JOIN locations w ON w.id = r.waiting_location_id
                        WHERE r.waiting_location_id = OLD.location_id AND r.destination_location_id = NEW.location_id
                        AND p.client_id = OLD.client_id AND p.warehouse_id = w.warehouse_id
                        AND p.product_units_reconciled = 1 AND w.active = 1
                        AND NOT EXISTS (SELECT 1 FROM pilot_protected_locations wp WHERE wp.location_id = w.id))))
            AND g.destination_location_id = NEW.location_id AND g.writer_connection = $connectionId
            AND g.inventory_movement_id IS NULL AND g.operation_key IS NOT NULL AND NEW.location_text = d.code
            AND $unchanged $activePermit)";
        $protected = fn (string $ids): string => "EXISTS (SELECT 1 FROM $guards p WHERE p.location_id IN ($ids))";
        $protectedBatch = fn (string $ids): string => "(EXISTS (SELECT 1 FROM stock_pallets s
            JOIN $guards p ON p.location_id = s.location_id WHERE s.id IN ($ids)) OR ".$held($ids).')';

        // SQLite REPLACE can skip a DELETE trigger. Reject replacement of a protected existing PK at INSERT.
        $stockInsert = $protected('NEW.location_id').($mysql ? '' : ' OR '.$protectedBatch('NEW.id'));
        $rules = [
            ['pilot_protected_locations', 'INSERT', 'EXISTS (SELECT 1 FROM pilot_protected_locations p WHERE p.location_id = NEW.location_id)
                OR NOT EXISTS (SELECT 1 FROM locations l JOIN warehouses w ON w.id = l.warehouse_id
                    JOIN clients c ON c.id = w.client_id WHERE l.id = NEW.location_id AND l.active = 1 AND w.active = 1 AND c.active = 1
                    AND l.warehouse_id = NEW.warehouse_id AND c.id = NEW.client_id)'],
            ['pilot_protected_locations', 'UPDATE', '1 = 1'],
            ['pilot_protected_locations', 'DELETE', '1 = 1'],
            ['stock_pallets', 'INSERT', $stockInsert],
            ['stock_pallets', 'UPDATE', '('.$protected('OLD.location_id, NEW.location_id').' OR '.$held('OLD.id').") AND NOT ($permittedMove)"],
            ['stock_pallets', 'DELETE', $protected('OLD.location_id').' OR '.$held('OLD.id')],
        ];

        foreach (['logistic_units', 'stock_serials'] as $table) {
            $insert = $protectedBatch('NEW.stock_pallet_id');
            if (! $mysql) {
                $insert .= " OR EXISTS (SELECT 1 FROM $table previous WHERE previous.id = NEW.id
                    AND ".$protectedBatch('previous.stock_pallet_id').')';
            }
            $rules[] = [$table, 'INSERT', $insert];
            $rules[] = [$table, 'UPDATE', $protectedBatch('OLD.stock_pallet_id, NEW.stock_pallet_id')];
            $rules[] = [$table, 'DELETE', $protectedBatch('OLD.stock_pallet_id')];
        }

        $protectedParents = [
            'locations' => ['location_id', ['id', 'warehouse_id', 'code', 'active']],
            'warehouses' => ['warehouse_id', ['id', 'client_id', 'code', 'active']],
            'clients' => ['client_id', ['id', 'code', 'active']],
        ];
        foreach ($protectedParents as $table => [$column, $fields]) {
            $member = "EXISTS (SELECT 1 FROM $guards p WHERE p.$column = OLD.id)";
            $stable = implode(' AND ', array_map(fn (string $field): string => "OLD.$field $same NEW.$field", $fields));
            $rules[] = [$table, 'UPDATE', "$member AND NOT ($stable)"];
            $rules[] = [$table, 'DELETE', $member];
        }

        foreach (['INSERT' => 'NEW.location_id', 'UPDATE' => 'OLD.location_id, NEW.location_id', 'DELETE' => 'OLD.location_id'] as $event => $ids) {
            $rules[] = ['location_capacity_settings', $event, $protected($ids)];
        }

        // MySQL does not execute child triggers during foreign-key cascades.
        $rules[] = ['items', 'DELETE', "EXISTS (SELECT 1 FROM stock_pallets s JOIN $guards p
            ON p.location_id = s.location_id WHERE s.item_id = OLD.id)"];
        $rules[] = ['items', 'UPDATE', "EXISTS (SELECT 1 FROM stock_pallets s JOIN $guards p
            ON p.location_id = s.location_id WHERE s.item_id = OLD.id) AND NOT (".implode(' AND ', array_map(
            fn (string $column): string => "OLD.$column $same NEW.$column",
            ['id', 'client_id', 'active', 'status', 'stock_category', 'catalog', 'default_location_id', 'merchandise_management_mode', 'units_per_pallet'],
        )).')'];

        return $rules;
    }
};
