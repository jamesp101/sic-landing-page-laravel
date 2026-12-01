<?php

namespace Tests\Feature\Telemetry;

use App\Telemetry\Report;
use App\Telemetry\Rollup;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** `App\Telemetry\Rollup` and `sic:analytics-rollup`: daily totals, idempotent re-rolls and the 90-day prune. */
class RollupTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-06-15';

    protected function setUp(): void
    {
        parent::setUp();
        // 00:30 in Manila, when the schedule runs: UTC is still on the previous day.
        Carbon::setTestNow(Carbon::parse(self::TODAY.' 00:30:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A raw page view at `$at` ('Y-m-d H:i', Manila time). */
    private function pageView(string $session, string $visitor, string $at, array $over = []): void
    {
        $instant = Carbon::parse($at, 'Asia/Manila');
        DB::table('page_views')->insert([
            'view_id' => (string) Str::uuid(),
            'visitor_id' => $visitor,
            'session_id' => $session,
            'path' => '/',
            'department_id' => null,
            'referrer_host' => null,
            'screen' => 'desktop',
            'returning' => false,
            'engaged_ms' => 0,
            'day' => $instant->format('Y-m-d'),
            'viewed_at' => $instant->copy()->utc()->format('Y-m-d H:i:s'),
            ...$over,
        ]);
    }

    /** Rollup rows of a day, keyed "department|dimension|value", counts only. */
    private function rollups(string $day): array
    {
        $rows = [];
        foreach (DB::table('analytics_daily')->where('day', $day)->get() as $row) {
            $rows[($row->department_id ?? '').'|'.$row->dimension.'|'.$row->value] = [
                (int) $row->page_views, (int) $row->visitors, (int) $row->sessions,
                (int) $row->bounces, (int) $row->returning_visitors, (int) $row->duration_ms,
            ];
        }
        ksort($rows);

        return $rows;
    }

    private function rolledDays(): array
    {
        return DB::table('analytics_daily')->distinct()->orderBy('day')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all();
    }

    private function seedYesterday(): void
    {
        // Main site: sA (new) Google on a phone, two views (the second engaged past the 30-minute cap); sB (returning) direct.
        $this->pageView('sA', 'vA', '2026-06-14 09:00', ['referrer_host' => 'www.google.com', 'screen' => 'mobile', 'engaged_ms' => 1_000]);
        $this->pageView('sA', 'vA', '2026-06-14 09:02', ['path' => '/about', 'screen' => 'desktop', 'engaged_ms' => 2_000_000]);
        $this->pageView('sB', 'vB', '2026-06-14 10:00', ['returning' => true, 'engaged_ms' => 500]);
        // Department 7: one view on a tablet.
        $this->pageView('sC', 'vC', '2026-06-14 23:59', ['path' => '/departments/cit', 'department_id' => 7, 'screen' => 'tablet']);
    }

    public function test_a_day_is_rolled_up_into_total_page_referrer_and_screen_rows(): void
    {
        $this->seedYesterday();

        Rollup::rollDay('2026-06-14');

        // [page_views, visitors, sessions, bounces, returning_visitors, duration_ms]
        $this->assertSame([
            '7|page|/departments/cit' => [1, 1, 1, 1, 0, 0],
            '7|referrer|' => [1, 1, 1, 1, 0, 0],
            '7|screen|tablet' => [1, 1, 1, 1, 0, 0],
            '7|total|' => [1, 1, 1, 1, 0, 0],
            '|page|/' => [2, 2, 2, 1, 1, 1_500],
            '|page|/about' => [1, 1, 1, 0, 0, 1_800_000],
            '|referrer|' => [1, 1, 1, 1, 1, 500],
            '|referrer|www.google.com' => [2, 1, 1, 0, 0, 1_801_000],
            '|screen|desktop' => [1, 1, 1, 1, 1, 500],
            '|screen|mobile' => [2, 1, 1, 0, 0, 1_801_000],
            '|total|' => [3, 2, 2, 1, 1, 1_801_500],
        ], $this->rollups('2026-06-14'));
    }

    public function test_run_rolls_up_past_days_but_never_today_and_is_idempotent(): void
    {
        $this->seedYesterday();
        $this->pageView('sD', 'vD', '2026-06-12 12:00');
        $this->pageView('sE', 'vE', '2026-06-15 00:10');

        $first = Rollup::run();

        $this->assertSame(['2026-06-12', '2026-06-14'], $first['rolled']);
        $this->assertSame(['2026-06-12', '2026-06-14'], $this->rolledDays());
        $this->assertSame([], $this->rollups(self::TODAY));
        $rows = DB::table('analytics_daily')->count();
        $yesterday = $this->rollups('2026-06-14');

        // A re-roll replaces rather than adds; only yesterday is rolled again.
        $this->assertSame(['2026-06-14'], Rollup::run()['rolled']);
        $this->assertSame($rows, DB::table('analytics_daily')->count());
        $this->assertSame($yesterday, $this->rollups('2026-06-14'));
    }

    public function test_yesterday_is_always_re_rolled_and_older_rolled_days_are_kept(): void
    {
        $this->seedYesterday();
        $this->pageView('sD', 'vD', '2026-06-12 12:00');
        Rollup::run();
        $older = $this->rollups('2026-06-12');

        // Late views (an engage after midnight, a view that arrived late) on both days.
        $this->pageView('sF', 'vF', '2026-06-14 22:00');
        $this->pageView('sG', 'vG', '2026-06-12 22:00');
        Rollup::run();

        $this->assertSame([4, 3, 3, 2, 1, 1_801_500], $this->rollups('2026-06-14')['|total|']);
        $this->assertSame($older, $this->rollups('2026-06-12'));
    }

    public function test_yesterday_without_views_rolls_up_to_nothing(): void
    {
        $this->assertSame(['rolled' => ['2026-06-14'], 'pruned' => 0], Rollup::run());
        $this->assertSame(0, DB::table('analytics_daily')->count());
    }

    public function test_the_prune_deletes_only_rolled_up_raw_days_older_than_ninety_days(): void
    {
        // The cut-off is 2026-03-17 (90 days before today): that day is kept, older ones go once rolled up.
        $this->pageView('a', 'a', '2026-03-15 12:00');
        $this->pageView('b', 'b', '2026-03-16 12:00');
        $this->pageView('b', 'b', '2026-03-16 12:01');
        $this->pageView('c', 'c', '2026-03-17 12:00');
        $this->pageView('d', 'd', '2026-06-01 12:00');
        Rollup::rollDay('2026-03-16');
        Rollup::rollDay('2026-03-17');
        Rollup::rollDay('2026-06-01');

        $this->assertSame(2, Rollup::prune());

        $this->assertSame(['2026-03-15', '2026-03-17', '2026-06-01'], DB::table('page_views')->orderBy('day')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all());
        $this->assertSame(['2026-03-16', '2026-03-17', '2026-06-01'], $this->rolledDays());
    }

    public function test_the_command_rolls_up_then_prunes(): void
    {
        $this->pageView('a', 'a', '2026-03-10 12:00');
        $this->pageView('b', 'b', '2026-06-14 12:00');

        $this->artisan('sic:analytics-rollup')
            ->expectsOutput('Rolled up 2 day(s); pruned 1 page view(s).')
            ->assertSuccessful();

        $this->assertSame(['2026-06-14'], DB::table('page_views')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all());
        $this->assertSame(['2026-03-10', '2026-06-14'], $this->rolledDays());
    }

    public function test_the_report_is_the_same_before_and_after_the_prune(): void
    {
        // One session per visitor per day, so daily sums of distinct counts are exact.
        foreach (['2026-01-05', '2026-02-20', '2026-03-10', '2026-03-16', '2026-04-01', '2026-06-14'] as $i => $day) {
            $this->pageView("s{$i}", "v{$i}", "{$day} 08:00", ['referrer_host' => $i % 2 ? 'www.google.com' : null, 'screen' => 'mobile', 'engaged_ms' => 1_000 * ($i + 1)]);
            $this->pageView("s{$i}", "v{$i}", "{$day} 08:05", ['path' => "/p{$i}", 'returning' => $i > 2, 'engaged_ms' => 3_000_000]);
            $this->pageView("t{$i}", "w{$i}", "{$day} 20:00", ['department_id' => 7, 'path' => '/departments/cit']);
        }
        $where = [
            'all' => static function ($q): void {},
            'main' => static fn ($q) => $q->whereNull('department_id'),
            'department' => static fn ($q) => $q->where('department_id', 7),
        ];
        $before = array_map(fn ($w) => Report::forRange($w, '12m'), $where);
        $this->assertNull($before['all']['approximateBefore']);

        Rollup::run();
        $this->assertSame(['2026-04-01', '2026-06-14'], DB::table('page_views')->distinct()->orderBy('day')->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all());

        foreach ($where as $name => $w) {
            $after = Report::forRange($w, '12m');
            $this->assertSame('2026-04-01', $after['approximateBefore'], $name);
            unset($after['approximateBefore'], $before[$name]['approximateBefore']);
            $this->assertSame($before[$name], $after, $name);
        }
    }

    public function test_the_command_is_scheduled_daily_after_midnight_in_manila(): void
    {
        $this->app->make(Kernel::class)->bootstrap();
        $events = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            fn (Event $event) => str_contains((string) $event->command, 'sic:analytics-rollup'),
        ));

        $this->assertCount(1, $events);
        $this->assertSame('30 0 * * *', $events[0]->expression);
        $this->assertSame('Asia/Manila', $events[0]->timezone);
    }
}
