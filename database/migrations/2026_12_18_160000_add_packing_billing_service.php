<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('billing_services')->insert([
            'code' => 'PACKING', 'name' => 'Embalaje', 'source' => 'packing', 'unit' => 'parcel',
        ]);
    }

    public function down(): void
    {
        $service = DB::table('billing_services')->where('code', 'PACKING')->first();
        if ($service === null) {
            return;
        }
        if (DB::table('billing_rates')->where('billing_service_id', $service->id)->exists()
            || DB::table('billing_operations')->where('billing_service_id', $service->id)->exists()) {
            throw new LogicException('Conserva las tarifas y operaciones de packing antes de revertir.');
        }
        DB::table('billing_services')->where('id', $service->id)->delete();
    }
};
