<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_payment_settings', function (Blueprint $table): void {
            $table->string('registration_pricing_mode', 20)->default('fixed');
        });

        Schema::table('attendee_categories', function (Blueprint $table): void {
            // Null inherits the event fee; zero explicitly means complimentary.
            $table->decimal('registration_fee_override', 14, 2)->nullable();
        });

        Schema::table('attendees', function (Blueprint $table): void {
            // Null means legacy/unquoted; zero is a deliberately frozen free price.
            $table->decimal('registration_fee_snapshot', 14, 2)->nullable();
            $table->string('registration_currency_snapshot', 3)->nullable();
            $table->timestamp('registration_price_locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendees', function (Blueprint $table): void {
            $table->dropColumn(['registration_fee_snapshot', 'registration_currency_snapshot', 'registration_price_locked_at']);
        });
        Schema::table('attendee_categories', function (Blueprint $table): void {
            $table->dropColumn('registration_fee_override');
        });
        Schema::table('event_payment_settings', function (Blueprint $table): void {
            $table->dropColumn('registration_pricing_mode');
        });
    }
};
