<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_certificate_distribution_attempts', function (Blueprint $table): void {
            $table->string('reason_code', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_certificate_distribution_attempts', function (Blueprint $table): void {
            $table->dropColumn('reason_code');
        });
    }
};
