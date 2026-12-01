<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links a class session to the Google Calendar event (one occurrence of it)
 * that created it, for the Calendar → Scholars sync (google:sync-calendar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->string('google_event_id')->nullable()->unique()->after('meeting_url');
            $table->timestamp('google_synced_at')->nullable()->after('google_event_id');
        });
    }

    public function down(): void
    {
        Schema::table('live_classes', function (Blueprint $table) {
            $table->dropUnique(['google_event_id']);
            $table->dropColumn(['google_event_id', 'google_synced_at']);
        });
    }
};
