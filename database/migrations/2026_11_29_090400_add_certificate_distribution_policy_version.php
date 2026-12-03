<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_certificate_settings', function (Blueprint $table): void {
            $table->uuid('distribution_version')->nullable();
        });
        Schema::table('event_certificate_deliveries', function (Blueprint $table): void {
            $table->uuid('distribution_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_certificate_deliveries', function (Blueprint $table): void {
            $table->dropColumn('distribution_version');
        });
        Schema::table('event_certificate_settings', function (Blueprint $table): void {
            $table->dropColumn('distribution_version');
        });
    }
};
