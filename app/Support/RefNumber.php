<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Running reference numbers, separate for each kind of record, starting at 1:
 * teacher OS-T001, student OS-S001, parent OS-P001, course OS-001. The number
 * is stored on the row when it is created (or when a user becomes a parent)
 * and never changes. The last number given out is kept in ref_counters, so a
 * number is never reused, even after the newest record is deleted.
 */
class RefNumber
{
    /** @param string $counter teachers | students | parents | courses */
    public static function next(string $counter): int
    {
        return DB::transaction(function () use ($counter) {
            $last = DB::table('ref_counters')->where('name', $counter)->lockForUpdate()->value('last');

            if ($last === null) {
                DB::table('ref_counters')->insert(['name' => $counter, 'last' => 1]);

                return 1;
            }

            DB::table('ref_counters')->where('name', $counter)->update(['last' => $last + 1]);

            return (int) $last + 1;
        });
    }
}
