<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement("SET LOCAL statement_timeout = '120s'");
        }

        Schema::table('attendees', function (Blueprint $table): void {
            $table->index(
                ['event_id', 'created_at', 'id'],
                'attendees_event_created_id_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('attendees', function (Blueprint $table): void {
            $table->dropIndex(
                'attendees_event_created_id_idx'
            );
        });
    }
};
