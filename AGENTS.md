# AGENTS.md

San Isidro College website. Laravel 13 + Blade (server-rendered) + Svelte 5 islands + Tailwind v4 + Eloquent. See `README.md` for commands and `GLOSSARY.md` for domain terms (Slide, Layer, Highlight image, Department, …).

## Environment

- Run everything inside `devenv shell` (PHP 8.4 with imagick, Composer, Node 24, pnpm, MariaDB client, Playwright browsers). `devenv up` = dev stack (MariaDB + `artisan serve` + Vite); `devenv test` = full CI on a throwaway SQLite file.
- PHP checks: `php artisan test`, `vendor/bin/pint`. JS checks: `pnpm run check` (svelte-check), `pnpm run test` (Vitest), `pnpm run build`, `pnpm run e2e` (Playwright).

## Always apply

- Schema: new migration per change; keep the existing table and column names (the production database is adopted in place). Guard with `Schema::hasTable` / `hasColumn` where an existing database may already have the object.
- Design: colours only through tokens (`resources/css/tokens.css`), no hex in components. Public page widths only through the page frame (`page-frame`, `reading-frame`, `--measure` in `app.css`), never `max-w-*` + `px-6` by hand.
- Authorization: every action, upload route and admin controller method calls `App\Support\Authz` first (directly or through `App\Admin\AdminPage` / `App\Admin\DepartmentAccess`). The `auth` middleware only redirects signed-out visitors.
- Rejections: throw `App\Support\RequestError` (or `ValidationException` for field errors); `bootstrap/app.php` renders it per entry point. No hand-built error JSON.
- Actions: `POST /_actions/<module>.<action>` → `App\Actions\<Module>Actions::<action>()` (`ActionController`). Input and result use the camelCase names the islands send and read. Every action method declares its access once with `#[Action(Access::Public|User|Superadmin)]`; `ActionController` enforces it (401/403) before the body and input validation, and a method without it is not dispatchable. Department-level checks (`DepartmentAccess`) stay in the body. Declare each input field once as an `App\Admin\ActionField` (read type, rules, messages) and pass the map to `ActionInput::validate`. The `module.action` names are listed in `tests/Unit/Platform/fixtures/actions.json` and `resources/js/lib/action-names.ts`: update both (parity tests). Every action error response comes from `App\Support\ActionErrorResponse`.
- Rich content: render, parse, excerpt and validate only through `App\Content\Content`; writers store Rich content only through `Content::forStorage` (normalised value plus `search_text`, one parse). The PHP renderer and the TS renderer (`resources/js/lib/blocks`, used by the editor canvas) must produce the same HTML: change both, and the parity fixtures in `tests/Unit/Content/fixtures`.
- Files: only through `App\Storage\Storage`; rows that own files write and remove them through `App\Storage\StoredFiles` (`save` / `delete`). A model that owns files declares them once in `fileOwnership()` (`OwnsFiles`: file columns with directory and Image variants, cascading relations, embedded keys); callers never list keys. Store bare keys.
- Stored-key references: whether a stored key is still used is decided only by `App\Storage\StoredKeyReferences` (any string column of any table). Storage cleanup and the Slide video claim both ask it; no module hard-codes another module's columns.
- Islands: `<x-island name="admin/posts/PostForm" :props="[…]" />` mounts `resources/js/components/<name>.svelte`. Props are the component's camelCase props. Public pages load only `resources/js/site.ts` (no admin bundle).
- Department field: a form's Department choice (options, value, locked, Main site allowed) comes from `DepartmentAccess::departmentField` / `createDepartmentField`; islands print it and decide nothing. Edit-form values come from `App\Admin\FormValues`; `FormValuesTest` fails when its keys differ from the island's value types.
- Uploads: a Pending upload is issued only by `PendingUploads::grant` and consumed only by `PendingUploads::claim`; the editor's `upload.ts` uses one grant → PUT (→ complete) helper.
- Admin shell: the server renders it (`x-admin.shell`, sidebar links from `App\Admin\AdminNav`) so pages paint with their sidebar; `admin/AdminShell` replaces it and adopts the content in `data-island-children`. Change the Blade and Svelte markup together; `e2e/admin-shell.spec.ts` fails when their layouts differ.
- Admin lists: index controllers declare only fields, filters and data closures; `AdminList::runList`'s `ListState` gives the sort links, reset and filter links and the Department column. Lists the Admin scope does not narrow pass `restriction: AdminList::unrestricted()`.
- Public pages are cacheable for anonymous visitors: no session cookie, no CSRF meta, no per-visitor markup in them (`App\Http\Middleware\RequestPolicy`).
- Inline scripts need `nonce="{{ Vite::cspNonce() }}"` (CSP has no `unsafe-inline` for scripts).
- Tests: PHPUnit in `tests/Unit` and `tests/Feature` (in-memory SQLite); Vitest beside the TS code (`resources/js/**/*.test.ts`); Playwright in `e2e/`.
- Shared rules exist twice where both sides need them (Block rendering and Block type names, Overlay parsing and Mobile layout for the slide designer, Org chart rules, nav tree rules, slug, public-page test): PHP under `app/`, TypeScript under `resources/js/lib`. Change both; the fixtures under `tests/Unit/**/fixtures` (e.g. `OrgChart/fixtures/org-tree.json`, `Content/fixtures/block-types.json`) fail when they disagree.
- Block types: a type is its PHP class, its `lib/blocks/block-types/<type>.ts` module (Svelte-free) and its editor entry `components/admin/editor/block-types/<type>.ts` (icon + Inspector panel), plus its name in `block-types.json`.
- Public reads: one module per page family in `app/Site` (`SiteLayout`, `Posts`, `Pages` with `PageSections`, `DepartmentPages`, `HomePage`, `Sitemap`); reads return view data and never import `Seo`; controllers assemble page SEO.
- Pages: a Page (`pages`) is an ordered list of sections (`page_sections`). Section type names and settings rules live once per side (`App\Pages\SectionTypes`, `resources/js/lib/page-sections.ts`; fixture `tests/Unit/Pages/fixtures/section-types.json`): a new type is its name there, its data in `App\Site\PageSections`, its partial `components/site/sections/<type>.blade.php` and its panel in `components/admin/pages/SectionSettings.svelte`. The partials only print. `/` and `/departments/{slug}` serve the Page that holds the role (`App\Pages\PageRoles`), else `PageSections::defaults`. A Page's address is decided only by `App\Site\Pages::address`. Every Page prints exactly one h1 (`PageSections`). `routes/pages.php` loads last; a Main site slug that an existing route owns is refused (`App\Pages\ReservedSlugs`). A carousel section's Slides are edited in its row (`components/admin/pages/CarouselPanel.svelte` mounts `CarouselDesigner` with `Slides::pageDesignerSlides`) and saved through `carousels.*`, never `pages.save`; there is no standalone Slides screen.
- Sign-in: `AuthSession::attemptSignIn` reports a failure (status + message); callers render it and never map it themselves.
- Editors: each editor's state lives in its Editing session module (`editor/session.ts`, `slide-designer-session.ts`, `page-editor-session.ts`, `org-chart-session.ts`, `nav-links-session.ts`); components render and show toasts. Undo/redo chords come from `components/admin/shared/undo-keys.ts`; the two undo engines stay separate (snapshots for the Block editor, slide designer and page editor, inverse steps with rollback for the Org chart and Navigation links).
- Public Slides: the server decides every Layer's element and Mobile layout. `Slides::findSlides` ships `stage` (`Layout::stage`) and `focus`; the Blade fallback and `site/HeroCarousel` only print them, so no Overlay or Mobile layout rule reaches `site.ts`.
- Site header menu: its markup lives in `site-header.blade.php` (server) and `NavMenu.svelte` (island); change both together, `e2e/site-header.spec.ts` fails when their layouts differ.
- PHP 8.4 is the floor (`devenv.nix`, `composer.json`): no 8.5-only features.

## Area docs

Read the doc before editing in its area.

- Editing the middleware, request policy, CSP, caching or cookies → `docs/agents/http-security.md`
- Editing public prefetch or the `sic_staff` hint → `docs/agents/navigation-prefetch.md`
- Writing tests, the action test helpers or demo data → `docs/agents/testing.md`
- Editing `.cpanel.yml`, `deploy/cpanel`, `public/.htaccess`, `public/.user.ini` or the `cPanel branch` workflow → `docs/deploy-cpanel.md`

## Layout

| Area | Code |
| --- | --- |
| Public site (queries, SEO, navigation, Downloads page) | `app/Site`, `app/Http/Controllers/Site`, `resources/views/site`, `resources/views/components/site` |
| Rich content (Block documents, Legacy Markdown) | `app/Content`, `resources/js/lib/blocks`, `resources/js/components/admin/editor` |
| Carousel, Overlay, slide designer | `app/Carousel`, `resources/js/lib/carousel-*.ts`, `resources/js/components/admin/carousels`, `resources/js/components/admin/pages/CarouselPanel.svelte` |
| Admin (scope, lists, pages, Org chart, Navigation links) | `app/Admin`, `app/Actions`, `app/Http/Controllers/Admin`, `resources/views/admin` |
| Users, Password login, rate limits, mail | `app/Auth`, `app/Http/Controllers/Auth`, `resources/views/auth`, `resources/views/settings` |
| Storage, uploads, Image variants, cleanup | `app/Storage`, `app/Http/Controllers/Storage` |
| Request policy, CSP, caching, staff hint | `app/Http/Middleware/RequestPolicy.php`, `app/Http/RequestPolicyRules.php` |
| Pages (sections, roles, page editor, cutover) | `app/Pages`, `app/Site/Pages.php`, `app/Site/PageSections.php`, `app/Actions/PagesActions.php`, `resources/views/site/pages`, `resources/views/components/site/sections`, `resources/js/components/admin/pages`, `resources/js/lib/page-*.ts` |
| Demo data and seeders | `database/seeders` |
