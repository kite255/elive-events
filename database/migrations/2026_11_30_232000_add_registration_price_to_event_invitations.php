<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('event_invitations', function (Blueprint $table) {
            $table->decimal('registration_fee_snapshot', 14, 2)->nullable();
            $table->string('registration_currency_snapshot', 3)->nullable();
            $table->timestamp('registration_price_locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_invitations', function (Blueprint $table) {
            $table->dropColumn(['registration_fee_snapshot', 'registration_currency_snapshot', 'registration_price_locked_at']);
        });
    }
};
