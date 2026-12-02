<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reference codes start at 1 for each kind of record (see App\Support\RefNumber).
 * Existing rows are numbered in the order they were created (by id), and each
 * counter starts after the last number given here.
 */
return new class extends Migration
{
    /** counter => [table, column, only rows matching this where (or null)] */
    private array $targets = [
        'teachers' => ['teachers', 'ref_no', null],
        'students' => ['students', 'ref_no', null],
        'courses' => ['courses', 'ref_no', null],
        'parents' => ['users', 'parent_ref_no', ['role', 'parent']],
    ];

    public function up(): void
    {
        Schema::create('ref_counters', function (Blueprint $t) {
            $t->string('name')->primary();
            $t->unsignedInteger('last')->default(0);
        });

        foreach ($this->targets as $counter => [$table, $column, $where]) {
            Schema::table($table, function (Blueprint $t) use ($column) {
                $t->unsignedInteger($column)->nullable()->unique();
            });

            $query = DB::table($table)->orderBy('id');
            if ($where) {
                $query->where($where[0], $where[1]);
            }

            $n = 0;
            foreach ($query->pluck('id') as $id) {
                DB::table($table)->where('id', $id)->update([$column => ++$n]);
            }

            DB::table('ref_counters')->insert(['name' => $counter, 'last' => $n]);
        }
    }

    public function down(): void
    {
        foreach ($this->targets as [$table, $column]) {
            Schema::table($table, function (Blueprint $t) use ($table, $column) {
                $t->dropUnique("{$table}_{$column}_unique");
                $t->dropColumn($column);
            });
        }

        Schema::dropIfExists('ref_counters');
    }
};
