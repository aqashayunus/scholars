<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clearing or deleting a chat used to soft-delete the messages (and the
 * conversation) for BOTH people, so a teacher or student could wipe a thread
 * from the other person's, the parent's and the admin's view. Now it only
 * hides the chat for the person who did it:
 * - cleared_up_to_id: that person no longer sees messages up to this id.
 * - hidden_at: the chat is out of their list until a newer message arrives.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->unsignedBigInteger('cleared_up_to_id')->nullable()->after('last_read_at');
            $table->dateTime('hidden_at')->nullable()->after('archived_at');
        });
    }

    public function down(): void
    {
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->dropColumn(['cleared_up_to_id', 'hidden_at']);
        });
    }
};
