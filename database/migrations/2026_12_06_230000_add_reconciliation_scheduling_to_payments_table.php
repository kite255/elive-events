<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->timestamp('last_reconciled_at')->nullable();
            $table->timestamp('next_reconcile_at')->nullable();

            $table->unsignedBigInteger('reconciliation_attempts')
                ->default(0);

            $table->timestamp('reconciliation_review_required_at')
                ->nullable();

            $table->index(
                ['status', 'next_reconcile_at', 'id'],
                'payments_reconciliation_due_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_reconciliation_due_idx');

            $table->dropColumn([
                'last_reconciled_at',
                'next_reconcile_at',
                'reconciliation_attempts',
                'reconciliation_review_required_at',
            ]);
        });
    }
};
