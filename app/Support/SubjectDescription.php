<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * A subject description as typed in Admin, in a small plain-text format:
 *
 *   *Bold text*          bold; a line that is all bold is a small heading
 *   - item               a list
 *   <table>…</table>     a simple table (only rows and th/td cells are kept)
 *   blank line           a new paragraph
 *
 * html() is safe to output unescaped: all text is escaped, and only the
 * tags built here (p, strong, ul, li, table, thead, tbody, tr, th, td),
 * without attributes from the text, are produced.
 */
class SubjectDescription
{
    /** Formatted HTML for the subject preview. */
    public static function html(?string $description): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim((string) $description));
        if ($text === '') {
            return '';
        }

        $html = '';
        // If the pattern cannot run (preg error), the whole text is treated as paragraphs
        $parts = preg_split('/(<table\b.*?<\/table>)/is', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$text];
        foreach ($parts as $part) {
            $html .= preg_match('/^<table\b/i', $part) ? self::table($part) : self::blocks($part);
        }

        return $html;
    }

    /** All the words, without formatting: for cards, search and short summaries. */
    public static function text(?string $description): string
    {
        $text = preg_replace('/<\/(td|th)>/i', '$0 ', (string) $description);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5);
        $text = preg_replace('/\*([^*\n]+)\*/', '$1', $text);
        $text = preg_replace('/(^|\n)\s*[-•]\s+/', '$1', (string) $text);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    }

    /** The first paragraph as plain text, shortened. */
    public static function summary(?string $description, int $limit = 220): string
    {
        $first = preg_split('/\n\s*\n|<table\b/i', str_replace("\r", '', trim((string) $description)))[0] ?? '';

        return Str::limit(self::text($first), $limit);
    }

    /**
     * Everything after the first paragraph, formatted: the preview shows the
     * summary on top and this below it. Empty when there is nothing more.
     */
    public static function details(?string $description): string
    {
        $parts = preg_split('/\n\s*\n|(?=<table\b)/i', str_replace(["\r\n", "\r"], "\n", trim((string) $description)), 2);

        return self::html($parts[1] ?? '');
    }

    private static function blocks(string $text): string
    {
        $html = '';
        $paragraph = [];  // lines of the open paragraph, already formatted
        $list = [];       // items of the open list, already formatted

        foreach (explode("\n", $text) as $line) {
            $line = trim($line);

            if ($line === '') {
                $html .= self::close($paragraph, $list);
            } elseif (preg_match('/^[-•]\s+(.+)$/u', $line, $m)) {
                $html .= self::closeParagraph($paragraph);
                $list[] = self::inline($m[1]);
            } elseif (preg_match('/^\*([^*]+)\*$/', $line, $m) && mb_strlen($m[1]) <= 80) {
                $html .= self::close($paragraph, $list).'<p><strong>'.e(trim($m[1])).'</strong></p>';
            } else {
                $html .= self::closeList($list);
                $paragraph[] = self::inline($line);
            }
        }

        return $html.self::close($paragraph, $list);
    }

    /**
     * The HTML of an open paragraph and an open list; empties both.
     *
     * @param  array<int, string>  $paragraph
     * @param  array<int, string>  $list
     */
    private static function close(array &$paragraph, array &$list): string
    {
        return self::closeParagraph($paragraph).self::closeList($list);
    }

    /** @param  array<int, string>  $paragraph */
    private static function closeParagraph(array &$paragraph): string
    {
        $html = $paragraph ? '<p>'.implode('<br>', $paragraph).'</p>' : '';
        $paragraph = [];

        return $html;
    }

    /** @param  array<int, string>  $list */
    private static function closeList(array &$list): string
    {
        $html = $list ? '<ul><li>'.implode('</li><li>', $list).'</li></ul>' : '';
        $list = [];

        return $html;
    }

    private static function inline(string $line): string
    {
        return (string) preg_replace('/\*([^*]+)\*/', '<strong>$1</strong>', e($line));
    }

    private static function table(string $table): string
    {
        preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $table, $rows);

        $head = '';
        $body = '';
        foreach ($rows[1] as $row) {
            preg_match_all('/<(th|td)\b[^>]*>(.*?)<\/\1>/is', $row, $cells, PREG_SET_ORDER);
            if (! $cells) {
                continue;
            }

            $isHead = collect($cells)->every(fn ($cell) => strtolower($cell[1]) === 'th');
            $tag = $isHead ? 'th' : 'td';
            $html = '<tr>'.implode('', array_map(
                fn ($cell) => "<{$tag}>".self::inline(trim(html_entity_decode(strip_tags($cell[2]), ENT_QUOTES | ENT_HTML5)))."</{$tag}>",
                $cells
            )).'</tr>';

            $isHead && $body === '' ? $head .= $html : $body .= $html;
        }

        if ($head === '' && $body === '') {
            return '';
        }

        return '<table>'.($head !== '' ? "<thead>{$head}</thead>" : '').'<tbody>'.$body.'</tbody></table>';
    }
}
