<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * public/mix-manifest.json describes the committed bundles (RELEASE_PLAN §1.1, O12). With
 * APP_ENV=production the layouts call mix(), which builds the CSS / JS links from this file.
 * After a rebuild of a bundle, tools/release/mix-manifest.php must be run again; until then
 * this test fails.
 */
class MixManifestTest extends TestCase
{
    private const LAYOUT_BUNDLES = ['/js/admin.js', '/css/admin.css', '/css/public.css', '/js/public.js'];

    public function test_every_entry_carries_the_id_of_its_file()
    {
        $manifest = $this->manifest();

        foreach ($manifest as $path => $versioned) {
            $file = dirname(__DIR__, 2).'/public'.$path;
            $this->assertFileExists($file);
            $this->assertMatchesRegularExpression('~^'.preg_quote($path, '~').'\?id=[0-9a-f]{20}$~', $versioned);

            // The id is the md5 of the file as git stores it, which is what a deploy checks out.
            // A Windows working tree may have CRLF where git has LF, so the LF form also counts.
            $content = file_get_contents($file);
            $ids = [substr(md5($content), 0, 20), substr(md5(str_replace("\r\n", "\n", $content)), 0, 20)];
            $this->assertContains(substr($versioned, -20), $ids, $path.': run tools/release/mix-manifest.php');
        }
    }

    public function test_the_bundles_the_layouts_load_are_listed()
    {
        $manifest = $this->manifest();

        foreach (self::LAYOUT_BUNDLES as $path) {
            $this->assertArrayHasKey($path, $manifest);
        }
    }

    private function manifest(): array
    {
        $file = dirname(__DIR__, 2).'/public/mix-manifest.json';
        $this->assertFileExists($file);

        $manifest = json_decode(file_get_contents($file), true);
        $this->assertIsArray($manifest);

        return $manifest;
    }
}
