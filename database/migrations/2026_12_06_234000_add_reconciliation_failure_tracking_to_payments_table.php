<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedInteger(
                'reconciliation_consecutive_failures'
            )->default(0);

            $table->timestamp(
                'last_reconciliation_failed_at'
            )->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn([
                'reconciliation_consecutive_failures',
                'last_reconciliation_failed_at',
            ]);
        });
    }
};
