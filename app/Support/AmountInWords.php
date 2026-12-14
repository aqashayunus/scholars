<?php

namespace App\Support;

/**
 * An amount written out in words, as on cheques and formal claim forms:
 * 330.50 -> "Ringgit Malaysia Three Hundred Thirty and Sen Fifty Only".
 */
class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    private const SCALES = ['', 'Thousand', 'Million', 'Billion'];

    public static function ringgit(float $amount): string
    {
        $cents = (int) round(abs($amount) * 100);
        $ringgit = intdiv($cents, 100);
        $sen = $cents % 100;

        $words = 'Ringgit Malaysia '.self::number($ringgit);
        if ($sen > 0) {
            $words .= ' and Sen '.self::number($sen);
        }

        return $words.' Only';
    }

    /** A whole number in words, e.g. 1250 -> "One Thousand Two Hundred Fifty". */
    public static function number(int $n): string
    {
        if ($n === 0) {
            return 'Zero';
        }

        $parts = [];
        foreach (self::SCALES as $scale) {
            $chunk = $n % 1000;
            if ($chunk > 0) {
                array_unshift($parts, trim(self::belowThousand($chunk).' '.$scale));
            }
            $n = intdiv($n, 1000);
            if ($n === 0) {
                break;
            }
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $n): string
    {
        $words = [];
        if ($n >= 100) {
            $words[] = self::ONES[intdiv($n, 100)].' Hundred';
            $n %= 100;
        }
        if ($n >= 20) {
            $words[] = self::TENS[intdiv($n, 10)];
            $n %= 10;
        }
        if ($n > 0) {
            $words[] = self::ONES[$n];
        }

        return implode(' ', $words);
    }
}
