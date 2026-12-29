# Patches against typicms/history 8.0.1

Pinned in-repo copy of `typicms/history` **8.0.1** (dist reference `7f65f1df8e048f66f387001a68b39451700bcddd`), copied byte-for-byte from the installed `vendor/` on 2026-10-06 (upgrade step 0). Every change made to this copy since is listed below.

| Step | File | Change | Reason |
|---|---|---|---|
| 0 | `composer.json` | added `"version": "8.0.1"` | path repository needs a fixed version so the root constraints keep resolving to the installed version |
| 0 | `composer.json` | widened the Laravel/Illuminate constraint up to `^13.0` | install only; no code change |
| 2026-12-01 | `src/Models/History.php` | `getHrefAttribute()`: when the row's `historable_type` class does not exist (or a stale Composer class map lists it but its file is gone), `href` is `null` and the `historable` relation is set to `null`, without loading it (`historableClassExists()`) | rows of a removed module (Advertismentboards, removed in `3df2e51`; 2,062 rows on dev and production) made `GET /api/history` (the dashboard History list) answer 500 on every page containing one: `Class "…\Advertismentboard" not found` from `morphTo`. Such a row is now listed like that of a deleted item (title, no link). Pinned by `tests/Feature/Api/HistoryApiTest.php`; UPGRADE_PLAN §19 / §25 |
