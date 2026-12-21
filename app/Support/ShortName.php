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

    /** "NOR AINI BINTI ALI" becomes "Nor Aini": the name without the father's name, three words at most. */
    public static function own(?string $name): string
    {
        return Str::of((string) $name)->squish()
            ->replaceMatches('/\s+(bin|binti|bt|bte|a\/l|a\/p)\b.*$/i', '')
            ->words(3, '')->lower()->title()->toString();
    }
}
