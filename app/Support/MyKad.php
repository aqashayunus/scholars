<?php

namespace App\Support;

use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Malaysian IC (MyKad) helpers shared by registration, admin and Verify IC.
 *
 * Students and users store an IC three ways: ic_number_hash (one-way, unique,
 * used for duplicate checks and lookups), ic_masked ("******-**-1234") and,
 * since 2026-11-30, ic_number (encrypted, shown in full to admin).
 */
final class MyKad
{
    public static function digits(string $ic): string
    {
        return preg_replace('/\D/', '', $ic) ?? '';
    }

    /** "900101145678" -> "900101-14-5678". */
    public static function format(string $ic): string
    {
        $d = self::digits($ic);

        return strlen($d) === 12 ? substr($d, 0, 6).'-'.substr($d, 6, 2).'-'.substr($d, 8) : trim($ic);
    }

    /**
     * 12 digits whose first six are a real birth date (YYMMDD), not in the
     * future. Century as in Student::dobFromIc(): above this year's two
     * digits means 19YY.
     */
    public static function isValid(string $ic): bool
    {
        $d = self::digits($ic);
        if (strlen($d) !== 12) {
            return false;
        }
        $yy = (int) substr($d, 0, 2);
        $mm = (int) substr($d, 2, 2);
        $dd = (int) substr($d, 4, 2);
        $year = $yy > (int) date('y') ? 1900 + $yy : 2000 + $yy;
        if (! checkdate($mm, $dd, $year)) {
            return false;
        }

        return Carbon::create($year, $mm, $dd)->startOfDay()->lte(now());
    }

    /**
     * Whether a student or a user (parent, teacher, admin) already holds this
     * IC. Both tables hash the 12 digits the same way.
     */
    public static function isTaken(string $ic, ?Model $except = null): bool
    {
        if (strlen(self::digits($ic)) !== 12) {
            return false;
        }
        $hash = Student::hashIc($ic);

        $student = Student::where('ic_number_hash', $hash)
            ->when($except instanceof Student, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->exists();
        if ($student) {
            return true;
        }

        return User::where('ic_number_hash', $hash)
            ->when($except instanceof User, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->exists();
    }

    /**
     * What admin sees for a student or user: the full IC when it is on file,
     * otherwise the masked one with a hint. Never throws: an unreadable
     * ciphertext (e.g. after an APP_KEY change) falls back to the masked IC.
     */
    public static function forAdmin(Model $m, string $none = 'Not provided'): string
    {
        $raw = $m->getRawOriginal('ic_number');
        if (is_string($raw) && $raw !== '') {
            try {
                return Crypt::decryptString($raw);
            } catch (DecryptException) {
                // fall through to the masked IC
            }
        }
        if ($m->getAttribute('ic_masked')) {
            return $m->getAttribute('ic_masked').' (full IC not on file: use Verify IC)';
        }

        return $m->getAttribute('ic_number_hash') ? 'On file (use Verify IC to show it)' : $none;
    }
}
