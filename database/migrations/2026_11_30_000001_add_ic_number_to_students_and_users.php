<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-11-30 (Sisi): admin sees the full IC in the student, parent and
 * teacher details. The IC is kept encrypted (Laravel "encrypted" cast, so the
 * column holds ciphertext) next to the one-way ic_number_hash, which still
 * does the duplicate check and lookups.
 *
 * Existing rows only have the hash, which cannot be reversed: their full IC
 * appears once admin confirms it with Verify IC, or the person registers again.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['students', 'users'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'ic_number')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->text('ic_number')->nullable()->after('ic_masked');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['students', 'users'] as $table) {
            if (Schema::hasColumn($table, 'ic_number')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('ic_number'));
            }
        }
    }
};
