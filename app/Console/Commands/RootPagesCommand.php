<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Pages\LandingPages;
use App\Pages\RootPages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every scope its root page ({@see RootPages}): the Main site a Home Page and every Department a landing Page,
 * where one is missing. Runs on every deploy after `sic:pages-cutover`, which fills them from the old hero content
 * first; once every scope has one it changes nothing.
 */
class RootPagesCommand extends Command
{
    protected $signature = 'sic:root-pages';

    protected $description = 'Give the Main site and every Department its root page where one is missing';

    private const CUTOVER_KEY = 'pages_cutover_done';

    public function handle(): int
    {
        if (! Schema::hasTable('pages') || ! Schema::hasColumn('pages', 'content') || ! Schema::hasColumn('departments', 'landing_page_id')) {
            $this->error('The Pages tables are missing: run `php artisan migrate` first.');

            return self::FAILURE;
        }
        if (! Setting::query()->where('key', self::CUTOVER_KEY)->exists()) {
            $this->info('Root pages: waiting for the Pages cutover (`php artisan sic:pages-cutover`).');

            return self::SUCCESS;
        }

        [$home, $landings] = DB::transaction(fn (): array => [RootPages::ensureHome() !== null, LandingPages::backfill()]);
        $this->info(sprintf('Root pages: home page %s, %d department page(s) created.', $home ? 'created' : 'kept', $landings));

        return self::SUCCESS;
    }
}
