<?php

namespace Tests\Feature\Views;

use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The copyright year in the public footer comes from the clock (the "copyrights"
 * translation has a :year placeholder), so it changes on 1 January by itself.
 * Each test freezes the date: none depends on the real one.
 */
class FooterCopyrightTest extends TestCase
{
    private const FOOTERS = [
        'sr' => ['/', '© %d Академија умјетности Универзитета у Бањој Луци'],
        'sr-latn' => ['/sr-latn', '© %d Akademija umjetnosti Univerziteta u Banjoj Luci'],
        'en' => ['/en', 'Copyright © %d Academy of Arts, University of Banja Luka'],
    ];

    public function test_footer_shows_the_current_year_in_each_locale()
    {
        $this->travelTo(Carbon::create(2026, 6, 15, 12));

        foreach (array_keys(self::FOOTERS) as $locale) {
            $this->assertFooterYear($locale, 2026);
        }
    }

    public function test_footer_switches_to_the_new_year_on_the_first_of_january()
    {
        $this->travelTo(Carbon::create(2026, 12, 31, 23, 59, 59));
        $this->assertFooterYear('sr', 2026);

        $this->travelTo(Carbon::create(2027, 1, 1, 0, 0, 0));
        foreach (array_keys(self::FOOTERS) as $locale) {
            $this->assertFooterYear($locale, 2027);
        }
    }

    private function assertFooterYear(string $locale, int $year): void
    {
        [$url, $text] = self::FOOTERS[$locale];
        app()->setLocale('sr');
        $html = $this->get($url)->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '~<footer id="footer-bottom".*?<span>\s*'.preg_quote(sprintf($text, $year), '~').'\s*</span>~su',
            $html
        );
        $this->assertStringNotContainsString(':year', $html);
        $this->assertStringNotContainsString('© 2021', $html);
    }
}
