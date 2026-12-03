<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * live_classes.status was created as ENUM('upcoming','live','completed'), but
 * the app cancels classes with status 'cancelled' (admin Cancel, Calendar
 * sync). MySQL rejected that ("Data truncated for column 'status'"), seen on
 * prod 2026-12-03 when Sync now tried to cancel a class removed from Calendar.
 * SQLite (tests) doesn't enforce the enum, so only MySQL needs the change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE live_classes MODIFY status ENUM('upcoming','live','completed','cancelled') NOT NULL DEFAULT 'upcoming'");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::table('live_classes')->where('status', 'cancelled')->update(['status' => 'completed']);
            DB::statement("ALTER TABLE live_classes MODIFY status ENUM('upcoming','live','completed') NOT NULL DEFAULT 'upcoming'");
        }
    }
};
