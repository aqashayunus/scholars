<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin attaches a payment proof to every claim payout (16 Dec 2026, Sisi).
 * Nullable: claims paid before this have none. Files live on the private
 * "local" disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_class_claims', function (Blueprint $table) {
            $table->string('payment_proof_path')->nullable()->after('payment_reference');
        });
    }

    public function down(): void
    {
        Schema::table('teacher_class_claims', function (Blueprint $table) {
            $table->dropColumn('payment_proof_path');
        });
    }
};
