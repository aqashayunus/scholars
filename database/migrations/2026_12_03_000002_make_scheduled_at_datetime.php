<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * live_classes.scheduled_at and teaching_gigs.scheduled_at were NOT NULL
 * TIMESTAMP columns, each the first TIMESTAMP in its table. On MySQL/MariaDB
 * without explicit_defaults_for_timestamp that column silently gets
 * ON UPDATE CURRENT_TIMESTAMP, so any UPDATE that doesn't set it (the Calendar
 * sync writing google_synced_at, a cancel, a meeting link change) moved the
 * class to "now". Seen on prod 2026-12-03: a second Sync now moved Saturday's
 * trial classes to today. DATETIME has no auto-update. SQLite (tests) has no
 * such behaviour, so only MySQL changes.
 */
return new class extends Migration
{
    private const COLUMNS = ['live_classes', 'teaching_gigs'];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach (self::COLUMNS as $table) {
            if (Schema::hasTable($table)) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `scheduled_at` DATETIME NOT NULL");
            }
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach (self::COLUMNS as $table) {
            if (Schema::hasTable($table)) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `scheduled_at` TIMESTAMP NOT NULL");
            }
        }
    }
};
