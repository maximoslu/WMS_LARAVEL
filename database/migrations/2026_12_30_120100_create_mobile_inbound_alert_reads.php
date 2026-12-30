<?php

use App\Support\Mobile\MobileLabBoundary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $inMemoryTest = app()->environment('testing')
            && config('database.default') === 'sqlite'
            && config('database.connections.sqlite.database') === ':memory:'
            && blank(config('database.connections.sqlite.url'));

        if (! $inMemoryTest && ! MobileLabBoundary::hasMarkedSchema()) {
            throw new RuntimeException('Las lecturas de avisos móviles requieren el MySQL de laboratorio identificado.');
        }

        Schema::create('mobile_inbound_alert_reads', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inbound_notice_alert_id')->constrained()->cascadeOnDelete();
            $table->char('generation', 64);
            $table->timestamp('read_at');
            $table->primary(['user_id', 'inbound_notice_alert_id'], 'mobile_inbound_alert_read_identity');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('La constancia de lectura de avisos se conserva en el laboratorio.');
    }
};
