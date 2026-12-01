<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->uuid('submission_token')
                ->nullable()
                ->after('id');
            $table->unique(
                ['created_by', 'submission_token'],
                'goods_receipts_creator_submission_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table): void {
            $table->dropUnique('goods_receipts_creator_submission_unique');
            $table->dropColumn('submission_token');
        });
    }
};
