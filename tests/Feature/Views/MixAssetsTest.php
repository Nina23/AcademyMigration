<?php

namespace Tests\Feature\Views;

use Tests\TestCase;

/**
 * With APP_ENV=production the public and admin layouts link the CSS / JS through mix(), which
 * reads the committed public/mix-manifest.json (RELEASE_PLAN §1.1, O12). In every other
 * environment they use asset(), without an id.
 */
class MixAssetsTest extends TestCase
{
    public function test_production_links_the_versioned_bundles()
    {
        $manifest = json_decode(file_get_contents(public_path('mix-manifest.json')), true);
        $this->app['env'] = 'production';

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('href="'.$manifest['/css/public.css'].'"', $html);
        $this->assertStringContainsString('src="'.$manifest['/js/public.js'].'"', $html);

        $this->actingAs($this->createSuperUser());
        $html = $this->get('/admin/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('href="'.$manifest['/css/admin.css'].'"', $html);
        $this->assertStringContainsString('src="'.$manifest['/js/admin.js'].'"', $html);
    }

    public function test_other_environments_link_the_bundles_without_an_id()
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('css/public.css"', $html);
        $this->assertStringNotContainsString('public.css?id=', $html);
    }
}
