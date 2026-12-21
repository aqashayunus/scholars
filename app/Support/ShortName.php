<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Short, readable forms of the full names people register with (often in capitals). */
class ShortName
{
    /** "MUHAMMAD HARIZ BIN ALI" is called Hariz, not Muhammad. */
    public static function first(?string $name): string
    {
        return Str::of((string) $name)->trim()
            ->replaceMatches('/^(muhammad|mohammad|mohamad|mohamed|mohd|muhd|md|nur|nurul|siti)\.?\s+(?!(bin|binti|bt|a\/l|a\/p)\b)/i', '')
            ->before(' ')->lower()->title()->toString();
    }

    /** "CIKGU AISYAH SOFIA BINTI ALI" becomes "Cikgu Aisyah". */
    public static function teacher(?string $name): string
    {
        if (! preg_match('/^\s*((?:cikgu|encik|puan|cik|tuan|mrs|mr|miss|ms|dr|ustazah|ustaz)\b\.?)?\s*(.*)$/is', (string) $name, $parts)) {
            return '';
        }

        return trim(Str::title(Str::lower($parts[1])).' '.self::first($parts[2]));
    }

    /** "NOR AINI BINTI ALI" becomes "Nor Aini": the name without the father's name, three words at most. */
    public static function own(?string $name): string
    {
        return Str::of((string) $name)->squish()
            ->replaceMatches('/\s+(bin|binti|bt|bte|a\/l|a\/p)\b.*$/i', '')
            ->words(3, '')->lower()->title()->toString();
    }
}
