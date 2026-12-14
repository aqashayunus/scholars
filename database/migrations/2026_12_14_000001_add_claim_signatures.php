<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teachers sign their class fee claims digitally (14 Dec 2026, Sisi): they
 * draw a signature once (saved on the teacher), and every claim records the
 * signature it was signed with, when and from where. Signature images live
 * on the private "local" disk; a redrawn signature is a new file, so older
 * claims keep the one they were signed with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('signature_path')->nullable()->after('bank_account_holder');
            $table->timestamp('signature_updated_at')->nullable()->after('signature_path');
        });

        Schema::table('teacher_class_claims', function (Blueprint $table) {
            $table->string('signature_path')->nullable()->after('bank_account_holder');
            $table->timestamp('signed_at')->nullable()->after('signature_path');
            $table->string('signed_ip', 45)->nullable()->after('signed_at');
        });
    }

    public function down(): void
    {
        Schema::table('teacher_class_claims', function (Blueprint $table) {
            $table->dropColumn(['signature_path', 'signed_at', 'signed_ip']);
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn(['signature_path', 'signature_updated_at']);
        });
    }
};
