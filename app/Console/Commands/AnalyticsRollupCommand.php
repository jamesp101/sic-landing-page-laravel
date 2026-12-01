<?php

namespace App\Console\Commands;

use App\Telemetry\Rollup;
use Illuminate\Console\Command;

/** Rolls up the telemetry's daily totals (every un-rolled past day plus yesterday) and prunes old raw page views. */
class AnalyticsRollupCommand extends Command
{
    protected $signature = 'sic:analytics-rollup';

    protected $description = 'Roll up daily analytics totals and delete raw page views older than 90 days';

    public function handle(): int
    {
        ['rolled' => $rolled, 'pruned' => $pruned] = Rollup::run();
        $this->line('Rolled up '.count($rolled).' day(s); pruned '.$pruned.' page view(s).');

        return self::SUCCESS;
    }
}
