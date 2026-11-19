# UPGRADE PLAN — PHP 7.4 → 8.4, Laravel 8 → 13

**Phase 1: analysis only. No code, config, test or database file was changed while this was written.**
Everything below is a proposal for approval.

- Current state: PHP 7.4.13, `laravel/framework` v8.30.1, TypiCMS 8.x packages (`typicms/core` 8.0.11), 13 local modules in `Modules/`, Vue admin via `/api`, MariaDB 10.11.19.
- Target: PHP 8.4, Laravel 13 (verified against `laravel/framework` v13.34.0 source).
- Reference (`typicms-main`) was used **only** for package versions and structure. It has no `vendor/` and an empty `Modules/`: in TypiCMS 17 every module (Pages, Menus, Files, Users…) lives inside one `typicms/core` package. More on that in §3.

How this was verified (not guessed):
- Every PHP file in `app/`, `Modules/`, `config/`, `routes/`, `database/`, `tests/` and the relevant `vendor/` packages was linted with **PHP 8.4** (Docker `php:8.4-cli`).
- **Rector 2 dry-run** (PHP 8.4 compatibility rules) was run over `app/`, `Modules/` and the TypiCMS packages. Nothing was written.
- The source of the target versions was downloaded and diffed against what is installed: Laravel 13, spatie/laravel-translatable 6, spatie/laravel-permission 6/8, spatie/laravel-query-builder 5/6/7, bkwld/croppa 8/9, laravel/ui 4, typicms/sidebar 2, typicms/nestablecollection 6, genealabs 13, ultrono/laravel-sitemap 10, maatwebsite/excel 3.1/4.
- Package compatibility per Laravel major was read from Packagist metadata.

---

> **Status (2026-11-03):** steps 0–4 (Laravel 9.52 / PHP 8.1 §14, Laravel 10.50.3 / PHP 8.2 §15, Laravel 11.57.1 / PHP 8.4 §16, Laravel 12.70.2 / Carbon 3 §17) merged into `development`. **Step 5 (Laravel 13.39.0, PHP 8.4, the final version) done on branch `upgrade/step-5`** (not pushed, not merged), see §18. **Local S3 test on MinIO done** for the pre-upgrade code and steps 1–3 and 5 (O1, `tools/s3-test/S3_TEST_REPORT.md`); it found one S3-only regression in step 1, fixed (1e); steps 2, 3 and 5 are identical to step 1 (step 4 was covered by the final run). **The `/admin/sections` 500 is fixed** (O10, own commit after 5d). **Still open before deploying:** O1 (AWS test bucket), O2, O3, O5–O9, among them the O9 checks on the Linux test server and the owner's manual checks (O8). Nothing is deployed: see "OPEN BEFORE DEPLOYING TO PRODUCTION".

## 0. Executive summary

| # | Finding | Consequence |
|---|---|---|
| 1 | **Every TypiCMS upgrade path changes behavior.** Each core major (10 → 11 → 12 → 16 → 17) rewrote the modules, merged them into `typicms/core`, and changed the DB schema, Vue admin, API and routing. | Upgrading `typicms/*` is not an option. **Keep the exact installed 8.x code as pinned in-repo copies (path repositories)** and apply only small compatibility patches. The patches are listed in §3. |
| 2 | **Laravel 13 still supports the Laravel 8 application skeleton**: HTTP/Console Kernel, `config/app.php` provider list, `RouteServiceProvider::map()`, `$routeMiddleware`, old-style `bootstrap/app.php`, and `public/index.php`. All checked in v13.34.0 source. | **No migration to the slim Laravel 11 structure.** Provider and middleware order stay identical (the Pages catch-all route must stay last). About 5 small edits in `app/` are needed (§2). |
| 3 | `spatie/laravel-translatable` 6 (the only line that supports Laravel 11+) changes the stored JSON format (unescaped unicode), the fallback logic, and the null/`''` return values. Several of these are pinned by `TranslatableStorageTest`. | Keep **v4.6.0 as a pinned in-repo copy.** It runs on Laravel 13 unchanged; only its composer constraint must be widened. |
| 4 | `spatie/laravel-permission` **6.25 supports Laravel 8.12 → 13** and `spatie/laravel-query-builder` **6.4 supports Laravel 10 → 13 and still accepts arrays.** | **No module call site has to change.** Query Builder 7 (variadic arguments) and Permission 8 are not needed. |
| 5 | Only **5 model files in 4 modules** need a required change: `protected $dates` was removed in Laravel 10. Affected: News, Advertismentboards, Announcements, Classschedules (2 models). | Equivalent `'datetime'` casts (§4). |
| 6 | PHP 8.4: **no fatal incompatibility** in `app/` or `Modules/`. Only deprecations (implicit nullable params, null to internal functions), which Laravel routes to the `deprecations` log channel (`null`). | No PHP-syntax change is *required* in modules. The optional Rector fixes are listed in §6. |
| 7 | **Database: no change required.** No schema change, no new migration, no data change (§5). | One config pin prevents Laravel 11+ from rewriting password hashes at login (`hashing.rehash_on_login=false`). |
| 8 | **Decisions** (§12): News RSS feed (`laravelium/feed`, no Laravel 9+ version, removed in D1), the unused packages `typicms/events`, `typicms/objects`, `eluceo/ical` (removed in step 1; they did not block PHP 8.1), and the Croppa image engine (thumbnails generated after the upgrade are encoded by a different library). | See decisions D1–D10 and D-S1-1…9. |
| 9 | **Production stores all files on Amazon S3**; dev and tests use the local `public` disk, so S3 is not covered by tests or the golden master. Flysystem 1 → 3 (L9) changes S3 error handling (writes return `false` instead of throwing) and Croppa 8 changes the thumbnail redirect target and needs a local `tmp_disk` | §2.3. S3 checks against MinIO / a separate test bucket after steps 1 and 5 (§8, D7, D8). The production bucket is never used for tests |

Recommended order: **5 framework steps, one major at a time (8 → 9 → 10 → 11 → 12 → 13)**, plus a preparatory step 0. Each step ends with the full test suite green (§8).

---

## ⚠ OPEN BEFORE DEPLOYING TO PRODUCTION

**Nothing from this upgrade (including step 0 and the D1/D7 commits) may be deployed to production until every item below is closed.** Production stores all files on Amazon S3; dev and the test suite use the local disk, so the S3 path is not verified locally yet (D8 postponed on 2026-10-06). The production bucket and production credentials are never used for testing and nothing is written to them.

| # | Item | Applies to | Status |
|---|---|---|---|
| O1 | **Local S3 test (MinIO, D8)** with its own bucket and credentials and a separate DB copy (not `akademija`): upload (image + PDF; object under `files/`, ACL `public-read`, `Content-Type`, `_1` suffix on a duplicate name), `Storage::url()` links (admin file form, public `_documents` link), `Storage::temporaryUrl()` (presigned, expires after 5 min), an image through Croppa (first request renders, stores the crop, 301; note the target; second request reuses the crop), admin file-manager thumbnails (`thumb_sm`), deleting a file (source and all crops removed), an S3 failure during upload. Run it on the **pre-upgrade code first** to record the reference, then on every step. Step 0 is included: step 0b already updated `aws/aws-sdk-php` 3.173 → 3.337.3 (R19). **Step 1 adds:** Flysystem 3 + `league/flysystem-aws-s3-v3` 3.32, `'throw' => true` on `s3` (a failed upload must raise an error and save nothing), the `croppa_crops` branch (crop rendered from the S3 source via the local `tmp_disk`, stored in the bucket at the same key, `301` to `APP_URL/<cropPath>`, reused on the next request, deleted with the file). Lift the `aws/aws-sdk-php` 3.337.3 pin only after these pass. **Result 2026-10-22 (MinIO, `tools/s3-test/`, report `tools/s3-test/S3_TEST_REPORT.md`):** pre-upgrade code (`development`, L8.83 / PHP 7.4) and step 1 (L9.52 / PHP 8.1) give the same result for every check: same objects, `Content-Type` and `x-amz-acl: public-read` on every write, `_1` suffix, links, temporary URL (`X-Amz-Expires=300`, refused after expiry), Croppa crop rendered/stored/reused/deleted, 500 and nothing saved on an S3 failure. Expected differences only: the Croppa redirect is absolute (`APP_URL/<cropPath>`, same target, D-S1-1(c)), and Laravel 9 fails earlier on an S3 error (`UnableToCheckFileExistence` in the name check instead of the AWS error), same outcome. **One step 1 regression found and fixed:** on S3 `url(null)` threw a `TypeError` → `/api/files` 500 for every folder with sub-folders (§14, 1e). **Step 2 (2026-10-29, L10.50.3 / PHP 8.2):** identical to step 1 in every check, S3 request trace identical line by line; the only difference is a 19-byte larger 404 page (Laravel 10 `csrf_field()` adds `autocomplete="off"` in the logged-in navbar, not S3-related, report difference 5). **Step 3 (2026-10-29, L11.57.1 / PHP 8.4):** identical to step 2 in every check, trace identical line by line; only the charset case of the HTML 404 pages (`utf-8`, Symfony 7, report difference 6). **Step 4 (L12.70.2): MinIO run skipped by the owner's decision**; the only S3 checks for step 4 are `Api/FilesS3UrlTest` and the R22 check of `App\Filesystem\AwsS3V3Adapter` against L12. **Step 5 (2026-11-02, L13.39.0 / PHP 8.4, the final run covering steps 4 and 5; `akademija_s3test` only):** identical to step 3 in every check, S3 request trace identical line by line (173 requests). Differences: the version line, log timestamps, and the two Croppa redirect-target 404 pages are **12,110 bytes larger** (d1 52,156 → 64,266 B, d2 52,147 → 64,257 B). **Explained (2026-11-03), not a regression, not visible in production:** with the S3 test env's `CACHE_DRIVER=array` (a taggable store) and `MODEL_CACHE_ENABLED=true`, genealabs 11.0.1 (step 3) returned incomplete menu data within one request, so the menus on that page had no sub-items; genealabs 13 does not. Rendering the same page with the step 3 code and the L13 code side by side against `akademija_s3test` + MinIO: array cache 48,471 vs 60,581 B (anonymous); with the model cache off, or with `CACHE_DRIVER=file`, both 60,581 B. Dev and the golden master use `file`, and their 404 page is identical in every step. **Production uses `CACHE_DRIVER=file`** (checked by the owner 2026-11-03), so production never showed the incomplete menus and nothing changes there. No repeat on `upgrade/step-4` needed (the difference is explained). **Still open:** a separate non-production **AWS test bucket** with the production bucket settings for what MinIO cannot reproduce (per-object ACLs, Object Ownership, Block Public Access, see the report); the `aws/aws-sdk-php` pin (keep it until the AWS test bucket run). **Test server (2026-11-04):** its first phase uses the local disk, not S3 — so it does not close O1, O2(c) or O3; the file-related checks are repeated there after the switch to the non-production S3 test bucket (§18.4) | step 0, steps 1–5, D7 | **MinIO done for step 0 code and steps 1–3 and 5** (step 4 covered by the final run); the AWS test bucket open |
| O2 | **Production checks (read-only, done by the owner):** (a) is `AWS_URL` set in the production `.env`; (b) the bucket's Object Ownership / ACL setting (ACLs enabled? uploads send `public-read`) and Block Public Access; (c) where a Croppa thumbnail redirects to today: open a core-presenter thumbnail (e.g. an announcement image in the admin list, URL `/storage/…-x54.jpg?token=…`) in a browser and note the status and the `Location` of the 301, and whether the image finally loads — compare with the step 1 `croppa_crops` result (`APP_URL/<cropPath>`). On MinIO (2026-10-22) both branches answer `301` to the same target (L8 `/files/x-240x180.jpg`, step 1 `http://localhost:8081/files/x-240x180.jpg`), and **that target returns 404 on the app on both branches** (nothing serves `/<cropPath>` locally); whether production serves it is exactly this check; (d) **`APP_URL` in production is the public site URL** (the crop redirect is built from it) | Croppa decision (§2.3, D-S1-1), R18, R20 | open |
| O3 | **Every change in steps 1–5 whose S3 behaviour could not be verified locally**, listed here as each step is done. **Step 1 (done, not verified on S3):** Flysystem 3 + `league/flysystem-aws-s3-v3` 3.32.0 (§2.3), `config/filesystems.php` (`$s3` once, `use_path_style_endpoint` default false, `'throw' => true`, new `croppa_crops` disk), Croppa 8 (`config/croppa.php`: crops disk by `FILESYSTEM_DRIVER`, `tmp_disk` `local`, quality 75, upsize), `aws/aws-sdk-php` pinned 3.337.3; since 1e the `s3` driver is registered in `AppServiceProvider` (`App\Filesystem\AwsS3V3Adapter`, `url(null)`). **All of these verified on MinIO 2026-10-22 (O1)**; still unverified on AWS itself (per-object ACL, Object Ownership, Block Public Access, AWS DNS/regions) → AWS test bucket. **Step 2:** no S3-related package or config changed (Flysystem adapter 3.32.0, AWS SDK 3.337.3, Croppa 8.0.1 unchanged; `Illuminate\Filesystem\AwsS3V3Adapter` byte-identical, R22); framework 10.50.3 + PHP 8.2 verified on MinIO 2026-10-29 (identical to step 1). **Step 3:** no S3 package or config changed either (adapter 3.32.0, SDK 3.337.3, Croppa 8.0.1; `Illuminate\Filesystem\AwsS3V3Adapter` byte-identical; `formatS3Config()` only adds a `credentials` provider branch, unused); Laravel 11.57.1 + PHP 8.4.27 + Symfony 7.4 verified on MinIO 2026-10-29 (identical to step 2). **Step 4:** no S3 package or config changed (adapter 3.32.0, SDK 3.337.3, Croppa 8.0.1); L12 `Illuminate\Filesystem\AwsS3V3Adapter` constructor widened, `FilesystemManager` scoped-disk / enum changes (unused) → `App\Filesystem\AwsS3V3Adapter` unchanged (R22); verified together with step 5 by the final MinIO run. **Step 5:** no S3 package or config changed (adapter 3.32.0, SDK 3.337.3, Croppa 8.0.1); L13 `Illuminate\Filesystem\AwsS3V3Adapter` adds `providesTemporaryUploadUrls()`, constructor and `url()` unchanged; `FilesystemManager` / `FilesystemAdapter` refactors do not touch `createS3Driver()` with our config → `App\Filesystem\AwsS3V3Adapter` unchanged (R22); **verified on MinIO 2026-11-02** (identical to step 3, O1). Still unverified on AWS itself → AWS test bucket (O1). Later: any later `aws/aws-sdk-php` update | steps 1–5 | open (AWS test bucket) |
| O4 | D7 (`temporaryUrl()` fallback for local disks, commit `e4497d6`): verified with a dummy S3 disk config (no network) that an `s3` disk gets no callback and still returns a presigned URL and the same `url()`. Confirm once more on MinIO (O1). **Confirmed on MinIO 2026-10-22** (pre-upgrade code and step 1): the `s3` disk gets no callback and returns a real presigned `GetObject` URL (`X-Amz-Algorithm=AWS4-HMAC-SHA256`, `X-Amz-Expires=300`); it opens, and after 305 s MinIO refuses it (`AccessDenied: Request has expired`); `url()` unchanged. Re-checked with O1 in every later step | D7 | done on MinIO (re-check with O1 per step) |
| O5 | **Production server:** PHP **8.1** (step 1) / **8.2** (step 2) / **8.4** (step 3, tested 8.4.27; extensions in STEP3_PLAN §6) with `gd`, `intl`, `zip`, `pdo_mysql`, `bcmath`, `mbstring`, `curl`, `xml` (the Dockerfile set); confirm the production OS/Debian release and align the Dockerfile tag (now `php:8.4-apache-bookworm`, D-S1-4 / D-S2-7 / D-S3-1). Production installs only with `composer install` from the lock, Composer ≥ 2.7 (STEP3_PLAN §6). **Step 5 (final, PHP stays 8.4):** install with **`composer install --no-dev --optimize-autoloader`** from the committed lock (never `composer update`), as the web server user; **`APP_DEBUG=false`** in the production `.env`. **Debugbar must not be active in production** (it is a dev package; Debugbar 4 injects its widget into every HTML page): check after the deploy that `vendor/barryvdh/laravel-debugbar` does not exist, that the page source of a public page and of an admin page contains neither `Laravel Debugbar Widget` nor `phpdebugbar`, and that `/_debugbar/open` returns 404 | steps 1–5 | open |
| O6 | **Deployment steps** after deploying **each** step: `php artisan permission:cache-reset`, `php artisan cache:clear`, `php artisan view:clear`, `php artisan config:clear` (or `config:cache`), `php artisan route:clear`. Step 1: the permission cache reset is mandatory: a cached Permission 3 entry breaks Permission 6 (§14, R10); `cache:clear` also drops the genealabs 0.11 model cache. Step 2: `cache:clear` is mandatory too, the genealabs 0.13.9 cache key format differs from 0.12.5 (R11); the Permission cache format is unchanged (6.25). **Every step: run these `artisan` commands as the web server user, not as root**, or fix the ownership of `storage/` and `bootstrap/cache` afterwards (`chown -R <web user> storage bootstrap/cache`): in step 3e an `optimize:clear` run as root left a root-owned file-cache directory and 264 of 429 golden-master URLs returned 500 (STEP3_PLAN §6). **Step 4: `cache:clear` mandatory again** (genealabs 12.0.4 cache keys; also drops cache entries serialized with Carbon 2 objects); after `view:clear` open a few pages before traffic (O9). **Step 5: `cache:clear` mandatory again** (genealabs 13.2.1: every cache key changes, `builder:` + sha1), **and also on a rollback** to step 4 or earlier: a cache written by genealabs 13 and read by genealabs 12 makes the boot fail (`TypeError` in `CachedBuilder::preventHashCollision()`, seen on the trial). **Stale package-discovery cache (step 5):** `bootstrap/cache/packages.php` / `services.php` from before the update still name Debugbar 3's `Barryvdh\Debugbar\ServiceProvider`, which no longer exists, so the first boot fails (seen on the trial). A normal `composer install` (with its scripts) regenerates them without booting the app; if composer runs with `--no-scripts`, or the first boot fails anyway: as the web server user, delete `bootstrap/cache/packages.php` and `bootstrap/cache/services.php`, then run `php artisan package:discover` (artisan itself boots the app, so `package:discover` / `clear-compiled` cannot run while the stale files are there). Do not run `route:cache` / `view:cache` (they fail, §16) | steps 1–5 | open |
| O7 | **Mailgun:** send the contact form and a password-reset mail through Mailgun (Symfony Mailer since step 1) with a **non-production** Mailgun domain/key (sandbox), never the production credentials; check delivery and the `From` header | step 1 | open |
| O8 | **Manual checks after step 1** (§8 list), incl. R16: save a user with a normal e-mail address in the admin (validated by `egulias/email-validator` 4.0.4 since step 1) and check an invalid one is still rejected; Excel exports (R13, zipstream 3). **Known issue (found in step 3, existing, not fixed — D-S3-13):** the module Excel exports return **500 already today** (L10 and identically L11): `ItemList.vue` `exportUrl()` builds `fields` but never adds them to the query, so `Export::__construct()` calls `selectFields(null)` and the pinned core `Base::scopeSelectFields(…, string $fields)` throws a `TypeError`. A fix needs a Vue or core change → Stage 2, separate decision. Step 4: identical on L12 (still broken). **Step 5 (2026-11-03): the read-only parts are done** (§18.3): 61 admin GET pages rendered as the superuser, L11 (step 3 code) vs L13: 57 byte-identical, 4 differ only by the render setup; password-reset forms identical; no registration / e-mail verification routes in either version; Excel exports identical (10 module exports the same known 500, the users xlsx identical sheet and styles). **Still open, done by the owner on the Linux test server (not on production, not on the dev DB):** saving in the admin, the contact-form mail, the file-manager thumbnails — exact steps in §18.4 | steps 1–5 | open (owner's checks on the test server) |
| O9 | **Cold compiled views after `view:clear` — two separate findings, both to check on the Linux test server before deploying (the deploy runs `view:clear`, O6).** **(a) Unexplained: the logo incident (step 4b, 2026-11-02, Laravel 12):** on one golden-master capture taken right after `view:clear` (no warm-up), `/sr/login` answered **200 without the site logo** (`users::_logo` → `core::public._logo`, a static `<img>`; neither the logo nor the `<h1>` fallback was rendered); the next 6 requests and the re-capture were correct. **Not reproduced** on Laravel 13 in 5 cold rounds (2026-11-03, see (b)) and **not explained**. **(b) Confirmed: a race on the Windows bind mount (dev only), a different symptom:** in 2 of 2 cold rounds at parallelism 12 (none of 3 at parallelism 6), 3 pages answered **500** (`/en/login`, `/sr-latn/login`, `/en/password/reset`: `File does not exist at path …/storage/framework/views/<hash>.php`, view `users::_status`). Laravel 13 writes compiled views atomically (`BladeCompiler::compile()` → `Filesystem::replace()`: temp file + `rename()`), but on the Docker Desktop bind mount of a Windows folder a replace leaves a moment with no file, and `CompilerEngine::get()` retries a missing compiled file only for a view the same process compiled before. Control: 2 rounds at parallelism 12 with `VIEW_COMPILED_PATH=/tmp/views` (the container's own Linux filesystem) were 429 / 429 identical. **To do on the Linux test server (the production setup), as the web server user:** `php artisan view:clear`, open a few pages, capture a warm baseline (`tools/golden-master/capture.php <label>-warm --base=<test server URL>`, with `GM_API_TOKEN` = the API token of a superuser in the test server's DB, as in `tools/golden-master/README.md`); then 5 rounds of `php artisan view:clear` immediately followed by a capture **without warm-up** — 3 rounds with `--parallel=6`, 2 with `--parallel=12` — and compare each with the warm baseline (`compare.php`). Expected: 429 / 429 identical in every round; any 500 (`File does not exist`) or a page without the logo (`<img class="logo"`) is a finding. Until then the deploy rule stays: after `view:clear`, open a few pages before traffic (O6) | deploy | **open** |
| O10 | **Known issue, to be FIXED in this phase** (after 5d, in its own separate commit; cause and proposed fix shown to the owner and approved first, CLAUDE.md): **`/admin/sections` returns 500** — `Method TypiCMS\Modules\Pages\Http\Controllers\SectionsAdminController::index does not exist`. Existing, not caused by the upgrade: identical on Laravel 11 (step 3 code) and Laravel 13 (found by the §18.3 admin render, 2026-11-03). The page sections themselves (`/admin/pages/{page}/sections/create`, `…/{section}/edit`) answer 200. **Fixed 2026-11-03 (own commit after 5d, owner-approved):** cause — `Modules/Pages/Providers/RouteServiceProvider.php` registered three admin routes whose `SectionsAdminController` methods have never existed (since the initial import): `POST admin/pages/{page}/sections/sort` → `sort`, `GET admin/sections` → `index`, `DELETE admin/sections/{section}` → `destroyMultiple`. Nothing used them (read-only check: no use of the route names or paths in code, views, Vue/JS, built assets, config or tests, and none in the 146 text columns of the dev DB; the four `page_sections` permissions are by name and stay in use by the remaining routes; `PageSection::indexUrl()` / `editUrl()` and the section views' back buttons do not reach the removed names). **Fix: the three routes removed** (4 lines incl. one blank line; the routes the page form uses, lines 29–32 and the API lines, unchanged). Test first: `Admin/PageSectionRoutesTest` (4 tests) failed 3 of 4 without the fix, passes with it. Route dump **277 → 274**, only these three removed (names, actions, middleware of every other route identical). (Step 4 ended with 278 routes; the 278 → 277 came in step 5c (`900e918`, Debugbar 3.16 → 4.4.5, dev only): Debugbar 3's `GET _debugbar/assets/javascript` (`debugbar.assets.js`) and `GET _debugbar/assets/stylesheets` (`debugbar.assets.css`) were replaced by Debugbar 4's single `GET _debugbar/assets` (`debugbar.assets`); its other four routes were replaced one for one, and `/.well-known/change-password` also accepts `QUERY` — saved L12 / L13 route dumps of 4f and 5c.) Suite **87 tests, 632 assertions, OK** (as `www-data`). Golden master `before-o10` (without the fix) vs `after-o10` (with it), same day, `view:clear` + warm-up each: **429 / 429 identical**. Behaviour now: `/admin/sections` **404** (admin error page) for a logged-in user (was 500) **and when logged out (was the redirect to the login page)**; `DELETE admin/sections/{section}` and `POST admin/pages/{page}/sections/sort` **405** (would have been 500) | upgrade phase | **done** |
| O11 | **Known issue, Stage 2 (recorded, not fixed — owner's decision 2026-11-03):** six more routes point to controller methods that do not exist, so each answers **500** when the request is sent by hand. Found by checking every registered route for its controller method (2026-11-03). (1) News: `GET api/news/{news}/files` → `files`, `POST api/news/{news}/files` → `attachFiles`, `DELETE api/news/{news}/files/{file}` → `detachFile` (`Modules/News/Providers/RouteServiceProvider.php:52–54`; `News ApiController` has only `index`, `updatePartial`, `destroy`). (2) `PATCH api/translations/{translation}`, `PATCH api/roles/{role}`, `PATCH api/tags/{tag}` → `updatePartial` (`packages/typicms/translations/src/Providers/RouteServiceProvider.php:31` and `packages/typicms/roles/src/Providers/RouteServiceProvider.php:31`, both pinned copies; `Modules/Tags/Providers/RouteServiceProvider.php:50`; their `ApiController`s have only `index` and `destroy`, Tags also `tagsList`). **The admin does not call them:** `<files-field>` on the News form makes no HTTP request — it submits the chosen files as the hidden `file_ids` input with the News form, and `Files\Traits\HasFiles` syncs them on save; no Vue / JS source and no built bundle in `public/js` contains `api/news/…/files`. The only `PATCH` sender for module lists is `ItemList.vue` (bulk publish / unpublish, status button, position input); the translations, roles (package view and the app override) and tags lists set `:publishable="false"` (the publish / unpublish actions are not rendered) and have no status button or position input; their checkboxes are for delete (existing `DELETE` routes). **The same in every version** (existing since the initial import, not caused by the upgrade). **`/api/news/1019/files` is the known 500 in the golden master** (one of its 429 URLs; 1 × 500 in every capture). **Recommendation for Stage 2: remove the six routes** (as O10; test-first with "every route has its controller method"): by hand `GET` would then answer 404, `POST` / `PATCH` / `DELETE` 405; the golden master would show one expected difference (`/api/news/1019/files` 500 → 404); the two pinned-copy changes go into their `PATCHES.md` | Stage 2 | open (Stage 2) |
| O12 | **`public/mix-manifest.json` for production (found 2026-11-03).** The admin and public layouts (`resources/views/vendor/core/{admin,public}/master.blade.php`) call `mix('…')` **only when `APP_ENV=production`** (otherwise `asset('…')`). `mix()` reads `public/mix-manifest.json`, which is **git-ignored and not in the repository**: deployed from git with `APP_ENV=production` and without that file, **every page answers 500**. The test server runs `APP_ENV=staging` (approved) and therefore **does not verify this**. The local manifest (from the initial project, 2026-09-28) does not describe the committed bundles. A manifest entry is the file's path plus `?id=` = the first 20 hex characters of the md5 of the file (Laravel Mix `version()`; confirmed on the five CKEditor entries, which match the committed files). Committed files (md5, first 20 hex): `js/admin.js` `4ca9e97cc6b75683f8d1`, `css/admin.css` `8f745cd0de22ad90d325` (since `3f692aa`, sidebar 300px, §20; before: `2a7434cfe5f624491831`), `js/public.js` `2440a8c8d700de8188a2`, `css/public.css` `317e3336bc57c1826547` (the old local manifest has `e28f10c8…`, `b380c4a3…`, `faed9097…`, `22aae41c…`). **Read-only check on production (owner):** (1) does `public/mix-manifest.json` exist, and its content; (2) `md5sum public/js/admin.js public/css/admin.css public/js/public.js public/css/public.css public/components/ckeditor4/ckeditor.js` — do the first 20 characters equal the manifest's ids (manifest matches the deployed files) and the committed values above (production serves the repository's bundles)?; (3) how production is deployed (e.g. `git pull` keeps an untracked manifest; an rsync / copy may delete it). **Proposal, without changing the built bundles:** if production's manifest matches its files and the files equal the committed ones → keep production's manifest in place on every deploy (it is not in git, so a `git pull` leaves it) and check it after the deploy; otherwise → generate the manifest on the server from the deployed files with a small script that applies the same rule (path + first 20 hex of md5) to the ten paths of the current manifest — the bundles are only read, the ids then describe exactly the deployed files. Committing a manifest (a `.gitignore` change) is possible later but ties it to the bundles in git. Needs the owner's decision before the production deploy | production deploy | open |
| O13 | **Known issue, Stage 2 (recorded, not changed — owner's decision 2026-11-05): the admin-API rate limit is shared by everyone** (found 2026-11-04 in the test-server rehearsal, existing). `app/Providers/RouteServiceProvider.php` defines `RateLimiter::for('api', …)` → `Limit::perMinute(60)` without `->by()`, so every request uses the same key: **60 requests a minute for all users and all IPs together, on production too** (identical in the Laravel 8.30.1 code production runs and in Laravel 13; unchanged since the initial import). Measured on the local rehearsal: two users alternating got 30 + 30, then `429` with `Retry-After: 58`. Each admin list, file-manager or file-picker load costs one request, each status / position change one more; when the limit is reached, a list shows an error instead of rows for up to a minute (README of the test server, "The admin-API limit"). Behind the test server's proxy the app sees the proxy's IP for every visitor (no trusted proxies), which makes no difference for this global key. **Recommendation (Stage 2, not done now):** consider a per-user limit, e.g. `Limit::perMinute(60)->by($request->user()?->id ?: $request->ip())`. That changes the app's behaviour, so it needs the owner's approval, its own commit and a test; a limit by IP behind a proxy also needs the trusted proxies set first | Stage 2 | open (Stage 2) |
| O14 | **Stage 2: the compiled public CSS does not match its sources (found 2026-11-12, throwaway build; not changed).** `public/css/public.css` (what visitors see, from the production copy `13df0e2`) was built with **Bootstrap 4.6** and from a **different version of `resources/scss/public`**: it has rules that are in no SCSS file (`.top-header`, `.lang-item`, `.display-small-none`, header paddings 130px, `top` 50px), and the SCSS has rules the CSS lacks (`.lang-switcher-item:last-child { display: none }`, `.temp-menu > li:last-child { display: none !important }`). The lock files pin Bootstrap 4.5.3. A rebuild would change the public site, so **no build output for the public site may be committed** until the SCSS is reconciled with the deployed CSS and Bootstrap 4.6 is pinned (frontend and build changes, need approval). Details: section "Hand-made changes that a build must not lose" | Stage 2 | open (Stage 2) |
| O15 | **Stage 2: the newsletter box's submit button uses the translation key `login`** (`resources/views/vendor/news/public/index.blade.php:143`, `<button type="submit">{{ __('login') }}</button>` in the "Желите ли да примате обавјештења?" box). Since the translation step (2026-11-12) it shows "Пријава" / "Prijava" in sr / sr-latn; en shows "login" (lowercase, a login word on a subscribe button). Proposal: a dedicated key, e.g. `__('Subscribe')` → "Пријави се" / "Prijavi se" / "Subscribe" (a Blade change, needs approval) | Stage 2 | open (Stage 2) |
| O16 | **Stage 2: the admin history search answers 500 (found 2026-11-16, existing; not changed — owner's decision, option a).** The dashboard history (`resources/views/vendor/dashboard/show.blade.php`, identical to TypiCMS's) sends `filter[title,historable_type,action,user_name]=…`, and the pinned `packages/typicms/history/src/Http/Controllers/ApiController.php` allows that OR filter (`AllowedFilter::custom('title,historable_type,action,user_name', new FilterOr())`). `user_name` is not a column of `typicms_history`: it is a SELECT alias (subquery on `users` via `user_id`), and SQL cannot use it in `WHERE`, so every search fails with `Unknown column 'user_name'`. **Users cannot trigger it:** `History.vue` has a `search()` method but nothing calls it (no search input, no event), the same in `13df0e2` / production; only a hand-made API request with an admin token reaches it. **Future fix (option b), together with a history search box if one is added:** in the pinned history package filter the user through `user_id IN (SELECT id FROM users WHERE CONCAT(first_name, ' ', last_name) LIKE …)` instead of the alias, with a `PATCHES.md` entry and a test (`GET /api/history?filter[title,historable_type,action,user_name]=x` → 200); no `admin.js` build needed | Stage 2 | open (Stage 2) |
| O17 | **Stage 2: the file manager's heading ignores the user's own admin language (found 2026-11-16, existing; not changed — owner's decision).** The heading / first breadcrumb of the file manager is the root folder name, built by the API: `Modules/Files/Http/Controllers/ApiController.php:59`, `__('Files', [], config('typicms.admin_locale'))`. API requests do not run the `AdminLocale` middleware, so `typicms.admin_locale` there is the **site** setting (`config.admin_locale`), not the user's `locale`. A user who chose sr-latn while the site setting is sr sees "Датотеке" in Cyrillic (before 2026-11-16: "Фајлови"); everything else on the page follows the user's language. The same in `13df0e2` / production. Possible fix (a module change, needs approval): name the root folder in the Vue file manager with `$t('Files')`, or pass the user's locale to the API | Stage 2 | open (Stage 2) |
| O18 | **The Advertismentboards module (bulletin board, "Огласна плоча") is removed (2026-11-17, owner's option A, §19). Announcements is unchanged.** **Deploy step: on production, unpublish page 35 "Огласна плоча" in all three languages (sr, sr-latn, en) in the admin (Pages → "Огласна плоча", "published" off in each language) BEFORE deploying this code.** Unpublished, `/oglasna-plocha`, `/sr-latn/oglasna-ploca` and `/en/board` give the normal 404 page and the sitemap no longer lists them (checked on dev, §19). With the code gone and page 35 still published, page 35 (`module = advertismentboards`) would have no module route; what the Pages module would show then was **not checked**, so the order matters. After the deploy, in addition to O6 (`cache:clear`, `view:clear`, `config:clear`, `route:clear`; the provider is gone from `config/app.php`): the three URLs answer the 404 page, `/sitemap.xml` does not list them, an announcement detail page answers 200, the admin sidebar no longer shows "Огласна плоча". **Editors, in the admin (content, not code; on production):** 12 links point to the board or its deleted items (the item links already answer 404 today) — remove or replace them: (1) **the "Oglasna ploča" button on "Međunarodna saradnja"** (page 77, section 194 "Konkursi", sr `/oglasna-plocha`, sr-latn `/sr-latn/oglasna-ploca`); (2) page 92 "Prijemni ispit", section 245 "Пратите огласну плочу" (sr, `https://au.unibl.org/oglasna-plocha`, link text "Олгасна плоча"); board items, sr and sr-latn: (3) page 37 "Grafika", section 44; (4) page 53 "Grafički dizajn", section 69; (5) page 38 "Slikarstvo i intermedijalna umjetnost", section 74 (these three: `…/pripremna-nastava-studi-ski-program-likovnih-um-etnosti`); (6) page 58 "Grupa MONTAŽA", section 90; (7) page 59 "FTV režija", section 94 (both `…/pripremna-nastava-studi-ski-program-dramskih-um-etnosti`); (8) page 61 "Muzička teorija i pedagogija", section 130 (`…/pripremna-nastava-studi-ski-program-muzichke-um-etnosti`); (9) page 31 "Dani Vlade Milosevića", section 104 "O danima" (`…/dani-vlade-s-miloshevi-a-2021`, a link with no text); news (10) 336 "Preliminarne rang liste prijemnih ispita za 1. ciklus studija" (sr-latn), (11) 338 "Konačne rang liste prijemnih ispita za 1. ciklus studija" (sr, sr-latn), (12) 355 "Preliminarne rang liste prijemnih ispita u drugom roku" (sr, sr-latn). (Dev DB, read-only, 2026-11-17; production's content may have changed since the dump.) | production deploy | open |
| O19 | **Admin sidebar reorganised; who sees what is set by roles (2026-11-17, §20).** The code (`10eb8f4`) only orders and groups the sidebar; **each item is still shown by its module's own permission**, and every admin / API route checks the same permission (179 of 181 routes; the other two are the admin language switch and `api/tags-list`), so a hidden module also answers 403 by URL. **The roles are set by the owner in the admin (Roles, Users), not by code or a migration** — on the test server first, then on production after the deploy. Saving a role in the admin creates missing permission rows by itself (`storeNewPermissions`), so no database step is needed. **State on dev (production dump, read-only 2026-11-17):** no user has a role; users 1, 3, 5 (active) and 4 (inactive) are superusers, so today everyone who can log in sees everything; roles "administrator" (TypiCMS default) and "Administrator akademije" have 0 users. Check the same on production first. **Steps:** (1) **Roles → new role "Urednik" (editor):** "Access dashboard"; Modules: News, Announcements, Biographies, Class schedules, Files, Galleries — Read, Create, Update, Delete; "See navbar" and "See history" are the owner's choice. (2) **Roles → "Administrator akademije" (administrator):** keep News, Biographies, Banners, Files, Galleries (all four actions); add Pages and Page sections (Create, Update, Delete; Read is there), Announcements and Class schedules (all four); remove "read menus", "read menulinks" and "See settings". Saving also drops its 4 leftover advertismentboards permission links (O18). (3) **Role "administrator" (TypiCMS default):** assign it to nobody (it would show Menus, Translations, Content blocks, Users and Roles), or delete it. (4) **Users:** give each person "Urednik" or "Administrator akademije", and **only then** untick "Superuser" for everyone who must not see KONFIGURACIJA and PRISTUP (a user with neither a role nor the flag gets 403 on the dashboard). Superadmins keep the flag. (5) **Check**, logged in as a test user of each role: editor — Dashboard; News, Announcements, Biographies, Class schedules; MEDIJI: Files, Galleries; administrator — the same plus Pages and Banners; superuser — all of §20; and a hidden module's URL (e.g. `/admin/users`) answers 403. **Known gaps (a)–(c), fixed in code by O20:** (a) collapsed sidebar groups not remembered for non-superusers → R3; (b) class-schedule item edit 403 → R2; (c) any role could clear the cache by URL → R6 | production deploy (admin, owner) | open |
| O20 | **Roles and permissions review, R1–R7 fixed in code (2026-11-17, `ROLES_REVIEW.md`).** R1: only a superuser can set the superuser flag or roles, and only a superuser can edit a superuser account (pinned `typicms/users`); R2: class-schedule item edit checks `update classschedules`; R3: saving sidebar preferences checks `update preferences` (pinned `typicms/users`); R4: the CKEditor page list (`api/pages/links-for-editor`) is open to any logged-in admin user; R5: `api/tags-list` needs a login; R6: clearing the cache checks `read settings`, the same as the Settings page with its button (pinned `typicms/settings`); R7: an API list without `fields` answers 422, not 500 (pinned `typicms/core`). Pinned-package changes: section "Hand-made changes that a build must not lose". Tests: `tests/Feature/Admin/RolePermissionsTest.php` (20 tests). **Rule until this is deployed to production: never give "update users", "create users" or "update roles" to a role** (any of them lets a non-superuser make themselves superuser or give themselves any role; after the deploy, "update roles" still lets its holder add any permission to any role, so it stays for superusers only). **Permissions:** the 20 permissions read/create/update/delete for announcements, categories, classschedules, departments and newsletters are not in the database yet; they are created when the owner ticks them and saves a role in the admin (O19), so no database step is needed. **R8 open (owner's decision):** leftover permissions (4 × advertismentboards, `update preferencess`, `change locale`, `clear cache`); no effect for users; list and how to remove them in `ROLES_REVIEW.md` R8 | production deploy | R1–R7 done (not committed); R8 open |

---

## Hand-made changes that a build must not lose

The first commit `13df0e2` is a copy of the production code (owner, 2026-11-12). Two hand-made changes in it are the production fix for images in CKEditor. They are kept on purpose (TRANSLATIONS_REVIEW.md, section "CKEditor"):

| File | Change | Why |
|---|---|---|
| `public/components/ckeditor4/config.js` | `CKEDITOR.editorConfig`: `config.allowedContent = true;` and `CKEDITOR.dtd.$removeEmpty = false;` (the only difference from TypiCMS's copy and from CKEditor 4.15.1) | turns off CKEditor's content filter, so images keep their `style` / `width` / `height` attributes and other HTML is saved as entered. Empty elements (icon `<i>`, `<span>`) are kept |
| `Modules/Files/Presenters/ModulePresenter.php` | `image()` returns `Storage::url($path)` directly, without a Croppa thumbnail (ignores width / height / options) | files are on S3; the file manager, the picker and the lists show the original image from storage |
| `public/components/ckeditor4/config-full.js`, `config-light.js` | `language: 'en'` instead of `language: $('html').attr('lang')` (owner's decision 2026-11-12, option A) | `<html lang>` in the admin is the admin language (`config.admin_locale` / the user's `locale`). CKEditor ships no `lang/sr.js` / `sr-latn.js` here, and with `sr` it stops with `Cannot set properties of undefined (setting 'dir')`, so no editor appears. CKEditor's own toolbar and dialogs are now always English; the content is not affected |

**The build** (`npm run production`, `webpack.mix.js`) copies from `node_modules/ckeditor4` into `public/components/ckeditor4` and overwrites exactly these:
- `ckeditor.js`, `contents.css`, `lang/{en,es,fr,nl}.js`;
- the plugins `dialog`, `dialogadvtab`, `div`, `image`, `image2`, `justify`, `link`, `magicline`, `panelbutton`, `pastefromgdocs`, `pastefromword`, `pastetools`, `scayt`, `showblocks`, `specialchar`, `table`, `tableselection`, `tabletools`, `widget`, `wsc`;
- `skins/`.

All of them are identical to CKEditor 4.15.1 today. **`config.js`, `config-full.js` and `config-light.js` are not among them** (so a build keeps both fixes), and neither are `custom.css` or the plugins `adv_link`, `codemirror`, `oembed` and `uicolor`. The build also writes `public/js/{admin,public}.js`, `public/css/{admin,public}.css` and `public/mix-manifest.json`.

**Rules**
- **`npm ci` only, never `npm update`** (and no `npm install` without the lock file). `package.json` allows `^4.12`, and the lock files pin CKEditor **4.15.1**. A newer 4.x would replace `ckeditor.js`, the skins and the copied plugins next to TypiCMS's older extra plugins. From 4.23 on, CKEditor 4 is the commercial "LTS" line and needs a licence key.
- **A CKEditor file that has to differ from the original must not be on the copy list above,** or the next build overwrites it. Otherwise it has to come off the list (a `webpack.mix.js` change, needs approval).
- **The test-server image checks both fixes at build time:** `docker/test-server/Dockerfile` stops if `config.js` no longer contains `config.allowedContent = true`, or if `config-full.js` / `config-light.js` no longer contain `language: 'en'`.

**Throwaway build, 2026-11-12.** An LF `git archive` of `a6b91f7` was built in a separate `node:14.21.3` container with `npm ci` and then `npm run production` and `npm run development`. Nothing was built in the project. The result, compared with the committed `public/`:

| File | Result | Meaning |
|---|---|---|
| CKEditor files written by the build (46 differ) | the same once line endings are ignored (CKEditor ships some CSS / readme / HTML files with CRLF; git stores LF) | no change |
| `public/js/public.js` | the development build differs only in one comment (the build path; the committed bundles were built with `npm run dev` on `C:\xampp\htdocs\academy`) | no hand edit |
| `public/css/admin.css` | identical to the development build | no hand edit |
| `public/js/admin.js` | differs only in the three embedded `resources/lang/{en,sr,sr-latn}.json` (the files are newer than the bundle) and the build-path comments | no hand edit; a rebuild brings in the current translations, as intended |
| **`public/css/public.css`** | **differs in content: 39 places.** (a) Bootstrap: the committed file has Bootstrap **4.6** rules (`.has-validation`, `.navbar-nav-scroll`, `:focus-visible`, `prefers-reduced-motion` for spinners), while the lock files pin **4.5.3**. (b) The site's own styles: the committed file has rules that are in **no** SCSS file (`.top-header`, `.lang-item`, `.display-small-none`, paddings 130px vs 110px, `top` 50px vs 20px / 15px). The SCSS has rules the committed file lacks (`.lang-switcher-item:last-child { display: none }`, `.temp-menu > li:last-child { display: none !important }`) | **the compiled public CSS (what visitors see) does not match the SCSS in git, and was built with a newer Bootstrap.** A rebuild would change the public site: header spacing, the top header, and it would hide the last item of the language switcher and of `.temp-menu` |
| `public/mix-manifest.json`, `js/*.LICENSE.txt` | new files of the build (`mix-manifest.json` is git-ignored, O12) | — |

**So, until the public SCSS is reconciled, no build output for the public site may be committed.**
- For the admin translations only `public/js/admin.js` has to change: after a build, commit only that file. Restore `public/css/public.css`, `public/js/public.js` and the CKEditor files with `git checkout`; `admin.css` is identical anyway.
- Prefer `npm run development`: the committed bundles are development builds, so the diff stays readable.
- Reconciling `resources/scss/public` with the deployed `public.css`, and pinning Bootstrap 4.6 in `package.json` / the lock files, are a separate task. They are frontend and build changes and need approval.

**Pinned TypiCMS packages (`packages/typicms/*`).** A `composer install` / `update` keeps them: they are path repositories, linked into `vendor/`. But replacing a pinned copy with a fresh TypiCMS release (or going back to the Packagist package) would lose these hand-made changes. Every change is in the package's `PATCHES.md`. Changes for the roles review (O20, `ROLES_REVIEW.md`):

| File | Change | Why |
|---|---|---|
| `packages/typicms/users/src/Http/Controllers/AdminController.php` | `store()` / `update()` ignore `superuser` and `roles` unless the logged-in user is a superuser; `edit()` / `update()` of a superuser account answer 403 to a non-superuser | R1: a user with `update users` / `create users` could make themselves superuser or give themselves any role |
| `packages/typicms/users/src/Providers/RouteServiceProvider.php` | `api/users/current/updatepreferences`: `can:update preferences` (was `can:update users`) | R3: non-superusers' collapsed sidebar groups were not remembered |
| `packages/typicms/settings/src/Providers/RouteServiceProvider.php` | `admin/cache/clear`: `can:read settings` (was `can:clear cache`, which every role gets) | R6: the same rule as the Settings page with the "Clear cache" button |
| `packages/typicms/core/src/Models/Base.php` | `scopeSelectFields(?string $fields)`: no `fields` → `ValidationException` (422) | R7: an API list without `fields` answered 500 |

R2, R4 and R5 are changes in the project's own `Modules/` (not pinned).

---

## 1. composer.json

### 1.1 Package-by-package (current → per step → final)

`=` means unchanged. "fork" means a pinned in-repo copy under `packages/` (path repository, same package name and namespace, same code, constraint widened, patches listed in §3).

| Package | Now | L9 (PHP 8.1) | L10 (PHP 8.2) | L11 (PHP 8.4) | L12 | **L13 final** | Notes |
|---|---|---|---|---|---|---|---|
| php | ^7.3 | ^8.1 | ^8.2 | ^8.4 | ^8.4 | **^8.4** | |
| laravel/framework | 8.30.1 | ^9.52 | ^10.48 (locks **10.50.3**) | ^11.0 (locks **11.57.1**) | ^12.0 (locks **12.70.2**, Carbon **3.15.1**) | **^13.0** (locks **13.39.0**, D-S5-4; Carbon 3.15.1) | step 0: 8.83.x. Step 2: 10.49–10.50 are post-EOL security releases (only `unserialize()` guards in the Redis cache/session stores, Forge/Vapor host handling in `TrustProxies`); none applies here (D-S2-4) |
| laravel/tinker | 2.6 | ^2.7 | = (2.11.1 allows L6–L12) | = (2.11.1) | = (2.11.1) | **^3.0** (3.0.2) | dev tool; no code uses it |
| laravel/ui | 3.2 | ^3.4.6 | **^4.6** (4.6.3) | = | = | **^4.6** | auth traits used by `typicms/users`; byte-identical in 3.4.6 and 4.6.3 (only scaffolding commands/stubs differ); 4.6.3 allows L9–L13. Diffs in §9 R9 |
| guzzlehttp/guzzle | ^7.0.1 | ^7.2 | = | = | = | **^7.0.1** kept (locks 7.16.0) | the planned `^7.8` was not needed: the constraint already allows the locked 7.16.0 |
| fideloper/proxy | ^4.2 | **remove** | | | | | built into Laravel 9 (`Illuminate\Http\Middleware\TrustProxies`) |
| fruitcake/laravel-cors | ^2.0 | **remove** | | | | | built into Laravel 9 (`Illuminate\Http\Middleware\HandleCors`, same `config/cors.php`) |
| bkwld/croppa | 4.11 | **^8.0.1** | = | = | = | **^8.0.1** | 8.0.1 supports L9–L13; URL format and signing token are identical (verified). Image engine changes, see D4 |
| eluceo/ical | ^0.16 | **removed in step 1 (1a2)** | | | | | unused, only required by `typicms/events`. Correction: 0.16.1 allows PHP ≥ 7.1 (`>=7.1 \|\| ~8.0.0`), so it does **not** block PHP 8.1; it was removed because it is unused (D-S1-2) |
| genealabs/laravel-model-caching | 0.11 | ^0.12.5 | **0.13.9** (L10 only) | **11.0.1** (`src/` + `config/` identical to 0.13.9, D-S3-3) | **12.0.4** (cache-key fixes + Carbon 3 `diffInSeconds`, D-S4-1; pivot-events → `mikebronner/laravel-pivot-events` 12.0.0, same code) | **^13.2** (13.2.1, D-S5-1; pivot-events → `mikebronner/laravel-pivot-events` 13.1.0) — rewrite, **all cache keys change** (`cache:clear` on deploy and on rollback, O6) | used by `Core\Models\Base` (`Cachable`) and `Roles` (`flushCache`). Step 2 correction: the L10 lines are 0.13.x (L10), 11.x (L10–11), 12.x (L10–12); 12.x hashes eager-load constraints into the cache key and rewrites subquery bindings, i.e. can change what a cached query returns in edge cases. 0.13.9 = only the L10 adaptations (D-S2-1). Marked *abandoned* in favour of `mike-bronner/laravel-model-caching` (same author). See R11 |
| laracasts/presenter | 0.2.4 | **^0.2.9** | = | = | = | **0.2.9** (constraint `^0.2.4` kept) | 0.2.9 allows ~5…^13, same code |
| laracasts/utilities | ^3.2 | ^3.2.5 | = | = | = | **3.2.5** (constraint `^3.2` kept) | |
| laravelium/feed | ^8.0 | **D1** | | | | | abandoned, no L9+ version |
| laravelium/sitemap | ^8.0 | **→ ultrono/laravel-sitemap ^9.5** | ^9.5 | = (9.5.0 allows ^11\|^12) | = | **^10.0** (10.0.0: `src/`, views and config byte-identical to 9.5.0; the pinned `typicms/sitemap` allows `^9.5\|^10.0`, §3.4) | maintained fork: same `app('sitemap')` binding and API, identical config keys and `xml.php` view (diffed). Project uses published views in `resources/views/vendor/sitemap` anyway |
| league/flysystem-aws-s3-v3 | ~1.0 | **^3.0** | = | = | = | **^3.0** (locks 3.32.0, held by the aws-sdk pin) | **CRITICAL: production stores all files (documents and images) on Amazon S3** (default disk = `s3` in production; `public` locally). Flysystem 1 → 3 is mandatory from L9 and changes the S3 adapter. See §2.3 (correction: an earlier version of this plan wrongly said "only configured, not used") |
| aws/aws-sdk-php | 3.173.21 | (step 0b: **3.337.3**) | = | = | = | **3.337.3** (pinned until the AWS test bucket run, O1; then latest 3.x) | S3 client. Already updated in step 0b (within constraints, pulled by flysystem-aws-s3-v3 1.0.30). Not exercised by tests or the golden master (dev uses the local disk). Verify against a test bucket before deploying step 0 (§2.3, R19) |
| maatwebsite/excel | 3.1.27 | ^3.1.70 | = | = | = | **3.1.70** (constraint `^3.1`) | 3.1.70 allows L5.8…L13 → no need for 4.x-dev used by the reference |
| maatwebsite/laravel-sidebar (TypiCMS fork, VCS) | 1.1.6 | = | = | = | = | **= (pinned commit `09d438e`)** | constraint `illuminate/* >=5.0` already allows L13. **Do not** switch to `typicms/sidebar` 2 (new namespace `TypiCMS\Modules\Sidebar`, no `append()`, would require changing all 13 module composers) |
| msurguy/honeypot | ~1.1.5 | = (1.1.7 allows `9.*`) | **^1.5** (1.5.0) | = | = | **^1.5.0** | not used anywhere in code/views; 1.5.0 allows L4…L13. Step 1: no bump needed (D-S1-8) |
| spatie/eloquent-sortable | ^3.9 | ^4.5 | = (4.5.2 allows `^9.31\|^10\|^11\|^12`) | = | = | **^5.0** (5.0.1; kept, not removed, D-S5-5) | not used by any code (Pages uses its own `SortableSectionTrait`); bump only. Step 2 correction: ^5.0 (PHP 8.2) is only required for L13 (D-S2-2) |
| spatie/laravel-permission | ^3.17 | **^6.25** | = | = | = | **^6.25** | v6 allows L8.12…L13. Same tables/columns, no teams. TypiCMS `Role` must be adapted (§3) |
| spatie/laravel-query-builder | ^3.2.3 | **5.7.0 pinned copy + append patch** | **6.4.4 pinned copy + append patch** (done, 2c/2d) | = | = | **6.4.4 pinned copy** | v5/v6 keep `allowedSorts([...])` arrays and `Filter::__invoke` without return type. **But v5 removed `append=`**, which the admin lists use (`thumb`, `department`, `formatted_year`); QB 3 applied every requested append. Step 1: pinned copy `packages/spatie/laravel-query-builder` 5.7.0 with the QB 3.6.3 append code restored (§3.4). **The append patch must be carried into the 6.x copy in step 2.** (v7 would force changes in 26 files) |
| aws/aws-sdk-php (direct pin) | transitive | **3.337.3** | = | = | = | **3.337.3** (MinIO part of O1 done; keep until the AWS test bucket run) | pinned in step 1 (D-S1-5) to keep the S3 client of step 0b until the MinIO tests; forces `flysystem-aws-s3-v3` 3.32.0 (3.34+ need ^3.371.5) |
| spatie/laravel-translatable | ^4.4 | **fork 4.6.0** | = | = | = | **fork 4.6.0** | see §3.3 |
| typicms/* (core, blocks, dashboard, history, menus, roles, search, settings, sitemap, translations, users) | 8.0.x | **fork (exact installed version)** | = | = | = | **fork** | §3 |
| typicms/events | ^9.0 | **removed in step 1 (1a2)** | | | | | unused: never registered in `config/app.php`, only mentioned inside a Blade comment in `pages/public/home.blade.php` (untouched) |
| typicms/objects | ~8.0.0 | **removed in step 1 (1a2)** | | | | | unused: no autoload section, never loaded; its class `Object` is a reserved word (unparsable on PHP ≥ 7.2, also on 7.4) |
| typicms/nestablecollection | 1.1.20 | **fork 1.1.20** | = | = | = | **fork 1.1.20** | v2…v6 rewrote the class (typed, strict); v1.1.20 builds the Pages API tree (`children`, `isLeaf`…) |
| typicms/laravel-translatable-bootforms, typicms/bootforms, typicms/form | 5.0 / 2.0 / 2.0 | = | = | = | = | **=** | constraints (`php>=5.5`, `illuminate/support>=5.8`, `spatie/laravel-translatable>=2.2`) already allow L13. Newer 10.x requires `typicms/translatable` instead of Spatie → would change behavior. Keep. Fork only if a test shows a runtime problem |
| typidesign/laravel-artisan-translations | ~1.0.3 (1.0.4 since step 0b) | = (1.0.4 requires `php ^7.0\|^8.0`) | = (1.0.4, no `illuminate/*` constraint) | = (1.0.4) | = | **= 1.0.4** (`~1.0.3`; works on L13, no bump needed) | artisan commands only. Correction: 1.0.4 accepts PHP 8, so step 1 needs no bump (D-S1-8); it has no framework constraint and its two `Command` subclasses work on L10, so step 2 needs none either (D-S2-3). If a bump is wanted: 3.2 covers L10–L12, 4.0 L10–L13 |
| **new:** symfony/mailgun-mailer + symfony/http-client | — | ^6.x | ^6.x | **^7.4** (7.4 LTS, D-S3-5) | ^7.4 | **^7.4** (mailgun-mailer 7.4.18, http-client 7.4.22; all Symfony stays 7.4 LTS, D-S5-2) | **required**: `.env` has `MAIL_MAILER=mailgun`; since L9 (Symfony Mailer) the mailgun transport needs these two packages (the reference has them too) |

**require-dev**

| Package | Now | Final | Notes |
|---|---|---|---|
| phpunit/phpunit | ^9.3 | **^11.5** (L11–L13; L9/L10 keep ^9.5) | L13 requires ^11.5.50 \|\| ^12 \|\| ^13. **Step 3: ^11.5.50 (11.5.57)**; required already in L11 because every collision 8 release conflicts with PHPUnit < 10.5.1 (8.9: < 11.5.50) |
| nunomaduro/collision | ^5.0 | **^8.x** (L9 ^6, L10 ^7) | step 3: 8.9.5 (unchanged in steps 4–5) |
| facade/ignition | ^2.3.6 | **→ spatie/laravel-ignition ^2.12** (L9 ^1.7; step 5: 2.12.1) | dev error page only |
| fzaninotto/faker | ^1.9.1 | **→ fakerphp/faker ^1.24** (1.24.1) | abandoned; not used by the test suite |
| barryvdh/laravel-debugbar | ^3.5 | **^4.4** (4.4.5, step 5; L9–L12 ^3.16) | dev only, never installed in production (`--no-dev`, O5). Debugbar 4: namespace `Fruitcake\LaravelDebugbar`, no `InjectDebugbar` middleware, new widget markup (the golden master removes only Debugbar's own markup, D-S5-3) |
| mockery/mockery | ^1.3.1 | **1.6.15** (constraint `^1.3.1` kept) | |
| rector/rector + driftingly/rector-laravel | — | optional, dev only | only to *report* (§6) |

### 1.2 Packages with no compatible version, and the alternative

| Package | Why | Alternative chosen |
|---|---|---|
| typicms/* 8.x | constraint `laravel/framework ~8.0`; newer majors change behavior | pinned in-repo copies + minimal patches (§3) |
| spatie/laravel-translatable 4.x | max L8; v5/v6 change stored format and fallback | pinned in-repo copy of 4.6.0 (constraint only) |
| typicms/nestablecollection 1.1.x | max L8; v2+ rewritten | pinned in-repo copy of 1.1.20 (constraint + optional nullable fix) |
| laravelium/feed | abandoned, max L8 | **D1**: you already planned to remove the feed (Stage 2). Otherwise keep a pinned copy of 8.0.1 until then |
| laravelium/sitemap | abandoned, max L8 | `ultrono/laravel-sitemap` (drop-in fork) |
| fideloper/proxy, fruitcake/laravel-cors | superseded by framework | framework middleware, same config |
| eluceo/ical, typicms/events, typicms/objects | unused (they do not block PHP 8.1) | removed in step 1 (D-S1-2) |
| facade/ignition, fzaninotto/faker | abandoned (dev) | spatie/laravel-ignition, fakerphp/faker |

### 1.3 composer.json mechanics

- Add a `path` repository `packages/*/*` **before** Packagist, with the forks keeping their original names and exact versions (`"version": "8.0.11"` etc. in each fork's composer.json). Namespaces don't change, so not a single `use` statement changes anywhere.
- Keep `minimum-stability: dev` and `prefer-stable: true`. Keep the TypiCMS/Laravel-Sidebar VCS repository.
- Commit `composer.lock` at each step.

---

## 2. Laravel structure (8 → 13) and how it's carried over without changing behavior

### 2.1 Decision: keep the Laravel 8 skeleton

Laravel 11 introduced the slim skeleton (`bootstrap/app.php` with `Application::configure()`, `bootstrap/providers.php`, no Kernels), which the reference uses. Laravel 13 **still fully supports the old one**. Verified in v13.34.0:
- `Illuminate\Foundation\Http\Kernel` still reads `$middleware`, `$middlewareGroups` and `$routeMiddleware` (merged with `$middlewareAliases`).
- `Illuminate\Foundation\Console\Kernel::schedule()/commands()` are unchanged.
- `RegisterProviders` reads `config('app.providers')`. All 21 framework providers in our list still exist.
- `Foundation\Support\Providers\RouteServiceProvider::loadRoutes()` still calls `map()`. All 15 module `RouteServiceProvider`s rely on this.
- `Foundation\Exceptions\Handler` still has `render/report/renderHttpException/registerErrorViewPaths/convertExceptionToResponse`.
- `App\Http\Controllers\Controller` traits (`AuthorizesRequests`, `DispatchesJobs`, `ValidatesRequests`) and `Illuminate\Routing\Controller::middleware()` still exist. TypiCMS controllers call `$this->middleware()` in constructors.
- The `token` auth driver (`TokenGuard`, `api_token`) still exists, so `auth:api` keeps working.
- `public/index.php` (Kernel style) and `artisan` work unchanged.
- `EventServiceProvider` auto-discovery (default on since L11) is only active for the framework's own class, not for `App\Providers\EventServiceProvider`. No change.

Migrating to the slim structure would reorder providers (the Pages catch-all route must load last), change middleware priority and exception handling, and touch many files for no technical reason. **Not done.**

### 2.2 Required edits in `app/`, `config/`, `bootstrap/`, `routes/`

| File | Step | Change | Reason |
|---|---|---|---|
| `app/Http/Middleware/TrustProxies.php` | L9 | base class `Fideloper\Proxy\TrustProxies` → `Illuminate\Http\Middleware\TrustProxies`; `$headers = Request::HEADER_X_FORWARDED_ALL` → `Request::HEADER_X_FORWARDED_FOR \| HEADER_X_FORWARDED_HOST \| HEADER_X_FORWARDED_PORT \| HEADER_X_FORWARDED_PROTO` (done, step 1) | fideloper is gone; the constant was removed in Symfony 6; the set is what Symfony 5.4 mapped it to. Note: L9.52's middleware `match`es single constants only, so a combined bitmask falls into its default (adds PREFIX/AWS_ELB); L10+ honours bitmasks. No effect here: no proxy is trusted (`$proxies` unset, `trustedproxy.proxies` null), as before |
| `config/trustedproxy.php` | L9 | `'headers' => Request::HEADER_X_FORWARDED_ALL` → the same FOR\|HOST\|PORT\|PROTO set (done, step 1) | file would fatal on load (undefined constant); L9 reads only `proxies` from it |
| `app/Http/Kernel.php` | L9 | `\Fruitcake\Cors\HandleCors::class` → `\Illuminate\Http\Middleware\HandleCors::class` (same position) | fruitcake removed; framework middleware reads the same `config/cors.php` |
| `app/Exceptions/Handler.php` | L9 | add `invalidJson()` override that returns `['message' => 'The given data was invalid.', 'errors' => …]` | **API contract**: since L9 the 422 `message` is the first error text ("…and N more errors"). `FileManager.vue` shows `error.response.data.message` on upload errors, so the visible text would change. Pins L8 output |
| `config/croppa.php` (+ `config/filesystems.php`) | L9 | rename keys for Croppa 8: `src_dir` (`'filesystem.default.driver'`) → `src_disk` = `config('filesystems.default')` (same disk as now: `s3` in production, `public` locally); `crops_dir` → `crops_disk` = `'croppa_crops'`, a disk in `config/filesystems.php` = the default disk's configuration with `'url' => env('APP_URL')` (same bucket/root, keeps the redirect target identical, §2.3 "Croppa redirect"); **`tmp_disk` = `'local'` (always a local disk, also in production)**; `jpeg_quality` 75 → `quality` 75; `upscale` true → `upsize` true; `path`, `ignore`, `signing_key`, `max_crops`, `memory_limit`, `filters` unchanged | Croppa 8 config format. Same source and crop storage, same redirect target. `tmp_disk` must be local, because Croppa 8 copies a remote (S3) source to `tmp_disk` before decoding it; without it every new thumbnail on S3 fails (verified in Croppa 8.0.1 `Storage::path()`). Configuration only; `FILESYSTEM_DRIVER` alone decides local vs S3 |
| `config/filesystems.php` | L9 | `s3` disk: add `'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false)` and **`'throw' => true`** (decided 2026-10-06). No other key changes | `use_path_style_endpoint` defaults to `false`, so production behaves as now; it is only needed for a local S3 emulator (MinIO, D8). `throw` = `true` keeps the Laravel 8 behaviour: a failed S3 write/delete raises an exception (500, nothing saved) instead of silently returning `false` (§2.3). Keys `key`, `secret`, `region`, `bucket`, `url`, `endpoint`, `visibility` and env names (`FILESYSTEM_DRIVER`, `AWS_*`) stay as they are |
| `app/Providers/AppServiceProvider.php` + `app/Filesystem/AwsS3V3Adapter.php` | L9 (done, 1e) | register the `s3` driver: the disk `createS3Driver()` builds, wrapped in a subclass of `Illuminate\Filesystem\AwsS3V3Adapter` whose `url()` turns a `null` path into `''` | **found by the MinIO run (O1)**: folders are `files` rows with `path` NULL and `File::$appends` has `url`; L8 returned `AWS_URL/`, L9 throws a `TypeError` (`PathPrefixer::prefixPath(string)`) that `File::getUrlAttribute()` does not catch (it catches `Exception`) → `/api/files` 500 on S3. The local disk only raises a PHP 8.1 deprecation, so the suite and golden master did not see it. Keeps `Modules/` unchanged. **Check the subclass against `Illuminate\Filesystem\AwsS3V3Adapter` (constructor, `url()`, `createS3Driver()`) in steps 2–5** |
| `app/Providers/AppServiceProvider.php` (`boot()`) | L12 (done, 4a) | custom Blade directive `context` that returns the literal text `@context` | **found in step 4 by the golden master:** Laravel 12 adds a Blade `@context` directive; the 20 JSON-LD partials (`resources/views/vendor/<module>/public/_json-ld`, `_itemlist-json-ld`) write the schema.org key `"@context"`, which L12 compiles into an unclosed block (PHP syntax error, 15 pages 500). Custom directives take precedence over built-in ones; no view changed (R25) |
| `app/Routing/RouteCollection.php` + `AppServiceProvider::register()` | L12 (done, 4c) | `RouteCollection` subclass whose `inNameLookup()` / `inActionLookup()` return `false`; the router is moved onto it (routes already registered are carried over) | L12 keeps the **first** route for a duplicated name / controller action, L8–L11 the **last**. Duplicated here: `sr::` / `sr-latn::` / `en::` (login and password-reset POST) and the Biographies `*::biography` / `*::index-biographies` names. No visible output today, kept as before without touching module route files (R27). **Check against `Illuminate\Routing\RouteCollection` in step 5 (R29)** |
| `app/Pagination/LengthAwarePaginator.php` + binding in `AppServiceProvider::register()` | L12 (done, 4d) | paginator subclass whose `linkCollection()` drops the `page` key | L12 adds `"page"` to every entry of `links` in the paginated admin API JSON (20 lists); Laravel builds paginators through the container (`makeWith(LengthAwarePaginator::class)`). API JSON identical, no Vue change (R28). **Check against `Illuminate\Pagination\LengthAwarePaginator` in step 5 (R29)** |
| `config/hashing.php` | L11 | add `'rehash_on_login' => false` | L11+ silently re-hashes and **writes `users.password`** at login when the bcrypt cost differs. Pins L8 behavior (no data writes) |
| `docker/php/Dockerfile` | each step | `php:7.4-apache` → 8.1 / 8.2 / 8.4 image; drop the archived-Debian workaround | test infrastructure, not app code |
| `phpunit.xml` | L11 | migrate to the PHPUnit 10+ schema (`<coverage processUncoveredFiles>` → `<source>`) via `phpunit --migrate-configuration`; `<php>` values unchanged | technical test-config change (§11) |
| `bootstrap/app.php`, `routes/*`, `app/Providers/*`, `app/Console/Kernel.php`, `app/Http/Controllers/Controller.php`, other middleware, `public/index.php`, `artisan`, `server.php` | — | **no change** | verified compatible |
| `.env` / `.env.example` | — | **no change required** | the project's own config files keep reading `CACHE_DRIVER`, `FILESYSTEM_DRIVER` etc. |
| `config/*` (other) | — | **no change required**. From L11, framework defaults are merged for missing keys (e.g. `logging.deprecations` → `null` channel) | |

Optional, not required: renaming `$routeMiddleware` → `$middlewareAliases`, adding the new v6 keys to `config/permission.php` (package defaults are merged automatically), and adding `config/query-builder.php` v6 keys.

### 2.3 Files and Amazon S3 (production)

**Production stores all uploaded files (documents and images) on Amazon S3.** Locally (dev, tests) the default disk is `public` (local). The S3 code path is therefore **not covered by the test suite or the golden master**.

#### How files work now (verified in code, 2026-10-06)

| Topic | Current behaviour |
|---|---|
| Disk selection | `config/filesystems.php`: `'default' => env('FILESYSTEM_DRIVER', 'local')`. Local `.env`, `.env.example`, `.env.testing`, `phpunit.xml`: `FILESYSTEM_DRIVER=public`. Production: `s3` (the production `.env` is not in the repo). Local AWS key/secret/bucket are empty. Every storage call uses the **default disk**; no code names `s3` explicitly |
| S3 → local fallback (or the reverse) | **None exists.** Searched `app/`, `Modules/`, `packages/typicms/*`, `resources/views`, `config/`, `routes/`. The only `try/catch` blocks around storage are `Files\Models\File::getUrlAttribute()` (returns `''` if `Storage::url()` throws), `Files\Observers\FileObserver::deleted()` and Settings `deleteImage()` (log a failed `Croppa::delete()`). None of them switch disks |
| `temporaryUrl()` | **One call site**: `resources/views/vendor/files/public/_documents.blade.php:40`. It sits inside an **HTML** comment `<!-- … -->`, not a Blade comment, so Blade still executes it on every render. On S3 it produces a presigned 5-minute URL that only ends up inside the hidden HTML comment. Locally the `public` disk has no temporary-URL support → `RuntimeException: This driver does not support creating temporary URLs` → HTTP 500 on every page with documents (12 URLs in the golden master). The **visible** download link (line 17) uses `Storage::url()`. Downloads therefore go to the public S3 URL; `temporaryUrl()` has no visible function |
| `Storage::url()` | S3: `AWS_URL` + key if `url` is set, otherwise the S3 client's object URL. Local: `APP_URL/storage/…`. Used by 8 module presenters (`image()` returns the original file, no Croppa), the Files presenter, `File::url`, admin file form, logo/settings views |
| Uploads (`FileUploader`, admin file manager) | `Files ApiController::store` → `FileObserver::creating` → core `FileUploader::handle()`: `Storage::disk(default)->has()` loop for a unique name, then `UploadedFile::storeAs('files', …, default)`. Disk `visibility => 'public'` → object ACL `public-read` |
| Admin file manager | Lists `File` models from the DB. Thumbnails are `thumb_sm` = Files presenter `image()` = `Storage::exists()` + `Storage::url()` (original file from S3, **not** Croppa). Delete: `File::delete()` → `FileObserver::deleted()` → `Croppa::delete('storage/'.path)` (deletes the source and its crops on the Croppa disks, i.e. S3) |
| Croppa (4.11) | `src_dir` and `crops_dir` = `'filesystem.default.driver'` (the Flysystem driver of the default disk → S3 in production). Used only by the core `Presenter::image()` (Announcements, Classschedules, Departments, Newsletters, Tags, Menus, Users, events/objects) and the API `thumb` columns of those models. With S3 as crops disk, Croppa 4 renders the crop, writes it to S3 and answers **301 → `'/'.$cropPath` on the app host** (`url_prefix` is commented out in `config/croppa.php`). How production actually serves that redirect target is **not visible in the repo — to be checked on production (read-only, in a browser)** |
| Existing quirk (unchanged by the upgrade) | core `Presenter::getImagePathOrDefault()` checks `is_file(Storage::path($path))`. On S3 `Storage::path()` returns the object key, so `is_file()` is always false and the core presenter always falls back to `img-not-found.png`, which it copies once to the default disk (S3). Affects only models that use the core presenter (list above). Same in L9–L13 (`path()` = prefixed key there too) |

#### What changes for S3 with Flysystem 3 (Laravel 9+), verified in laravel/framework v9.52.16 and v13.0.0, league/flysystem-aws-s3-v3 3.29, bkwld/croppa 8.0.1

| Area | Laravel 8 / Flysystem 1 (now) | Laravel 9–13 / Flysystem 3 | Effect / action |
|---|---|---|---|
| Package | `league/flysystem-aws-s3-v3 ~1.0` (`AwsS3Adapter`) | `^3.0` (`AwsS3V3Adapter`), wrapped by `Illuminate\Filesystem\AwsS3V3Adapter` | composer change in step 1 |
| Config keys | `key, secret, region, bucket, url, endpoint, visibility` | same keys; new optional `use_path_style_endpoint`, `throw`, `report` (L11+), `temporary_url`, `root`, `options`, `stream_reads` | no rename needed. Add `use_path_style_endpoint` (default false) and explicit `'throw' => false` (§2.2). The whole disk config is still passed to `S3Client` |
| `url()` | `url` config + path prefix, else `getObjectUrl(bucket, key)` | identical logic (`config['url']` + `prefixPath`, else `getObjectUrl`) | same URLs. **Except `url(null)`:** L8 returned the base URL (`AWS_URL/`), L9 throws a `TypeError` (`PathPrefixer::prefixPath(string)`). Found by the MinIO run, fixed in step 1e (§2.2, §14) |
| `temporaryUrl()` | `AwsS3Adapter` → presigned `GetObject` | `AwsS3V3Adapter::temporaryUrl()` → presigned `GetObject` (+ optional `temporary_url` base). Local disks: exception unless a callback is registered (L9+); L11+ local disk supports it only with `'serve' => true` | same on S3. Local behaviour: see D7 |
| `exists()` / `has()` | `doesObjectExist` **or** directory prefix exists | `fileExists` (`doesObjectExistV2`) **or** `directoryExists` (`ListObjectsV2`) | same semantics. **New:** an S3/network error now throws `UnableToCheckFileExistence` instead of returning false (affects the `FileUploader` name loop, presenters) |
| Errors on write/delete/visibility | exceptions propagate (Flysystem 1) | `put`/`putFileAs`/`storeAs`/`delete`/`setVisibility` **catch the error and return `false`** unless `'throw' => true` | without `throw` a failed upload to S3 would no longer raise a 500: `storeAs()` returns `false`, `FileUploader` stores `path = false` and the admin reports success. **Decided: `'throw' => true` on the `s3` disk in step 1** (keeps the L8 behaviour) |
| Visibility / ACL | config `visibility: public` → `ACL public-read` on upload | `PortableVisibilityConverter(config visibility)` → `public-read` on upload; reading visibility needs `GetObjectAcl` | same ACL. If the production bucket uses "Bucket owner enforced" (ACLs disabled), uploads already fail today with an ACL. Check the bucket setting (R18) |
| Mime type / size | `getMimetype`, `getSize` | `mimeType`, `fileSize` (Laravel `mimeType()`/`size()` unchanged) | no project code calls the Flysystem methods directly |
| `getAdapter()->getPathPrefix()` | exists | removed (`path()` instead) | Croppa 4 used it (Croppa 8 replaces it); test change §11 |
| `'filesystem.default.driver'` binding (core) | returns Flysystem 1 `Filesystem` | returns Flysystem 3 `FilesystemOperator` | still resolvable; Croppa 8 no longer uses it (disk names instead) |
| Croppa 8 | — | `cropsAreRemote()` = crops disk is not `LocalFilesystemAdapter`; remote crops: **301 → `Storage::disk(crops_disk)->url($cropPath)`**; a remote source is copied to `tmp_disk` first | the redirect target would change on S3; kept identical by configuration, see "Croppa redirect" below. `tmp_disk` must be local (§2.2). Existing crops already on S3 are reused (`fileExists`) |
| aws/aws-sdk-php | 3.173 (until step 0a) → 3.337.3 (step 0b) | ^3.x | newer SDKs send CRC32 checksums by default (fine on AWS S3). On PHP 7.4 every new S3 client triggers an `E_USER_DEPRECATED` "upgrade to PHP 8.1" notice; Laravel 8.83 routes deprecations to the `deprecations` log channel (`null`) instead of throwing (verified in `HandleExceptions`), so it does not break S3 calls; it disappears with PHP 8.1 in step 1. Verify upload/download against MinIO (O1, R19) |

#### Croppa redirect on S3: what changes in step 1 and how production stays the same

- **Now (Croppa 4.11, `crops_dir` = the S3 driver, `url_prefix` not set):** a request for `/storage/files/photo-x54.jpg?token=…` reaches Laravel (the crop is not in `public/storage`). Croppa renders the crop from the S3 source, writes `files/photo-x54.jpg` to the bucket and answers **`301 Location: /files/photo-x54.jpg`**, a path on the **app host**, not on S3 (`URL::pathToUrl()`: no `url_prefix` → `'/'.$cropPath`). Later requests find the crop on S3 (`has()`) and get the same redirect. Whether that target loads an image in production depends on the production web server; that is O2(c). Note: because of the `is_file()` quirk (§2.3 table), these models currently always point at `img-not-found.png`, so the crop is `img-not-found-x54.png` and the redirect target is `/img-not-found-x54.png`.
- **Croppa 8 (step 1):** same rendering and the same crop key in the same bucket, but the redirect becomes **`301 Location: Storage::disk(crops_disk)->url($cropPath)`**, i.e. the S3 object URL (`AWS_URL` + key, or `https://<bucket>.s3.<region>.amazonaws.com/files/photo-x54.jpg`). There is no `url_prefix` option anymore. So the only change is the redirect target: app host → S3.
- **Implemented in step 1 (D-S1-1, option c; configuration only, same code everywhere):** `config/filesystems.php` defines the `s3` disk once and a disk `croppa_crops` = the same configuration with `'url' => env('APP_URL')`; `config/croppa.php` sets `src_disk` = the default disk, **`crops_disk` = `'croppa_crops'` when `FILESYSTEM_DRIVER` is `s3`, otherwise the default disk**, `tmp_disk` = `'local'`. `FILESYSTEM_DRIVER` is read with `env()` because config files load in name order (`croppa.php` before `filesystems.php`). On S3 crops use the same bucket and keys and `url($cropPath)` = `APP_URL/files/photo-x54.jpg`, the same target as today (absolute instead of relative). Locally (dev, tests) nothing changes: crops on the default disk, served directly, `FileUploadTest` unchanged. A `croppa_crops` disk in every environment was rejected because `FileUploadTest` fakes only `public` and asserts crops there. **To verify on MinIO / test bucket (O1) and against production (O2c) before any deploy.**
- **After O2(c):** if the current target works in production, keep the proposal (identical behaviour). If it turns out the current redirect does not load an image (thumbnails broken today), keeping it identical keeps them broken; switching to the S3 URL would then be a deliberate behaviour change for the owner to approve. Default until then: identical.

#### D7 (applied, commit `e4497d6`)

`App\Providers\AppServiceProvider::boot()` registers `Storage::extend('local', …)`: every disk with the `local` driver is created by `FilesystemManager::createLocalDriver()` as before and gets a `buildTemporaryUrlsUsing()` callback returning the disk's `url()`. The `s3` driver is not touched (L8: the S3 branch of `temporaryUrl()` only runs when no callback is set, and S3 disks never get one; L9+: `Illuminate\Filesystem\AwsS3V3Adapter` overrides `temporaryUrl()`). From Laravel 11 `createLocalDriver(array $config, string $name = 'local')` also takes the disk name, which is only used with `'serve' => true` (not used here); check this call in step 3.

#### Local development and S3 testing (no production bucket, ever)
- Dev keeps the `public` disk. The document pages' 500 is fixed by D7 (applied, `e4497d6`).
- S3 is tested with **MinIO in Docker** (repeatable, offline), plus optionally a **separate test bucket in a non-production AWS account** with the same bucket settings as production (ACL/Object Ownership, Block Public Access) before deploying step 1 (D8). **The production bucket and production credentials are never used for tests and nothing is written to them.**

---

## 3. TypiCMS core packages (`typicms/*`)

### 3.1 Why the core packages cannot be upgraded

| Core major | Laravel | What changes |
|---|---|---|
| 10.x | 9 | new admin UI and Vue components, rewritten presenters/controllers |
| 11.x / 12.x | 10 / 11 | modules merged into `typicms/core`, new migrations (files, translations, pages…), Bootstrap 5/Vue 3 admin |
| 16.x / 17.x | 12 / 13 | single `typicms/core` package containing **Pages, Menus, Files, Users, Roles, Settings, History, Blocks, Translations, Tags, Sitemap…**, `typicms/translatable` instead of Spatie, `typicms/sidebar`, passkeys, new schema |

Any of them would replace the behavior of Pages/Files/Tags (which you already customised in `Modules/`), change slugs/URIs, the history format, translations storage, the API endpoints the Vue admin calls, and require DB migrations. **All violate the constraints.**

### 3.2 Which module depends on which core class (complete matrix)

Counted from the `use` statements of all 183 PHP files in `Modules/`:

| Core class / package | Used by |
|---|---|
| `Core\Models\Base` (+ `Cachable`, `published()`, `whereSlugIs()`, `order()`, `selectFields()`, `uri()`, `editUrl()`, `setStatusAttribute`) | all 17 models of all 13 modules |
| `Core\Http\Controllers\BaseAdminController` (`verified:` middleware, `redirect()`) | all 13 modules (14 controllers) |
| `Core\Http\Controllers\BaseApiController` | all 13 modules (14 controllers; Pages has two) |
| `Core\Http\Controllers\BasePublicController` | 12 modules (Files has no public controller) |
| `Core\Http\Requests\AbstractFormRequest` | all 13 modules (16 requests) |
| `Core\Presenters\Presenter` (extends `Laracasts\Presenter`) | all 13 modules |
| `Core\Facades\TypiCMS` (`getPageLinkedToModule`, `getPagesLinkedToModule`, `mainLocale`, `enabledLocales`) | all route providers/composers (26 uses) |
| `Core\Observers\SlugObserver` | Advertismentboards, Announcements, Banners, Biographies, Categories, Classschedules, Departments, Galleries, News, Newsletters |
| `Core\Filters\FilterOr` | 22 uses: every ApiController + Export |
| `Core\Services\FileUploader` | Files (observer + provider) |
| `History\Traits\Historable` | all models |
| `Menus\Models\Menulink` | Pages (`AddToMenuObserver`, `Page::menulinks`) |
| `TypiCMS\NestableCollection` / `NestableTrait` | Pages |
| `Maatwebsite\Sidebar\SidebarGroup/SidebarItem` + view `core::admin._sidebar` | all 13 `SidebarViewComposer`s |
| `Spatie\Translatable\HasTranslations` | all models except Tag |
| `Spatie\QueryBuilder\QueryBuilder/AllowedFilter` | 12 modules (ApiController + Export), Pages sections |
| `Laracasts\Presenter\PresentableTrait` | all models |
| `Maatwebsite\Excel` | 10 modules (export) |
| core middleware groups `public` / `admin` (SetLocale, PublicAccess, AdminLocale, JavaScriptData, UserPrefs, SetTranslatableFallbackLocaleToNull) | every module route |
| core views (`core::admin.master`, `core::public.master`, `_feed-links`, form partials) | all module views |

The core packages also provide modules that are **not** in `Modules/`: Users (login, register, password, verify), Roles, Settings, History, Menus, Blocks, Dashboard, Search, Sitemap, Translations.

### 3.3 Strategy: pinned in-repo copies

- Copy the **exact installed** versions (`core 8.0.11`, `blocks 8.0.0`, `dashboard 8.0.0`, `history 8.0.1`, `menus 8.0.2`, `roles 8.0.1`, `search 8.0.0`, `settings 8.0.0`, `sitemap 8.0.0`, `translations 8.0.0`, `users 8.0.6`, `nestablecollection 1.1.20`, `spatie/laravel-translatable 4.6.0`) into `packages/<vendor>/<name>`. Do this in **step 0, on Laravel 8 / PHP 7.4, before anything else changes**, and confirm with the full test suite that nothing changed.
- From then on, every patch is a small, reviewable diff in our own repo, listed below. No copied code is "improved".
- Each copy gets a `PATCHES.md` listing what was changed against the original and why.

### 3.4 Required patches inside the pinned copies

| Package | File | Step | Patch | Reason / behavior kept |
|---|---|---|---|---|
| all `typicms/*` | `composer.json` | 0 | widen `laravel/framework ~8.0` → `^8.0\|…\|^13.0` | install only |
| `spatie/laravel-translatable` 4.6 | `composer.json` | 0 | widen `illuminate/*` to ^13 | install only. Code verified against L13: `getCasts()`, `asJson()`, `hasGetMutator()`, `mutateAttribute()` unchanged. **Stored format stays `json_encode` without flags (`\uXXXX`), empty values stay dropped, fallback stays as now** (all pinned by `TranslatableStorageTest`) |
| `typicms/nestablecollection` 1.1.20 | `composer.json` | 0 | widen constraint | install only. `Model::newCollection()` signature in L13 is unchanged (no return type) |
| `typicms/roles` | `src/Models/Role.php` | L9 | implement Permission v6 contract signatures: `findByName(string $name, ?string $guardName = null): self`, `findById(int\|string $id, ?string $guardName = null): self`, `findOrCreate(string $name, ?string $guardName = null): self`, `hasPermissionTo($permission, ?string $guardName = null): bool`; inside `hasPermissionTo` call `$permissionClass::findByName()/findById()` statically (v6 `getPermissionClass()` returns a class-string, v3 returned an instance) | fatal without it (incompatible declaration / call on string). Logic and queries unchanged. Covered by `AdminAccessTest::test_permissions_are_enforced_per_action` and `NewsApiTest::test_api_enforces_permissions` |
| `typicms/users` | `src/Models/User.php` | L9 (done) | override `getDefaultGuardName()`: the first guard of the model (`Guard::getNames($this)->first()`), i.e. the Permission 3 logic | **found in step 1:** Permission 6 `Guard::getDefaultName()` prefers the guard of the current request; on the admin API (`auth:api`) that is `api`, but all permissions/roles use `web` → every non-superuser got 403 (`NewsApiTest::test_api_enforces_permissions`). `getGuardNames()` unchanged (web, api) |
| `typicms/sitemap` | `composer.json` | L9 (done) | `laravelium/sitemap ~8.0` → `ultrono/laravel-sitemap ^9.5` | no laravelium release for L9; ultrono identical apart from the namespace; the package only uses `app('sitemap')` |
| `typicms/sitemap` | `composer.json`, `PATCHES.md` | L13 (done, 5a) | `ultrono/laravel-sitemap ^9.5` → `^9.5\|^10.0` | ultrono 9.5 stops at L12; **10.0.0 is code-identical to 9.5.0** (`src/`, views and config byte-identical, only constraints / docs changed) → `/sitemap.xml` unchanged (golden master). Without the patch Composer cannot install ultrono 10 |
| `spatie/laravel-query-builder` 5.7.0 (new pinned copy) | `src/Concerns/AppendsAttributesToResults.php` (new, verbatim from 3.6.3), `src/QueryBuilder.php` (`use` + `__call()` hooks from 3.6.3), `composer.json` (`version`) | L9 (done) | restores the Query Builder 3 `append=` behaviour (appends every requested attribute to a returned Model / Collection / paginator) | **found in step 1:** QB 5 removed appends; the admin lists lost `thumb`, `department`, `formatted_year`. Pinned by `tests/Feature/Api/AppendsTest.php`. **Step 2 (2c/2d): the copy is now 6.4.4 (verbatim, reference `ab9c4c3`) with the same patch re-applied by hand** (trait byte-identical, `__call()` hooks identical; `PATCHES.md`) |
| `typicms/translations` | `src/Loaders/MixedLoader.php` | L10 (done, 2e) | `$this->loadPath($this->path, …)` → `$this->loadPaths($this->paths, …)` | `FileLoader` replaced `$path/loadPath()` with `$paths/loadPaths()` in L10. Constructor still receives the single `resources/lang` path, so **framework-shipped lang files are still not loaded**, same as today |
| `typicms/translations` | `src/Translator.php` (new), `src/Providers/TranslationServiceProvider.php` | L11 (done, 3c) | `Translator` subclass with the Laravel 8–10 `localeForChoice()` (`$locale ?: $this->locale ?: $this->fallback`); the provider's `register()` builds it (same closure as Laravel's) | **found in step 3 by the golden master:** L11 `localeForChoice($key, $locale)` uses the fallback locale (`en`) when `$key` is not a translation key; the search page passes the translated string to `@choice(__($module), $count)`, so every Serbian count would use the English plural rule (`66 страница` → `66 странице`, `84 stranica` → `84 stranice`). Pinned by `Translations/ChoiceTest` (R23) |
| `typicms/core` | `src/Models/Base.php` | L12 (done, 4b) | `uri()`: for an empty translated slug return `url(str_replace('{slug}', '', <route uri>))` instead of `route()` | **found in step 4 by the golden master:** L12 `route()` rejects an empty parameter; the language switcher calls `uri($locale)` for every locale, so every item not translated into a locale (e.g. news without English) made its page 500 (49 pages). L8–L11 built the URL with an empty `{slug}` (= that locale's module page); same URL for all 4,488 model × locale combinations. Pinned by `Models/UriEmptySlugTest` (R26) |
| `typicms/core` | `src/Presenters/Presenter.php` (`dateLocalized`, `dateTimeLocalized`), `src/Services/Dates.php` | L12 (done, 4e: implemented as `Dates::formatLocalized()`, the Carbon 2.73 algorithm, used by the three methods; output byte-identical; pinned by `Presenters/LocalizedDatesTest`) | replace `$carbon->formatLocalized($fmt)` with a local helper that does exactly what Carbon 2 did: `strftime($fmt, strtotime($carbon->toDateTimeString()))` | `formatLocalized()` was removed in Carbon 3 (L11 allows Carbon 2/3, L12+ requires 3). `strftime()` still exists in PHP 8.4 (deprecated only), so output stays byte-identical, including the `setlocale()` done by `SetLocale`. All 5 modules that render `dateLocalized` in views override it with `format('d.m.Y')`, so public output does not even pass through here |
| `typicms/core` | `src/Models/Base.php` | — | none required. `int $category_id = null` is a PHP 8.4 deprecation only | optional (§6) |
| `typicms/core` | `src/Filters/FilterOr.php` | — | none required. The QB v5/v6 `Filter` interface declares `__invoke(Builder $query, $value, string $property)` (v6: `mixed $value`) with **no return type**, so the existing implementation with `: Builder` stays valid. (QB v7 would require `: void`, one reason v7 is not used) | — |
| `typicms/core` | `src/Providers/ModuleServiceProvider.php` | — | none. `'filesystem.default.driver'` binding still works (`FilesystemAdapter::getDriver()` exists); it is still resolved by `ApplicationBootTest` | — |
| `typicms/users` | — | — | none required. `laravel/ui` 4 auth traits work with the same controllers (byte-identical to 3.4.6, verified in step 2) | optional behavior pins in R9 |
| `typicms/sitemap` | — | — | none. Uses only `app('sitemap')`, which `ultrono/laravel-sitemap` binds identically | — |
| `typicms/history`, `menus`, `blocks`, `dashboard`, `search`, `settings` | — | — | none found by lint / Rector / API review | no automated coverage → manual check list in §8 |

### 3.5 Behavior-sensitive areas and how each is preserved

| Area | Risk | How it's kept |
|---|---|---|
| **Routing** (DB-driven module routes, locale prefixes, catch-all last) | provider order, `map()` | same skeleton, same provider list and order; module `RouteServiceProvider`s untouched; `ApplicationBootTest::test_critical_named_routes_are_registered`, `PublicRoutesTest` |
| **Slugs / URIs** (`SlugObserver`, `UriObserver`, `whereSlugIs`, `whereUriIs`) | translatable getter returning `null` instead of `''` (Spatie 6) → `TypeError` in `UriObserver::incrementWhileExists(string $uri)` | Spatie 4.6 pinned; L13 JSON path compilation `json_unquote(json_extract(col, '$."sr-latn"'))` unchanged; `TranslatableQueryTest` |
| **History** (`Historable`) | reads protected `$model->attributes/original` from closures | unchanged code; no L13 change to those properties; `NewsAdminCrudTest`, `NewsModelTest` |
| **Croppa** | URL format, `?token=` (md5(app.key + basename)), route `{path}` pattern, delete | Croppa 8 `URL::generate()` / `signingToken()` diffed: identical; route still registered in `boot()` (before the Pages catch-all, as now); `FileUploadTest`. **Pixel output of newly generated thumbnails changes** (PHPThumb → Intervention 3 GD), see D4/R4 |
| **Translations** (DB + file `MixedLoader`, `__()`, admin `TranslatableBootForm`) | FileLoader API | patch above; `AuthenticationTest` asserts `sr` DB translations; `TranslatableStorageTest` |
| **API** (`auth:api` token, QueryBuilder, paginator JSON, `selectFields` raw SQL) | QB/paginator/serialization changes | sorts/filters/includes/fields behave the same for our calls; **`append=` restored by the QB patch (§3.4)**; `LengthAwarePaginator::toArray()` keys identical in L13; **`per_page` is an integer from L9 on (accepted, §7)**; date serialization unchanged; 422 message pinned in Handler; `NewsApiTest`, `PagesAndClassschedulesApiTest`, `FileUploadTest`, `ValidationMessageTest`, `AppendsTest`, golden master |
| **Model caching** (`Cachable`) | cache-key/invalidation implementation | same trait name and API (`flushCache`) in 13.x; only affects caching, not results; whole suite runs with array cache (taggable) → caching active in tests |
| **Permissions** | v6 internals | same tables (`role_user`, `permission_user`, `permission_role`, `model_id`), same `Gate` check registration (merged default `register_permission_check_method=true`); `AuthServiceProvider` `Gate::before` superuser unchanged |
| **Sidebar** | package | identical code (VCS fork kept) |

---

## 4. Modules — required changes, per module

Only changes without which the code does **not run** on PHP 8.4 / Laravel 13. Everything else is "no change".

| Module | Required change | File(s) | Step | Reason |
|---|---|---|---|---|
| **Advertismentboards** | `protected $dates = ['date'];` → `protected $casts = ['date' => 'datetime'];` | `Models/Advertismentboard.php` | L10 | `$dates` removed in L10 (`getDates()` now returns timestamps only), so `$model->date` would become a string and `->format()` in `dateLocalized` would fatal. `'datetime'` gives the same Carbon instance, the same DB write format (`fromDateTime`) and the same JSON (`serializeDate`) |
| **Announcements** | `protected $dates = ['date', 'expiry'];` → `protected $casts = ['date' => 'datetime', 'expiry' => 'datetime'];` | `Models/Announcement.php` | L10 | same. `AnnouncementCategory.php`: no change |
| **Banners** | none | — | — | — |
| **Biographies** | none | — | — | — |
| **Categories** | none | — | — | — |
| **Classschedules** | `$dates` → `$casts` with `'datetime'` for `from_date`, `to_date`, `expiry` | `Models/Classschedule.php` | L10 | same |
| | `$dates` → `$casts` with `'datetime'` for `from_date`, `to_date` | `Models/ClassScheduleItems.php` | L10 | same. The class's `protected $relations = [...]` override (known issue #11) is still a legal redeclaration in L13 (property is untyped there), so no change |
| **Departments** | none | — | — | — |
| **Files** | none | — | — | `Croppa::delete()` signature in Croppa 8 is compatible; `FileUploader` → `Storage::disk()->has()` is forwarded to Flysystem 3 (verify: `FileUploadTest::test_uploading_the_same_file_name_twice_does_not_overwrite`) |
| **Galleries** | none | — | — | — |
| **News** | `protected $dates = ['date'];` → `protected $casts = ['date' => 'datetime'];` | `Models/News.php` | L10 | same. The `feed()` action depends on **D1** (not part of this upgrade's changes) |
| **Newsletters** | none | — | — | — |
| **Pages** | none required by the upgrade. **Bug fix in this phase (O10, owner-approved):** three admin routes without a controller method removed — `POST admin/pages/{page}/sections/sort` (`admin::sort-page_sections`), `GET admin/sections` (`admin::index-page_sections`), `DELETE admin/sections/{section}` (`admin::destroy-page_section`) | `Providers/RouteServiceProvider.php` | after step 5 (O10) | `UriObserver` implicit nullable `int $id = null` is a deprecation only (optional fix §6). O10: the three routes pointed to `SectionsAdminController::sort` / `index` / `destroyMultiple`, which have never existed (since the initial import) → 500; nothing used them (the page form manages sections through the routes that stay: `admin/pages/{page}/sections/create`, `…/{section}/edit`, `store`, `update` and `api/pages/{page}/sections`). Pinned by `Admin/PageSectionRoutesTest` |
| **Tags** | none | — | — | — |

Notes:
- **Step 2 (done, commit 2b `ac2b8cd`):** the 5 casts were applied on Laravel 9 before the framework changed, pinned by the new `Models/DateCastsTest` (2t). It is 5 models in 4 modules (Classschedules has two). Read-only check on all dev DB rows (1,491 rows, 1,972 date values, 8 write inputs per column, dirty check): 0 differences between `$dates` and the casts. `DateCastsTest` fails on Laravel 10 without 2b.
- Nothing else in any module changes for the upgrade: routes, URLs, validation rules, views, controllers, query-builder calls, exports, observers, presenters, providers. **The one module change that is not an upgrade change is the O10 bug fix** (Pages: three unused routes without a controller method removed; 277 → 274 routes, no other route changed).
- Existing quirks are **kept unchanged**, e.g. `Newsletters AdminController::update` logs an undefined `$message`, the `TypiCms\…\Tag` import casing, `AnnouncementCategory::exam()` pointing to a non-existent class, and the protected `updatePartial/move` controller actions (still dispatchable through `Controller::callAction`). They behave the same on PHP 8.4 (notices and warnings are converted to exceptions in both versions).

---

## 5. Database (analysis only)

**No database change is required at any step.** Nothing in `database/` is touched, no package migration is published or run, `migrate` is never run, and neither `akademija` nor `akademija_testing` is altered (the test bootstrap keeps rebuilding `akademija_testing` from the schema file as it does today).

Checked:

| Item | Result |
|---|---|
| Spatie Permission 6 | same 5 tables/columns as v3 with our `table_names` (`role_user`, `permission_user`, `permission_role`) and `model_morph_key=model_id`; teams disabled → `add_teams_fields` not needed |
| Password resets | `config/auth.php` keeps `password_resets` (L10+ default `password_reset_tokens` only applies to new skeletons) |
| Translations | Spatie 4.6 pinned → identical JSON in all translatable columns |
| JSON SQL | L13 MySQL grammar compiles `col->locale` and `whereJsonContains` the same way; `TranslatableQueryTest` covers it. Keep `DB_CONNECTION=mysql` (do **not** switch to the L11 `mariadb` driver; `ApplicationBootTest` pins `mysql`) |
| Queue / failed jobs / cache / sessions | unchanged drivers (`sync`, `file`), no new tables |
| Runtime data writes introduced by the upgrade | only L11 `rehash_on_login` → pinned off (§2.2) |
| `tests/Fixtures/BaselineSeeder.php` | **no change needed**. PHP 8.4 only emits a deprecation for `page(…, array $status = null)` |

If the tests reveal anything that needs a schema or data change, I stop and report it.

---

## 6. PHP 7.4 → 8.4 changes in `app/` and `Modules/`

### 6.1 Results of the automated checks

- **PHP 8.4 lint**: 0 errors in `app/`, `Modules/`, `config/`, `routes/`, `database/`, `tests/`. Deprecations only:
  - `Modules/Pages/Observers/UriObserver.php`: `int $id = null` (×2): implicit nullable
  - `tests/Fixtures/BaselineSeeder.php`: `array $status = null`: implicit nullable
  - vendor copies: `Core\Models\Base` (×3), `TranslatableBootForm` (×3), `NestableCollection` (×2), `MixedLoader`, Sidebar `Itemable`, Spatie `HasTranslations` (×2)
  - `typicms/objects`: **fatal** (`class Object`, reserved), never loaded; removed in step 1 (D-S1-2)
- **Rector dry-run** (compatibility rules, `ExplicitNullableParamTypeRector`, `NullToStrictStringFuncCallArgRector`, `VariableInStringInterpolationFixerRector`, `ClassOnObjectRector`, `RemoveGetClassGetParentClassNoArgsRector`):

| File | Rule | What it would do | Required? |
|---|---|---|---|
| `Modules/Pages/Observers/UriObserver.php` | ExplicitNullableParamTypeRector | `int $id = null` → `?int $id = null` (2×) | no (8.4 deprecation; becomes required only in PHP 9) |
| `Modules/Pages/Presenters/ModulePresenter.php` | NullToStrictStringFuncCallArgRector | `explode('/', (string) $parentUri)` | no (value is never null here) |
| `Modules/Biographies/Providers/ModuleServiceProvider.php` | NullToStrictStringFuncCallArgRector | `explode('/', (string) $route->uri)` | no |
| `Modules/Files/Http/Controllers/ApiController.php` | NullToStrictStringFuncCallArgRector | `explode(',', (string) $ids)` | no |
| `app/helpers.php` | NullToStrictStringFuncCallArgRector | `(string)` casts in `mb_ucfirst` | no (see 6.2) |
| vendor copies (core Base, Presenter, TypiCMS service, translations, menus, blocks, sitemap, history, form/bootforms) | same rules | casts / `?type` | no |

No `${var}` interpolation, `each()`, `create_function`, `utf8_encode`, `get_class()` without arguments, `FILTER_SANITIZE_STRING`, dynamic-property assignment on our own classes, or other removed APIs were found.

**Proposal:** apply **none** of these in `Modules/` and `app/`. They are not technically required and the policy is "no changes beyond what's required". Deprecations go to the `deprecations` log channel (`null` by default) and do not affect behavior. If you'd rather have a clean deprecation log, approve D6 and only `ExplicitNullableParamTypeRector` is applied (behavior-neutral).

### 6.2 PHP 8.x semantic changes reviewed

| Change | Where it could matter | Verdict |
|---|---|---|
| String↔number comparison (PHP 8.0) | `$category_id==0`, `$tag_id==0`, `$program_id==3`, `$this->year == 1` | inputs are `null`/numeric strings (`ConvertEmptyStringsToNull` turns `''` into `null`), so results are the same |
| Warnings instead of notices (undefined index/variable) | Newsletters `$message`, Biographies `$view->page`, `Historable` `$model->original[$key]` | Laravel already converted notices to exceptions, so the outcome is the same 500 |
| `TypeError` for internal functions | `Announcement::getFormattedProgramAttribute` with `program = null` (known issue #8) | was a warning→exception, now a TypeError→exception: the same 500. **Fixed 2026-11-19** (§21): a missing program is an empty list |
| Deprecation: null to non-nullable internal parameter (8.1) | several `json_decode/explode/mb_*` | logged only |
| Float-to-int implicit conversion (8.1) | `Files` presenter `$suffixes[floor($base)]` | `floor()` is integral, no deprecation |
| **New native `mb_ucfirst()` in PHP 8.4** | `app/helpers.php` defines it only `if (!function_exists(...))`, so on 8.4 PHP's native one is used | only caller is `typicms:create` (artisan scaffolding). Native uses title case: differs only for single-codepoint digraphs (ǆ/ǉ/ǌ). No runtime effect. No change proposed |
| `strftime()` deprecated (8.1) | core `formatLocalized` replacement (§3.4) | still works on 8.4; removed in PHP 9, a future concern only |

---

## 7. Frontend, Blade and the API contract

- **Untouched**: `resources/js`, `resources/scss`, Vue components, `package.json`, `package-lock.json`, `yarn.lock`, `webpack.mix.js`, `public/` assets.
- **Blade**: no change is required. Checked: published pagination views (`Paginator::useBootstrap()` still maps to `bootstrap-4`), mail/notification views (`@component('mail::…')` still supported), sidebar views, `@php`/`{{ }}`/`{!! !!}` semantics. If a test shows a Blade incompatibility, I'll stop and list it before changing anything.
- **API contract** (routes, parameters, JSON, auth):
  - Routes and middleware: defined in unchanged module providers.
  - Auth: `auth:api` token guard (`api_token`, `Bearer`, `hash=false`) is unchanged in L13.
  - Query parameters `sort`, `filter[...]`, `fields[table]`, `include`, `per_page`, `locale`: QB 6.4 parses them the same way for our usage (diffed). Unknown sort/filter/include still → 400. One SQL difference (step 2): with `fields[relation]` + `include` QB 6 selects qualified columns (`roles.name` instead of `name`); only the Users admin list sends this, and its JSON is identical (golden master `/api/users?…&fields[roles]=name&include=roles`).
  - `append=` (used by the admin lists for `thumb`, `department`, `formatted_year`): Query Builder 5+ removed it; kept by the pinned-copy patch (§3.4).
  - Paginated JSON keys are identical (`current_page, data, first_page_url, from, last_page, last_page_url, links, next_page_url, path, per_page, prev_page_url, to, total`). **Type change accepted (step 1, decision 2):** `per_page` is an integer from Laravel 9 on (`"100"` → `100`, `LengthAwarePaginator` casts it); the only consumer, the admin Vue, uses `parseInt(data.per_page)` and string concatenation.
  - `*_translated` columns come from `Base::selectFields()` raw SQL, unchanged.
  - Model JSON: translatable fields via Spatie 4.6 (unchanged); `datetime` casts serialize exactly like `$dates`.
  - 422 `message` is pinned (§2.2). 401 `Unauthenticated.`, 403 `This action is unauthorized.` and custom 403 messages are unchanged.
- Nothing in this upgrade **requires** touching the frontend.

---

## 8. Order of steps, and which tests confirm each

**Why one major at a time instead of a direct jump.** The breaking changes are spread across versions:
- L9: Flysystem 3, Symfony 6 Mailer, proxies/CORS built in
- L10: `$dates` removed, `FileLoader` paths
- L11: Carbon 3 allowed, PHPUnit 10+, config merging, rehash on login
- L12: Carbon 3 required
- L13: PHP ≥ 8.3, Symfony 7.4/8

Several dependencies also only bridge specific ranges (QB 5.7 is L9–L10 only, genealabs changes major every one or two Laravel versions, `typidesign` per major). Stepping isolates every failure to one known set of changes, and the full suite runs between steps.

Branches: one per step, created from `development` (`upgrade/step-0` merged; `upgrade/step-1` from `development`, D10). One commit (or a few) per step. **After each step the whole suite must pass before moving on. Tests are not changed to pass, except the technical test changes listed in §11.**

| Step | PHP | Laravel | Work | Confirmed by |
|---|---|---|---|---|
| **0 – Preparation** (done) | 7.4 | 8.30 → **8.83** | create the `packages/` pinned copies (§3.3) from the installed vendor code + path repositories; `typicms/events`, `typicms/objects`, `eluceo/ical` kept (D2) and removed in step 1; `composer update` within L8 (laravel/framework 8.83, laravel/ui 3.4, genealabs 0.11.7, facade/ignition 2.17, …) with all typicms/Spatie-translatable/nestable versions **pinned exactly** | **full suite, identical results** (proves the copies are byte-for-byte the same code), esp. `Boot/*`, `Infrastructure/*` |
| **1 – Laravel 9** (done, §14) | **8.1** | **9.52** | Dockerfile PHP 8.1; composer per §1 (L9 column); remove fideloper/fruitcake; Kernel CORS + TrustProxies + `config/trustedproxy.php`; `Handler::invalidJson`; Croppa 8 + `config/croppa.php` (local `tmp_disk`); **Flysystem 3 + `league/flysystem-aws-s3-v3` ^3.0 (production S3, §2.3)** + `config/filesystems.php` (`use_path_style_endpoint`, `throw`); ultrono sitemap; symfony mailgun/http-client; Permission 6 + `Role` patch + `User` default-guard patch; QB 5.7 pinned copy + append patch; Excel 3.1.70; presenter 0.2.9; typidesign unchanged (1.0.4); **D1 resolved before this step** | full suite **+ S3 checks against MinIO/test bucket (below)**. Key: `Images/FileUploadTest` (Flysystem 3, Croppa, local disk only), `Admin/AdminAccessTest` + `Api/NewsApiTest::test_api_enforces_permissions` (Permission 6), `Api/*` (QB 5, paginator), `Auth/*` (laravel/ui), `Boot/*` (providers, `feed`/`excel`/`filesystem.default.driver` resolution) |
| **2 – Laravel 10** (done, §15) | **8.2** | **10.50.3** | Dockerfile PHP 8.2; `$dates` → `$casts` in the 5 module models; `MixedLoader::loadPaths`; QB 6.4.4 pinned copy + append patch; genealabs 0.13.9 (D-S2-1); laravel/ui ^4.6; honeypot ^1.5; collision 7; ignition 2; transitive Monolog 3, `laravel/prompts`, `carbon-doctrine-types` 2.x; Symfony stays 6.4 (no `-W`); eloquent-sortable and typidesign unchanged (D-S2-2/3) | `Models/NewsModelTest`, `Models/ClassscheduleTest` (casts), `Translations/*` + `Auth/AuthenticationTest` (DB translations through `MixedLoader`), `Api/*` (QB 6), `PublicRoutesTest` (dates in views); **S3: MinIO run (`tools/s3-test`, O1) + check `App\Filesystem\AwsS3V3Adapter` against the framework class (R22)** |
| **3 – Laravel 11** (done, §16) | **8.4** | **11.57.1** | Dockerfile PHP 8.4; `hashing.rehash_on_login=false`; `typicms/translations` Translator patch (`@choice` locale, R23); PHPUnit 11.5 + `phpunit.xml` migration + `tests/bootstrap.php` handler flush; collision 8.9; genealabs 11.0.1 (same code); Symfony 7.4 LTS; Carbon stays 2 (`formatLocalized` compat moved to step 4); ultrono, typidesign, tinker unchanged | full suite under PHPUnit 11. Key: `Auth/*` (rehash), `Boot/*` (config merging), `Translations/*`; **S3: MinIO run (`tools/s3-test`, O1) + check `App\Filesystem\AwsS3V3Adapter` against the framework class (R22)** |
| **4 – Laravel 12** (done, §17) | 8.4 | **12.70.2** | framework + Carbon 3.15.1 (required) + core `formatLocalized` compat (`Dates::formatLocalized()`); genealabs 12.0.4; four L12 behaviour compats found by the golden master (Blade `@context`, empty route parameter in `Base::uri()`, duplicate route names, paginator `links[].page`), each pinned by a test-first test | full suite + 5 test-first tests (`Presenters/LocalizedDatesTest`, `Views/JsonLdContextTest`, `Models/UriEmptySlugTest`, `Boot/RouteNameTest`, `Api/PaginationLinksTest`); golden master (owner's procedure for step 4: after 4t–4c, then only once after 4f against a same-day baseline). **S3: MinIO run skipped by the owner's decision** (only `Api/FilesS3UrlTest` + the R22 check); one final MinIO run after step 5 — if it finds a difference, repeat it on `upgrade/step-4` |
| **5 – Laravel 13** (done, §18) | 8.4 | **13.39.0** | framework; tinker 3; genealabs 13.2.1 (D-S5-1); ultrono 10 + the `typicms/sitemap` constraint (5a); eloquent-sortable 5; dev: ignition 2.12, Debugbar 4 (golden-master filter for its markup, 5b, D-S5-3); **Symfony stays 7.4 LTS** (D-S5-2); `php: ^8.4` already since step 3, no other cleanup (D-S5-5); every step 4 compat still needed and unchanged (R29) | full suite (83 tests, unchanged); golden master after 5a / 5b / 5c against same-day baselines, plus the D-S5-3 unfiltered comparison (Debugbar off); **final MinIO run** (steps 4 + 5, O1) + R22; O9 cold-view rounds; the read-only manual checks below (the saving / sending ones are the owner's, on the test server, O8) |

**Manual verification after steps 1 and 5** (areas without automated coverage; read-only against the dev DB `akademija`, nothing is written):
- Admin smoke test per module: list, edit form, save (on the testing DB only), Excel export of News/Banners/Users (open the `.xlsx`, compare column formats)
- `/sitemap.xml` output (diff against a capture taken before step 0), search page, menus (`@menu`), blocks (`@block`), history list, settings page, translations admin, users admin list (`allowedFields`)
- password reset / registration / email-verification pages render
- Contact form mail on the `array`/`log` mailer
- a few thumbnails in the admin file manager

**S3 checks after every step** (D8: against MinIO with `tools/s3-test/` — `bash tools/s3-test/run.sh <label>`, compare with the `old-code` reference — and, before deploying, a separate non-production test bucket with the production bucket settings; **never the production bucket or production credentials**). Reference run on the pre-upgrade code and the step 1 run done 2026-10-22, step 2 run 2026-10-29 (`tools/s3-test/S3_TEST_REPORT.md`). **Step 4: skipped by the owner's decision; one run on the final version after step 5 (if it differs, repeat on `upgrade/step-4` to find the step).** **In steps 2–5 also check `App\Filesystem\AwsS3V3Adapter` against the framework's `Illuminate\Filesystem\AwsS3V3Adapter` (R22); `Api/FilesS3UrlTest` covers it.** The list:
- upload an image and a PDF in the admin file manager → object exists in the bucket under `files/`, ACL `public-read`, correct `Content-Type`; a second upload with the same name gets `_1`
- the uploaded file opens through its `Storage::url()` link (admin file form, public page `_documents` link)
- open a document via a **temporary URL** (`Storage::temporaryUrl()`, presigned, expires after 5 minutes; check it fails after expiry)
- an image through **Croppa** (core presenter / API `thumb`): first request renders the crop, stores it in the bucket and answers 301; note the redirect target (Croppa 4: `/<cropPath>` on the app host; Croppa 8: S3 object URL); second request reuses the stored crop
- admin file-manager thumbnails (`thumb_sm`, original S3 URL)
- delete the file in the admin → source object and all its crops are removed from the bucket
- simulate an S3 failure (stop MinIO / wrong credentials) during upload → compare with the reference behaviour (L8: exception, nothing saved; L9 with `throw => false`: silent `false`), see §2.3

Optional: before step 0, capture the HTML/JSON/XML of a fixed list of URLs (public pages per locale, `/api/*` lists with sort/filter/fields, `sitemap.xml`) from the dev DB, then diff after every step. Read-only. Needs your approval (D5).

---

## 9. Risk register: where behavior could change, and the mitigation

| # | Risk | Where | Mitigation | Covered by |
|---|---|---|---|---|
| R1 | Upgrading typicms/* rewrites modules, DB and API | §3 | don't upgrade; pinned copies | entire suite |
| R2 | Spatie Translatable 6 stores unescaped JSON, returns `null`, different fallback | all translatable models | pinned 4.6.0 | `Translations/TranslatableStorageTest` (7 tests), `TranslatableQueryTest` |
| R3 | API JSON/params change (QB 5+ removed `append=`, QB 7, validation message, `per_page` type) | Vue admin | QB 5.7 pinned copy with the append patch (6.x in step 2); `Handler::invalidJson` pin; `per_page` int accepted | `Api/*`, `ValidationMessageTest`, `AppendsTest`, `FileUploadTest`, golden master |
| R4 | **Newly generated** Croppa thumbnails are encoded by Intervention 3 instead of PHPThumb (sharpness/compression may differ slightly; same size and crop). Existing crops on disk are served unchanged by the web server | admin file manager thumbs, core-presenter `thumb` (Departments, Classschedules, Newsletters, Tags, Users…). Public module views mostly use original files | quality 75 and upsize kept; optionally keep a PHPThumb-based copy of Croppa 5.1 if you need byte-identical new thumbnails (D4) | `FileUploadTest` (URL, token, generation, delete) |
| R5 | `formatLocalized` removed (Carbon 3) | core Presenter / Dates | strftime-based compat inside the core copy (done in step 4 as `Dates::formatLocalized()`, Carbon 2.73 algorithm, byte-identical; no module view reaches these methods today — the modules that render `dateLocalized` override it) | `PublicRoutesTest` (module overrides), manual |
| R6 | Password re-hash on login writes the DB (L11) | users | `rehash_on_login=false` | `Auth/*` |
| R7 | Mailgun transport needs extra packages (L9 Symfony Mailer) | contact form, notifications | add `symfony/mailgun-mailer` + `symfony/http-client`; same `services.mailgun` keys | manual (tests use the `array` mailer) |
| R8 | Feed package missing → `_feed-links` (in **every** public page `<head>`) calls `app('feed')` | public layout | D1 | `PublicRoutesTest`, `ApplicationBootTest` |
| R9 | laravel/ui 4 trait details: `remember` read with `boolean()` instead of `filled()`; password reset rule `Password::defaults()` instead of `min:8` (same minimum, message key may differ); throttle key transliterated (same for ASCII emails); session `auth.password_confirmed_at` set at login. **Correction (step 2):** these are already in laravel/ui 3.4.6, i.e. they arrived with step 0b; the ui 4.6.3 auth traits are byte-identical to 3.4.6, so ui 4 changes nothing at runtime | login, reset | no visible effect for the current forms. If you want exact pins, override `rules()` in `ResetPasswordController` and `attemptLogin()` in `LoginController` inside the users copy (D3) | `Auth/*` (login, failures, logout) |
| R10 | Permission 6 internals (cache format, Gate registration, **default guard**) | admin authorization | same tables; defaults merged; `Gate::before` superuser unchanged; **default guard: `User::getDefaultGuardName()` patch (§3.4)**; **the cache is NOT rebuilt automatically: a cached Permission 3 entry breaks v6 → `permission:cache-reset` on deploy (O6)** | `Admin/AdminAccessTest`, `NewsApiTest::test_api_enforces_permissions` |
| R11 | genealabs model caching is abandoned upstream; implementation changed between 0.11 and 13 | all `Base` models | same trait API; results not affected (cache only). Fallback: pinned copy of 0.11.x. Step 2: 0.13.9 (cache keys change → `cache:clear` on deploy, O6). Step 3+: choose 11/12/13 with the same diff; 12.x+ changes cache keys for eager-load constraints and subqueries; consider `mike-bronner/laravel-model-caching` (the successor). **Step 5: 13.2.1** (the maintained L12–L13 line, D-S5-1): all cache keys change → `cache:clear` on deploy **and on rollback** (O6). Side finding of the final MinIO run: with a taggable cache store (`array`), 11.0.1 returned incomplete menu data within one request; 13.2.1 does not; production uses `file` (not taggable), where all versions render the same (O1) | entire suite (array store = caching active) |
| R12 | Sitemap via ultrono | `/sitemap.xml` | identical config keys and views (diffed); project uses published views | manual diff |
| R13 | Excel 3.1.27 → 3.1.70 (PhpSpreadsheet 1.x newer; since step 1 `maennchen/zipstream-php` 3 as xlsx writer) | exports | same major API; same column formats | manual (O8) |
| R14 | Flysystem 3 semantics on **S3 in production**: `put`/`storeAs`/`delete` return `false` instead of throwing; `exists()` throws on S3 errors | `FileUploader` (a failed upload would save `path = false` and report success), Croppa, `FileObserver::deleted` | **`'throw' => true` on the `s3` disk (decided; applied in step 1)**; O1 | `FileUploadTest` (local disk only) + O1 |
| R15 | Validation messages (L9+ wording) | admin forms | project's own `resources/lang/*/validation.php` keep being used (MixedLoader loads only the project path) | `NewsAdminCrudTest::test_invalid_admin_input_is_rejected_and_nothing_is_saved` |
| R16 | `email:rfc,dns` validation (egulias v2 → **4.0.4** since step 1) in Users admin/register | users | same rule, newer validator; edge cases only | manual (O8): save a user with a normal e-mail in the admin; an invalid one is still rejected |
| R17 | Non-covered TypiCMS modules (menus, blocks, search, history, settings, translations, dashboard) | admin/public | unchanged pinned code; manual list in §8 | manual |
| R18 | S3 adapter changes (Flysystem 3, `league/flysystem-aws-s3-v3` 3.x): ACL/visibility handling, `has()` via `HeadObject`/`ListObjectsV2`, URL building | all uploads, downloads, image URLs in production | code diffed (§2.3): same `url()`, same `public-read` ACL, same `has()` semantics. Check the production bucket settings (Object Ownership / ACLs enabled, Block Public Access) read-only and reproduce them in the test bucket | S3 checks §8 |
| R19 | `aws/aws-sdk-php` 3.173 → 3.337.3 was already pulled in by step 0b (default CRC32 checksums, newer signing defaults; `E_USER_DEPRECATED` notice on PHP 7.4, logged to `null`, not thrown) | every S3 call in production | **pinned at 3.337.3 in step 1** (D-S1-5) until O1; O1 before deploying | O1 |
| R20 | Thumbnails on S3: Croppa 8 redirects to `Storage::disk(crops_disk)->url()` (S3 URL) instead of `/<cropPath>` on the app host; needs a local `tmp_disk` | core-presenter images (Announcements, Classschedules, Departments, Newsletters, Tags, Menus, Users), API `thumb` columns | configuration-only `croppa_crops` disk with `url = APP_URL` keeps the target identical (§2.3 "Croppa redirect"); `tmp_disk => 'local'`; O2(c) | O1, O2 |
| R21 | `_documents.blade.php` executes `Storage::temporaryUrl()` inside an HTML comment: 500 on the local disk, a hidden presigned URL in the page source on S3 | public pages with documents | D7 (applied, `e4497d6`) | golden master (12 URLs currently 500 in dev) |
| R22 | S3 disk `url(null)` (folders, `path` NULL): L9+ `Illuminate\Filesystem\AwsS3V3Adapter::url()` throws a `TypeError`; only visible on S3 (the local disk raises a deprecation) | admin file manager / file picker (`/api/files`), every serialized folder | `App\Filesystem\AwsS3V3Adapter` (subclass, `url($path ?? '')`) registered in `AppServiceProvider` (step 1e). **The subclass depends on the framework class: check its constructor, `url()` and `FilesystemManager::createS3Driver()` in every later step (L10–L13)**. Step 2: `Illuminate\Filesystem\AwsS3V3Adapter` byte-identical 9.52.22 → 10.50.3, `createS3Driver()` unchanged in what the subclass uses → no change. Step 3: byte-identical 10.50.3 → 11.57.1; `formatS3Config()` only adds a `credentials` provider branch (not configured here) → no change. Step 4: the L12 parent constructor accepts any Flysystem adapter (wider type) and sets `directory_separator` to `/`; our subclass passes the same four arguments and only overrides `url()` → no change. Step 5: L13 adds `providesTemporaryUploadUrls()`; constructor and `url()` unchanged → no change; MinIO identical to step 3 | `Api/FilesS3UrlTest` + O1 (MinIO) |
| R23 | Plural form of `@choice` / `trans_choice()` with a translated string (L11 `Translator::localeForChoice()` falls back to `en`) | public search page headings (`resources/views/vendor/search/public/index.blade.php`) | `typicms/translations` Translator patch (§3.4, step 3c); view unchanged | `Translations/ChoiceTest`, golden master (search pages) |
| R24 | `artisan`, PHPUnit or anything else that boots the app, run as **root**, creates root-owned directories/files in `storage/framework/cache` (and compiled `views`, `laravel-excel`, `testing`), which the web server user cannot write → 500 on every page that needs the cache | dev container and production deploy | run artisan as the web server user (dev: `docker compose exec -u www-data app php artisan …`) or `chown -R <web user> storage bootstrap/cache` afterwards (O6). **Happened in step 3e: 264 of 429 golden-master URLs returned 500** until the ownership was fixed | golden master |
| R25 | Laravel 12 Blade `@context` directive vs the literal `"@context"` in the JSON-LD views; any future framework directive vs literal `@word` text | 20 JSON-LD partials (public pages) | custom `context` directive in `AppServiceProvider` (step 4a); re-list new directives in step 5 (case-insensitive search in all `.blade.php`) | `Views/JsonLdContextTest`, golden master |
| R26 | Laravel 12 `route()` rejects an empty parameter | language switcher (`Base::uri()`); also `Presenter.php:221` body links, `_items-navigator` views, `Tag::uri()` | `Base::uri()` patch (step 4b). The other call sites only see slugs of published items in their own locale: 0 empty in the data (checked); they would 500 (L11: list link) if such an item ever existed | `Models/UriEmptySlugTest` |
| R27 | Laravel 12 resolves a duplicated route name / controller action to the first route (L8–L11: last) | `sr::` / `sr-latn::` / `en::`, `*::biography`, `*::index-biographies` | `App\Routing\RouteCollection` (step 4c) | `Boot/RouteNameTest` |
| R28 | Laravel 12 paginator JSON adds `links[].page` | every paginated admin API list | `App\Pagination\LengthAwarePaginator` (step 4d) | `Api/PaginationLinksTest`, golden master (20 API lists) |
| R29 | **The `app/` subclasses depend on the framework classes they extend**, like `App\Filesystem\AwsS3V3Adapter` (R22): `App\Routing\RouteCollection` (overrides `inNameLookup()` / `inActionLookup()`, which exist only since L12) and `App\Pagination\LengthAwarePaginator` (overrides `linkCollection()`); also the `typicms/translations` `Translator` (`localeForChoice()`, R23) | routing, paginated API JSON, `@choice` | **in step 5 (Laravel 13) check each against the new framework class** (method names / signatures, whether the behaviour they restore changed again) before the composer commit. **Checked in step 5 (STEP5_PLAN §3.4), on the trial and again on the installed 13.39.0 classes:** all still needed (L13 still resolves duplicated names to the first route, still adds `links[].page`, still rejects an empty route parameter, `localeForChoice()` still falls back to `en`, still has the `@context` directive) and all work unchanged — `RouteCollection` (`addLookups()` / `refresh*Lookups()` still call `inNameLookup()` / `inActionLookup()`), `LengthAwarePaginator` (`linkCollection()` unchanged), `AwsS3V3Adapter` (R22), Translator, `Base::uri()`; no `app/` file changed in step 5. Re-check after any later framework update | `Boot/RouteNameTest`, `Api/PaginationLinksTest`, `Translations/ChoiceTest`, `Api/FilesS3UrlTest` |

---

## 10. What cannot be done without touching frontend, modules (beyond technical changes) or the database

- **Frontend**: nothing. The API contract is kept server-side.
- **Modules beyond technical changes**: nothing for the upgrade. The only module edits are the 5 `$dates` → `$casts` lines (§4) and, as a separate owner-approved bug fix, the O10 removal of three Pages admin routes without a controller method (§4).
- **Visible effect of the O10 fix (approved):** none in the admin UI (nothing linked to the three routes). Typed by hand, `/admin/sections` answers **404** (the admin error page, as for any unknown admin address) instead of 500 for a logged-in user, and **logged out it answers 404 instead of the redirect to the login page**; `DELETE admin/sections/{section}` and `POST admin/pages/{page}/sections/sort` answer 405 instead of reaching a missing method (500).
- **Database**: nothing.
- **Things that do change and need your explicit OK** (not frontend/module/DB, but worth stating):
  - D1: the News feed (existing 500 bug, already planned for removal) cannot stay on `laravelium/feed` past Laravel 8 without a pinned copy.
  - D4: newly generated thumbnail pixels (Croppa engine).
  - S3 (production, §2.3): Croppa 8 redirects rendered thumbnails to the S3 object URL instead of `/<cropPath>` on the app host (R20); Flysystem 3 swallows S3 write errors unless `'throw' => true` (R14, recommendation: set it).
  - D7: dev-only fix for the document pages (production output unchanged with option a).
  - Removing the unused packages `typicms/events`, `typicms/objects`, `eluceo/ical` (done in step 1, D-S1-2).
  - Infrastructure files: `docker/php/Dockerfile`, `phpunit.xml`.
  - **Known behaviour change, accepted (step 4, D-S4-8):** with Laravel 12 a remember-me cookie stops working on other devices once the user's password has changed (L12 checks the password hash in the cookie). Existing remember-me cookies stay valid after the deploy (L12 still accepts the Laravel 11 format). Password resets already rotated the remember token before; an admin changing a user's password did not.

---

## 11. Technical changes in the test suite (to be done only when the step needs them)

| File | Step | Change | Why it is purely technical |
|---|---|---|---|
| `tests/Feature/Images/FileUploadTest.php:43` | 1 (done, 1c-6) | `getSrcDisk()->getAdapter()->getPathPrefix()` → `getSrcDisk()->path('')` | Flysystem 1 API removed; Croppa 8 returns a Laravel `FilesystemAdapter`. Same assertion (root path contains `storage/framework/testing/disks/public`) |
| `tests/Feature/Api/ValidationMessageTest.php` (new) | 1 (1t) | **new test** pinning the 422 message `The given data was invalid.` | added on L8 before the upgrade (D-S1-3); existing tests untouched |
| `tests/Feature/Api/AppendsTest.php` (new) | 1 (1c-7a) | **new test** pinning `append=` on the admin API (`thumb`, `department`, `formatted_year`) | passes on L8 / QB 3, fails on L9 without the QB patch; existing tests untouched |
| `tests/Feature/Api/FilesS3UrlTest.php` (new) | 1 (1e-1) | **new test**: `/api/files` for a folder with sub-folders on an `s3` disk (dummy config, no network) returns 200 and the folder `url` is `AWS_URL/` | passes on L8.83, fails on step 1 before 1e-2 (500, `TypeError`); existing tests untouched |
| `tests/Feature/Models/DateCastsTest.php` (new) | 2 (2t) | **new test** (D-S2-5): for the 5 models with date columns, Carbon on read, stored format, JSON and dirty check | green on L9 with `$dates`, fails on L10 without the casts; existing tests untouched |
| `tests/Feature/Images/FileUploadTest.php:37` | 1 | keep the list of reset singletons; if `'filesystem.default.driver'` stops being resolvable through Croppa, it stays registered by core anyway | no change expected |
| `tests/TestCase.php::apiHeaders()` | 3 (optional) | the comment says `forgetGuards()` didn't exist in 8.30; the current reset still works in L13 | **no change** |
| `phpunit.xml` | 3 (done, 3d) | PHPUnit 11.5 `--migrate-configuration` output (`<coverage>` → `<source>`, `cacheDirectory=".phpunit.cache"`, re-indented); all 11 `<server>` values identical | PHPUnit 9 schema is deprecated in 11 |
| `tests/bootstrap.php` | 3 (done, 3d) | one line after `$app->flush()`: `HandleExceptions::flushState()` | the bootstrap boots an app (DB rebuild) before PHPUnit starts; without the line PHPUnit 11 marks 72 of 73 tests risky ("removed error handlers other than its own"). Not a behaviour change |
| `tests/Feature/Presenters/LocalizedDatesTest.php`, `Views/JsonLdContextTest.php`, `Models/UriEmptySlugTest.php`, `Boot/RouteNameTest.php`, `Api/PaginationLinksTest.php` (new) | 4 (4t) | **new tests** (8): core `Presenter` / `Dates::concat()` dates as Carbon 2 renders them; `"@context"` stays text; `uri()` for a locale without slug; duplicated route names resolve to the last route; pagination `links` keys | green on L11 + Carbon 2; each fails on L12 with its compat switched off (checked per commit); existing tests untouched |
| `tests/Feature/Translations/ChoiceTest.php` (new) | 3 (3t) | **new test** (D-S3-8): `trans_choice(__('pages'), n)` and the search view's `@choice` for sr / sr-latn give today's forms | green on L10, fails on L11 without the Translator patch; existing tests untouched |
| `tests/Feature/PublicRoutesTest.php`, `tests/Feature/Boot/ApplicationBootTest.php`, `tests/README.md` | 1 (only with D1-a) | delete the two feed tests, drop `'en::news-feed'` and `'feed'` from the boot test lists, remove known issue #1 | this is the Stage-2 feed removal you already planned, not an upgrade workaround |
| `tests/Fixtures/BaselineSeeder.php` | — | **no change** | deprecation only |

---

## 12. Decisions needed before implementation

| ID | Question | Recommendation |
|---|---|---|
| **D1** | News RSS feed: (a) do the already-planned Stage-2 feed removal (the `feed.xml` route, `PublicController::feed()`, `laravelium/feed`, the feed tests) **before step 1**, as a separate commit outside the upgrade steps; or (b) keep it exactly as now (including the known 500) with a pinned copy of `laravelium/feed` 8.0.1 | **(a)**, since it's already decided and avoids carrying an abandoned package. Note the feed also writes a `<link rel="alternate">` tag into every public page `<head>` through `core::public._feed-links` (`TypiCMS::feeds()` lists a feed only while the `news-feed` route exists). With (a) that tag disappears and `app('feed')` is no longer called; with (b) it stays |
| **D2** | Remove `typicms/events`, `typicms/objects`, `eluceo/ical`? | step 0: **kept**. Step 1 (D-S1-2): **removed because they are unused** (commit 1a2). Correction: `eluceo/ical` 0.16.1 allows PHP ≥ 7.1, so it did not block PHP 8.1 |
| **D3** | Pin laravel/ui 4 micro-differences (R9) with overrides in the users copy? | **no** (no visible difference with current forms). Yes if you want byte-exact auth semantics |
| **D4** | Croppa: accept Intervention 3 encoding for **new** thumbnails, or invest in a pinned PHPThumb-based Croppa 5.1 copy (PHP 8.4 compatibility of PHPThumb unverified) | **accept** (existing crops unchanged; URLs/tokens identical) |
| **D5** | Capture golden-master outputs (read-only GETs against dev DB) before step 0 for diffing? | **yes** (covers areas without tests) |
| **D6** | Apply the optional, behavior-neutral `ExplicitNullableParamTypeRector` (2 lines in `Pages/Observers/UriObserver.php` + vendor copies) to silence 8.4 deprecations? | **no for `Modules/`** (policy), **yes for the pinned vendor copies** |
| **D7** | Dev: document pages return 500 because `temporaryUrl()` (inside an HTML comment) is not supported by the local disk | **Decided (a), applied** in commit `e4497d6`, outside the upgrade steps: fallback to `url()` only for disks with the `local` driver. Production (S3) output unchanged. Dev: the 12 golden-master URLs go from 500 to 200 |
| **D8** | How to test S3 locally? MinIO in Docker (own bucket, own credentials, separate DB copy) + optionally a separate non-production AWS test bucket | **Postponed** (2026-10-06): no MinIO and no DB copy for now. Tracked as O1 in "OPEN BEFORE DEPLOYING TO PRODUCTION". Never the production bucket or credentials |
| **D9** | `'throw' => true` on the `s3` disk? | **Yes** (decided 2026-10-06), applied in step 1 |
| **D10** | Branch for step 1 | **`upgrade/step-1` created from `development`** (step 0 was already merged there) |
| **D-S1-1…9** | Step 1 decisions (Croppa crops disk option c, D2 removal, 422 pinning test, Docker `php:8.1-apache-bookworm`, aws-sdk 3.337.3 pin, `throw` only on s3, review commits, no optional bumps, production prerequisites) | see `STEP1_PLAN.md` §6 and §14 below |
| **D-S4-1…10** | Step 4 decisions (genealabs 12.0.4, `symfony/clock` 7.4, `@context` directive, `Base::uri()` empty slug, last-wins `RouteCollection`, paginator without `page`, `formatLocalized` compat, remember-me change accepted, Laravel 12.70.2, commit order) | see `STEP4_PLAN.md` §8 and §17 below |
| **D-S3-1…13** | Step 3 decisions (PHP 8.4 image, `php ^8.4`, genealabs 11.0.1, PHPUnit 11.5 + collision 8.9, Symfony 7.4 LTS, Carbon stays 2, `rehash_on_login=false`, Translator patch, charset case accepted (golden master compares only the charset case-insensitively), no deprecation fixes, no skeleton change, commit order, Excel export bug left for later) | see `STEP3_PLAN.md` §8 and §16 below |
| **D-S2-1…9** | Step 2 decisions (genealabs 0.13.9, eloquent-sortable and typidesign unchanged, Laravel 10.50.3, `DateCastsTest`, Symfony stays 6.4, `php:8.2-apache-bookworm`, casts on L9 before the framework, no optional skeleton modernisation) | see `STEP2_PLAN.md` §6 and §15 below |
| **D-S1 QB / per_page** | Query Builder appends (found in 1c) / `per_page` type | **pinned QB 5.7.0 copy with the QB 3 append behaviour** (carry into 6.x in step 2) / **accept `per_page` as integer** |

---

## 13. Effort estimate

| Step | Estimate |
|---|---|
| 0 – pinned copies, L8.83, cleanup, green suite | 0.5–1 day |
| 1 – Laravel 9 / PHP 8.1 (largest: Flysystem 3, Croppa, Permission 6, mailer, proxies/CORS) | 2–3 days |
| 2 – Laravel 10 / PHP 8.2 | 1–1.5 days |
| 3 – Laravel 11 / PHP 8.4 (Carbon compat, PHPUnit 11) | 1–1.5 days |
| 4 – Laravel 12 | 0.5–1 day |
| 5 – Laravel 13 | 0.5–1 day |
| Manual verification + golden-master diffs (§8) | 1–2 days |
| **Total** | **≈ 7–11 working days** |

Size of the change set (excluding `composer.lock` and the verbatim `packages/` copies):
- `app/`: 3 files
- `config/`: 3 files
- `Modules/`: 5 files, 5 lines
- pinned-copy patches: about 4 files
- tests: 1 line + `phpunit.xml`
- Docker: 1 file


---

## 14. Step 1 — Laravel 9.52 / PHP 8.1 (done 2026-10-21, branch `upgrade/step-1`, pushed, not merged; S3 fix 1e 2026-10-22)

| Commit | Content |
|---|---|
| `53c533b` 1t | new `ValidationMessageTest` (422 message), on L8 |
| `45e8eba` 1a | `fzaninotto/faker` → `fakerphp/faker` |
| `f43a94b` 1a2 | removed unused `typicms/events`, `typicms/objects`, `eluceo/ical` (and their pinned copies) |
| `0e3c2f4` 1b | PHP 8.1 on L8.83 (`php:8.1-apache-bookworm`), golden master identical |
| `b395cad` | `tools/golden-master/cors-headers.sh` (CORS reference) |
| `9e0ee0e` 1c-1 | pinned copies: `typicms/roles` Role (Permission 6 signatures), `typicms/sitemap` → ultrono |
| `81618ad` 1c-2 | composer: Laravel 9.52.22 and the step 1 package set; `aws/aws-sdk-php` pinned 3.337.3 |
| `d13723d` 1c-3 | `app/`: TrustProxies, Kernel CORS, `Handler::invalidJson()` |
| `ca4762a` 1c-4 | `config/`: trustedproxy, filesystems (`$s3`, `throw`, `croppa_crops`), croppa (Croppa 8, option c) |
| `dc8d83c` 1c-5 | `typicms/users` User: Permission 3 default guard |
| `c623903` 1c-6 | technical test line `FileUploadTest.php:43` |
| `8b1c6a9` 1c-7a | new `AppendsTest` (append=) |
| `96072ac` 1c-7b | pinned `spatie/laravel-query-builder` 5.7.0 with the QB 3 append behaviour |

Results (Docker, Laravel 9.52.22, PHP 8.1.34): full suite **67 tests, 497 assertions, OK** (65 before + 2 new). Golden master `before-step-1` (L8.83, PHP 7.4) vs `after-step-1c`: 409 of 429 identical (all public pages, sitemap, search, auth pages); the 20 paginated admin API lists differ only by the `per_page` type (accepted), `/api/history` also by two history rows written to the dev DB in between (not by the upgrade). CORS headers of `/api` identical. No file in `Modules/`, `resources/`, `routes/`, `public/` or `database/` changed.

Findings during step 1 (all handled): Permission 6 default guard (→ `typicms/users` patch), Query Builder 5 removed `append=` (→ pinned QB copy), stale Permission 3 cache breaks v6 (→ O6), `per_page` integer (accepted), `voku/portable-ascii` 2.1.1 (Str::slug unchanged on 9,793 real strings), `egulias/email-validator` 4.0.4 (→ O8), `config/croppa.php` must read `env()` (config load order). Details: `STEP1_PLAN.md`.

**Local S3 test on MinIO (O1, 2026-10-22)** — `tools/s3-test/` (`docker-compose.s3.yml`, `.env.s3test.example`), report `tools/s3-test/S3_TEST_REPORT.md`. Own MinIO bucket and dummy credentials, separate DB copy `akademija_s3test` from the production dump; no production bucket, credentials or database. Same checklist on `development` (L8.83 / PHP 7.4, reference) and on `upgrade/step-1`:

| Commit | Content |
|---|---|
| `33f2935` 1e-1 | new `Api/FilesS3UrlTest`: `/api/files` with a folder that has sub-folders on an `s3` disk (dummy config, no network) → 200, folder `url` = `AWS_URL/`. Passes on L8.83, fails on step 1 (500) |
| `f2ab694` 1e-2 | `AppServiceProvider` registers the `s3` driver as `App\Filesystem\AwsS3V3Adapter` (subclass of `Illuminate\Filesystem\AwsS3V3Adapter`, `url($path ?? '')`); `Modules/` unchanged |
| `25cb479` | S3 test tooling + report (`docker-compose.s3.yml`, `.env.s3test.example`, `tools/s3-test/`) |

**Finding (S3 only, missed by the local suite and the golden master):** folders are `files` rows with `path` NULL and `File::$appends` contains `url`. `Storage::url(null)` on S3 returned `AWS_URL/` on Laravel 8 (Flysystem 1); on Laravel 9 `Illuminate\Filesystem\AwsS3V3Adapter::url()` passes the null to `PathPrefixer::prefixPath(string)` → `TypeError`, which `File::getUrlAttribute()` does not catch (`catch (Exception)`), so `/api/files` (admin file manager and the file picker of every module) returned 500 for every folder with sub-folders, including the root folder. On the local disk the same call only raises a PHP 8.1 deprecation (logged), so nothing failed locally. Fixed by 1e-2 without touching `Modules/`; after the fix the step 1 MinIO run matches the reference in every check. **The subclass must be checked in every later step (L10–L13)** against the framework class and `createS3Driver()` (R22, §8). Full suite after 1e: **68 tests, 501 assertions, OK**.
## 15. Step 2 — Laravel 10.50.3 / PHP 8.2 (done 2026-10-22, branch `upgrade/step-2` from `development` `7a60a92`, not pushed, not merged; MinIO run and documentation 2026-10-29)

Analysis and decisions: `STEP2_PLAN.md` (D-S2-1…9, all as recommended).

| Commit | Content |
|---|---|
| `455da38` 2t | new `Models/DateCastsTest` (D-S2-5), on L9 with `$dates`; fails for each model when its `$dates` is removed |
| `60ef022` 2a | PHP 8.2 on L9.52 (`php:8.2-apache-bookworm`, PHP 8.2.35, D-S2-7); golden master identical |
| `ac2b8cd` 2b | the 5 module models `$dates` → `'datetime'` casts, still on L9 (§4); read-only check on all dev DB rows: 0 differences; golden master identical |
| `9d05bde` 2c | pinned `spatie/laravel-query-builder` 6.4.4, verbatim copy (reference `ab9c4c3`, sha256-checked) |
| `56e65ed` 2d | QB 6.4.4: the append patch re-applied by hand (§3.4), `PATCHES.md` |
| `3ba6974` 2e | `typicms/translations` `MixedLoader::loadPaths` (§3.4), `PATCHES.md` |
| `06f99cb` 2f | composer: explicit package list, no `-W` (11 updates, 2 installs, 0 removals): laravel/framework 10.50.3, laravel/ui 4.6.3, genealabs 0.13.9 (+ pivot-events 10.0.1), QB 6.4.4, honeypot 1.5.0, collision 7.12.0, laravel-ignition 2.9.1; transitive Monolog 3.12.1, `laravel/prompts` 0.1.25, `carbon-doctrine-types` 2.1.1; `php` ^8.2; Symfony stays 6.4 LTS; eloquent-sortable 4.5.2 and typidesign 1.0.4 kept |

2c–2e are only green together with 2f (QB 6 and `loadPaths()` need L10), as planned.

Results (Docker, Laravel 10.50.3, PHP 8.2.35): full suite **73 tests, 552 assertions, OK** (68 before + 5 in `DateCastsTest`); `DateCastsTest` fails on L10 without 2b (checked, not committed). Golden master `before-step-2` (L9.52, PHP 8.1) vs `after-step-2`: **429 of 429 identical** (414 × 200, 14 × 404, 1 × 500 `/api/news/1019/files`, the same 500 as in every capture), incl. all 26 `/api` URLs (`append=`, `include=`, `fields`, `filter`, `sort`) and the Users list with `fields[roles]` + `include=roles` (qualified columns in QB 6, same JSON). CORS headers of `/api` identical. **MinIO run `step-2`** identical to `step-1` in every check, S3 trace identical (O1, report). In `Modules/` only the 5 cast lines changed; nothing in `resources/`, `routes/`, `public/`, `database/`, `app/` or `config/`.

Verified without a code change: `App\Filesystem\AwsS3V3Adapter` (parent byte-identical, R22), `typicms/users` and `typicms/roles` patches (Permission stays 6.25), laravel/ui 4 auth traits (byte-identical to 3.4.6), `Handler::invalidJson()` (parent unchanged), `$routeMiddleware` (still merged by L10), `DB::raw()` uses (all in `select()`), Monolog 3 (standard config only), PHP 8.2 lint of 629 files and class-load of 395 project / pinned-copy classes under L10 on the trial install (STEP2_PLAN §3.1, §3.2).

Re-run on the committed step 2 state (2026-10-29, PHP 8.2.35 + Laravel 10.50.3):
- **Class load** (one PHP process per class, autoloader only, every error and deprecation reported): **391 classes** in `app/`, `Modules/` and `packages/*/*/src`, **390 load without error or deprecation**. The only failure is `Settings\Models\Setting` (`Class "Eloquent" not found`: it extends the `Eloquent` alias, which only exists in a booted app, same as on L9); in a booted app it loads with 0 errors/deprecations. 391 is also the number of class/interface/trait/enum declarations found by a direct grep of those directories; STEP2_PLAN counted 395 on the trial install. The difference of 4 cannot be traced, because that harness was not kept; the re-run covers every class declared in the committed code.
- **Test first** (as in 1c-7a): with the 2b lines reverted in the working tree (all 5 models back on `$dates`), `DateCastsTest` on L10 gives `FAILURES! Tests: 5, Assertions: 10, Failures: 5`: every model fails with `Failed asserting that '<date>' is an instance of class "Carbon\Carbon"` (dates come back as strings). Restored with `git checkout`, not committed; afterwards `OK (5 tests, 51 assertions)`.

Findings during step 2:
- Plan corrections (§1.1, R9): genealabs L10 line is 0.13.x/11.x/12.x, 0.13.9 chosen; eloquent-sortable and typidesign need no bump; laravel/ui ^4.6; the ui "micro-differences" of R9 already came with 3.4.6 (step 0b).
- Laravel 10 `csrf_field()` adds `autocomplete="off"` to the hidden `_token` input. Only used by the logout form in the logged-in navbar (`resources/views/vendor/core/_navbar.blade.php:39`); found through the MinIO run's 404 page size (+19 bytes), not covered by the golden master (anonymous pages). No visible or functional change.
- Deploy: `cache:clear` is mandatory (genealabs 0.13.9 cache keys, O6); production PHP 8.2 (O5).
- The dev DB `akademija` has 5 migrations shown as *Pending* (announcements, classschedules tables) although the tables exist: the production dump never recorded them in `typicms_migrations`. Unrelated to the upgrade; `migrate` is never run (§5).

## 16. Step 3 — Laravel 11.57.1 / PHP 8.4 (done 2026-10-29, branch `upgrade/step-3` from `development` `c022f1d`, not pushed, not merged)

Analysis and decisions: `STEP3_PLAN.md` (D-S3-1…13, all as recommended; D-S3-9 with the golden master comparing **only** the charset case-insensitively; D-S3-13: the Excel export bug is left for later, O8).

| Commit | Content |
|---|---|
| `85ea3d9` | `STEP3_PLAN.md` + CLAUDE.md database rules |
| `43122db` 3t | new `Translations/ChoiceTest` (D-S3-8): `@choice` / `trans_choice()` plural forms for sr and sr-latn, on L10; fails on L11 without 3c |
| `8e5e971` 3a | PHP 8.4 on L10.50 (`php:8.4-apache-bookworm`, PHP 8.4.27, D-S3-1); golden master identical |
| `ede2a8f` 3b | `config/hashing.php` `rehash_on_login => false` (D-S3-7); golden master identical |
| `668f2fe` 3c | `typicms/translations` Translator: Laravel 10 locale for `@choice` (§3.4, R23); `PATCHES.md` |
| `d0aae37` 3d | `phpunit.xml` migration + `tests/bootstrap.php` handler flush (PHPUnit 11, §11) |
| `6db999d` 3e | composer: explicit package list, no `-W` — 45 updates, 4 installs, 2 removals, lock identical to the plan's trial lock (159 packages, 0 differences): laravel/framework 11.57.1, `php` ^8.4, genealabs 11.0.1 (+ pivot-events 11.0.0), Symfony 7.4 LTS (translation stays 6.4 for Carbon 2), termwind 2.4.0, new `league/uri`, `polyfill-php85`; dev PHPUnit 11.5.57, collision 8.9.5. Unchanged: Carbon 2.73.0, prompts, ignition, tinker, debugbar, ultrono, typidesign, the aws-sdk pin, all pinned copies |
| `d5f1831` | `tools/golden-master/compare.php`: the `Content-Type` charset value is compared case-insensitively (D-S3-9); everything else exact; the report counts those URLs |

3c and 3d are only green together with 3e, as planned.

Results (Docker, Laravel 11.57.1, PHP 8.4.27, PHPUnit 11.5.57): full suite **75 tests, 592 assertions, OK** (73 before + 2 in `ChoiceTest`), 0 risky. Golden master `before-step-3` (L10.50.3, PHP 8.2) vs `after-step-3e`: **429 of 429 identical** (414 × 200, 14 × 404, 1 × 500 `/api/news/1019/files`), incl. the search pages (`66 страница`, `84 stranica`) and all 26 `/api` URLs; 402 HTML responses differ only in the charset case of `Content-Type` (`UTF-8` → `utf-8`, Symfony 7). 3t, 3a and 3b: golden master identical as well. Booted app L10 vs L11: **278 routes identical** (with middleware), HTTP middleware / groups / priority / aliases identical, **no existing config value changed** (only keys added by L11's config merging; `hashing.rehash_on_login` false by 3b). CORS reference identical except the same charset line. Class load: 392 classes, 362 without any message, 29 with only the PHP 8.4 "implicitly nullable" deprecations, 1 = the known `Setting` artefact. **MinIO run `step-3`** identical to `step-2` in every check, S3 trace identical (O1, report). In `Modules/`, `resources/`, `routes/`, `public/`, `database/` and the JS/CSS build nothing changed; the only `app/`-level change is `config/hashing.php`.

Verified without a code change: the Laravel 8 skeleton on L11 (§0 #2; STEP3_PLAN §3.3), `App\Filesystem\AwsS3V3Adapter` (parent byte-identical, R22), the D7 local-disk `temporaryUrl` callback (`createLocalDriver()` now returns `LocalFilesystemAdapter`; our callback still runs first), `typicms/users` / `typicms/roles` patches (Permission 6.25), `Authenticatable::getAuthPasswordName()` (framework trait), method collisions with the 75 methods new in L11 (none), PHP 8.4 lint of 638 files, module Excel exports identical L10 / L11 (but broken on both, see O8).

Findings during step 3:
- **`@choice` plural form** (L11 `Translator::localeForChoice()`): found by the golden master on the trial, kept identical by the Translator patch (R23).
- **Charset case** of `Content-Type` on HTML responses (Symfony 7): accepted (D-S3-9).
- **Running artisan / PHPUnit as root** in the container leaves root-owned files in `storage/` that Apache cannot write: in 3e an `optimize:clear` as root caused **264 × 500** in the first `after-step-3e` capture (fixed by `chown`, recaptured). From now on artisan and PHPUnit run as `www-data`; deploy note in O6 / STEP3_PLAN §6 (R24).
- **Composer:** dev Composer 2.2.30 needs two workarounds to *resolve* (temporary `no-api` on the Sidebar VCS repository and temporary Symfony 7.4 root constraints, both removed before the commit; lock `content-hash` written with Composer's `Locker::getContentHash()`, `composer validate` OK). Production: only `composer install` from the lock, Composer ≥ 2.7 (O5, STEP3_PLAN §6).
- PHP 8.4 `round()` no longer pre-rounds: only in the unused `Files\ModulePresenter::filesize()` (14 of 6,453 sizes would differ); no output change.
- Existing, not upgrade-related: **Excel exports return 500** (O8, D-S3-13); `route:cache` / `view:cache` fail (do not use on deploy); cold compiled-view cache race under parallel requests (`BladeCompiler::compile()` identical in L10 and L11).
- Carbon stays 2.73.0 → the core `formatLocalized` compat moves to step 4 (§3.4, R5); genealabs 12.x / 13.x is needed in step 4 (11.0.1 allows only L10–L11).

## 17. Step 4 — Laravel 12.70.2 / Carbon 3, PHP stays 8.4 (done 2026-11-02, branch `upgrade/step-4` from `development` `142cbcc`, not pushed, not merged)

Analysis and decisions: `STEP4_PLAN.md` (D-S4-1…10, all as recommended; D-S4-8 accepted as a known behaviour change, §10).

| Commit | Content |
|---|---|
| `3e478fc` | `STEP4_PLAN.md` |
| `c79eaea` 4t | 5 test-first tests (8 tests): `Presenters/LocalizedDatesTest`, `Views/JsonLdContextTest`, `Models/UriEmptySlugTest`, `Boot/RouteNameTest`, `Api/PaginationLinksTest`; green on L11 + Carbon 2 |
| `b45d0c4` 4a | `AppServiceProvider`: literal `@context` Blade directive (R25) |
| `0b1dc18` 4b | pinned core `Base::uri()`: empty slug → the L11 URL; `PATCHES.md` (R26) |
| `6083d2f` 4c | `App\Routing\RouteCollection` (last registered route wins) + `AppServiceProvider::register()` (R27) |
| `7e09b6f` 4d | `App\Pagination\LengthAwarePaginator` (no `links[].page`) + binding (R28) |
| `1845732` 4e | pinned core `Dates::formatLocalized()` (Carbon 2.73 algorithm), used by `Presenter::dateLocalized()` / `dateTimeLocalized()` and `Dates::concat()`; `PATCHES.md` (R5) |
| `bc79565` 4f | composer: explicit package list, no `-W` — 5 updates, 4 installs, 1 removal, lock identical to the plan's trial lock (162 packages, 0 differences): laravel/framework 12.70.2, nesbot/carbon 3.15.1 (+ carbon-doctrine-types 3.2.1), genealabs 12.0.4, pivot-events → `mikebronner/laravel-pivot-events` 12.0.0 (same code), laravel/prompts 0.3.26, new `symfony/clock` 7.4.21 (kept on 7.4 with a temporary constraint), `symfony/polyfill-php84`, `polyfill-time`. Unchanged: PHP 8.4 / Dockerfile, Symfony 7.4, PHPUnit 11.5.57, the aws-sdk pin, all other packages and pinned copies |

Unlike step 3, every prep commit (4t, 4a–4e) is green on L11 on its own: the compat code is inactive or output-identical there.

Results (Docker, Laravel 12.70.2, Carbon 3.15.1, PHP 8.4.27, PHPUnit 11.5.57, artisan / PHPUnit as `www-data`): full suite **83 tests, 622 assertions, OK** (75 before + 8 in the 5 new tests). **Test first, per commit, on L12:** with each fix switched off alone in the working tree (not committed), its test fails — 4a → `JsonLdContextTest`, 4b → `UriEmptySlugTest`, 4c → `RouteNameTest`, 4d → `PaginationLinksTest`, 4e → `LocalizedDatesTest` (for 4a–4c the effective line was switched off by hand, because the reverse patches of the earlier commits no longer applied); with all restored the suite is green. Booted app L11 vs L12: **278 routes identical** (with middleware), HTTP middleware / groups / priority / aliases identical, **no existing config value changed** (only keys added by L12's config merging); `route()` for the 9 duplicated names identical to L11. CORS reference identical to step 3. Class load: 394 classes, 364 without any message, 29 only the PHP 8.4 implicit-nullable deprecations, 1 = the known `Setting` artefact.

**Golden master in step 4** (owner's procedure for this step; the CLAUDE.md rule itself is unchanged):
- 4t, 4a, 4b, 4c, 4d: captured after each commit. `before-step-4` (2026-10-29) vs `after-step-4a` showed 4 noticeboard counter differences (`/oglasnaploca/oglasi`, `?page=2`, sr and sr-latn); **date effect, confirmed**: 3 announcements expired between the captures (ids 503, 471 on 2026-10-31, 398 on 2026-11-01, read-only query). The baseline was re-captured the same day from the 4t code (`before-step-4-r2`); `after-step-4a` … `after-step-4d` are each 429 / 429 identical to it.
- 4b: the first capture right after `view:clear` (no warm-up) had the logo missing once on `/sr/login`; the re-capture with compiled views was identical → open item O9 (to check after step 5).
- 4e: no golden master (only the suite), by the owner's decision.
- 4f: **one** golden master against a same-day baseline: `before-step-4f` (L11 + 4a–4e, after a warm-up) vs `after-step-4f` (L12, after `optimize:clear` + warm-up): **429 / 429 identical** (414 × 200, 14 × 404, 1 × 500 `/api/news/1019/files`). Because `before-step-4f` already contains 4d and 4e, `after-step-4c` (13:38) was also compared with `before-step-4f` (14:07, same day): **429 / 429 identical** — so 4d and 4e changed nothing either.
- **MinIO: skipped in step 4 by the owner's decision**; the only S3 checks are `Api/FilesS3UrlTest` and the R22 check. One final MinIO run after step 5; if it finds a difference, repeat it on `upgrade/step-4` (O1).

In `Modules/`, `resources/`, `routes/`, `public/`, `database/` and the JS/CSS build nothing changed. Changed outside composer: `app/Providers/AppServiceProvider.php`, new `app/Routing/RouteCollection.php` and `app/Pagination/LengthAwarePaginator.php`, pinned `typicms/core` (`Base.php`, `Dates.php`, `Presenter.php`, `PATCHES.md`).

Findings during step 4 (all on the trial first, STEP4_PLAN §3):
- **Laravel 12 alone breaks the public site**: 64 new 500s on the trial (15 Blade `@context`, 49 empty route parameter) and 20 admin API lists with `links[].page` — all invisible to the suite, all found by the golden master.
- Duplicate route names resolve to the first route in L12 (no visible effect today) — kept as L11.
- Carbon 3: only `formatLocalized()` matters (no view reaches it today); no other Carbon 3 change reaches our output.
- **Known behaviour change accepted (D-S4-8):** remember-me after a password change (§10).
- The four `app/` / pinned subclasses and the Translator patch depend on framework internals → check all in step 5 (R29).
- Excel exports: still broken, identically on L12 (O8). `route:cache` / `view:cache` still fail (do not use on deploy).

## 18. Step 5 — Laravel 13.39.0, PHP stays 8.4: the final version (done 2026-11-02 / 03, branch `upgrade/step-5` from `development` `8aa13e6`, not pushed, not merged)

Analysis and decisions: `STEP5_PLAN.md` (D-S5-1…8, all as recommended; D-S5-3 accepted with the owner's condition).

| Commit | Content |
|---|---|
| `b9fb9b2` | `STEP5_PLAN.md` |
| `b044a03` 5a | pinned `typicms/sitemap` `composer.json`: `ultrono/laravel-sitemap ^9.5\|^10.0` + `PATCHES.md`; lock metadata of `typicms/sitemap` only (still ultrono 9.5.0) |
| `bf1ffab` 5b | `tools/golden-master/compare.php` + README: also remove Debugbar 4's widget block, **only Debugbar's own markup** (D-S5-3) |
| `900e918` 5c | composer: explicit package list, no `-W`, Symfony not listed — laravel/framework **13.39.0**, tinker 3.0.2, ultrono 10.0.0, eloquent-sortable 5.0.1, genealabs **13.2.1** + pivot-events 13.1.0, serializable-closure 2.1.0, brick/math 1.0.0, package-tools 1.93.3, new `symfony/polyfill-php86`; dev: ignition 2.12.1, Debugbar 4.4.5 (+ php-debugbar 3.8.1, symfony-bridge). 164 packages, **lock identical to the plan's trial lock**. Stale `bootstrap/cache/packages.php` / `services.php` deleted and `package:discover` run as `www-data` (O6) |
| 5d | this documentation: UPGRADE_PLAN.md (status, O1/O3/O5/O6/O8/O9, new O10, §1.1, §3.4, §8, R11/R22/R29, §18), `tests/README.md`, `tools/s3-test/S3_TEST_REPORT.md`, `STEP5_PLAN.md` implementation notes |

Unchanged in step 5: PHP 8.4.27 / Dockerfile, Symfony 7.4 LTS, Carbon 3.15.1, PHPUnit 11.5.57, the aws-sdk 3.337.3 pin, all other pinned copies, `app/`, `config/`, tests, `phpunit.xml`. **In `Modules/`, `resources/`, `routes/`, `public/`, `database/` and the JS/CSS build nothing changed.** No database write (genealabs 13 changes cache keys: a cache, not the DB).

### 18.1 Results of 5c (Docker, Laravel 13.39.0, PHP 8.4.27, artisan / PHPUnit as `www-data`)

- Full suite: **83 tests, 622 assertions, OK** (no test added or changed in step 5).
- Booted app L12 vs L13: application routes identical with their middleware (only Debugbar's own dev routes changed, and `/.well-known/change-password` also accepts the new `QUERY` method); HTTP middleware / groups / priority / aliases identical (minus Debugbar 3's `InjectDebugbar`, dev only); **no existing config value changed**. CORS reference identical. Class load: 394 classes, 364 clean, 29 only the PHP 8.4 implicit-nullable deprecations, 1 = the known `Setting` artefact. R29 / R22 re-checked on the installed classes.
- **Golden master** (each against a same-day baseline, warm-up after `view:clear`): `before-step-5` vs `after-step-5a` 429 / 429, vs `after-step-5b` 429 / 429; `before-step-5c` vs `after-step-5c` **429 / 429 identical** (with the only-Debugbar filter).
- **D-S5-3 unfiltered comparison (the owner's condition):** `before-step-5c-nodebug` (L12) and `after-step-5c-nodebug` (L13), same day, both captured with Debugbar disabled through a container environment variable (`DEBUGBAR_ENABLED=false` in a compose override outside the repo; no repo file changed; 0 bodies with Debugbar markup): **429 / 429 identical with `compare.php`**. Raw byte for byte, with no normalisation at all: 156 identical; **272 differ only in CSRF token values** (per request by design); **1 differs in the debug stack trace**: `/api/news/1019/files`, the known 500, whose dev error page (`APP_DEBUG=true`) lists the L12 / L13 framework frames (308 vs 294 lines). No other difference. Shown side by side with the filtered result: filtered 429 / 429, unfiltered 429 / 429.
- Incident (no effect on the results): the background capture script for these two runs was reported as stopped for low memory but kept running; it finished both captures and restored the container. It was left to finish, nothing ran in parallel; only its log file was overwritten by a second command (the captures themselves are intact).

### 18.2 Final MinIO run (O1; steps 4 and 5 together; only `akademija_s3test`)

Identical to step 3 in every check, S3 trace identical line by line (173 requests). Only other difference: the two Croppa redirect-target 404 pages are 12,110 bytes larger — **explained, not a regression**: with the S3 test env's `CACHE_DRIVER=array` (taggable) and the model cache on, genealabs 11.0.1 rendered the menus of that page without sub-items; genealabs 13 does not; with `CACHE_DRIVER=file` (dev, and **production, checked by the owner**) all versions render the same page (O1, `tools/s3-test/S3_TEST_REPORT.md` difference 7). Diagnosed with one extra run on `akademija_s3test` (a scratchpad copy of `run-checks.php` that also saved the two 404 pages; result identical to `step-5`) and side-by-side in-process renders of the step 3 and L13 code against `akademija_s3test` + MinIO.

### 18.3 Final checks (2026-11-03)

**O9 — cold compiled views** (golden master, dev; warm baseline `o9-1103-warm`, then `view:clear` + an immediate capture without warm-up): rounds 1–3 at parallelism 6: **429 / 429** each; rounds 4–5 at parallelism 12: **3 × 500** each (`/en/login`, `/sr-latn/login`, `/en/password/reset`: `File does not exist at path …/storage/framework/views/<hash>.php`, view `users::_status`); control rounds 6–7 at parallelism 12 with `VIEW_COMPILED_PATH=/tmp/views` (container filesystem; set through a scratchpad compose override, container restored afterwards): **429 / 429** each. Recorded in O9 as two separate findings: (b) the Windows bind-mount race, **confirmed** (Laravel 13 writes compiled views atomically with `Filesystem::replace()`; on the bind mount a replace leaves a moment with no file; `CompilerEngine::get()` retries a missing file only for a view the same process compiled before); (a) the step 4b logo incident (200, no logo), **not reproduced and not explained**. Both stay open for the Linux test server (O9). The first attempt (2026-11-03 morning) was stopped for low host memory after rounds 1–2; rounds 3–5 were re-run afterwards, one per foreground call. Note: the host's `vendor/` is an old Laravel 8.30 copy; the container uses its own `vendor` volume, so framework code must be read inside the container.

**Read-only manual checks (§8, O8)**, in-process as the first superuser, a fresh application per page, session driver `array`, Debugbar off; L13 (dev app) vs the step 3 code (L11, trial container) on the dev DB:

| Check | Result |
|---|---|
| 61 admin GET pages (list, create and edit form of every module, settings, translations, users, roles, menus / menulinks, pages / sections, files, class-schedule item modal) | **57 byte-identical**; 4 differ only by the render setup: the "now" default of the announcement form's date fields (renders a minute apart), the install path in the page template field's `helpBlock` (2 pages; identical after masking path and minute), and **`/admin/sections`: the same 500 on both versions** (O10) |
| Password-reset form with a dummy token (sr, en, sr-latn) | identical |
| Registration / e-mail verification | no such routes in either version |
| Excel exports (11 admin `…/export` routes) | identical behaviour: 10 module exports the same known 500 (`scopeSelectFields()`, O8); `/admin/users/export` xlsx: identical sheet and styles (the file differs by 1 byte, the zip / document timestamps) |
| `/sitemap.xml`, search, menus, blocks, login / reset pages, history / translations / users lists (API) | golden master: identical (§18.1, O9 warm and cold rounds) |

**Side effects of the admin render, checked:** the render opened `/admin/cache/clear` (a GET route: `Cache::flush()` of the app cache of the dev app and of the trial — not the DB; the cache refills on demand) and `/admin/dashboard` (an outbound GET to `typicms.welcome_message_url`, which is empty here, so no request left the app; one `info()` log line). `admin/_locale/{locale}` (`Session::put()`) was not opened (its parameter was not filled). All other opened routes are `index` / `create` / `edit` / modal views with no write (source of every method scanned). **Dev DB `akademija` unchanged (read-only check):** no row with `created_at` / `updated_at` after the start of the render (cutoff 2026-11-03 11:00 UTC; first render 11:29 UTC) in any of the 28 tables with timestamps (including `typicms_history`, 25,452 rows, latest entry 2026-10-29 10:03 UTC); MariaDB `UPDATE_TIME`: no table written after the cutoff (server up since about 2026-10-29 07:20 UTC; last write 2026-10-29 10:03 UTC). The three routes are now in the render's skip list, with exports, downloads, Croppa, Debugbar, logout and impersonation.

Render artefacts (not application behaviour): in one long PHP process the admin sidebar singleton adds its items again on every request (so each page needs a fresh application instance; under Apache every request is fresh), and 61 application instances need more than the default 128 MB of PHP memory.

### 18.4 Manual checks still open — done by the owner on the Linux test server (O8)

On the test server only: its own copy of the database and a **non-production** bucket, never production, never the production credentials. **First phase of the test server (decided 2026-11-04): files on the local disk** (`FILESYSTEM_DRIVER=public`, in the persistent storage volume), no files copied — existing images and documents of the copy do not display; new uploads work. **S3 therefore stays open (O1, O2(c), O3)**, and every file-related check (C, and the file parts of A: Files uploads, News "Add files", images of sections / modules) must be **repeated after the switch to the non-production S3 test bucket** (`docker/test-server/README.md`, "Later: switch to the S3 test bucket"). Before starting, set **`MAIL_MAILER=log`** in the test server's `.env` (never `mailgun`) and run `php artisan config:clear` as the web server user. Compare each result with production (the same page or action there, read-only), or with the pre-upgrade behaviour described here.

**A. Saving in the admin** (log in as a superuser; for each module: News, Announcements, Banners, Biographies, Categories, Class schedules, Departments, Galleries, Newsletters, Pages, Blocks, Menus, Tags, Translations, Users, Roles):
1. Open the list: rows, columns, sorting and the search box as on production.
2. **Create** a test item: title (and the other required fields) in sr, sr-latn and en, status online, save → success message, the item is in the list; if the module has public pages, the item shows there in all three languages.
3. **Edit** it: change the title in one language only, save → the list and the public page show the change; the other two languages unchanged; save the form once more without changes → still the same.
4. **Validation:** clear a required field (e.g. the sr title) and save → the error message is shown, nothing is saved (the list is unchanged).
5. **History:** the dashboard / history list shows the create and update entries with your user.
6. **Delete** the test item → it disappears from the list and from the public page.
7. Module-specific: **Pages — sections, on the edit form of a page** (`/admin/pages/{id}/edit`, the sections list below the form; checks the O10 fix together with the routes that stay): the section list loads (status, position, image, title; search and sorting by title / position); **change a section's position** in the list, **refresh the page** → the new position is kept; toggle a section's status; **add** a section (button "new" → `…/sections/create`, save) → it appears in the list; **edit** it (button "edit" → `…/sections/{id}/edit`, change the title, save, and "save and exit" back to the page form); **delete** it from the list (checkbox + delete) → gone after a refresh; the public page shows the sections in the new order; **News — attached files** (O11: the form saves them with the hidden `file_ids` field, not through `api/news/{id}/files`): on a news item's edit form, add a file with "Add files" (choose it in the file picker), save, **refresh** → the file is still listed; remove it, save, **refresh** → it is gone (and the file itself is still in the file manager); **Menus** — add a menu link to a menu, move it, then delete it and put the order back; **Class schedules** — add, edit (modal) and delete one schedule item; **Users** (R16) — save a user with a normal e-mail address, then try an invalid address → rejected; **Settings** — change one setting, save, check it on the site, change it back; **Roles** — open a role and save it without changes; **Files** — upload an image and a PDF (see C), edit the alt text and description, save.

**B. Contact-form mail.** The form always sends to the real address **`info@au.unibl.org`** (`Modules/Pages/…/PublicController::contactAdmin()`), with the visitor's e-mail as `From` — so it must run with `MAIL_MAILER=log`:
1. Open the contact page (`/akademija/kontakt`, `/sr-latn/akademija/kontakt`, `/en/contact`).
2. Send the form with a name, a valid e-mail, a subject and a message → back on the page with the "Mail sent" message in that language.
3. In the test server's log (`storage/logs/laravel.log`): one mail, `To: info@au.unibl.org`, `From:` the entered e-mail, `Subject: Contact Mail` (always this text; the entered subject is in the body), the body from `emails.contact` with the entered fields (checked in the local rehearsal, 2026-11-04).
4. Send it again with the e-mail field empty (and once with an invalid e-mail) → validation errors on the page, no new mail in the log.
5. The real delivery through Mailgun is O7 (sandbox domain only).

**C. File-manager thumbnails** (the test bucket, as production uses S3):
1. Open the file manager (`/admin/files`): the thumbnails of the images in the root folder and in two sub-folders load (no broken images); for a few files, note the thumbnail address and compare it with the same file on production (on S3 it is the S3 URL of the original, MinIO check e).
2. Upload a new image → its thumbnail appears; upload an image with the same name → stored with `_1`.
3. Open a module form with an image picker (e.g. a news item): the picker shows the thumbnails.
4. In a module list with thumbnails (e.g. Announcements): note the thumbnail of a few rows (on S3 the core presenter shows `img-not-found`, a known existing issue, tests/README Stage 2) — same as on production.
5. Delete the test images → gone from the file manager and from the bucket, with their crops.

### 18.5 Final state

PHP 8.4.27, Laravel 13.39.0, Symfony 7.4 LTS, Carbon 3.15.1, PHPUnit 11.5.57 (83 tests). Every step 0–5 change is listed in §1.1, §2, §3.4 and §14–§18; the step 4 compats (R25–R28) and the earlier patches (R22, R23, R5) are still required on Laravel 13 and pinned by tests. **Before deploying:** the open items O1 (AWS test bucket), O2, O3, O5 (incl. `--no-dev`, `APP_DEBUG=false`, Debugbar check), O6 (deploy and rollback steps), O7, O8 (the owner's checks, §18.4) and O9 (test server). O10 (the `/admin/sections` 500) is fixed in its own commit after 5d (§4, §10; suite 87 tests, 632 assertions).

## 19. Stage 2 clean-up: the Advertismentboards module removed (2026-11-17, branch `fixes/testing-feedback`)

Analysis: `ADVERTISMENTBOARD_REVIEW.md` (2026-11-16). The module was no longer used: its table is empty (the last new item 2024-08-22; 420 items deleted in one batch on 2026-07-06), and no menu, the homepage or the footer linked to it. **Owner's decision: option A** — unpublish page 35 "Огласна плоча" in the admin, then remove the code. **Announcements** ("Обавјештења", `/oglasnaploca/oglasi`, `Modules/Announcements`) is a different module and **is unchanged**, as is the parent page "oglasnaploca" (`/en/advertisementboard/…`, News and Announcements).

**Removed** (commit "Remove the unused Advertismentboards module (Announcements unchanged)"):
- `Modules/Advertismentboards/` (14 files: providers, controllers, model, presenter, facade, export, request, sidebar composer, config and permissions) and `resources/views/vendor/advertismentboards/` (11 views);
- the provider line in `config/app.php`;
- the `advertismentboards()` relations (and their `use`) in `Modules/Tags/Models/Tag.php` and `Modules/Categories/Models/Category.php`;
- the `@include('advertismentboards::public._json-ld', …)` in `resources/views/vendor/announcements/public/show.blade.php` (it output nothing; without the view it would have made every announcement a 500);
- the module-only translation keys in `resources/lang/{en,sr,sr-latn}.json` (`# advertisment board`, `Advertisment board`, `Advertisment boards`, `New advertisment`, `New advertismentboard`, `newsletter-title`, `newsletter-bulletin-board-message`);
- tests: `test_advertismentboard_date` in `Models/DateCastsTest` (now 4 tests), two comments (NewsApiTest, FileUploadTest), `tests/README.md`;
- `tools/golden-master/urls.txt`: the four board URLs **stay**, each marked as an expected 404.

**Kept on purpose:** `history-module-Advertismentboard` (it labels the 2,062 history rows); the generic keys the module shared (`email`, `submit`, `Filters`, `Author`); the "Advertisement board" option in `resources/views/vendor/categories/admin/_form.blade.php` (categories 8–12 have `connection = 1`; without the option, saving one of them would store another value); the CSS classes `advertismentboard-header` / `-body` / `-footer` used by the News and Announcements views, and the SCSS files; the migration file `2021_02_06_085709_create_advertismentboards_table.php` and the table in `tests/Fixtures/schema/akademija_schema.sql`. No `admin.js` rebuild (no Vue component refers to the module).

**What stays in the database** (nothing changed, CLAUDE.md; each could go in a separate, approved step):

| Leftover | State |
|---|---|
| table `typicms_advertismentboards` | empty (0 rows), stays |
| page 35 "Огласна плоча" (`module = advertismentboards`) | **unpublished in sr, sr-latn and en** (dev: done by the owner in the admin 2026-11-17; production: the deploy step in O18) |
| 4 permissions (`read/create/update/delete advertismentboards`) and their assignment to the role "Administrator akademije" | stay; no longer shown in the role form (the module config is gone); TypiCMS has no admin screen to delete permissions |
| 764 `typicms_taggables` rows pointing at deleted items | stay; no code reads them any more |
| categories 8–12 (`connection = 1`, "… - огласна плоча", "Све") | stay; editors may edit or delete them in the admin, after which the form option can go |
| 2,062 history rows (`historable_type` …\Advertismentboard) | **kept**: the audit trail, still labelled by `history-module-Advertismentboard` |

**Checks (dev, 2026-11-17):**
- Page 35 status `{"sr":"0","sr-latn":"0","en":"0"}` (read-only query) before the checks.
- `/oglasna-plocha`, `/sr-latn/oglasna-ploca`, `/en/board`: **404, the normal error page** ("Error 404 – …" in the page's language, the same as an unknown URL), not 500. `/sitemap.xml`: 200, none of the three listed.
- **Golden master**, same-day baseline: `before-board-1117` (code at `e89b932`, page 35 already unpublished) vs `after-board-1117` (the removal), `optimize:clear` + `view:clear` before each: **405 same, 23 whitespace-only, 1 DIFF, 0 missing.** The 23 are the Announcements detail pages: only the indentation of the line after the removed `@include` changes (accepted; no placeholder line kept in the view). The one DIFF is `API /api/advertismentboards?…` **200 → 404** (the module's API is gone). The three board pages are 404 in both captures (since the unpublish) and the sitemap is identical. The known 500 (`/api/news/1019/files`, O11) is the same in both.
- Test suite (as `www-data`): **87 tests, 624 assertions, OK.**

**Deploy:** O18 — unpublish page 35 on production in all three languages **before** deploying this code; then the O6 steps, the checks listed in O18, and the editors' link fixes (12 links, among them the "Oglasna ploča" button on "Međunarodna saradnja"). The admin checks in §18.4 A no longer include the bulletin board.

## 20. Admin sidebar: "+" shortcut removed, new order and headings, two modules hidden, 300px wide (2026-11-17, branch `fixes/testing-feedback`)

Visible admin changes, approved by the owner. The public site is unchanged.

| Commit | Content |
|---|---|
| `a462367` | **The hover "+" next to sidebar items removed.** `resources/views/vendor/sidebar/item.blade.php` (the project's existing override of `maatwebsite/sidebar`) no longer renders the item's `append` link. 16 items had one (News, Announcements, Banners, Biographies, Categories, Class schedules, Departments, Galleries, Newsletters, Pages, Tags, and the pinned Blocks, Menus, Roles, Translations, Users); it linked to the module's create form and took width from long labels on hover. Nothing is lost: each of the 16 list pages has its "Add" button to the same `admin::create-*` route. `append.blade.php` and the composers' `->append(…)` calls are unchanged (no longer rendered); no CSS change, no `admin.css` build |
| `10eb8f4` | **New order and group headings.** New `App\Composers\AdminSidebarLayout`, registered in `AppServiceProvider` once every provider has booted (so it runs after all module sidebar composers, including Pages, whose provider is registered after the App providers). It only moves the items the modules added — labels, icons, routes and each module's permission check unchanged — and adds **Settings** as a sidebar item (`read settings`, as the navbar link, which stays). New translation keys `Configuration` (Конфигурација / Konfiguracija) and `Access` (Приступ / Pristup); `Media` existed. Headings are shown in capitals by the existing CSS. New test `Admin/AdminSidebarTest` (4 tests: the superuser order, which groups have headings, an editor sees only the modules they may read, Settings needs `read settings`). No pinned package, CSS, `admin.js` or database change |
| `2b5f21f` | **Newsletters and Content blocks hidden from the sidebar** (unused, `MODULES_REVIEW.md`; nothing removed). `AdminSidebarLayout::HIDDEN` drops their items for everyone; the modules, routes (`/admin/newsletters`, `/admin/blocks`), permissions and data are unchanged. New test: the two items are not rendered and both URLs still answer 200 for a superuser |
| `3f692aa` | **Sidebar 260px → 300px**, so "Administracija - AU UNIBL" / "Администрација - AU UNIBL" fits on one row. Measured in headless Chromium with Segoe UI: the widest item needs 271px in sr, 250px in sr-latn, plus about 17px when the sidebar shows a scrollbar; 290px is enough in every case. `resources/scss/admin/_sidebar.scss` (`$sidebar-width`) and `resources/scss/admin.scss` (`.main` margin-left), and the **compiled `public/css/admin.css` edited by hand to match** (the same four values: sidebar width, main margin, the two phone slide-in offsets; no `npm` build). `admin.css` is loaded only by the admin layout. Its md5 changed: the production `mix-manifest.json` id for `css/admin.css` must be `8f745cd0de22ad90d325` (O12) |

**The sidebar now** (superuser; others see only the items their permissions allow, and a group without items is not shown):

| Heading | Items (sr-latn) |
|---|---|
| (none) | Administracija - AU UNIBL |
| (none) | Novosti, Obavještenja, Biografije, Stranice, Partneri, Raspored časova |
| MEDIJI | Datoteke, Galerije |
| KONFIGURACIJA | Kategorije, Katedre, Tagovi, Meniji, Prevodi, Podešavanja |
| PRISTUP | Korisnici, Uloge |

**Intended visibility** (set by roles in the admin, O19): editor — Dashboard, News, Announcements, Biographies, Class schedules, Files, Galleries; administrator ("Administrator akademije") — the same plus Pages and Banners; superadmin (the user's "Superuser" flag) — everything.

**Checks (dev, as `www-data`, `view:clear` + `optimize:clear`):**
- `a462367`: suite **87 tests, 624 assertions, OK**; golden master `before-sidebar-1117` vs `after-sidebar-1117` (same day): **429 / 429 identical**.
- `10eb8f4`: suite **91 tests, 637 assertions, OK**; golden master `before-sidebar2-1117` (code at `a462367`) vs `after-sidebar2-1117`: **429 / 429 identical**. Sidebar rendered in-process for a superuser in sr, sr-latn and en: the order above.
- `2b5f21f`: suite **92 tests, 641 assertions, OK**; golden master `before-hide-1117` vs `after-hide-1117`: **429 / 429 identical**.
- `3f692aa`: suite **92 tests, 641 assertions, OK**; one row in sr, sr-latn and en at 300px, with and without the scrollbar (headless Chromium). CSS only, admin only: no golden master run.
- Items not in the agreed list would go to a last group without heading; since `2b5f21f` there are none (Pretplatnici and Blokovi sadržaja are hidden).
- The golden master covers no admin page; the sidebar is checked by `Admin/AdminSidebarTest` and in the browser.

**Deploy:** the O6 steps (`view:clear`, `cache:clear`, `config:clear`); then the role steps of O19 in the production admin, and the O19 check per role.

## 21. Announcements admin form: year and expiry required, program optional (2026-11-19, branch `fixes/testing-feedback`)

**Model change** (`Modules/Announcements/Models/Announcement.php`, a local module, not a pinned package): `getFormattedProgramAttribute()` and `getFormattedProgramOutputAttribute()` read the program through a new private `programList()`. A missing, `"null"` or invalid program is an empty list, so no error. Every announcement with a program gives the same output as before (the same `json_decode`). Fixes known issue #8 (§6.2): announcement 239 (`program = "null"` in the database, left as it is) returned **500** on its public page and now returns 200 without program icons.

**Form** (`resources/views/vendor/announcements/admin/_form.blade.php`, `Http/Requests/FormRequest.php`, `resources/lang/{sr,sr-latn,en}.json`):
- Layout: Published | Highlight, Program | Year, Publication date | Expiry date, each pair in two columns. Other fields unchanged, in the same order.
- Program stays optional. A hidden `program` input is always sent, so unticking every box on edit stores `[]`. `FormRequest::validated()` JSON-encodes the program; create is unchanged (`AdminController::store` still stores `"null"` without a program).
- Year required; no radio pre-selected on a new announcement. Expiry required, a valid date, not before the publication date, with no default (previously "now"). Messages in sr, sr-latn and en under the field and in the error summary. What the user entered is kept after an error, including the program boxes and the year.
- The 4 dev announcements whose expiry is before their publication date are unchanged; they can only be saved once corrected.

**Tests:** `Admin/AnnouncementsAdminFormTest` (11). The test fixture has a new page 4 (`module = announcements`, `/oglasi`) so the public announcement routes exist in tests; `PagesAndClassschedulesApiTest` expects roots `[1, 2, 4]`.

**Checks:** suite **129 tests, 1093 assertions, OK** (as `www-data`). Golden master `announcements-1119` vs `annform-1119`: **426 same, 3 DIFF**. All 3 come from one save of announcement 165 in the dev admin at 11:36 UTC (with a photo), made before this change: its `lastmod` in `/sitemap.xml`, its row in the admin announcements API (photo instead of empty), and one new `/api/history` row. No public page differs.

**Deploy:** the O6 steps (`view:clear`, `cache:clear`, `config:clear`).

## 22. Departments admin: "Study programme" column and form label (2026-11-19, branch `fixes/testing-feedback`, commit `cf4508f`)

A department is linked to a category by `typicms_departments.category_id` (nullable; `Department::category()`, `belongsTo` the core Categories module, `typicms_categories`). The form offers only categories with `connection = 2`. Dev (read-only): 19 departments, all 19 with a category, none pointing to a missing one.

**Changes:**
- `Modules/Departments/Http/Controllers/ApiController.php`: the list can request the extra field `category_title`, the category's title in the list's language (`locale`, like the titles). It is selected as a subquery in the departments query: one query for the page, no model change. It can also be sorted (`category_title` in the allowed sorts). A request without the field (e.g. the golden-master URL) is unchanged.
- `resources/views/vendor/departments/admin/index.blade.php`: new sortable column "Study programme" after the title.
- `resources/views/vendor/departments/admin/_form.blade.php`: the category field's label `__('Categories')` → `__('Study programme')`. Field name, options, saved value and validation unchanged.
- `resources/lang/{sr,sr-latn,en}.json`: one new key "Study programme" (Студијски програм / Studijski program / Study programme). "Category/Categories" stays everywhere else.
- **No `admin.js` rebuild:** the column header is translated server-side (`label="{{ __('Study programme') }}"`), not with `$t()`, because the new key is not in the built bundle.

**Checks:** `Admin/DepartmentsAdminTest` (6). Suite **135 tests, 1142 assertions, OK** (as `www-data`). Golden master `annform-1119` vs `departments-1119`: **429 / 429 identical**.

**Deploy:** the O6 steps (`view:clear`, `cache:clear`, `config:clear`).
