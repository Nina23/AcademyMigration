# RELEASE PLAN: the upgraded site on Teol's Plesk hosting

> **Status (2026-12-21): planning; every decision is in.** Nothing is deployed, and no code has changed for this plan yet. The decisions are in **§6**; the points still open are in **§7**.
>
> - **Code:** `development` at `67b1b4a` or newer (Laravel 13.39.0, PHP 8.4). **Production deploys only `main`**, brought up to date from `development` by a PR at each release (D-R7).
> - **Two test environments:**
>   - **Functional testing by the testers stays on the Docker test server** `http://128.140.41.59:8080`, updated to the current `development` first (§2A).
>   - **`test.au.unibl.org` is for the owner only**: a rehearsal of the deploy on Teol's hosting, which deploys `development` (§2).
> - **Where the rest is:** the overall upgrade plan and the open items (O1–O25) are in `UPGRADE_PLAN.md`; this file covers how the code gets to production.

**Facts this plan is built on**
- **Hosting.** Production is shared hosting at Teol, managed with Plesk.
  - No Docker, no root, no terminal (SSH unknown, asked).
  - `au.unibl.org` runs the old code (Laravel 8) on PHP 7.4.33, at 81.93.64.41.
  - Disk: 2.4 GB of 5 GB used. The PHP version per domain is changed by Teol on request.
  - The DNS for unibl.org is not Teol's (NS = bitlab.host). `au.unibl.org` already points to Teol, so the switch needs **no DNS change**.
- **The old production layout (checked by the owner).**
  - The whole old Laravel app (`app`, `vendor`, `.env`, `storage`, …) is in **`httpdocs`**.
  - The main domain's **document root is `httpdocs/public`**: a standard layout, so `.env` and the rest answer 404 from outside. There is no `.htaccess` in `httpdocs`.
  - **Nothing in `httpdocs` is touched until at least 30 days after the switch** (D-R10).
- **The old production `.env` (checked by the owner, read-only).**
  - `APP_ENV=local`, `APP_DEBUG=false`, `LOG_CHANNEL=single`.
  - `CACHE_DRIVER=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync`.
  - `FILESYSTEM_DRIVER=s3`, `AWS_BUCKET` set, **`AWS_URL` not set** (answers O2(a)). No `SESSION_DOMAIN`, no `MAILGUN_ENDPOINT`.
  - **Mail: `MAIL_MAILER=smtp` with `MAIL_HOST=smtp.mailtrap.io` (Mailtrap); `MAILGUN_DOMAIN` and `MAILGUN_SECRET` are empty.** See §1.3, "Mail".
  - `APP_URL`: the owner fills in the production value.
- **The test subdomain `test.au.unibl.org`.**
  - Document root `/test.au.unibl.org/public`, PHP 8.4.29, every needed extension present.
  - Limits: `memory_limit` 256M, upload/post 64M, `max_execution_time` 60.
  - **For the owner only:** the rehearsal of the deploy on Teol's hosting. It stays for future releases.
  - It has no public DNS record and no public certificate: reached only through the hosts entry on the owner's computer (`81.93.64.41 test.au.unibl.org`; §2 step 1.4).
  - **Access (D-R2): no protection for now**, with `APP_DEBUG=false` and noindex. The Basic Auth setup with the API exceptions stays in the plan as an **optional step** (§2 step 1c), to be done before anyone else gets the address, or if a public DNS record is ever added.
  - **SSL (D-R13):**
    - plain `http://` first;
    - a self-signed certificate trusted only on the owner's computer, **only if** the browser refuses http because of the `unibl.org` HSTS (§2 step 1b);
    - if the university IT ever adds a DNS record: Let's Encrypt instead, and Basic Auth on.
- **Plesk tools available:** Git (read-only GitHub deploy key, manual deployment), PHP Composer, Laravel Toolkit, Databases (phpMyAdmin, Export / Import Dump), File Manager, Password-Protected Directories, SSL/TLS, Logs, Scheduled Tasks.
- **Rules:**
  - Files stay on the same S3 bucket.
  - The database is a **copy** of the production database, with no schema change. **Never `php artisan migrate`** (5 migrations show as Pending although their tables exist; CLAUDE.md).
  - The old code (`httpdocs`) and the old database stay **untouched**. The one exception is the owner's decision D-R9: page 35 is unpublished in the old admin just before the final dump.

**Read-only checks of the live site made for this plan (2026-12-21, public GET requests only):**
- **Assets:**
  - `https://au.unibl.org/` links `css/public.css` and `js/public.js` **without `?id=`**, which matches `APP_ENV=local`.
  - The served `public.css` (`317e3336…`) and `public.js` (`2440a8c8…`) are byte-identical to the committed files. The served `admin.js` (`4ca9e97c…`) is the initial commit's, and the served `admin.css` is the initial commit's with CRLF line endings.
  - Production's `public/mix-manifest.json` is publicly readable. It holds the stale ids of the old local manifest (UPGRADE_PLAN O12) and describes none of the served files.
  - The static files have **no `Cache-Control` / `Expires`** (only `Last-Modified` 2021 / 2023 and an `ETag`), so browsers may cache them heuristically for weeks.
- **Other answers:** `/.env` answers 404. `/storage/` answers 301 (Laravel's trailing-slash redirect, so there is no `public/storage` directory). `robots.txt` allows everything. The server header is `nginx` with `X-Powered-By: PleskLin`.
- **HSTS:**
  - `https://au.unibl.org/` sends `Strict-Transport-Security: max-age=15768000`.
  - **`https://unibl.org/` sends `Strict-Transport-Security: max-age=63072000; includeSubDomains`**, which matters for the test subdomain (§2 step 1.4, D-R13).
  - Neither domain is on the browsers' HSTS preload list (hstspreload.org: "unknown").

---

## 1. Code and repository changes needed for a Plesk deploy

Each item gives the file, why it is needed, and whether a user notices anything. Items marked **(change)** need code or repository work, each in its own commit after the owner's "commit". Each says whether it is done.

### 1.1 O12: `APP_ENV=production` with a committed, correct `public/mix-manifest.json` (change, decided: D-R1)
- **Why.** With `APP_ENV=production` both layouts call `mix('…')`.
  - `mix()` reads `public/mix-manifest.json`. That file is git-ignored (`.gitignore:29`), so a Plesk Git deploy has none, and **every page answers 500** ("The Mix manifest does not exist").
  - Production's current manifest is stale (see the facts above) and is not copied.
- **The change.**
  - **The manifest:** generated from the committed bundles, with no rebuild.
    - **Rule:** the path plus `?id=` and the first 20 hex characters of the md5 of the file **as git stores it** (what a deploy checks out on Linux). On Windows the working tree may have CRLF where git has LF, so its md5 differs; and `css/admin.css` is stored **with** CRLF, so normalising the working tree is not the rule either.
    - **Entries:** the ten paths of the current manifest. Today's values: `js/admin.js` `eb44dfaead0e7c5e28ec` (since UPGRADE_PLAN §28; before `25704f828da8ae092425`), `css/admin.css` `8f745cd0de22ad90d325`, `js/public.js` `2440a8c8d700de8188a2`, `css/public.css` `317e3336bc57c1826547`, `components/ckeditor4/ckeditor.js` `7b90cc1f103390f12b1f`, plus `contents.css` `ea34863bd1770c4274d7` (the old manifest's `471be63a…` was a CRLF copy) and `lang/{en,es,fr,nl}.js`.
  - **Also:**
    - the generator `tools/release/mix-manifest.php` (reads the files from the git index; runs on PHP 7.4 and 8.4);
    - the `.gitignore` change (`/public/mix-manifest.json` no longer ignored);
    - `tests/Unit/MixManifestTest.php`: fails when a bundle no longer matches its manifest id (it accepts the file as it is, or with CRLF → LF for a Windows working tree), and checks that the four layout bundles are listed; `tests/Feature/Views/MixAssetsTest.php`: with `APP_ENV=production` the public page and the admin link the versioned files, otherwise without an id.
  - **Later:** after a rebuild of a bundle, run the generator and commit both together (UPGRADE_PLAN, "Hand-made changes that a build must not lose"; the test enforces it). The Docker test-server image leaves the manifest out (it runs `staging`).
  - **Done 2026-12-21** on `docs/release-plan` (change 1).
- **Users notice.** The CSS / JS URLs get `?id=…`, so every browser loads the new files once. That is wanted:
  - The new `admin.js` / `admin.css` differ from production's, and the static files have no cache headers.
  - Without `?id=`, an editor's browser could keep the 2021 `admin.js` after the switch and the admin would misbehave until a hard refresh.
  - The pages look the same.

**Everything in this app that behaves differently between `local` (today's production) and `production`**: checked in `app/`, `config/`, `routes/`, `bootstrap/`, `Modules/`, the views, the pinned packages and the non-dev packages in `vendor/`:

| Where | `APP_ENV=local` (today) | `APP_ENV=production` (after the switch) |
|---|---|---|
| CSS / JS links in both layouts (`resources/views/vendor/core/{admin,public}/master.blade.php`, `App::environment('production') ? mix(…) : asset(…)`) | `asset()`: `/css/public.css`, no id | `mix()`: `/css/public.css?id=…`; needs the manifest. A path missing from the manifest is logged and served without an id (with `APP_DEBUG=false`); a missing manifest file is a 500 on every page |
| **artisan confirmations** (`ConfirmableTrait`): `migrate`, `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:seed`, `db:wipe`, `key:generate`, `queue:clear` | run **without asking** (today, a `migrate` on production would run at once) | refuse to run without a confirmation or `--force`; a non-interactive run (the Toolkit's Artisan tab, a scheduled task) stops. **A safety gain:** an accidental `migrate` or `key:generate` does nothing |
| Log entries | `local.ERROR: …` | `production.ERROR: …` (the channel name is the environment); the format is otherwise the same |
| Admin → Settings, the "Environment" row (`resources/views/vendor/settings/admin/index.blade.php:33`) | `local` | `production` |
| Error pages | the plain error pages (`APP_DEBUG=false`) | **the same**: the error detail depends on `APP_DEBUG`, not `APP_ENV`, and Ignition / Debugbar are dev packages that `--no-dev` does not install |
| Blade `@production` / `@env` | not used anywhere | — |
| `typicms:install` (sets the environment to `local` itself) | not used | — |

Nothing else reads the environment: no `isProduction()` / `isLocal()` / `environment(…)` in the app, its routes, its config or the packages it runs.

### 1.2 The `storage/` placeholder folders (change, decided: D-R5)
- **Why.** `.gitignore` ignores `/storage/app/`, `/storage/framework/` and `/storage/logs/`, and no placeholder files are committed. A fresh Plesk Git deploy therefore has **no `storage/framework/sessions`**, and the file session handler cannot write: **every page that starts a session answers 500.**
  - Laravel creates the view, cache and log directories by itself, but not the sessions directory.
  - `bootstrap/cache/` is fine: its `.gitignore` is committed.
- **The change.** The standard Laravel placeholders: a `.gitignore` with `*` and `!.gitignore` in `storage/app/`, `storage/app/public/`, `storage/framework/`, `storage/framework/{cache,cache/data,sessions,testing,views}/` and `storage/logs/`. The root `.gitignore` rules are narrowed to the files, so the placeholders are tracked.
  - Locally nothing changes: the directories exist already, their contents stay ignored (`storage/framework/.gitignore` keeps only the four subfolders, so e.g. `laravel-excel/` stays ignored; `storage/app/.gitignore` keeps only `public/`), and `storage/golden-master/` and `storage/debugbar/` stay ignored.
  - **Done 2026-12-21** on `docs/release-plan` (change 2). (The owner's local `.git/info/exclude` has `storage/app/`; the two `storage/app` placeholders were therefore added with `git add -f`. A fresh clone, e.g. on Plesk, has no such exclude.)
- **Users notice:** nothing.

### 1.3 The production `.env` template (change: a new file `.env.production.example`, keys and placeholders only)
- **Why.** The `.env` is never in git (§2 step 6). A template stops a key from being forgotten.
- **Changes.** One new file with keys, comments and placeholders, never a real value, plus a `.gitignore` exception (`!.env.production.example`, as for the other templates).
  - **Done 2026-12-21** on `docs/release-plan` (change 3). The only literal values are the settings the owner gave or decided (`APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=daily`, `LOG_LEVEL=warning`, `CACHE_DRIVER=file`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=file`, `FILESYSTEM_DRIVER=s3`); every other value is a placeholder, and the differences for `test.au.unibl.org` are comments.
- **Users notice:** nothing.
- **Note on key names.** The config still reads the **Laravel 8 key names** (`FILESYSTEM_DRIVER`, `CACHE_DRIVER`, `MAIL_MAILER`, `BROADCAST_DRIVER`). Do not rename them to the Laravel 11+ names (`FILESYSTEM_DISK`, `CACHE_STORE`), or they are ignored.

| Key | Value on `au.unibl.org` (new) | On `test.au.unibl.org` |
|---|---|---|
| `APP_NAME` | **as in the old `.env`** (it also names the session cookie) | the same |
| `APP_ENV` | **`production`** (was `local`; §1.1) | `production` too, so the test checks O12 and the differences of §1.1 for real |
| `APP_KEY` | **the SAME as the old `.env`**: it signs the Croppa thumbnail URLs (`?token=`) and encrypts cookies; a new key breaks every existing thumbnail link | the same key (the same thumbnail URLs as production) |
| `APP_DEBUG` | `false` (as today) | `false` |
| `APP_URL` | **filled in by the owner** (the production value; O2(d): the Croppa redirect is built from it) | `http://test.au.unibl.org`, or `https://…` with the self-signed certificate (D-R13) |
| `LOG_CHANNEL` / `LOG_LEVEL` | `daily` / `warning` (was `single`; UPGRADE_PLAN §27) | `daily` / **`debug`** (`MAIL_MAILER=log` writes the mails at debug level) |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | as in the old `.env` | the same |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | **NEW**: the database created for the fresh copy (§3). The old database is not used | NEW: the test database (§2 step 3) |
| `FILESYSTEM_DRIVER`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET` | as in the old `.env` (`s3`, the same bucket); **`AWS_URL` stays unset**, as today | the same bucket and region; the key: D-R3 (a separate test key if AWS access is available) |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `MAILGUN_DOMAIN`, `MAILGUN_SECRET` | **copied unchanged from the old `.env`** (Mailtrap SMTP; the Mailgun keys empty) | **`MAIL_MAILER=log`**: nothing is sent from the test subdomain |
| `CACHE_DRIVER`, `SESSION_DRIVER`, `SESSION_LIFETIME`, `QUEUE_CONNECTION`, `BROADCAST_DRIVER`, `MODEL_CACHE_ENABLED` | as in the old `.env` (`file`, `file`, `sync`) | the same |
| `SESSION_DOMAIN`, `MAILGUN_ENDPOINT` | not set (as today) | not set |
| `SESSION_SECURE_COOKIE` | as in the old `.env` | **not set** with plain http (a secure-only cookie would never be sent, and no login would work); `true` with the self-signed certificate (D-R13) |
| `GMAPS_API_KEY`, `WELCOME_MESSAGE_URL` | as in the old `.env` | the same |
| `DEBUGBAR_*`, `IGNITION_*`, `PUSHER_*`, `REDIS_*` | not needed (no Debugbar or Ignition with `--no-dev`, no Pusher or Redis in use); harmless if copied | — |

**Mail (owner's decision D-R4, 2026-12-21).**
- **Today:** production sends its mail to **Mailtrap** (`smtp.mailtrap.io`), a test inbox service, and **Mailgun is not configured**. So the contact form and password-reset mails most likely never reach a real recipient. The owner checks whether anyone ever received a mail from the site.
- **After the switch:** the new `.env` copies the mail settings **unchanged**, so mail behaves exactly as today (Symfony Mailer's SMTP transport since step 1, same server, same credentials).
- **Mailgun (O7)** is a **separate decision after the release, not a blocker**, and it is not tested now. On the test subdomain `MAIL_MAILER=log`.
- Recorded in UPGRADE_PLAN O7 as well.

### 1.4 noindex and robots for `test.au.unibl.org` only (no code change)
- `public/robots.txt` allows everything and must stay that way for production.
- For the test subdomain only, an `X-Robots-Tag: noindex, nofollow, noarchive` header on every answer (§2 step 1.2):
  - Apache "Additional directives": `Header always set X-Robots-Tag "noindex, nofollow, noarchive"`;
  - "Additional nginx directives": `add_header X-Robots-Tag "noindex, nofollow, noarchive" always;` (for the static files nginx serves itself).
- **No `robots.txt` override.** The subdomain has no DNS record, so no crawler finds it. If Basic Auth is turned on later (§2 step 1c), `/robots.txt` answers 401 like every other path, and an nginx-served `robots.txt` would be a third exception to it.
- Check: §2 step 1.6.
- **These directives belong to the test subdomain only.** Whatever the **main domain's** "Additional directives" fields contain stays with the domain after its document root changes (open: §7).
- **Users notice:** nothing.

### 1.5 `storage` and `bootstrap/cache` permissions on Plesk (no code change)
- PHP-FPM, Composer, the Laravel Toolkit's Artisan tab, Scheduled Tasks and the Git deployment all run as the **subscription's system user**. The files they create belong to that user, so the root-owned-file problem of the Docker setup (O6, R24) cannot occur. Nothing must be run as another user.
- Default Plesk modes (directories 0755, files 0644) are enough.
- **`.env`:** 0600 (File Manager → "Change Permissions": owner read and write only), or 0640. Apache does not read it, PHP-FPM runs as the owner.
- After the first deploy, check in the File Manager that `storage/` and `bootstrap/cache/` belong to the subscription user. No `chmod 777` is needed.

### 1.6 `storage:link`: not needed, do not run it
- Production stores files on S3 (`FILESYSTEM_DRIVER=s3`): `Storage::url()` returns S3 URLs, and nothing uses the `public` disk.
- The URLs `/storage/…?token=` are **Croppa's route** (`config/croppa.php`, `'path' => 'storage/(.*)$'`), answered by Laravel, not a symlink. Production has no `public/storage` today (see the facts above).
- The Composer script `storage:link` runs only on `create-project`, not on `install`.

### 1.7 cron (`schedule:run`) and a queue worker: not needed
- `app/Console/Kernel.php::schedule()` is empty (one commented line).
- `QUEUE_CONNECTION=sync`: `App\Mail\ContactMail` imports `ShouldQueue` but does not implement it. The contact mail is sent within the request, as today.
- Leave the Laravel Toolkit's "Scheduled Tasks" and "Queue" toggles off. The one scheduled task of this plan is the Composer run of §3.2: "Run now" only, no schedule.

### 1.8 Docker paths or test-server assumptions in the code: none in the running app
- No Docker path (`/var/www/html`, `mariadb`, `/opt/akademija-test`) in `app/`, `config/`, `routes/`, `bootstrap/`, `Modules/`, `resources/views` or the pinned packages.
- The repository does contain files for the Docker setups and the tests: `docker/`, `docker-compose*.yml`, `tools/`, `tests/`, `.env.test-server.example`, `.env.s3test.example`, `index.html` in the repository root. They are deployed with the code, but they sit **outside the document root** (`public/`), so nothing serves or runs them. They take a few MB.
- `public/web.config` (IIS) and `public/.well-known/acme-challenge/.htaccess` are harmless on Apache.
- The local `public/storage` symlink (to `/var/www/html/…`) is git-ignored and never deployed.

### 1.9 The golden-master tool against `test.au.unibl.org` (a change only if needed, tools only)
- **Now (plain http, no protection): no change needed.** `php tools/golden-master/capture.php <label> --base=http://test.au.unibl.org` works as it is.
- **Only with the self-signed certificate** (§2 step 1b, if the browser refuses http): a `--cacert=<file>` option. PHP curl does not use the Windows or Mac certificate store, so trusting the certificate on the computer is not enough.
- **Only with Basic Auth** (§2 step 1c, optional): a `GM_BASIC_AUTH` environment variable (`user:password`), sent as Basic Auth on the list's **403 non-API URLs** only.
  - The **26 API URLs** (all under `/api/`, checked) keep sending only their `Bearer` token and pass through exception 1, exactly as the admin's own requests do.
  - Without `GM_BASIC_AUTH` the tool behaves as today.
- **Users notice:** nothing (a test tool, not deployed to the document root).

### 1.10 `UPGRADE_PLAN.md` status corrections (documentation)
- **Stale statuses:** O20 said "R1–R7 done (not committed)" and O24 "done (not committed)". Both are in `development` (`d0f2836`, `adebf85`); corrected (change 6).
- **O2(a)** is answered: `AWS_URL` is not set on production; recorded in O2 (change 6).
- **O7** has the Mailtrap fact and D-R4 (done 2026-12-21, in the same change as this plan).
- The "OPEN BEFORE DEPLOYING" statuses are updated as §4 closes items.

---

## 2A. The Docker test server for the testers (`http://128.140.41.59:8080`)

**Functional testing by the testers stays here** (owner's decision 2026-12-21): Basic Auth with the two API exceptions, `MAIL_MAILER=log`, files on the local disk (UPGRADE_PLAN O1). `test.au.unibl.org` is only the owner's rehearsal of the Plesk deploy (§2).

**Before the testers start:** update the test server to the current `development` (`67b1b4a` or newer) with the usual procedure of `docker/test-server/README.md`:
1. **Precheck on the owner's computer:**
   - local `development` = `origin/development`, no tracked changes;
   - the suite (as `www-data`) green;
   - the golden master identical to the previous capture.
2. **README section 2:** `git archive` of `HEAD` with LF, `docker build --platform linux/amd64` with the tag `akademija-test/app:<SHA>`, `docker save | gzip`, `sha256sum`, the files bundle. The output goes to `C:\Users\HP\Desktop\akademija-test-<SHA>`, outside the repository.
   - The build's checks (#16 key files / CRLF, #17 / #18 CKEditor fixes, #20 no Debugbar, the bundles present) pass, and the CRLF count of the files bundle is 0.
   - A throwaway container shows: PHP 8.4, Laravel 13 as `www-data`, the expected `admin.js` id, the History fix, the sr Dashboard label. Then it is removed.
3. **README section 8, on the server:**
   1. note the current `APP_IMAGE_TAG`;
   2. `scp` the three files; `sha256sum -c`; `docker load`;
   3. `tar` the files bundle into `/opt/akademija-test`; the CRLF check;
   4. set `APP_IMAGE_TAG=<SHA>`;
   5. the `dc` helper; `dc up -d --no-build app`;
   6. `optimize:clear`, `cache:clear` (mandatory), `permission:cache-reset`, `view:clear`, all as `www-data`;
   7. the warm-up loop.
   - **The files bundle differs from `b0a06a2`'s** only in `.env.test-server.example` (two `LOG_LEVEL` lines, UPGRADE_PLAN §27); the Caddyfile is unchanged, so **no proxy restart**.
   - The server's own `.env.test-server` keeps `LOG_LEVEL` at `debug`, or unset, which is the same.
4. **Rollback:** `APP_IMAGE_TAG` back to the noted tag, `dc up -d --no-build app`, the same four artisan commands and the warm-up.
5. **What the testers check there:** the functional checks of UPGRADE_PLAN §18.4 (O8), the role steps (O19), the public pages and the admin. The test server runs `APP_ENV=staging` and the local disk, so O12 (`mix()`), the S3 checks (O1–O4) and Teol's PHP are checked on `test.au.unibl.org` (§2), not here.

**Not done by this plan:** the image is built and the server updated only when the owner asks (it is the procedure of earlier releases: `b0a06a2`, `9160e4b`, `91cc467`).

---

## 2. `test.au.unibl.org`: Plesk setup, in order (the owner's rehearsal)

Plesk labels may differ slightly between versions. Where a label is not certain, the step says so. **No step writes to the production database or changes anything on `au.unibl.org`.**

### Step 1: settings first, before any code or data (D-R2: no protection for now; D-R13: http first)
`test.au.unibl.org` is for the owner only: the rehearsal of the deploy. The testers use the Docker test server (§2A).
1. **Hosting Settings.** Websites & Domains → `test.au.unibl.org` → **Hosting Settings**:
   - PHP support: version **8.4** (set by Teol), handler as Teol set it;
   - **no SSL certificate** and no "301 redirect from HTTP to HTTPS" for now (step 1b only if needed).
2. **noindex** (§1.4). Apache & nginx Settings:
   - "Additional directives for HTTP": `Header always set X-Robots-Tag "noindex, nofollow, noarchive"`;
   - "Additional nginx directives": `add_header X-Robots-Tag "noindex, nofollow, noarchive" always;` (for the static files nginx serves itself).
3. **What "no protection" means (owner's decision, D-R2).**
   - The subdomain has no DNS record, but anyone who sends `Host: test.au.unibl.org` to 81.93.64.41 reaches it. The name is not secret, it is only not published.
   - Behind it is a copy of the production data: user accounts, e-mail addresses, password hashes.
   - So: `APP_DEBUG=false` (no stack traces), noindex, and **Basic Auth (step 1c) before anyone else gets the address or a DNS record is added**.
   - **Recommended with plain http** (traffic between the owner's computer and the server is unencrypted):
     - do not type the real production password on the test site, and give the API tokens in the test copy new values. The two steps are in step 1c.2 (new API tokens, a test-only password through "Forgot password").
     - Reason: the copy holds each user's `api_token` with the **same value as on production** (created once, stored in plain text, never renewed). A token read on the way would work against the production API.
4. **The hosts entry on the owner's computer** (the subdomain has no public DNS record). Remove the line again when the rehearsal is over.
   - **Windows:**
     1. Start → type "Notepad" → right-click → **"Run as administrator"**;
     2. File → Open → `C:\Windows\System32\drivers\etc\hosts` (file type "All files");
     3. add a new last line `81.93.64.41 test.au.unibl.org` → save;
     4. in a Command Prompt run `ipconfig /flushdns`, then restart the browser;
     5. check: `ping -n 1 test.au.unibl.org` shows `81.93.64.41` (the ping itself may time out; the address counts).
   - **Mac:**
     1. Terminal → `sudo nano /etc/hosts` (the Mac login password);
     2. add a new last line `81.93.64.41 test.au.unibl.org` → Ctrl+O, Enter, Ctrl+X;
     3. run `sudo dscacheutil -flushcache; sudo killall -HUP mDNSResponder`, then restart the browser;
     4. check: `ping -c 1 test.au.unibl.org` shows `81.93.64.41`.
   - **If the browser still does not find the site:**
     - turn off "DNS over HTTPS" / "Secure DNS" for the test, mainly in Firefox (Settings → Privacy & Security → DNS over HTTPS → Off), which can bypass the hosts file;
     - a company VPN or proxy can also bypass it.
5. **Try http first (D-R13).** Open `http://test.au.unibl.org/` in the browser (before the code is deployed, Plesk's default page or a 403 / 404 is fine; what matters is that the browser stays on `http://`).
   - **`https://unibl.org/` sends `Strict-Transport-Security: …; includeSubDomains`** for two years. A browser that has ever opened `https://unibl.org` forces `https://` for every subdomain, `test.au.unibl.org` included. Then the page does not open: the address turns into `https://`, and there is no certificate and no "continue anyway" button.
   - **If the browser stays on http:** no certificate. Continue with step 2.
   - **If it is refused:** step 1b (the certificate).
     - Quick alternatives that avoid it: a separate browser profile that has never opened `unibl.org` (Chrome / Edge: profile icon → "Add"; Firefox: `about:profiles` → "Create a New Profile");
     - or delete the policy (Chrome / Edge: `chrome://net-internals/#hsts` / `edge://net-internals/#hsts` → "Delete domain security policies" → `unibl.org`; Firefox: History → right-click a `unibl.org` entry → "Forget About This Site"). It comes back with the next visit to `unibl.org`.
   - Neither domain is on the browsers' HSTS preload list (checked 2026-12-21). The golden-master tool (PHP curl) is not affected by HSTS.
6. **Check** (from the owner's computer, in Git Bash or Terminal, after step 9): `curl -s -D - -o /dev/null http://test.au.unibl.org/ | grep -iE '^HTTP|^x-robots-tag'` shows `200` and `X-Robots-Tag: noindex, nofollow, noarchive`; the same for `/css/public.css`.

### Step 1b: a self-signed certificate, only if the browser refuses http (D-R13)
Trusted only on the owner's computer. **If the university IT ever adds a public DNS record for `test.au.unibl.org`**, use Let's Encrypt instead (Plesk → SSL/TLS Certificates → "Let's Encrypt"), remove the self-signed one, and turn on Basic Auth (step 1c) at the same time.
1. **Make the certificate on the owner's computer** (Git Bash or Mac Terminal). Use this rather than Plesk's "Self-Signed" button: browsers need the name in `subjectAltName`, and `CA:FALSE` keeps it from signing other certificates once it is trusted:
   ```bash
   openssl req -x509 -newkey rsa:2048 -sha256 -days 365 -nodes \
     -keyout test-au.key -out test-au.crt -subj "/CN=test.au.unibl.org" \
     -addext "subjectAltName=DNS:test.au.unibl.org" \
     -addext "basicConstraints=critical,CA:FALSE" \
     -addext "keyUsage=critical,digitalSignature,keyEncipherment" \
     -addext "extendedKeyUsage=serverAuth"
   ```
   - `test-au.key` is secret: never in git, a ticket or a chat. Delete the local copy after the upload (a new certificate can be made again).
2. **Upload it.** Plesk → `test.au.unibl.org` → **SSL/TLS Certificates** → "Add SSL/TLS Certificate" (or "Upload") → private key `test-au.key`, certificate `test-au.crt` → upload.
3. **Turn it on.** Hosting Settings → SSL/TLS support on, certificate "test-au", **"Permanent SEO-safe 301 redirect from HTTP to HTTPS"** on.
4. **noindex on HTTPS.** The Apache line of step 1.2 also into **"Additional directives for HTTPS"**.
5. **`.env`** (step 6): `APP_URL=https://test.au.unibl.org`, `SESSION_SECURE_COOKIE=true`.
6. **Trust it on the owner's computer only** (the `.crt` file, never the key). Then the certificate is valid in the browser, and the HSTS of `unibl.org` no longer blocks the subdomain:
   - **Windows (Chrome, Edge):** double-click `test-au.crt` → "Install Certificate" → "Current User" → "Place all certificates in the following store" → **"Trusted Root Certification Authorities"** → Finish → confirm the warning.
   - **Mac (Safari, Chrome):** double-click `test-au.crt` → Keychain "login" → in Keychain Access open "test.au.unibl.org" → "Trust" → "When using this certificate": **"Always Trust"** → close and enter the Mac password.
   - **Firefox (both):** Settings → Privacy & Security → Certificates → "View Certificates" → "Authorities" → "Import" → `test-au.crt` → tick "Trust this CA to identify websites".
   - **When no longer needed:** remove it (Windows: `certmgr.msc` → Trusted Root Certification Authorities → Certificates → "test.au.unibl.org" → Delete; Mac: Keychain Access → delete; Firefox: Authorities → delete).
7. **Tools:** PHP curl does not use the Windows or Mac certificate store. With this certificate the golden-master tool needs `--cacert=test-au.crt` (§1.9), and the `curl` lines get `--cacert test-au.crt` and `https://`.
8. **Renewal:** after 365 days, repeat 1–3 and 6.

### Step 1c (optional): Basic Auth with the two API exceptions
**When:** before anyone other than the owner gets the address, or if a public DNS record is ever added (together with Let's Encrypt, step 1b). **Not done now** (D-R2). Anyone else who uses the subdomain then also needs the hosts entry of step 1.4 (while there is no DNS record).

**What is protected, and how.**
- **The rule is the Docker test server's** (`docker/test-server/Caddyfile`; README, "Basic Auth has two narrow exceptions"): Basic Auth on the whole site, except two kinds of requests that carry their own `Authorization: Bearer …` header. Nothing more.
  - **Exception 1:** a request to `/api/…` (case-sensitive) with `Authorization: Bearer …`. The app checks the token (`auth:api` on every `/api` route except `GET /api/tags-list`, the tag names).
  - **Exception 2:** `GET /admin/_locale/<language>` (exactly that, `[a-z-]+`) with `Authorization: Bearer …`. The app needs a logged-in admin session there; without one it redirects to the login page, which is behind Basic Auth.
- **Why the exceptions exist.** The admin's Vue code sends the user's API token as `Authorization: Bearer …` on every API request. A request carries only one `Authorization` header, so plain Basic Auth would refuse every admin list, the file manager and uploads. The browser cannot add the Basic Auth credentials to those requests: the Bearer header replaces them.
- **Not with Plesk's "Password-Protected Directories".** That feature protects a directory for everyone and cannot make an exception. Plesk may also add the same protection in nginx, in front of Apache, where an Apache exception would not help.
- **Not with a `.htaccess`.** The only `.htaccess` Apache reads here is `public/.htaccess`, which is in git and would go to production as well.
- **Instead: Apache directives in the subdomain's own settings** ("Apache & nginx Settings" → "Additional directives"). They are not in git and do not exist on `au.unibl.org`.
- **nginx in front of Apache.** Plesk's nginx answers first and passes requests to Apache. With its default settings, nginx serves **static files** (CSS, JS, images, PDFs from `public/`) **itself**, so Apache, and with it Basic Auth, never sees those requests. The nginx settings below make nginx pass **every** request to Apache, so the rule applies to every path. nginx passes the `Authorization` header to Apache unchanged.
- **Why Apache's rule holds.**
  - Apache evaluates the rule on the **decoded, normalised path** (`%{REQUEST_URI}`: no query string, `..` and `%2e%2e` resolved). So `/api/../admin` is `/admin` and gets no exception.
  - It first tries the rule **without** a user. When an exception matches, it does not ask for a password at all, and the request reaches the app with its Bearer header untouched (`public/.htaccess` passes `Authorization` on to PHP).

**Steps (Plesk, `test.au.unibl.org` only; labels may differ slightly between Plesk versions).**
1. **PHP handler.** Hosting Settings → "Run PHP as" / handler: **"FPM application served by Apache"**. Not "served by nginx": then Apache, and the rule with it, would not see the PHP requests.
2. **Data and accounts in the test copy** (before anyone else logs in; the owner's actions, **in the test database only**):
   1. **New API tokens:** Plesk → Databases → **the test database** (check the name in phpMyAdmin's header: never the production database) → phpMyAdmin → SQL: `UPDATE typicms_users SET api_token = UUID();`. Production's tokens stay as they are. The golden-master tool then uses the new token of a superuser in the test database.
   2. **Test-only passwords:**
      - The owner's: "Forgot password" on the test site with the owner's own address. `MAIL_MAILER=log`, so the link is in `/test.au.unibl.org/storage/logs/laravel-<date>.log` (File Manager). Set a password used only on the test site.
      - Other users': as a superuser in the test admin, Users → the account → a new temporary password. Nobody types a real production password on the test site.
   3. **After every new import of the database:** repeat 1 and 2 (the copy brings production's tokens and passwords back).
3. **nginx: pass everything to Apache.** Apache & nginx Settings → section "nginx settings":
   - **"Proxy mode": on** (ticked);
   - **"Smart static files processing": off**;
   - **"Serve static files directly by nginx": off** (unticked, or an empty extension list);
   - **"Additional nginx directives": empty** (remove the `add_header` line of step 1.2: with every request going to Apache, the Apache line covers everything).
4. **The password file** (one line per person, so one can be removed alone).
   1. On the owner's computer, make a bcrypt line per person. The password is typed at the prompt, so it does not land in the shell history:
      `docker run --rm -it httpd:2.4-alpine htpasswd -nB <name>`
      This prints `<name>:$2y$05$…`. For a higher cost, add `-C 10`.
      - Without Docker: `php -r "echo '<name>:', password_hash(trim(fgets(STDIN)), PASSWORD_BCRYPT), PHP_EOL;"`, then type the password and press Enter.
   2. Plesk **File Manager**, at the top level of the subscription (the same level as `/test.au.unibl.org`, outside every document root, and not touched by Git deploys): a new folder **`/test.au.unibl.org-auth`**, in it a new file **`htpasswd`**, one line per person, and save.
   3. Permissions: folder **0755**, file **0644**. Apache runs as its own system user and must be able to read the file. The subscription's home folder is closed to other customers, and the file holds only bcrypt hashes.
   4. Note the **absolute path** of the file: the subscription's home directory (Hosting Settings / "Web Hosting Access", usually `/var/www/vhosts/<subscription>`) + `/test.au.unibl.org-auth/htpasswd`.
   - **Passwords:** long and random, one per person, used nowhere else, sent by another channel than the address and user name.
5. **The Apache directives.** Apache & nginx Settings → **"Additional directives for HTTP"**, and with a certificate also **"Additional directives for HTTPS"**. They **replace** the single noindex line of step 1.2 (it is part of the block). Paste exactly this, with the real path in `AuthUserFile`:

   ```apache
   # test.au.unibl.org ONLY - never on au.unibl.org.
   # Basic Auth on the whole site, with the two exceptions of docker/test-server/Caddyfile:
   # requests that carry their own "Authorization: Bearer ..." header to /api/... and
   # GET /admin/_locale/<language>. The app checks the token / the session there.
   <Location "/">
       AuthType Basic
       AuthName "test.au.unibl.org"
       AuthBasicProvider file
       AuthUserFile "/var/www/vhosts/<subscription>/test.au.unibl.org-auth/htpasswd"
       <RequireAny>
           Require valid-user
           Require expr "%{REQUEST_URI} =~ m#^/api/# && req('Authorization') =~ m#^Bearer #"
           Require expr "%{REQUEST_METHOD} == 'GET' && %{REQUEST_URI} =~ m#^/admin/_locale/[a-z-]+$# && req('Authorization') =~ m#^Bearer #"
       </RequireAny>
   </Location>
   Header always set X-Robots-Tag "noindex, nofollow, noarchive"
   ```

   - "OK" / "Apply". Plesk tests the Apache configuration before applying it and refuses a block with an error. If it refuses, nothing changes; read its message.
   - `<Location "/">` is merged after every `<Directory>` and `.htaccess` rule, so nothing in Plesk's own configuration or in `public/.htaccess` weakens it.
   - The comparisons are case-sensitive (`/API/…` and `bearer …` get no exception), as on the test server.
6. **Password-Protected Directories: none** on this subdomain. If one exists, remove it, so that only the rule above applies.
7. **Check: without the password, everything except the two exceptions answers 401.** From a computer with the hosts entry, in Git Bash (Windows) or Terminal (Mac). With a certificate, use `B=https://test.au.unibl.org` (and, for the self-signed one, add `--cacert test-au.crt` to the `curl` lines).

   ```bash
   B=http://test.au.unibl.org
   U='<name>:<password>'
   F='Authorization: Bearer 00000000-0000-4000-8000-000000000000'   # a fake token
   # prints: <status> <the WWW-Authenticate scheme, or "-">
   c() { curl -s -o /dev/null -D - "$@" | tr -d '\r' | awk 'NR==1{s=$2} tolower($1)=="www-authenticate:"{w=$2} END{print s, (w?w:"-")}'; }

   # A. Without the password: "401 Basic" on every line, static files included (they reach Apache).
   for p in / /en /sr-latn /sr/login /admin /admin/dashboard /admin/_locale/en /api/news /api/tags-list \
            /api/history /css/public.css /js/admin.js /favicon.ico /robots.txt /sitemap.xml /index.php \
            /mix-manifest.json /.env /storage/x.jpg /does-not-exist; do
     echo "$p $(c "$B$p")"
   done
   curl -s -D - -o /dev/null "$B/" | grep -ci '^x-robots-tag: noindex'       # 1 (the header is on the 401 too)

   # B1. With the password: the site.
   echo "password:      $(c -u "$U" "$B/")"                                      # 200 -
   # B2. The two exceptions reach the app, not Basic Auth (no "Basic" in the answer):
   echo "api + bearer:  $(c -H "$F" -H 'Accept: application/json' "$B/api/users")"   # 401 -  (the app refuses the fake token)
   echo "locale+bearer: $(c -H "$F" "$B/admin/_locale/en")"                       # 302 -  (the app: no session, to the login page)
   # B2b. A real token reaches the app: T = the api_token of a superuser IN THE TEST DATABASE (never print or save it).
   curl -g -s -o /dev/null -w 'real token: %{http_code}\n' -H "Authorization: Bearer $T" -H 'Accept: application/json' \
     "$B/api/categories?fields[categories]=id,title&page=1&per_page=1"            # 200 (so the header arrives unchanged)
   # B3. Everything else with a Bearer header: Basic Auth again.
   echo "admin+bearer:  $(c -H "$F" "$B/admin")"                                   # 401 Basic
   echo "upper case:    $(c -H "$F" "$B/API/news")"                                # 401 Basic
   echo "dot-dot:       $(c --path-as-is -H "$F" "$B/api/../admin")"               # 401 Basic
   echo "encoded:       $(c --path-as-is -H "$F" "$B/api/%2e%2e/admin")"           # 401 Basic
   echo "locale POST:   $(c -X POST -H "$F" "$B/admin/_locale/en")"                # 401 Basic
   echo "locale deeper: $(c -H "$F" "$B/admin/_locale/en/x")"                     # 401 Basic
   echo "query trick:   $(c -H "$F" "$B/admin?u=/api/")"                           # 401 Basic
   echo "lower bearer:  $(c -H 'Authorization: bearer x' "$B/api/news")"          # 401 Basic
   echo "wrong basic:   $(c -H 'Authorization: Basic eDp5' "$B/api/news")"        # 401 Basic
   ```

   - **Tested locally (2026-12-21).** The block of step 1c.5 ran in a throwaway Apache 2.4.72 container (`httpd -t` accepted it; container removed), with the same checks:
     - part A: "401 Basic" on every path, and `X-Robots-Tag` present on the 401;
     - the password: 200;
     - both exceptions: no Basic Auth;
     - every line of B3: "401 Basic", also `HEAD /admin/_locale/en` (GET only, as on the test server) and `Bearerx` without the space.
     - Two more answers to expect: **`/api%2f../admin` → 404** (Apache refuses an encoded `/` before any rule: nothing reaches the app), and **`//api/news` with a Bearer header passes**: Apache merges the slashes, so it is the same request as `/api/news`, i.e. exception 1, not a third one.
     - Plesk's nginx and PHP-FPM were not part of that test: this check on the subdomain is the real one.
   - **Any line that differs is a finding:** close the subdomain again (remove the `.env`, or maintenance mode) until it is understood.
   - **A static file that answers 200 without the password** means nginx still serves it itself: check step 1c.3.
   - **A 500** usually means Apache cannot read the password file: check the path and the permissions (step 1c.4), and the subdomain's error log (Plesk → Logs).
   - **Plesk's own paths are not part of the app.** Plesk serves `/.well-known/acme-challenge/…` for certificates from its own folder in nginx (a 404 for any name that is not a pending challenge; Let's Encrypt needs it), and may answer `/plesk-stat/` with its own login. If either shows up, it is Plesk's, not an exception of this rule: record what it answers.
   - In a browser, the site then asks for the user name and password once per browser session. After that, the admin's lists, file manager and uploads work (the exceptions).
8. **The golden-master tool** then needs `GM_BASIC_AUTH` (§1.9).

### Step 2: export a copy of the production database (read-only on production)
1. Websites & Domains → **Databases** → the **production** database → **"Export Dump"**.
   - Save it in the subscription (e.g. a new folder `/dumps`, outside every document root), not in `httpdocs`.
   - Optionally tick "Automatically download dump after creation": it is needed for D-R6 (§2 step 11).
2. Export Dump only reads (mysqldump): it changes nothing in the production database.
   - Do not use "Import Dump", phpMyAdmin editing, "Repair" or "Check and repair" on the production database.
   - Never select the production database in any later step.
3. Note the dump's date and time: the test data are as of then.

### Step 3: the test database
1. Databases → **"Add Database"**: name e.g. `au_test` (Plesk may add a prefix), "Related site" `test.au.unibl.org`.
   - Create a **new database user** for it only. The production database's user must not get access.
2. That database → **"Import Dump"** → the dump from step 2 → OK.
3. Check in phpMyAdmin (read-only): the `typicms_` tables are there (the table count equals production's), and `typicms_migrations` shows the same rows as production. **Do not run any migration**: 5 show as Pending, and their tables exist.
4. Delete the dump file from `/dumps` once the import is checked (disk, §5). The downloaded copy stays on the owner's computer for D-R6.

### Step 4: Git (manual deployment)
1. Websites & Domains → `test.au.unibl.org` → **Git** → "Add Repository" → "Remote Git hosting":
   - URL `git@github.com:Nina23/AcademyMigration.git`.
   - Add the SSH public key Plesk shows to GitHub as a **read-only deploy key** of the repository. GitHub allows several deploy keys per repository; the key for `au.unibl.org` later is a different one.
   - Deployment mode: **Manual**. Server path: **`/test.au.unibl.org`**. Branch: **`development`**.
   - **"Enable additional deployment actions": off.** It needs SSH, and it would be another place where a `migrate` could end up.
2. "Pull updates", then **"Deploy"** (the HEAD of `development`). The deployed commit (with §1.1–1.3 in it) shows in the Git screen: note it.
3. File Manager: `/test.au.unibl.org` contains `app/`, `public/index.php`, `public/mix-manifest.json` (§1.1), `storage/framework/sessions/.gitignore` (§1.2), `artisan`, `composer.lock`, and no `vendor/` yet.
   - Plesk may warn that the folder is not empty (the empty `public/` Plesk created); deploying over it is fine.
   - **Deploy twice** (a second "Deploy" with no change): the `.env` and the `storage/` contents must still be there afterwards. That shows a Git deploy does not delete untracked files, which every later release relies on.

### Step 5: (no longer needed)
The storage placeholders come with the code (§1.2, D-R5). If the folders are missing anyway, create them in the File Manager: `storage/app`, `app/public`, `framework`, `framework/cache`, `framework/cache/data`, `framework/sessions`, `framework/views`, `logs`.

### Step 6: `.env` (File Manager, never in git)
1. File Manager → `/test.au.unibl.org` → "+" → "Create File" → `.env`. Open it with the text editor and fill it from the template (§1.3; the test column).
   - Values from the old production `.env`: open it in the File Manager **read-only** (view, do not save) or download it. Do not change it.
2. Permissions 0600 (§1.5).
3. Never put the `.env` or its values into git, a ticket or a chat.

### Step 7: Composer (`--no-dev`), rehearsing the scheduled-task method (D-R8)
1. **Laravel Toolkit first, without deploying:** Websites & Domains → `test.au.unibl.org` → **Laravel** (or the Laravel Toolkit entry) → **"Scan"**.
   - The Toolkit finds the existing application. Scanning does not deploy.
   - **Do not** use "Install Application" / "Install from remote repository": that path runs the Toolkit's own deployment.
2. **Composer through a scheduled task (the method for `au.unibl.org`, §3.2, rehearsed here):**
   1. Upload `composer.phar` (a 2.x release from getcomposer.org; note its version and sha256) to the subscription, e.g. `/tools/composer.phar`, outside every document root.
   2. Websites & Domains → **Scheduled Tasks** → "Add Task" → **"Run a PHP script"**:
      - script path `/tools/composer.phar`;
      - arguments `install --no-dev --optimize-autoloader --no-interaction --working-dir=<the full path of /test.au.unibl.org>`;
      - **PHP version 8.4**;
      - run: "Run now" only, no schedule (or disable it afterwards).
   3. **Note what Teol's Plesk shows:** whether the PHP version can be chosen, and the task's output. Both decide §3.2.
   - If the task method does not work, use the Toolkit's **Composer** tab with the same command `install --no-dev --optimize-autoloader` (it uses the subdomain's PHP 8.4). Then §3.2 needs one of its alternatives.
   - Composer runs `package:discover` itself (its `post-autoload-dump` script), which writes `bootstrap/cache/packages.php` and `services.php`. It also fetches `typicms/laravel-sidebar` from GitHub (a `vcs` repository in `composer.json`), so the server needs HTTPS access to github.com and packagist.org.
3. **Check (O5):**
   - File Manager: `vendor/barryvdh/laravel-debugbar` does **not** exist;
   - `vendor/typicms/` contains links to `packages/typicms/*`;
   - the size of `vendor/` is about 118 MB (§5).

### Step 8: Laravel Toolkit: no migrate, no seeders
- **What the documentation says.** Plesk's documentation (docs.plesk.com, "Laravel Toolkit", read 2026-12-21) does **not** list the steps of the Toolkit's "Deployment scenario" or which are on by default. It only says the scenario has checkboxes for "the steps you do not want to run during deployment". So assume the scenario **may include `migrate`** (and seeders) until seen otherwise.
- **The rule for this project: the Toolkit never deploys.** Code comes only from the Git extension (step 4), dependencies only from Composer (step 7), artisan only from the Artisan tab (step 9).
  1. Toolkit → **Deployment** tab → "Deployment mode": **"Manual"**.
  2. Open the "Deployment scenario" and **untick every step that is a migration or a seeder** (and npm steps: the bundles are committed, and no build may run, UPGRADE_PLAN O14).
  3. Do not click **"Deploy"** and do not use "Edit script".
  4. Take a screenshot of the scenario for this plan.
- If the Toolkit shows "pending migrations" or offers a "Migrate" button: ignore it, always. With `APP_ENV=production` a non-interactive `migrate` stops at the confirmation (§1.1), but that is a second line of defence, not the rule.
- "Scheduled Tasks" and "Queue" in the Toolkit stay off (§1.7). "Maintenance mode" is a separate toggle (503 for visitors) and may be used.

### Step 9: the O6 artisan commands, as the web user
Toolkit → **Artisan** tab. It runs as the subscription user, which is the web user (§1.5). In this order:
1. `optimize:clear` (also clears the config, route and event caches)
2. `cache:clear` (**mandatory**: the genealabs 13 cache keys, O6)
3. `permission:cache-reset`
4. `view:clear`

Then warm up: open `/`, `/sr/login`, `/en/login`, `/sr-latn/login`, `/en/password/reset` and `/sitemap.xml` in the browser (the README warm-up list, O9). **Never** `migrate`, `db:seed`, `route:cache`, `view:cache` (they fail, §16) or `key:generate` (it would replace the production `APP_KEY`).

### Step 10: checks
On the owner's computer, through the hosts entry (step 1.4). Writing in the test admin writes only to the test database. The S3 rules are in §4.
1. **Basics.**
   - The home page in sr / sr-latn / en.
   - An error page shows the plain error page, not a stack trace (`APP_DEBUG=false`).
   - The page source contains neither `phpdebugbar` nor `Laravel Debugbar Widget`, and `/_debugbar/open` answers 404 (O5).
   - The CSS / JS links carry `?id=` with the values of §1.1 (O12).
   - Admin → Settings shows "production".
   - `storage/logs/laravel-YYYY-MM-DD.log` exists, its entries read `production.…`, and it gets no "No menu found" lines (§27).
2. **The golden-master URL list** (`tools/golden-master/urls.txt`, 429 URLs).
   - From the owner's computer: `php tools/golden-master/capture.php test-<date> --base=http://test.au.unibl.org` (as it is; with the certificate of step 1b `https://…` and `--cacert`, with Basic Auth of step 1c `GM_BASIC_AUTH`: §1.9).
   - `GM_API_TOKEN` is the API token of a superuser **in the test database** (it is the production token, because the data are a copy: keep it out of every file and report).
   - The 403 non-API URLs carry the Basic Auth credentials; the 26 API URLs only their Bearer token (exception 1).
   - **Expected:** the statuses of the local captures (200 / 404, the one known 500 `/api/news/1019/files`). For the byte-by-byte comparison: step 11.
3. **Admin.**
   - Log in (the owner's own account from the copy).
   - Dashboard, the **History** list (scroll through several pages: §25, rows of the removed module);
   - every sidebar module list, one edit form per module, saving one item (test database);
   - the **Export** button in two modules (xlsx downloads, §24);
   - the language switch.
4. **Sitemap.** `/sitemap.xml` answers 200 within the 60 s limit, and every entry is distinct (about 3,500 entries; the data are newer).
5. **Files on S3:** the procedure in §4, O1 / O2 / O3 (with the separate test key, D-R3, once it exists).
6. **Roles (O19).** Rehearse the role steps on the test database: create "Urednik", adjust "Administrator akademije", log in as a test user of each role, check the sidebar and a 403 on a hidden module's URL. These are writes to the test database only.
7. **Page 35 (O18).** On the copy, page 35 "Огласна плоча" is still published. Unpublish it in the test admin in sr, sr-latn and en (the same action the owner does on the old site before the final dump, D-R9), then check: the three board URLs give the 404 page, and `/sitemap.xml` no longer lists them.
8. **Mail:** `MAIL_MAILER=log`. Send the contact form and a password-reset request for the owner's own account. Each mail appears in the day's log file and nothing is sent. No Mailgun test (D-R4).
9. **Cold views (O9).** As in UPGRADE_PLAN O9, with the capture tool against the test subdomain: `view:clear` (Artisan tab), then a capture without warm-up, five rounds. Expected: no 500 and no page without the logo.
10. **Composer by scheduled task** (step 7.2) worked, with PHP 8.4 chosen in the task.

### Step 11: byte-by-byte golden master with the same data (D-R6, approved)
- **The setup.** A **new, separate local database `akademija_release`**, on the local `mariadb` service.
  - It is never `akademija` and never `akademija_testing`.
  - It is created only after the owner has seen its name again at that step.
  - The dump of step 2 (downloaded) is imported into it.
  - A throwaway local app container runs the same commit with `DB_DATABASE=akademija_release` on its own port. The dev app and its database stay untouched.
- **Captures.** Local (`--base=http://localhost:<port>`) and on the test subdomain (`--base=http://test.au.unibl.org`, §1.9), the same day, each after `view:clear` and a warm-up.
- **Expected differences** (to be confirmed when it runs):
  - absolute URLs with the host name (`APP_URL`);
  - `?id=` on the CSS / JS (the local `APP_ENV` is not `production`);
  - nothing else.
- **Afterwards:** `akademija_release` is dropped (owner's go) or kept for the next release.

### Rollback (test subdomain)
Nothing on `test.au.unibl.org` is public. If something fails:
- turn on maintenance mode (Toolkit), or remove the `.env`, which leaves only an error page behind the protection;
- deploy an older commit through Git;
- or delete and re-import the test database.

Production is not affected by anything here, apart from the S3 actions in §4 (which is why they are limited to the owner's own test files).

---

## 3. The final switch of `au.unibl.org`

### 3.1 Where the new code lives, and what changes
- **The new code:** **`/au.unibl.org-app`** (D-R11), its own Git repository on the `au.unibl.org` domain:
  - deploy path `/au.unibl.org-app`;
  - manual deployment;
  - **branch `main`** (D-R7);
  - its own read-only deploy key.
  - At each release, `development` is merged into `main` by a PR (today `main` is the initial commit `13df0e2`, an ancestor of `development`). Production deploys only `main`.
- **The old code** stays in **`httpdocs`**, with the document root `httpdocs/public`. It is not changed, moved or deleted for at least 30 days after the switch (D-R10).
- **What changes on the main domain at the switch:**
  1. **Document root** `httpdocs/public` → **`/au.unibl.org-app/public`** (Hosting Settings, by the owner);
  2. **PHP 7.4 → 8.4** (by Teol, at an agreed time: the ticket below).
  - Nothing else: same IP, no DNS change, the same SSL certificate (bound to the domain, not the folder; check afterwards in "SSL/TLS Certificates" that its renewal still works), the same S3 bucket.
  - **What moves with the domain unchanged:** whatever the domain's **Apache & nginx "Additional directives"** contain (open, the owner checks: §7). A directive that names `httpdocs` paths would then point at the old folder.
- **The database:** a **new** database holding a fresh copy (Export Dump of the old one during the freeze). Apart from page 35 (D-R9), the old database is not changed and stays the old code's database.

### 3.2 Composer before the switch (decided: D-R8)
- **The problem.** `au.unibl.org` runs PHP 7.4 until the switch, and `composer install` (with `package:discover`) needs PHP 8.4.
- **The method:** a **Plesk scheduled task with PHP 8.4**, exactly as rehearsed on the test subdomain (§2 step 7.2):
  - "Run a PHP script" `/tools/composer.phar`;
  - arguments `install --no-dev --optimize-autoloader --no-interaction --working-dir=<the full path of /au.unibl.org-app>`;
  - PHP version **8.4**;
  - "Run now".
- **If the rehearsal shows that the task cannot use PHP 8.4 while the domain is on 7.4** (Teol is asked in the ticket), the fallbacks are, in order:
  - SSH from Teol (`/opt/plesk/php/8.4/bin/php`);
  - Composer on 7.4 with `--no-scripts --ignore-platform-req=php`, then `package:discover` in the Artisan tab right after the switch;
  - Composer after the switch (every page fails for the 1–3 minutes it runs).

### 3.3 Order of the switch
**Before the day (no effect on the live site):**
1. Everything in §2 passed on `test.au.unibl.org` (steps 10 and 11), with the release commit.
2. **PR `development` → `main`**, merged. `main` = the commit that passed on the test subdomain.
3. `au.unibl.org` → Git → "Add Repository" (deploy path `/au.unibl.org-app`, branch `main`, manual) → Deploy. Then Composer (§3.2), and the check that `vendor/barryvdh/laravel-debugbar` does not exist.
4. Databases → "Add Database" (e.g. `au_app`, related site `au.unibl.org`, a new user), still empty.
5. `.env` in `/au.unibl.org-app` (the production column of §1.3: the NEW database's credentials, `APP_URL` filled in by the owner, mail copied unchanged), permissions 0600.
6. **Note the current settings for the rollback:** the document root (`httpdocs/public`), the PHP version (7.4.33) and handler, and the main domain's "Additional directives" (§7).
7. Teol has confirmed the time (the ticket below). Editors know the freeze (2–3 hours, D-R10).

**On the day** (the freeze lasts 2–3 hours, from T−60 to the go):
| Time | Step | Who |
|---|---|---|
| T−60 min | **Content freeze starts:** editors stop changing anything in the old admin (pages, news, files, users) until the owner lifts the freeze | owner, editors |
| T−50 | **Page 35 (O18, D-R9): in the OLD admin, unpublish "Огласна плоча" in sr, sr-latn and en.** The old code still has the module; the board then disappears from the old site too, minutes before the switch | owner |
| T−45 | Databases → old production database → **Export Dump** (read-only) → `au_app` → **Import Dump**. Check the table count (as §2 step 3) and that page 35 is unpublished in the copy | owner |
| T−10 | Final look at the new folder: `.env` present, `vendor/` present, Debugbar absent, `public/mix-manifest.json` present | owner |
| **T0** | Teol switches `au.unibl.org` to **PHP 8.4**. Immediately after (minutes; the old code on 8.4 shows errors meanwhile), the owner sets the **document root to `/au.unibl.org-app/public`** (or Teol does both, if the ticket says so) | Teol, owner |
| T+2 | Laravel Toolkit on `au.unibl.org` → "Scan" (do not deploy) → Deployment mode **Manual**, migrations and seeders unticked (§2 step 8). Artisan tab: **`optimize:clear`, `cache:clear`, `permission:cache-reset`, `view:clear`** (O6) | owner |
| T+5 | Warm-up (the six pages of §2 step 9). Check: the three board URLs give the 404 page, and `/sitemap.xml` does not list them | owner |
| T+10 | Checks: the home page in three languages; `?id=` on the CSS / JS; admin login; dashboard and History; one module list; the Export button; `/sitemap.xml`; one existing image and one document link (S3, read-only); Admin → Settings shows "production"; the error log of the day. The contact form: mail goes to Mailtrap as today (D-R4), so only that the form answers without an error | owner |
| T+60 … T+120 | Go / no-go within the 2–3 hours of the freeze. **Go:** lift the freeze. Then the role steps (O19), the editors' 12 link fixes (O18), and the editors log in again (new sessions). **No-go:** rollback (3.4) | owner |

`APP_KEY` is the same, so existing Croppa thumbnail URLs keep working. Sessions are files of the old folder, so everyone logs in once more.

### 3.4 Rollback
1. Hosting Settings of `au.unibl.org`: document root back to **`httpdocs/public`**.
2. PHP back to **7.4.33** (and the handler as noted): by the owner, if Teol granted the permission (ticket), otherwise by Teol on request.
3. Done. The old folder `httpdocs`, its own `storage/` (cache, sessions) and the old database were not touched (apart from page 35), so the old site comes back as before the switch. No `cache:clear` is needed on the old folder: the genealabs 13 cache was written only into the new folder's `storage/` (the O6 rollback warning applies to an in-place deploy, which this is not).
4. **Page 35** is unpublished on the old site as well (D-R9). After a rollback the board stays hidden until the owner publishes page 35 again in the old admin (its choice).

**How long:** about 5 minutes if the owner can switch the PHP version. Otherwise the time Teol needs to answer, so the ticket asks for a standby during the window.

**What a rollback loses:** every change made in the new admin after the switch, because the old database does not have it. That is why the freeze lasts until the go. Carrying such changes back would mean writing to the old database: a separate decision, if it ever comes to that.

### 3.5 Ticket to Teol (Serbian, ijekavian Latin; fill in the brackets)

> **Predmet:** au.unibl.org: promjena PHP verzije 7.4 → 8.4 u dogovoreno vrijeme
>
> Poštovani,
>
> za domen **au.unibl.org** (pretplata [naziv pretplate]) planiramo prelazak na novu verziju aplikacije **[datum] u [vrijeme]**. Molimo vas:
>
> 1. da u to vrijeme za domen au.unibl.org promijenite PHP verziju sa **7.4.33** na **PHP 8.4**, sa istim podešavanjima i ekstenzijama kao na poddomenu **test.au.unibl.org** (PHP 8.4.29, isti handler; memory_limit 256M, upload_max_filesize i post_max_size 64M, max_execution_time 60). Molimo da nam javite kada je promjena urađena;
> 2. da nam, ako je moguće, dozvolite da PHP verziju za au.unibl.org sami mijenjamo u Plesku (između 7.4 i 8.4) tokom [broj] dana nakon prelaska, kako bismo u slučaju problema mogli odmah da se vratimo na staru verziju. Ako to nije moguće, molimo da u periodu **[vrijeme] – [vrijeme + 3 sata]** budete dostupni da, na naš zahtjev, vratite PHP 7.4.33 za au.unibl.org;
> 3. da ništa drugo na domenu ne mijenjate: korijenski direktorijum (document root) mijenjamo sami (sa httpdocs/public na /au.unibl.org-app/public), a DNS ostaje isti.
>
> Dodatno, molimo vas za odgovore:
> - da li baze podataka ulaze u kvotu od 5 GB;
> - da li je za našu pretplatu moguć SSH pristup (pitali smo ranije);
> - da li zadatak u "Scheduled Tasks" ("Run a PHP script") može da koristi PHP 8.4 dok domen au.unibl.org još radi na PHP 7.4.
>
> Poddomen test.au.unibl.org ostaje na PHP 8.4.
>
> Hvala i srdačan pozdrav,
> [ime], [funkcija], Akademija umjetnosti Univerziteta u Banjoj Luci, [telefon]

(English summary: switch `au.unibl.org` from PHP 7.4.33 to 8.4 at the agreed time, matching `test.au.unibl.org`; let us switch the PHP version ourselves for a few days, or stand by for three hours to switch back; change nothing else, since we change the document root ourselves. Questions: do databases count toward the quota, SSH, PHP 8.4 for a scheduled task while the domain is on 7.4.)

### 3.6 Later releases (after the switch)
1. `test.au.unibl.org` first:
   1. a fresh database copy if needed;
   2. Git → Deploy (`development`);
   3. Composer `install --no-dev --optimize-autoloader` (only if `composer.lock` changed);
   4. the four Artisan commands;
   5. the checks.
2. Then a PR `development` → `main`.
3. Then `au.unibl.org` with the same steps: Git → Deploy (`main`), Composer, Artisan. No PHP or document-root change, and still never `migrate`.

---

## 4. Open items from "OPEN BEFORE DEPLOYING TO PRODUCTION" (UPGRADE_PLAN)

| # | State | Closed by `test.au.unibl.org`? | Owner's decision needed? |
|---|---|---|---|
| O1 / O3 (S3 on AWS itself) | MinIO done for every step; AWS itself open | **Yes**, with the procedure below (the real bucket, the real settings: per-object ACL, Object Ownership, Block Public Access) | D-R3 decided (a separate key **if** AWS access exists; who has it: open) |
| O2 (a) `AWS_URL` | **answered:** not set on production; the new `.env` leaves it unset | — | — |
| O2 (b) bucket ACL / Object Ownership / Block Public Access | open | indirectly (the upload test shows whether `public-read` objects work); read the settings in the AWS console (read-only), once AWS access exists | — |
| O2 (c) where a Croppa thumbnail redirects today | open | the old site: open one admin-list thumbnail in the browser and note the 301 target (read-only); the test subdomain: the same for the new code | — |
| O2 (d) `APP_URL` | the owner fills in the production value | — | — |
| O4 `temporaryUrl()` | done on MinIO | **yes**: a document download link on a public page (opens; the link carries `X-Amz-Expires=300`) | — |
| O5 PHP / extensions / `--no-dev` / no Debugbar / `APP_DEBUG=false` | PHP 8.4.29 and the extensions checked by the owner | **yes** (§2 steps 7 and 10.1) | — |
| O6 deployment steps | the procedure | **yes**, rehearsed (§2 step 9) | — |
| O7 Mailgun | **not a blocker (D-R4):** production mail goes to Mailtrap today and stays so after the switch; Mailgun is not configured; a separate decision after the release | no (`MAIL_MAILER=log` on the test subdomain) | after the release |
| O8 owner's manual checks (saving in the admin, contact mail, file-manager thumbnails) | open | the functional checks by the testers on the **Docker test server** (§2A); on `test.au.unibl.org` the owner repeats the Plesk- and S3-specific ones (§2 step 10; the contact mail into the log) | — |
| O9 cold views on Linux | open | **yes** (§2 step 10.9) | — |
| O12 `mix-manifest.json` | decided (D-R1), to do (§1.1) | **yes** (the test subdomain runs `APP_ENV=production`) | — |
| O18 page 35, editors' links | decided (D-R9: on the old site before the final dump) | rehearsed (§2 step 10.7) | — |
| O19 roles | open (owner, after the deploy) | rehearsal (§2 step 10.6) | role names / rights as planned |
| O20 R8 (leftover permissions) | open | no | **R8: later, not blocking** |
| O11, O13–O17, O21–O23, O25 | Stage 2 | no | not blocking the release |
| O10, O24 | done | — | — |

**S3 on the test subdomain (O1 / O2 / O3 / O4), without touching existing objects.** The test subdomain uses the **same bucket** as production, and the test database is a copy that points to the same objects. **Deleting or replacing an existing file in the test admin deletes the real object, and the image disappears from the live site.** A separate key for the test subdomain (D-R3) makes it revocable, not harmless: it still writes to the same bucket. Rules for the test subdomain:
- **Never delete, replace, rename or move an existing file or folder** in the file manager or a module form. Only the owner's own test files may be deleted.
- **Upload test:** in the test admin, upload two new files with unmistakable names (e.g. `zz-release-test-2026.jpg` and `zz-release-test-2026.pdf`). Then check:
  1. each opens through its public URL (ACL `public-read` works, O2(b));
  2. uploading the same name again gives a `_1` copy;
  3. a thumbnail of the image renders (Croppa: the crop is stored in the bucket);
  4. a temporary link of the PDF works (O4).
  Then **delete exactly those files in the test admin**. Their URLs (and the crop's) must then answer 403 / 404. This is the only intended writing to the bucket.
- **Croppa also writes when you only look (accepted, D-R3).** Opening an admin list with thumbnails (core presenter) may create crop objects in the bucket that production would create too, under the same keys. These are new objects: no existing one is changed.
- **Read-only checks:** existing images and documents on public pages open; the file manager lists the folders (`/api/files`, the step 1 regression 1e).

**Not to do while planning (and not in this plan at all):** no write to the production bucket other than the test files and crops above, no write to the production database (apart from page 35, D-R9, by the owner at T−50), no change to the old site.

---

## 5. Disk space (2.6 GB free of 5 GB)

**Measured locally (2026-12-21):**
- **The release on disk:** about **240 MB**.
  - `vendor/` with `--no-dev`: 118 MB (measured in the `91cc467` test-server image; `composer.lock` is unchanged up to `67b1b4a`; the AWS SDK alone is 52 MB).
  - `public/`: 100 MB (images and two PDFs of 17 MB and 9 MB).
  - `packages/`: 14 MB; the rest about 7 MB. About 14,500 files.
- **Plesk's copy of the Git repository** (kept per domain repository, outside the deploy path): about **90 MB** (88 MiB of objects locally).
- **Composer's download cache:** up to about **100 MB** (clearable). `composer.phar` itself is about 3 MB.
- **The database:** 191 MB of data and indexes in the local MariaDB copy (the production dump of November). A dump file is about 160 MB, or much less zipped. On Teol's server expect **200–250 MB per copy**, if databases count toward the quota (asked in the ticket).

| | Permanent | Temporary |
|---|---|---|
| `test.au.unibl.org` (code, Git, database) | ≈ 240 + 90 + 230 = **≈ 560 MB** | dump ≈ 160 MB, Composer cache ≈ 100 MB |
| `au.unibl.org` new (code, Git, database) | **≈ 560 MB** | dump ≈ 160 MB, Composer cache (shared with the test subdomain: the same system user) |
| Logs (`daily`, `warning`, 14 days) | a few MB | — |
| **Total** | **≈ 1.1 GB** | **≈ 0.3–0.4 GB** at peak |

That leaves about **1.1–1.2 GB free** at the peak, and more once the temporary files are deleted. It fits, but not twice: do not keep several dumps or a second test database. The old site (`httpdocs` and the old database) keeps its space for at least 30 days (D-R10).

**Can be cleaned up afterwards (each only when the owner decides):**
- dump files (`/dumps`) after each import;
- the Composer cache (`composer clear-cache`, in the Toolkit's Composer tab or by a scheduled task);
- the old site's `httpdocs/storage/logs/laravel.log`: its size is open (§7). It may be a large part of the 2.4 GB in use (the local copy reached 61 MB without production traffic), and it is in `httpdocs`, so not before the 30 days unless the owner decides otherwise;
- **after the 30 days and the owner's decision:** `httpdocs` (the old code) and the old database;
- the test database can be replaced by the next copy before a later release, rather than kept beside a second one;
- Plesk backups stored in the subscription, if any (Backup Manager).

---

## 6. Decisions (owner, 2026-12-21)

| # | Decision |
|---|---|
| **D-R1** | **`APP_ENV=production`**, with a committed, correct `mix-manifest.json` (§1.1; the differences `local` → `production` are listed there) |
| **D-R2** | **decided: no protection on `test.au.unibl.org` for now** (the owner only, through the hosts entry), with `APP_DEBUG=false` and noindex. The Basic Auth setup with the two API exceptions of the Docker test server stays as an optional step (§2 step 1c): before anyone else gets the address, or if a public DNS record is ever added. The testers use the Docker test server (§2A) |
| **D-R3** | a **separate, revocable S3 key** for the test subdomain, **if** AWS console access exists (open: who has it). Croppa thumbnail objects created by the test subdomain are accepted |
| **D-R4** | **no Mailgun test now (O7).** The new production `.env` copies the old mail settings (Mailtrap) unchanged; Mailgun is a separate decision after the release, not a blocker; `MAIL_MAILER=log` on the test subdomain |
| **D-R5** | **commit the storage placeholder folders** (§1.2) |
| **D-R6** | **approved**, only into a new, separate local database: **`akademija_release`** (not `akademija`, not `akademija_testing`); created only after the owner has seen the name again at that step (§2 step 11) |
| **D-R7** | production deploys only **`main`**; `development` → `main` by a PR at each release |
| **D-R8** | Composer for the new production folder by a **Plesk scheduled task with PHP 8.4**, rehearsed on the test subdomain first (§2 step 7.2, §3.2) |
| **D-R9** | **unpublish page 35 on the OLD site right before the final dump** (§3.3, T−50) |
| **D-R10** | a **freeze of 2–3 hours**; keep the old folder (`httpdocs`) and the old database for **30 days** |
| **D-R11** | folder **`/au.unibl.org-app`**; the date and time come later |
| **D-R12** | the golden-master tool needs no change for plain http; `--cacert` only with the certificate of step 1b, `GM_BASIC_AUTH` only with step 1c (§1.9) |
| **D-R13** | **decided: http first.** A self-signed certificate trusted only on the owner's computer, only if the browser refuses http because of the HSTS of `unibl.org` (§2 step 1b). If the university IT ever adds a DNS record: Let's Encrypt instead, and Basic Auth on |
| R8 | later; does not block the release |

**Other owner's decisions recorded here (2026-12-21):**
- the testers' functional testing stays on the Docker test server, updated to the current `development` first (§2A);
- `test.au.unibl.org` is for the owner's deploy rehearsal only;
- nothing in `httpdocs` is touched until at least 30 days after the switch.

---

## 7. Still open (the owner checks)

| # | Item | Why it matters |
|---|---|---|
| 1 | **The database server version** in Plesk (Databases → the server) | the local copies and tests use MariaDB 10.11.19; `config/typicms.php` has `'mariadb' => false` (a MySQL-compatible collation clause), so a different server must be checked on the test subdomain |
| 2 | **The size of `httpdocs/storage/logs/laravel.log`** | disk (§5): it may be a large part of the 2.4 GB in use |
| 3 | **Whether the main domain's Apache & nginx "Additional directives" contain anything** | they stay with the domain after the document root changes (§3.1); a directive with an `httpdocs` path or a rule meant for the old code would then apply to the new one |
| 4 | whether the owner's browser accepts `http://test.au.unibl.org` (HSTS of `unibl.org`) | decides whether step 1b (the certificate) is needed (§2 step 1.5) |
| 5 | **Who has AWS console access** | D-R3 (a separate test key) and O2(b) (the bucket settings) |
| 6 | the production `APP_URL` value | the owner fills it in (§1.3) |
| 7 | whether anyone ever received a mail from the site | D-R4 / O7: confirms that production mail goes only to Mailtrap |
| 8 | Teol's answers to the ticket: SSH, databases in the quota, PHP 8.4 for a scheduled task while the domain is on 7.4 | §3.2, §5 |
| 9 | the Docker test server update to the current `development` before the testers start | §2A; the image is built when the owner asks |
| 10 | **whether Teol's Plesk allows the needed settings:** the Apache and nginx "Additional directives" for the subdomain (noindex), the Scheduled Task "Run a PHP script" with a chosen PHP version (§3.2), the Laravel Toolkit's Artisan and Composer tabs; for the optional Basic Auth (§2 step 1c) also nginx passing every request to Apache ("Proxy mode" on, static files not served by nginx) and PHP as "FPM application served by Apache" | seen during the rehearsal on `test.au.unibl.org` |
