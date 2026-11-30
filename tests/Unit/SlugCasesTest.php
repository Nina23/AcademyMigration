<?php

namespace Tests\Unit;

use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

/**
 * The server half of tests/js/slug-cases.json: the admin's slug generator
 * (resources/js/admin/jquery.slug.js, checked by tests/js/slug.test.js with Node)
 * and the server's fallback Str::slug() (SlugObserver) give the same slugs.
 */
class SlugCasesTest extends TestCase
{
    public function test_the_server_gives_the_same_slugs_as_the_admin_generator()
    {
        foreach ($this->cases()['same_as_server'] as $title => $slug) {
            $this->assertSame($slug, Str::slug((string) $title), "Str::slug('$title')");
        }
    }

    public function test_latin_dj_is_the_one_letter_where_they_differ()
    {
        // Admin: đ → dj (as Cyrillic ђ); server: đ → d.
        foreach ($this->cases()['admin_only'] as $title => $slug) {
            $this->assertSame(str_replace('dj', 'd', $slug), Str::slug((string) $title), "Str::slug('$title')");
        }
    }

    private function cases(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../js/slug-cases.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
