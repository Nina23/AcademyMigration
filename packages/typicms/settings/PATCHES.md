# Patches against typicms/settings 8.0.0

Pinned in-repo copy of `typicms/settings` **8.0.0** (dist reference `44a34e276026c3ba7bc064bad2365e0fd6f669cb`), copied byte-for-byte from the installed `vendor/` on 2026-10-06 (upgrade step 0). Every change made to this copy since is listed below.

| Step | File | Change | Reason |
|---|---|---|---|
| 0 | `composer.json` | added `"version": "8.0.0"` | path repository needs a fixed version so the root constraints keep resolving to the installed version |
| 0 | `composer.json` | widened the Laravel/Illuminate constraint up to `^13.0` | install only; no code change |
| roles (2026-11-17) | `src/Providers/RouteServiceProvider.php` | `admin/cache/clear`: `can:clear cache` → `can:read settings` | ROLES_REVIEW.md R6: the role form gives every role `clear cache` (hidden input), so any role could flush the cache by URL. The "Clear cache" button is on the Settings page (`read settings`), so the route now uses the same rule: whoever sees the button can still use it. Pinned by `RolePermissionsTest::test_whoever_sees_settings_can_clear_the_cache` / `test_clearing_the_cache_needs_read_settings` |
