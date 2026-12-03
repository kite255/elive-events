<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_certificate_deliveries', function (Blueprint $table): void {
            $table->timestamp('delivery_report_checked_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('undelivered_at')->nullable();
            $table->unsignedInteger('delivery_report_attempts')->default(0);
            $table->index(['channel', 'status', 'delivery_report_checked_at'], 'certificate_delivery_poll_index');
        });
    }

    public function down(): void
    {
        Schema::table('event_certificate_deliveries', function (Blueprint $table): void {
            $table->dropIndex('certificate_delivery_poll_index');
            $table->dropColumn(['delivery_report_checked_at', 'delivered_at', 'undelivered_at', 'delivery_report_attempts']);
        });
    }
};
