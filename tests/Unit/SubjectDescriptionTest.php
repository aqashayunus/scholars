<?php

namespace Tests\Unit;

use App\Support\SubjectDescription;
use PHPUnit\Framework\TestCase;

class SubjectDescriptionTest extends TestCase
{
    private const SAMPLE = "*Bahasa Melayu Tahun 4 memberi penekanan kepada kemahiran.*\r\n\r\n"
        ."Murid dibimbing untuk berkomunikasi.\r\n\r\n"
        ."*Kandungan Pembelajaran*\r\n"
        ."<table>\r\n  <thead>\r\n    <tr>\r\n      <th>Komponen</th>\r\n      <th>Apa yang Akan Dipelajari</th>\r\n    </tr>\r\n  </thead>\r\n"
        ."  <tbody>\r\n    <tr>\r\n      <td>Membaca</td>\r\n      <td>Memahami teks.</td>\r\n    </tr>\r\n  </tbody>\r\n</table>\r\n\r\n"
        ."*Hasil Pembelajaran (CLO)*\r\nPada akhir pembelajaran, murid dapat:\r\n- CLO1: Memahami maklumat lisan.\r\n- CLO2: Membaca teks.";

    public function test_it_formats_headings_paragraphs_lists_and_tables(): void
    {
        $html = SubjectDescription::html(self::SAMPLE);

        $this->assertStringContainsString('<p><strong>Kandungan Pembelajaran</strong></p>', $html);
        $this->assertStringContainsString('<p>Murid dibimbing untuk berkomunikasi.</p>', $html);
        $this->assertStringContainsString('<table><thead><tr><th>Komponen</th><th>Apa yang Akan Dipelajari</th></tr></thead><tbody><tr><td>Membaca</td><td>Memahami teks.</td></tr></tbody></table>', $html);
        $this->assertStringContainsString('<ul><li>CLO1: Memahami maklumat lisan.</li><li>CLO2: Membaca teks.</li></ul>', $html);
        $this->assertStringNotContainsString('*', $html);
    }

    public function test_the_preview_gets_a_short_summary_and_the_rest_below_it(): void
    {
        $this->assertSame('Bahasa Melayu Tahun 4 memberi penekanan kepada kemahiran.', SubjectDescription::summary(self::SAMPLE));

        $details = SubjectDescription::details(self::SAMPLE);
        $this->assertStringStartsWith('<p>Murid dibimbing', $details);
        $this->assertStringNotContainsString('memberi penekanan', $details);
    }

    public function test_plain_text_has_no_markup(): void
    {
        $text = SubjectDescription::text(self::SAMPLE);

        $this->assertStringNotContainsString('<', $text);
        $this->assertStringNotContainsString('*', $text);
        $this->assertStringContainsString('Komponen Apa yang Akan Dipelajari Membaca Memahami teks.', $text);
    }

    public function test_a_plain_description_stays_plain(): void
    {
        $this->assertSame('Sejarah syllabus for Year 4.', SubjectDescription::summary('Sejarah syllabus for Year 4.'));
        $this->assertSame('', SubjectDescription::details('Sejarah syllabus for Year 4.'));
        $this->assertSame('', SubjectDescription::html(null));
    }

    public function test_other_html_is_shown_as_text_never_run(): void
    {
        $html = SubjectDescription::html(
            "<script>alert(1)</script> <img src=x onerror=alert(1)> *<b>bold</b>*\n"
            .'<table onclick="alert(1)"><tr><td><a href="javascript:alert(1)">x</a><script>y</script></td></tr></table>'
        );

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('<table><tbody><tr><td>', $html);
    }
}
