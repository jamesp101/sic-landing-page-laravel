<?php

namespace Tests\Feature\Telemetry;

use App\Telemetry\Report;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** `App\Telemetry\Report` against hand-computed expectations (see the telemetry contract's metric definitions). */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    /** Today in Manila is 2026-06-15 while UTC is still on 2026-06-14. */
    private const TODAY = '2026-06-15';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse(self::TODAY.' 07:00:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A raw page view at `$at` ('Y-m-d H:i', Manila time); `day` is its Manila date, `viewed_at` its UTC instant. */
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

    private function rollupRow(string $day, string $dimension, string $value, array $counts, ?int $department = null): void
    {
        DB::table('analytics_daily')->insert([
            'day' => $day, 'department_id' => $department, 'dimension' => $dimension, 'value' => $value,
            'page_views' => 0, 'visitors' => 0, 'sessions' => 0, 'bounces' => 0, 'returning_visitors' => 0, 'duration_ms' => 0,
            ...$counts,
        ]);
    }

    private static function all(): Closure
    {
        return static function ($q): void {};
    }

    private static function main(): Closure
    {
        return static fn ($q) => $q->whereNull('department_id');
    }

    private static function department(int $id): Closure
    {
        return static fn ($q) => $q->where('department_id', $id);
    }

    private static function zeroTotals(): array
    {
        return ['pageViews' => 0, 'visitors' => 0, 'sessions' => 0, 'bounceRate' => null, 'avgSessionMs' => null, 'returningVisitors' => 0, 'newVisitors' => 0];
    }

    /** The week used by most tests (range 7d: 2026-06-09..2026-06-15, previous 2026-06-02..2026-06-08). */
    private function seedWeek(): void
    {
        // s1: v1 new, two views; entry from Google on a phone (the second view's referrer and screen do not count).
        $this->pageView('s1', 'v1', '2026-06-15 09:00', ['path' => '/', 'referrer_host' => 'www.google.com', 'screen' => 'mobile', 'engaged_ms' => 10_000]);
        $this->pageView('s1', 'v1', '2026-06-15 09:05', ['path' => '/posts/a', 'referrer_host' => 'other.example', 'screen' => 'desktop', 'engaged_ms' => 20_000]);
        // s2: v2 returning, one view, engaged 1 h (capped at 30 min).
        $this->pageView('s2', 'v2', '2026-06-14 10:00', ['returning' => true, 'engaged_ms' => 3_600_000]);
        // s3: v1 again, now returning; 00:10 Manila is still 2026-06-08 in UTC but belongs to 2026-06-09.
        $this->pageView('s3', 'v1', '2026-06-09 00:10', ['path' => '/about', 'referrer_host' => 'facebook.com', 'screen' => 'tablet', 'returning' => true, 'engaged_ms' => 5_000]);
        // s4: v3 new, three views.
        $this->pageView('s4', 'v3', '2026-06-15 11:00', ['engaged_ms' => 0]);
        $this->pageView('s4', 'v3', '2026-06-15 11:01', ['engaged_ms' => 1_000, 'referrer_host' => 'bing.com']);
        $this->pageView('s4', 'v3', '2026-06-15 11:02', ['path' => '/about', 'engaged_ms' => 2_000]);
        // s5: previous period, last minute of 2026-06-08 in Manila.
        $this->pageView('s5', 'v4', '2026-06-08 23:30');
        // s6: before both periods.
        $this->pageView('s6', 'v5', '2026-06-01 12:00');
    }

    public function test_the_totals_follow_the_metric_definitions(): void
    {
        $this->seedWeek();

        $report = Report::forRange(self::all(), '7d');

        $this->assertSame('2026-06-09', $report['from']);
        $this->assertSame(self::TODAY, $report['to']);
        $this->assertNull($report['approximateBefore']);
        $this->assertSame([
            'pageViews' => 7,
            'visitors' => 3,
            'sessions' => 4,
            // s2 and s3 have one view each.
            'bounceRate' => 0.5,
            // (30_000 + 1_800_000 + 5_000 + 3_000) / 4
            'avgSessionMs' => 459_500,
            // v1 (in s3) and v2.
            'returningVisitors' => 2,
            'newVisitors' => 1,
        ], $report['totals']);
    }

    public function test_the_previous_period_is_the_same_length_just_before_the_range(): void
    {
        $this->seedWeek();

        $report = Report::forRange(self::all(), '7d');

        $this->assertSame([
            'pageViews' => 1, 'visitors' => 1, 'sessions' => 1, 'bounceRate' => 1.0, 'avgSessionMs' => 0,
            'returningVisitors' => 0, 'newVisitors' => 1,
        ], $report['previous']);

        // A view on 2026-06-02 is the first day of the previous 7 days; 2026-06-01 is not.
        $this->pageView('s7', 'v6', '2026-06-02 08:00');
        $this->assertSame(2, Report::forRange(self::all(), '7d')['previous']['pageViews']);
    }

    public function test_the_daily_series_has_one_entry_per_day_oldest_first_with_zero_days(): void
    {
        $this->seedWeek();

        $daily = Report::forRange(self::all(), '7d')['daily'];

        $zero = fn (string $date) => ['date' => $date, 'pageViews' => 0, 'visitors' => 0, 'sessions' => 0, 'bounceRate' => null, 'avgSessionMs' => null, 'returningVisitors' => 0];
        $this->assertSame([
            ['date' => '2026-06-09', 'pageViews' => 1, 'visitors' => 1, 'sessions' => 1, 'bounceRate' => 1.0, 'avgSessionMs' => 5_000, 'returningVisitors' => 1],
            $zero('2026-06-10'),
            $zero('2026-06-11'),
            $zero('2026-06-12'),
            $zero('2026-06-13'),
            ['date' => '2026-06-14', 'pageViews' => 1, 'visitors' => 1, 'sessions' => 1, 'bounceRate' => 1.0, 'avgSessionMs' => 1_800_000, 'returningVisitors' => 1],
            // s1 (30_000) and s4 (3_000), neither a bounce.
            ['date' => '2026-06-15', 'pageViews' => 5, 'visitors' => 2, 'sessions' => 2, 'bounceRate' => 0.0, 'avgSessionMs' => 16_500, 'returningVisitors' => 0],
        ], $daily);
    }

    public function test_the_breakdowns_count_pages_by_views_and_referrers_and_screens_by_the_entry_view(): void
    {
        $this->seedWeek();

        $report = Report::forRange(self::all(), '7d');

        $this->assertSame([
            ['path' => '/', 'pageViews' => 4, 'visitors' => 3],
            ['path' => '/about', 'pageViews' => 2, 'visitors' => 2],
            ['path' => '/posts/a', 'pageViews' => 1, 'visitors' => 1],
        ], $report['topPages']);
        $this->assertSame([
            ['host' => null, 'sessions' => 2],
            ['host' => 'facebook.com', 'sessions' => 1],
            ['host' => 'www.google.com', 'sessions' => 1],
        ], $report['referrers']);
        $this->assertSame([
            ['screen' => 'desktop', 'sessions' => 2],
            ['screen' => 'tablet', 'sessions' => 1],
            ['screen' => 'mobile', 'sessions' => 1],
        ], $report['screens']);
    }

    public function test_the_entry_view_is_the_earliest_even_when_inserted_later(): void
    {
        $this->pageView('s1', 'v1', '2026-06-15 09:05', ['referrer_host' => null, 'screen' => 'desktop']);
        $this->pageView('s1', 'v1', '2026-06-15 09:00', ['referrer_host' => 'www.google.com', 'screen' => 'mobile']);

        $report = Report::forRange(self::all(), '7d');

        $this->assertSame([['host' => 'www.google.com', 'sessions' => 1]], $report['referrers']);
        $this->assertSame([
            ['screen' => 'desktop', 'sessions' => 0],
            ['screen' => 'tablet', 'sessions' => 0],
            ['screen' => 'mobile', 'sessions' => 1],
        ], $report['screens']);
    }

    public function test_top_pages_keeps_the_ten_most_viewed_and_referrers_the_eight_most_used(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            for ($n = 0; $n < $i; $n++) {
                $this->pageView("p{$i}-{$n}", "v{$i}-{$n}", '2026-06-15 08:00', ['path' => "/page-{$i}", 'referrer_host' => "ref-{$i}.example"]);
            }
        }

        $report = Report::forRange(self::all(), '7d');

        $this->assertSame(array_map(fn (int $i) => ['path' => "/page-{$i}", 'pageViews' => $i, 'visitors' => $i], range(12, 3)), $report['topPages']);
        $this->assertSame(array_map(fn (int $i) => ['host' => "ref-{$i}.example", 'sessions' => $i], range(12, 5)), $report['referrers']);
    }

    public function test_an_empty_range_has_null_rates_and_all_three_screens(): void
    {
        $report = Report::forRange(self::all(), '7d');

        $this->assertSame(self::zeroTotals(), $report['totals']);
        $this->assertSame(self::zeroTotals(), $report['previous']);
        $this->assertCount(7, $report['daily']);
        $this->assertSame([], $report['topPages']);
        $this->assertSame([], $report['referrers']);
        $this->assertSame([
            ['screen' => 'desktop', 'sessions' => 0],
            ['screen' => 'tablet', 'sessions' => 0],
            ['screen' => 'mobile', 'sessions' => 0],
        ], $report['screens']);
        $this->assertNull($report['approximateBefore']);
    }

    public function test_the_scope_narrows_every_count(): void
    {
        // Main site: one session of two views.
        $this->pageView('m1', 'shared', '2026-06-15 08:00', ['path' => '/']);
        $this->pageView('m1', 'shared', '2026-06-15 08:01', ['path' => '/about']);
        // Department 7: the same visitor, one session of one view; another visitor, two views.
        $this->pageView('d1', 'shared', '2026-06-15 09:00', ['path' => '/departments/cit', 'department_id' => 7, 'referrer_host' => 'cit.example', 'screen' => 'mobile', 'returning' => true]);
        $this->pageView('d2', 'other', '2026-06-15 09:00', ['path' => '/departments/cit', 'department_id' => 7, 'screen' => 'tablet']);
        $this->pageView('d2', 'other', '2026-06-15 09:01', ['path' => '/departments/cit/about', 'department_id' => 7]);
        // Department 9: one view.
        $this->pageView('e1', 'third', '2026-06-15 10:00', ['path' => '/departments/cba', 'department_id' => 9]);

        $main = Report::forRange(self::main(), '7d');
        $this->assertSame(['pageViews' => 2, 'visitors' => 1, 'sessions' => 1, 'bounceRate' => 0.0, 'avgSessionMs' => 0, 'returningVisitors' => 0, 'newVisitors' => 1], $main['totals']);
        $this->assertSame(['/', '/about'], array_column($main['topPages'], 'path'));

        $department = Report::forRange(self::department(7), '7d');
        $this->assertSame(['pageViews' => 3, 'visitors' => 2, 'sessions' => 2, 'bounceRate' => 0.5, 'avgSessionMs' => 0, 'returningVisitors' => 1, 'newVisitors' => 1], $department['totals']);
        $this->assertSame(['/departments/cit', '/departments/cit/about'], array_column($department['topPages'], 'path'));
        $this->assertSame([['host' => null, 'sessions' => 1], ['host' => 'cit.example', 'sessions' => 1]], $department['referrers']);
        $this->assertSame([0, 1, 1], array_column($department['screens'], 'sessions'));
        $this->assertSame(3, $department['daily'][6]['pageViews']);

        $whole = Report::forRange(self::all(), '7d');
        $this->assertSame(['pageViews' => 6, 'visitors' => 3, 'sessions' => 4, 'bounceRate' => 0.5, 'avgSessionMs' => 0, 'returningVisitors' => 1, 'newVisitors' => 2], $whole['totals']);
    }

    public function test_each_range_ends_today_and_an_unknown_range_is_thirty_days(): void
    {
        // Each range's first day and the day before it.
        foreach (['2026-06-09', '2026-06-08', '2026-05-17', '2026-05-16', '2026-03-18', '2026-03-17', '2025-06-16', '2025-06-15'] as $i => $day) {
            $this->pageView("s{$i}", "v{$i}", "{$day} 12:00");
        }

        $expect = [
            '7d' => ['2026-06-09', 7, 1],
            '30d' => ['2026-05-17', 30, 3],
            '90d' => ['2026-03-18', 90, 5],
            '12m' => ['2025-06-16', 365, 7],
            'bogus' => ['2026-05-17', 30, 3],
            '' => ['2026-05-17', 30, 3],
        ];
        foreach ($expect as $range => [$from, $days, $views]) {
            $report = Report::forRange(self::all(), $range);
            $this->assertSame($from, $report['from'], $range);
            $this->assertSame(self::TODAY, $report['to'], $range);
            $this->assertCount($days, $report['daily'], $range);
            $this->assertSame($from, $report['daily'][0]['date'], $range);
            $this->assertSame(self::TODAY, $report['daily'][$days - 1]['date'], $range);
            $this->assertSame($views, $report['totals']['pageViews'], $range);
        }

        $this->assertSame('30d', Report::parseRange('bogus'));
        $this->assertSame('30d', Report::parseRange(['7d']));
        $this->assertSame('30d', Report::parseRange(null));
        $this->assertSame('12m', Report::parseRange('12m'));
        $this->assertSame([
            ['value' => '7d', 'label' => 'Last 7 days'],
            ['value' => '30d', 'label' => 'Last 30 days'],
            ['value' => '90d', 'label' => 'Last 90 days'],
            ['value' => '12m', 'label' => 'Last 12 months'],
        ], Report::ranges());
    }

    public function test_a_range_mixing_rollup_days_and_raw_days_adds_them_up(): void
    {
        // 90d = 2026-03-18..2026-06-15. Raw views start on 2026-03-20; 2026-03-18 and -19 exist only as rollups.
        $this->pageView('r1', 'v1', '2026-03-20 08:00', ['path' => '/', 'referrer_host' => 'www.google.com', 'screen' => 'mobile', 'engaged_ms' => 4_000]);
        $this->pageView('r1', 'v1', '2026-03-20 08:05', ['path' => '/about', 'engaged_ms' => 6_000]);
        $this->pageView('r2', 'v2', '2026-06-15 08:00', ['path' => '/', 'returning' => true, 'engaged_ms' => 2_000]);

        foreach (['2026-03-18', '2026-03-19'] as $day) {
            $this->rollupRow($day, 'total', '', ['page_views' => 3, 'visitors' => 2, 'sessions' => 2, 'bounces' => 1, 'returning_visitors' => 1, 'duration_ms' => 8_000]);
            $this->rollupRow($day, 'page', '/', ['page_views' => 2, 'visitors' => 2, 'sessions' => 2]);
            $this->rollupRow($day, 'page', '/news', ['page_views' => 1, 'visitors' => 1, 'sessions' => 1]);
            $this->rollupRow($day, 'referrer', '', ['sessions' => 1]);
            $this->rollupRow($day, 'referrer', 'www.google.com', ['sessions' => 1]);
            $this->rollupRow($day, 'screen', 'desktop', ['sessions' => 2]);
        }
        // A Department's rollup is outside the Main site scope.
        $this->rollupRow('2026-03-18', 'total', '', ['page_views' => 50, 'visitors' => 50, 'sessions' => 50], 7);
        // A raw day's rollup is ignored: the raw rows are read.
        $this->rollupRow('2026-03-20', 'total', '', ['page_views' => 100, 'visitors' => 100, 'sessions' => 100]);
        // The previous period (2025-12-18..2026-03-17) comes from rollups only.
        $this->rollupRow('2026-03-17', 'total', '', ['page_views' => 4, 'visitors' => 3, 'sessions' => 2, 'bounces' => 2, 'returning_visitors' => 0, 'duration_ms' => 1_000]);

        $report = Report::forRange(self::main(), '90d');

        $this->assertSame('2026-03-20', $report['approximateBefore']);
        $this->assertSame([
            'pageViews' => 3 + 3 + 3,
            'visitors' => 2 + 2 + 2,
            'sessions' => 2 + 2 + 2,
            // 1 + 1 rolled-up bounces + r2.
            'bounceRate' => 3 / 6,
            // (8_000 + 8_000 + 10_000 + 2_000) / 6
            'avgSessionMs' => 4_667,
            'returningVisitors' => 1 + 1 + 1,
            'newVisitors' => 3,
        ], $report['totals']);
        $this->assertSame(['pageViews' => 4, 'visitors' => 3, 'sessions' => 2, 'bounceRate' => 1.0, 'avgSessionMs' => 500, 'returningVisitors' => 0, 'newVisitors' => 3], $report['previous']);
        $this->assertSame(
            ['date' => '2026-03-18', 'pageViews' => 3, 'visitors' => 2, 'sessions' => 2, 'bounceRate' => 0.5, 'avgSessionMs' => 4_000, 'returningVisitors' => 1],
            $report['daily'][0],
        );
        $this->assertSame(
            ['date' => '2026-03-20', 'pageViews' => 2, 'visitors' => 1, 'sessions' => 1, 'bounceRate' => 0.0, 'avgSessionMs' => 10_000, 'returningVisitors' => 0],
            $report['daily'][2],
        );
        $this->assertSame(array_sum(array_column($report['daily'], 'pageViews')), $report['totals']['pageViews']);
        $this->assertSame([
            ['path' => '/', 'pageViews' => 6, 'visitors' => 6],
            ['path' => '/news', 'pageViews' => 2, 'visitors' => 2],
            ['path' => '/about', 'pageViews' => 1, 'visitors' => 1],
        ], $report['topPages']);
        $this->assertSame([
            // A tie lists direct first, then by host.
            ['host' => null, 'sessions' => 3],
            ['host' => 'www.google.com', 'sessions' => 3],
        ], $report['referrers']);
        $this->assertSame([
            ['screen' => 'desktop', 'sessions' => 5],
            ['screen' => 'tablet', 'sessions' => 0],
            ['screen' => 'mobile', 'sessions' => 1],
        ], $report['screens']);

        // A range wholly inside the raw days is exact.
        $this->assertNull(Report::forRange(self::main(), '7d')['approximateBefore']);
    }
}
