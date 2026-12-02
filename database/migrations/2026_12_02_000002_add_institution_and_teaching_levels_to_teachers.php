<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The teacher's own academic details for My Profile > Teaching & Curriculum
 * and the public /teachers page: the school or institution, and the levels
 * they teach (the same choices as the Apply to Teach form).
 *
 * Teachers added with teachers:import before this had "subjects · levels" in
 * specialization; that is split into specialization and teaching_levels.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            if (! Schema::hasColumn('teachers', 'institution')) {
                $table->string('institution')->nullable()->after('qualification');
            }
            if (! Schema::hasColumn('teachers', 'teaching_levels')) {
                $table->string('teaching_levels')->nullable()->after('specialization');
            }
        });

        DB::table('teachers')->where('specialization', 'like', '% · %')->whereNull('teaching_levels')
            ->orderBy('id')->get(['id', 'specialization'])
            ->each(function ($t) {
                [$subjects, $levels] = array_map('trim', explode(' · ', (string) $t->specialization, 2));
                DB::table('teachers')->where('id', $t->id)->update([
                    'specialization' => $subjects !== '' ? $subjects : null,
                    'teaching_levels' => $levels !== '' ? $levels : null,
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            foreach (['institution', 'teaching_levels'] as $col) {
                if (Schema::hasColumn('teachers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
