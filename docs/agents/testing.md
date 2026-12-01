# Testing

## Demo data

`Database\Seeders\DemoData` is shared by `DatabaseSeeder` and the specs: the Users, Departments, Posts, hero content and Members that specs look up by name. Rows refer to each other by key (`'department' => 'cit'`, `'author' => 'cit'`, `'parent' => <member key>`); the seeder resolves keys to ids. The hero content (Welcome hero, Hero sections, Department hero content) is seeded the way an adopted database holds it and then moved into Pages by `php artisan sic:pages-cutover`, so a seeded database has a Home Page ("Home") and one page per Department (titled with the Department's name), each holding its role and a Block document in `pages.content` (no `page_sections` rows). The seeder then runs `php artisan sic:page-documents` as a deploy does; it finds nothing to convert. `php artisan sic:seed [--if-empty]` seeds; `--if-empty` does nothing once a User exists. `SchoolsSeeder` (`php artisan db:seed --class=SchoolsSeeder`, `SCHOOLS_RESET=1` recreates) adds five schools with 20 posts each and gives each new one its page. `php artisan sic:backfill-search` recomputes `search_text` (Posts and Pages). `AuditContentSeeder` (`php artisan db:seed --class=AuditContentSeeder`, after the demo seed) tops a database up to a full-size site for audits and load checks: 15 Departments with 20 Posts each, 150 Main site Posts and 20 more Pages, all with complex Block documents. It is deterministic and adds nothing when run again.

Seeding writes demo Users with known passwords, so only a local database (SQLite or a loopback host) is accepted unless `SEED_ALLOW_REMOTE=1`; passwords come from `SEED_SUPERADMIN_PASSWORD` / `SEED_DEPARTMENT_PASSWORD` (`config('sic.seed')`).

`Tests\TestCase` offers `actingAsSuperadmin()`, `actingAsDepartmentUser($department)` and `postAction('posts.create', $input)` (the response of `POST /_actions/<name>`). `composer ci` runs pint, PHPUnit, svelte-check, vitest, the build and the e2e specs.

## E2E specs

Specs run in parallel against one shared database. A spec that compares two loads of the same page (server markup vs mounted island: `site-header`, `admin-shell`) only reads, and runs in the `layout-parity` project before every other spec (`playwright.config.ts`); otherwise a spec that writes (Navigation links, posts) changes the page between its two loads. Add a new read-only layout-parity spec to that project's `testMatch` and to `chromium`'s `testIgnore`.
