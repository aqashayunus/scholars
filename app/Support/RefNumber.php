<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Running reference numbers, separate for each kind of record, starting at 1:
 * teacher OS-T001, student OS-S001, parent OS-P001, course OS-001. The number
 * is stored on the row when it is created (or when a user becomes a parent).
 * The last number given out is kept in ref_counters, so a number is never
 * reused, even after the newest record is deleted. A course's number can also
 * be typed by the admin; claim() then moves the counter past it.
 */
class RefNumber
{
    /** @param string $counter teachers | students | parents | courses */
    public static function next(string $counter): int
    {
        return DB::transaction(function () use ($counter) {
            $last = self::lockedLast($counter);
            DB::table('ref_counters')->where('name', $counter)->update(['last' => $last + 1]);

            return $last + 1;
        });
    }

    /** The number next() would give now, without using it up (to pre-fill a form). */
    public static function peek(string $counter): int
    {
        return ((int) DB::table('ref_counters')->where('name', $counter)->value('last')) + 1;
    }

    /** A number was set by hand: make sure next() never hands it out again. */
    public static function claim(string $counter, int $number): void
    {
        DB::transaction(function () use ($counter, $number) {
            if ($number > self::lockedLast($counter)) {
                DB::table('ref_counters')->where('name', $counter)->update(['last' => $number]);
            }
        });
    }

    private static function lockedLast(string $counter): int
    {
        $last = DB::table('ref_counters')->where('name', $counter)->lockForUpdate()->value('last');

        if ($last === null) {
            DB::table('ref_counters')->insert(['name' => $counter, 'last' => 0]);

            return 0;
        }

        return (int) $last;
    }
}
