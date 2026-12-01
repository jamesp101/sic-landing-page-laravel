<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Pages\ContactPage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the Main site's Contact Page at `/contact` ({@see ContactPage}) once, after `sic:pages-cutover`. It records
 * `contact_page_done`, so a Contact Page an editor deletes later is not created again; a Page already at `/contact`
 * is kept.
 */
class ContactPageCommand extends Command
{
    protected $signature = 'sic:contact-page';

    protected $description = 'Create the Contact Page at /contact once';

    private const CUTOVER_KEY = 'pages_cutover_done';

    private const DONE_KEY = 'contact_page_done';

    public function handle(): int
    {
        if (! Schema::hasTable('pages') || ! Schema::hasColumn('pages', 'content') || ! Schema::hasTable('settings')) {
            $this->error('The Pages tables are missing: run `php artisan migrate` first.');

            return self::FAILURE;
        }
        if (! Setting::query()->where('key', self::CUTOVER_KEY)->exists()) {
            $this->info('Contact page: waiting for the Pages cutover (`php artisan sic:pages-cutover`).');

            return self::SUCCESS;
        }
        if (Setting::query()->where('key', self::DONE_KEY)->exists()) {
            $this->info('Contact page: already done.');

            return self::SUCCESS;
        }

        $page = DB::transaction(function () {
            $page = ContactPage::create();
            Setting::query()->updateOrCreate(['key' => self::DONE_KEY], ['value' => now()->toISOString()]);

            return $page;
        });
        $this->info($page !== null ? 'Contact page: created.' : 'Contact page: kept (a page already uses /contact).');

        return self::SUCCESS;
    }
}
