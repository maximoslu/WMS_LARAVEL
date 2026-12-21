<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->insertOrIgnore([
            'name' => 'Operario', 'slug' => 'operario', 'level' => 5,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $role = DB::table('roles')->where('slug', 'operario')->lockForUpdate()->first();
            if (! $role) {
                return;
            }

            if (DB::table('users')->where('role_id', $role->id)->exists()) {
                throw new RuntimeException('Hay cuentas de Operario. Conserva el rol y revierte únicamente el código.');
            }

            DB::table('roles')->where('id', $role->id)->delete();
        });
    }
};
