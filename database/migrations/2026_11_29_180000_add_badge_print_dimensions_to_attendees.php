<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('attendees', function (Blueprint $table) {
            $table->decimal('badge_print_width_mm', 8, 3)->nullable();
            $table->decimal('badge_print_height_mm', 8, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendees', function (Blueprint $table) {
            $table->dropColumn(['badge_print_width_mm', 'badge_print_height_mm']);
        });
    }
};
