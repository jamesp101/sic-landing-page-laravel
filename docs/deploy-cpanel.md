# Deploying on cPanel

The application is checked out outside the web root. Each deployment copies the contents of `public/` into the document root (`public_html`) and writes an `index.php` there that points back at the checkout (`deploy/cpanel/deploy.sh`, run by `.cpanel.yml`).

## Requirements

- PHP 8.4 or newer for the domain (MultiPHP Manager), with `intl`, `gd`, `pdo_mysql`, `mbstring`, `fileinfo` and, if the host offers it, `imagick` (without it an animated GIF upload becomes a still WebP).
- A MySQL or MariaDB database and user (MySQL Databases).
- Terminal or SSH access, and Composer (present on most cPanel hosts).
- Apache or LiteSpeed with `mod_rewrite` (`.htaccess`).

cPanel has no Node, so the built assets come with the code: the GitHub workflow `cPanel branch` publishes every push to the main branch, plus `public/build`, as the branch `cpanel`. Deploy that branch. The branch only moves forward (each build commit has the previous one as a parent), because cPanel pulls with `--ff-only`.

## First deployment

1. **Clone**: Git Version Control → Create. Clone URL of the repository, repository path `repositories/sic` (anywhere outside `public_html`), then Manage → check out the branch `cpanel`.
2. **Configure**: in the Terminal:

    ```sh
    cd ~/repositories/sic
    cp .env.example .env
    ```

    Edit `.env`:

    | Key                                                                       | Value                                                                                                                                                                                                                                |
    | ------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
    | `APP_ENV`, `APP_DEBUG`                                                    | `production`, `false`                                                                                                                                                                                                                |
    | `APP_URL`                                                                 | the public origin, e.g. `https://www.sic.edu.ph`                                                                                                                                                                                     |
    | `DB_CONNECTION`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`   | `mariadb` (or `mysql`), `localhost`, and the database and user created in cPanel                                                                                                                                                     |
    | `SESSION_SECURE_COOKIE`                                                   | `true`                                                                                                                                                                                                                               |
    | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | `smtp` and an Email Account of the domain                                                                                                                                                                                            |
    | `UPLOAD_DIR`                                                              | an absolute directory outside the checkout and outside `public_html`, e.g. `/home/USER/sic-uploads` (create it); it survives redeployments and belongs in the backup                                                                 |
    | `SEED_SUPERADMIN_PASSWORD`, `SEED_DEPARTMENT_PASSWORD`                    | remove both lines                                                                                                                                                                                                                    |
    | `ADMIN_EMAIL`, `ADMIN_NAME`, `ADMIN_PASSWORD`                             | the initial Superadmin (password of 12 characters or more); the deploy creates it while no Superadmin exists. Remove `ADMIN_PASSWORD` after the first deploy. Leave all three out when the database is adopted from the earlier site |

3. **Deploy**: Git Version Control → Manage → Pull or Deploy → Deploy HEAD Commit (or `bash deploy/cpanel/deploy.sh` in the Terminal). The script installs the PHP packages, generates `APP_KEY` if it is empty, publishes the web root, migrates the database, moves the old hero content into Pages (once: `php artisan sic:pages-cutover`; later deploys find it done), gives every Department without a landing page one (once: `php artisan sic:department-landings`), gives the Main site a Home page and every Department a landing page wherever one is missing (every deploy: `php artisan sic:root-pages`), creates the Contact page at `/contact` as an ordinary editable Page (once: `php artisan sic:contact-page`), turns the sections of every Page into its Block document (once: `php artisan sic:page-documents`), creates the initial Superadmin from `ADMIN_*` while none exists, and caches the configuration.
4. **First Superadmin**: created by the deploy from `ADMIN_*`. Without those keys the deploy prints a warning instead; then run `php artisan sic:create-admin` in the Terminal (use the PHP 8.4 binary, see below). Not needed when the database is adopted from the earlier site: its Users keep their passwords.
5. **Cron**: Cron Jobs → every minute:

    ```sh
    /opt/cpanel/ea-php84/root/usr/bin/php /home/USER/repositories/sic/artisan schedule:run >/dev/null 2>&1
    ```

    It runs the daily storage cleanup.

6. **HTTPS**: issue the certificate (SSL/TLS Status) and switch on Force HTTPS Redirect for the domain (Domains).

## Pages cutover

- Back up the database before the first deploy that carries the Pages feature. The cutover empties the old Welcome hero, Hero section and Department hero values after copying them; restoring the backup is the only way back.
- The deploy runs it right after the migrations, while the site is in maintenance mode. If it fails, the deploy stops and the site comes back up showing the default layouts (no hero content) until `php artisan sic:pages-cutover` succeeds; nothing has been emptied, because the command works in one transaction.
- It does its work once. `php artisan sic:pages-cutover --force` runs it again for the home page and the Departments that have no page yet (a Department restored or imported afterwards). It never touches a scope that already has its Page, and warns when such a scope still holds old content.
- Right after it, the deploy runs `php artisan sic:department-landings`: once, every Department that still has no landing page gets one with the default parts (Carousel, Banner, Org chart, Posts), so it prints the same as before and can be edited. It does nothing until the cutover has run, and later deploys find it done. A Department created in the admin gets its landing page when it is created.
- Then the deploy runs `php artisan sic:page-documents`: once, every Page that has no document yet gets one made from its sections, in their order, so it prints the same as before (two Rich content sections in a row now share one frame). A Page that already holds a document (saved in the page editor) is never touched, and the command warns when such a Page still has sections that are switched on. Switched-off sections are left out of the document; their rows stay in `page_sections`, and the summary line counts them. A Page whose converted document is not valid is skipped with a warning naming it: it shows an empty page (its title as a hidden heading only) until its content is rebuilt by hand in the page editor; its sections stay in `page_sections` but can no longer be shown or edited. Later deploys find the command done; `php artisan sic:page-documents --force` runs it again for the Pages that still have no document.
- Before deploying the release that removes the old section editor, run `php artisan sic:page-documents` on the release before it (or check the deploy log) and make sure its summary line reports `0 page(s) skipped`. From that release on, a skipped Page shows empty and its sections can no longer be edited, so fix every skipped Page in the page editor first.

## Later deployments

Automatic (recommended): once set up, every push to the main branch builds the assets, publishes the `cpanel` branch, and has cPanel pull and deploy it. The `deploy` job of the `cPanel branch` workflow shows the result and the deployment log; it fails when the pull or `deploy.sh` fails.

1. cPanel → Manage API Tokens → Create: a name such as `github-deploy`, no expiry (or note the date to renew it). Copy the token.
2. GitHub → the repository → Settings → Secrets and variables → Actions:

    | Kind     | Name                | Value                                                                                                         |
    | -------- | ------------------- | ------------------------------------------------------------------------------------------------------------- |
    | Secret   | `CPANEL_TOKEN`      | the token                                                                                                     |
    | Variable | `CPANEL_HOST`       | the host name of the cPanel login (the part before `:2083`), e.g. the domain or the server name GoDaddy shows |
    | Variable | `CPANEL_USER`       | the cPanel account name, e.g. `sicedu`                                                                        |
    | Variable | `CPANEL_REPOSITORY` | only when the repository path is not `/home/CPANEL_USER/repositories/sic`                                     |

3. Run the workflow once (Actions → cPanel branch → Run workflow) and check that the `deploy` job is green.

Without `CPANEL_HOST` the `deploy` job is skipped and deployments stay manual. If the pull reports that the checkout on the host stopped at another commit (its history diverged, e.g. a checkout from before the branch moved forward only), reset it once in the Terminal: `cd ~/repositories/sic && git fetch origin && git reset --hard origin/cpanel`.

Manual: Git Version Control → Manage → Pull or Deploy → Update from Remote, then Deploy HEAD Commit.

Either way the site answers 503 for the few seconds the script runs. A failed run leaves the site in maintenance mode only if `artisan up` itself fails; run `php artisan up` once the cause is fixed.

## The web root's `.htaccess`

The script writes the rules of `public/.htaccess` between `# BEGIN sic` and `# END sic` at the top of the document root's `.htaccess` and replaces only that section on later deployments. Everything else in the file stays, including the `cPanel-generated handler` block that MultiPHP Manager writes to select the domain's PHP version. Change the site's rules in `public/.htaccess`, never inside the section. Rules left by an earlier site in that file (for example WordPress rewrites) are kept too: remove them by hand before the first deployment.

## Settings of the deploy script

Set them in the shell that runs the script, or as `export` lines before the task in `.cpanel.yml`.

| Variable          | Default                                                  | Use it when                                                             |
| ----------------- | -------------------------------------------------------- | ----------------------------------------------------------------------- |
| `CPANEL_DOCROOT`  | `$HOME/public_html`                                      | the site is an addon domain or subdomain with its own document root     |
| `CPANEL_PHP`      | newest of `/opt/cpanel/ea-php85`, `ea-php84`, else `php` | the host keeps PHP elsewhere (CloudLinux: `/opt/alt/php84/usr/bin/php`) |
| `CPANEL_COMPOSER` | `composer`                                               | Composer is missing: download `composer.phar` and point this at it      |

The account's plain `php` is often an older version than the domain's. Use the same binary as the script for `artisan` commands, e.g. `/opt/cpanel/ea-php84/root/usr/bin/php artisan …`.

## Limits of shared hosting

- **PHP limits**: `public/.user.ini` (copied into the web root) raises the upload, POST and memory limits. Values set in MultiPHP INI Editor win; keep `upload_max_filesize` ≥ 24M, `post_max_size` ≥ 26M, `memory_limit` ≥ 512M.
- **Videos**: an uploaded video (up to 100 MB) is one request body. If the host caps request bodies lower (`LimitRequestBody`, a ModSecurity rule, a proxy in front), large videos fail with 413; ask the host to raise the cap for `/api/admin/uploads/video`, use a YouTube link for the Slide, or store uploads on S3 (`STORAGE_DRIVER=s3`), where the browser uploads straight to the bucket.
- **Client IP**: rate limits count per client IP. Behind Cloudflare or another proxy set `TRUSTED_PROXIES` in `.env`; on plain cPanel leave it empty.
- **After editing `.env`** run `php artisan optimize` again (the configuration is cached).
