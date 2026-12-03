<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_certificate_distribution_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_certificate_id')->constrained()->restrictOnDelete();
            $table->string('channel', 10);
            $table->timestamp('activation');
            $table->timestamp('checked_at');
            $table->string('status', 20);
            $table->unique(['event_certificate_id', 'channel'], 'certificate_distribution_attempt_unique');
            $table->index('checked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_certificate_distribution_attempts');
    }
};
