<?php

namespace App\Console\Commands;

use App\Pages\RootPages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every scope its root page ({@see RootPages::ensure()}): the Main site a Home Page and every Department a
 * landing Page, where one is missing, running the Pages cutover first if it never ran. Runs on every deploy; once every
 * scope has one it changes nothing.
 */
class RootPagesCommand extends Command
{
    protected $signature = 'sic:root-pages';

    protected $description = 'Give the Main site and every Department its root page where one is missing';

    public function handle(): int
    {
        if (! Schema::hasTable('pages') || ! Schema::hasColumn('pages', 'content') || ! Schema::hasColumn('departments', 'landing_page_id')) {
            $this->error('The Pages tables are missing: run `php artisan migrate` first.');

            return self::FAILURE;
        }

        $made = RootPages::ensure();
        $this->info(sprintf(
            'Root pages: home page %s, %d department page(s) created%s.',
            $made['home'] ? 'created' : 'kept',
            $made['landings'],
            $made['cutover'] ? ' (after the Pages cutover)' : '',
        ));

        return self::SUCCESS;
    }
}
