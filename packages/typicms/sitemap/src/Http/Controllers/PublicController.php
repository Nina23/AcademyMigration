<?php

namespace TypiCMS\Modules\Sitemap\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use TypiCMS\Modules\Core\Facades\TypiCMS;
use TypiCMS\Modules\Pages\Models\Page;

class PublicController extends Controller
{
    public function generate(): Response
    {
        // create new sitemap object
        $sitemap = app('sitemap');

        // set cache (key (string), duration in minutes (Carbon|Datetime|int), turn on/off (boolean))
        // by default cache is disabled
        if (config('typicms.cache')) {
            $sitemap->setCache('laravel.sitemap', 3600);
        }

        // check if there is cached sitemap and build new only if is not
        if (!$sitemap->isCached()) {
            foreach (TypiCMS::enabledLocales() as $locale) {
                // Selects what is published in $locale (scopePublished reads app.locale).
                app()->setLocale($locale);

                $pages = Page::published()->where('private', 0)->get();

                // An item whose URL is a page's has no page of its own in $locale (e.g. no slug:
                // the core uri() then gives the module page; no route: "/"), so it is left out.
                $pageUrls = $pages->map(fn (Page $page) => url($page->uri($locale)))->flip()->put(url('/'), true);
                $modulesDone = [];

                foreach ($pages as $page) {
                    $url = url($page->uri($locale));
                    $sitemap->add($url, $page->updated_at);

                    if (!$module = ucfirst($page->module)) {
                        continue;
                    }

                    if (!class_exists($module)) {
                        continue;
                    }

                    // A module linked to several pages (Biographies: one per study programme):
                    // its items once, each with its own URL (uri()), at the first of its pages.
                    if (isset($modulesDone[$module])) {
                        continue;
                    }
                    $modulesDone[$module] = true;

                    foreach ($module::published()->get() as $item) {
                        $url = url($item->uri($locale));
                        if (!$pageUrls->has($url)) {
                            $sitemap->add($url, $item->updated_at);
                        }
                    }
                }
            }
        }

        // show your sitemap (options: 'xml' (default), 'html', 'txt', 'ror-rss', 'ror-rdf')
        return $sitemap->render('xml');
    }
}
