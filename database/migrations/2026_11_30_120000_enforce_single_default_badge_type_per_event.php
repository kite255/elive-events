<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new \RuntimeException('Badge default uniqueness requires PostgreSQL or SQLite.');
        }

        $duplicates = DB::table('badge_types')
            ->where('is_default', true)
            ->groupBy('event_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('event_id');

        if ($duplicates->isNotEmpty()) {
            throw new \RuntimeException('Resolve multiple default badge types for event IDs: '.$duplicates->implode(', '));
        }

        DB::statement('CREATE UNIQUE INDEX badge_types_one_default_per_event ON badge_types (event_id) WHERE is_default = TRUE');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS badge_types_one_default_per_event');
    }
};
