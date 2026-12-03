<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_certificate_settings', function (Blueprint $table): void {
            $table->string('distribution_mode', 20)->default('manual');
            $table->boolean('distribution_email')->default(false);
            $table->boolean('distribution_sms')->default(false);
            $table->timestamp('distribution_scheduled_at')->nullable();
            $table->timestamp('distribution_enabled_at')->nullable();
            $table->foreignId('distribution_actor_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('event_certificate_settings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('distribution_actor_id');
            $table->dropColumn(['distribution_mode', 'distribution_email', 'distribution_sms', 'distribution_scheduled_at', 'distribution_enabled_at']);
        });
    }
};
