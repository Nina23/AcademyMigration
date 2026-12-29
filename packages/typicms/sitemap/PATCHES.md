# Patches against typicms/sitemap 8.0.0

Pinned in-repo copy of `typicms/sitemap` **8.0.0** (dist reference `44e51066784a9da39cf61923c2f3cb4752ca8d4f`), copied byte-for-byte from the installed `vendor/` on 2026-10-06 (upgrade step 0). Every change made to this copy since is listed below.

| Step | File | Change | Reason |
|---|---|---|---|
| 0 | `composer.json` | added `"version": "8.0.0"` | path repository needs a fixed version so the root constraints keep resolving to the installed version |
| 0 | `composer.json` | widened the Laravel/Illuminate constraint up to `^13.0` | install only; no code change |
| 1 (L9) | `composer.json` | requires `ultrono/laravel-sitemap ^9.5` instead of `laravelium/sitemap ~8.0` | laravelium/sitemap has no Laravel 9 release; ultrono 9.5 is the maintained fork with identical classes (namespace `Ultrono\Sitemap`), the same `sitemap` binding, views and config. This package only uses `app('sitemap')`, so no code change |
| 5 (L13) | `composer.json` | `ultrono/laravel-sitemap ^9.5` → `^9.5\|^10.0` | ultrono 9.5.0 allows only up to Laravel 12; 10.0.0 (L11–L13) has `src/`, views and config byte-identical to 9.5.0 (only constraints / docs changed), so `/sitemap.xml` is unchanged. Install only; no code change |
| O24 (2026-11-30) | `src/Http/Controllers/PublicController.php` | a module's items are added once per language, at the first of its pages (`$modulesDone`); an item whose URL is a page URL or `/` is left out (`$pageUrls`) | the items were added once per page linked to the module: Biographies has 4 pages, so every biography came 4 × per language. An item with no URL of its own in a language (no slug, no route: the core `uri()` gives the module page or `/`) is no longer listed in its place. Pinned by `tests/Feature/BiographyLinksTest.php` (`test_sitemap_*`); UPGRADE_PLAN §23 / O24 |
