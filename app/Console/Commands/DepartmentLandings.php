<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Pages\LandingPages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time backfill: every Department without a landing Page gets one holding the default Department document
 * ({@see LandingPages}), so each Department page is an editable Page. Runs on every deploy after `sic:pages-cutover`
 * and does its work once: a setting records that it ran. It waits for the cutover, which copies each Department's old hero content into its landing Page and
 * skips a Department that already has one.
 */
class DepartmentLandings extends Command
{
    protected $signature = 'sic:department-landings';

    protected $description = 'Give every Department without a landing page one (does its work once, after the Pages cutover)';

    private const DONE_KEY = 'department_landings_done';

    private const CUTOVER_KEY = 'pages_cutover_done';

    public function handle(): int
    {
        if (! Schema::hasTable('pages') || ! Schema::hasColumn('pages', 'content') || ! Schema::hasColumn('departments', 'landing_page_id')) {
            $this->error('The Pages tables are missing: run `php artisan migrate` first.');

            return self::FAILURE;
        }
        if (! Setting::query()->where('key', self::CUTOVER_KEY)->exists()) {
            $this->info('Department landing pages: waiting for the Pages cutover (`php artisan sic:pages-cutover`).');

            return self::SUCCESS;
        }
        if (Setting::query()->where('key', self::DONE_KEY)->exists()) {
            $this->info('Department landing pages: already done.');

            return self::SUCCESS;
        }

        $created = DB::transaction(function (): int {
            $created = LandingPages::backfill();
            Setting::query()->updateOrCreate(['key' => self::DONE_KEY], ['value' => now()->toISOString()]);

            return $created;
        });
        $this->info("Department landing pages: {$created} created.");

        return self::SUCCESS;
    }
}
