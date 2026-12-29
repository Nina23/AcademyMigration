<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use TypiCMS\Modules\Biographies\Models\Biography;

/**
 * Biography URLs (Biography::uri()): the language switcher, the list links and the sitemap.
 * Pages from the BaselineSeeder: 5 "nastavno-osob-e" (not published in en) > 6 "likovni-program"
 * (module biographies), and 7 "alumni" (module biographies). A biography belongs to the page
 * whose slug is its category's slug.
 */
class BiographyLinksTest extends TestCase
{
    private int $fineArts;

    private int $alumni;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fineArts = $this->createCategory(['sr' => 'likovni-program', 'sr-latn' => 'likovni-program', 'en' => 'fine-arts-program']);
        $this->alumni = $this->createCategory(['sr' => 'alumni', 'sr-latn' => 'alumni', 'en' => 'alumni']);
    }

    public function test_uri_is_the_page_of_the_category_plus_the_slug_in_each_language()
    {
        $biography = $this->createBiography($this->fineArts, ['sr' => 'zz-bio-cr', 'sr-latn' => 'zz-bio', 'en' => 'zz-bio-en']);

        $this->assertSame(url('nastavno-osob-e/likovni-program/zz-bio-cr'), $biography->uri('sr'));
        $this->assertSame(url('sr-latn/nastavno-osoblje/likovni-program/zz-bio'), $biography->uri('sr-latn'));
        $this->assertSame(url('en/teachers/fine-arts-program/zz-bio-en'), $biography->uri('en'));

        $alumnus = $this->createBiography($this->alumni, ['sr' => 'zz-alum-cr', 'sr-latn' => 'zz-alum', 'en' => 'zz-alum-en']);
        $this->assertSame(url('sr-latn/alumni/zz-alum'), $alumnus->uri('sr-latn'));
    }

    public function test_without_a_published_version_the_uri_is_the_list_page_in_that_language()
    {
        $noEnglish = $this->createBiography($this->fineArts, ['sr' => 'zz-bio-cr', 'sr-latn' => 'zz-bio'], ['sr' => '1', 'sr-latn' => '1', 'en' => '0']);
        $unpublished = $this->createBiography($this->fineArts, ['sr' => 'zz-two-cr', 'sr-latn' => 'zz-two', 'en' => 'zz-two-en'], ['sr' => '1', 'sr-latn' => '0', 'en' => '0']);

        $this->assertSame(url('en/teachers/fine-arts-program'), $noEnglish->uri('en'));
        $this->assertSame(url('sr-latn/nastavno-osoblje/likovni-program'), $unpublished->uri('sr-latn'));
        $this->assertSame(url('en/teachers/fine-arts-program'), $unpublished->uri('en'));
    }

    public function test_the_language_switcher_links_open_in_every_language()
    {
        $this->createBiography($this->fineArts, ['sr' => 'zz-bio-cr', 'sr-latn' => 'zz-bio', 'en' => 'zz-bio-en']);
        $this->createBiography($this->alumni, ['sr' => 'zz-alum-cr', 'sr-latn' => 'zz-alum']);   // no English version

        foreach ([
            '/nastavno-osob-e/likovni-program/zz-bio-cr' => ['/sr-latn/nastavno-osoblje/likovni-program/zz-bio', '/en/teachers/fine-arts-program/zz-bio-en'],
            '/sr-latn/nastavno-osoblje/likovni-program/zz-bio' => ['/nastavno-osob-e/likovni-program/zz-bio-cr', '/en/teachers/fine-arts-program/zz-bio-en'],
            '/en/teachers/fine-arts-program/zz-bio-en' => ['/nastavno-osob-e/likovni-program/zz-bio-cr', '/sr-latn/nastavno-osoblje/likovni-program/zz-bio'],
            '/alumni/zz-alum-cr' => ['/sr-latn/alumni/zz-alum', '/en/alumni'],
        ] as $page => $expected) {
            $links = $this->switcherLinks($this->page($page)->assertOk()->getContent());

            $this->assertSame(array_map('url', $expected), $links, "switcher on $page");
            foreach ($links as $link) {
                $this->page($link)->assertOk();
            }
        }
    }

    public function test_list_links_lead_to_the_same_pages_as_before()
    {
        $this->createBiography($this->fineArts, ['sr' => 'zz-bio-cr', 'sr-latn' => 'zz-bio', 'en' => 'zz-bio-en']);

        // Before: the relative "likovni-program/zz-bio-cr", resolved by the browser against the list page.
        $this->page('/nastavno-osob-e/likovni-program')->assertOk()
            ->assertSee('href="'.url('nastavno-osob-e/likovni-program/zz-bio-cr').'"', false);
        $this->page('/sr-latn/nastavno-osoblje/likovni-program')->assertOk()
            ->assertSee('href="'.url('sr-latn/nastavno-osoblje/likovni-program/zz-bio').'"', false);
        $this->page('/nastavno-osob-e/likovni-program/zz-bio-cr')->assertOk();
    }

    public function test_sitemap_biography_entries_open()
    {
        $this->createBiography($this->fineArts, ['sr' => 'zz-bio-cr', 'sr-latn' => 'zz-bio', 'en' => 'zz-bio-en']);
        $this->createBiography($this->alumni, ['sr' => 'zz-alum-cr', 'sr-latn' => 'zz-alum']);

        $locs = $this->biographyLocs();

        $this->assertContains(url('nastavno-osob-e/likovni-program/zz-bio-cr'), $locs);
        $this->assertContains(url('sr-latn/nastavno-osoblje/likovni-program/zz-bio'), $locs);
        $this->assertContains(url('en/teachers/fine-arts-program/zz-bio-en'), $locs);
        $this->assertContains(url('sr-latn/alumni/zz-alum'), $locs);
        foreach (array_unique($locs) as $loc) {
            $this->page($loc)->assertOk();
        }
    }

    public function test_sitemap_lists_each_biography_once_per_language()
    {
        $this->createBiography($this->fineArts, ['sr' => 'zz-bio-cr', 'sr-latn' => 'zz-bio', 'en' => 'zz-bio-en']);
        $this->createBiography($this->alumni, ['sr' => 'zz-alum-cr', 'sr-latn' => 'zz-alum']);

        // Two pages are linked to the module (6 and 7): before O24, every biography came once per page.
        $counts = array_count_values(array_filter($this->biographyLocs(), fn ($loc) => str_contains($loc, 'zz-')));

        $this->assertSame([
            url('nastavno-osob-e/likovni-program/zz-bio-cr') => 1,
            url('alumni/zz-alum-cr') => 1,
            url('sr-latn/nastavno-osoblje/likovni-program/zz-bio') => 1,
            url('sr-latn/alumni/zz-alum') => 1,
            url('en/teachers/fine-arts-program/zz-bio-en') => 1,
        ], $counts);
    }

    public function test_sitemap_has_no_duplicate_entries()
    {
        $this->createBiography($this->fineArts, ['sr' => 'zz-bio-cr', 'sr-latn' => 'zz-bio', 'en' => 'zz-bio-en']);
        $this->createBiography($this->alumni, ['sr' => 'zz-alum-cr', 'sr-latn' => 'zz-alum']);
        $this->createNews();

        $locs = $this->locs($this->page('/sitemap.xml')->assertOk()->getContent());

        $this->assertNotEmpty($locs);
        $this->assertSame([], array_keys(array_filter(array_count_values($locs), fn ($n) => $n > 1)));
    }

    public function test_sitemap_has_no_entry_for_a_missing_language_version()
    {
        // No English version: neither the biography nor a list page in its place.
        $this->createBiography($this->alumni, ['sr' => 'zz-alum-cr', 'sr-latn' => 'zz-alum']);
        // Published in English, but without an English title and slug: the core uri() would give the news page.
        $this->createNews([
            'title' => ['sr' => 'Зз вијест', 'sr-latn' => 'Zz vijest'],
            'slug' => ['sr' => 'zz-vijest-cr', 'sr-latn' => 'zz-vijest'],
            'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
        ]);

        $locs = $this->locs($this->page('/sitemap.xml')->assertOk()->getContent());

        $this->assertContains(url('sr-latn/alumni/zz-alum'), $locs);
        $this->assertSame([], array_values(array_filter($locs, fn ($loc) => str_starts_with($loc, url('en/alumni').'/'))));
        $this->assertSame(1, array_count_values($locs)[url('en/alumni')]);             // the list page itself, once
        $this->assertContains(url('sr-latn/novosti/zz-vijest'), $locs);
        $this->assertSame(1, array_count_values($locs)[url('en/news')]);               // not repeated for the news item
    }

    public function test_sitemap_is_the_same_in_every_request_language()
    {
        $this->createBiography($this->fineArts, ['sr' => 'zz-bio-cr', 'sr-latn' => 'zz-bio', 'en' => 'zz-bio-en']);
        $this->createBiography($this->alumni, ['sr' => 'zz-alum-cr', 'sr-latn' => 'zz-alum']);
        $this->createNews();

        $expected = $this->page('/sitemap.xml')->assertOk()->getContent();

        foreach (['sr', 'sr-latn', 'en'] as $locale) {
            app()->setLocale($locale);   // the language of the previous request (the app keeps it)
            $content = $this->withSession(['locale' => $locale])->withHeader('Accept-Language', $locale)
                ->get('/sitemap.xml')->assertOk()->getContent();

            $this->assertSame($expected, $content, "request language $locale");
        }
    }

    private function locs(string $xml): array
    {
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $matches);

        return array_map('html_entity_decode', $matches[1]);
    }

    /**
     * A GET as a fresh request would make it: the test application keeps the last request's locale.
     */
    private function page(string $url)
    {
        app()->setLocale('sr');

        return $this->get($url);
    }

    private function switcherLinks(string $html): array
    {
        preg_match_all('/<li class="lang-item">\s*<a\s+href="([^"]+)"/', $html, $matches);

        return $matches[1];
    }

    private function biographyLocs(): array
    {
        preg_match_all('#<loc>([^<]*zz-[^<]*|[^<]*/(?:fine-arts-program|likovni-program|alumni))</loc>#', $this->page('/sitemap.xml')->assertOk()->getContent(), $matches);

        return $matches[1];
    }

    private function createCategory(array $slug): int
    {
        return DB::table('categories')->insertGetId([
            'status' => json_encode(['sr' => '1', 'sr-latn' => '1', 'en' => '1']),
            'title' => json_encode(['sr' => 'Програм', 'sr-latn' => 'Program', 'en' => 'Programme']),
            'slug' => json_encode($slug),
            'summary' => '{}', 'body' => '{}', 'connection' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function createBiography(int $categoryId, array $slug, ?array $status = null): Biography
    {
        $departmentId = DB::table('departments')->insertGetId([
            'category_id' => $categoryId,
            'status' => json_encode(['sr' => '1', 'sr-latn' => '1', 'en' => '1']),
            'title' => json_encode(['sr' => 'Сликарство', 'sr-latn' => 'Slikarstvo', 'en' => 'Painting']),
            'slug' => json_encode(['sr' => 'zz-'.uniqid(), 'sr-latn' => 'zz-'.uniqid(), 'en' => 'zz-'.uniqid()]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Biography::create([
            'department_id' => $departmentId,
            'title' => array_map(fn ($s) => "Zz $s", $slug),
            'name' => array_map(fn ($s) => "Zz $s", $slug),
            'slug' => $slug,
            'status' => $status ?? array_map(fn () => '1', $slug) + ['sr' => '0', 'sr-latn' => '0', 'en' => '0'],
        ]);
    }
}
