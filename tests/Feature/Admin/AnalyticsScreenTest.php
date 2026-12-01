<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The Analytics screen (`GET /admin/analytics`): access, Admin scope, range and the island's props (`types.ts`). */
class AnalyticsScreenTest extends TestCase
{
    use RefreshDatabase;

    private const ISLAND = 'admin/analytics/AnalyticsDashboard';

    private Department $cit;

    private Department $cba;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15 07:00:00', 'Asia/Manila'));
        $this->cit = Department::query()->create(['name' => 'College of IT', 'slug' => 'cit']);
        $this->cba = Department::query()->create(['name' => 'College of Business', 'slug' => 'cba']);

        // Main site: 1 view; CIT: 2 views; CBA: 3 views (all today).
        $this->pageView(null, 1);
        $this->pageView($this->cit->id, 2);
        $this->pageView($this->cba->id, 3);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pageView(?int $department, int $count, string $day = '2026-06-15'): void
    {
        $session = (string) Str::uuid();
        for ($i = 0; $i < $count; $i++) {
            DB::table('page_views')->insert([
                'view_id' => (string) Str::uuid(), 'visitor_id' => $session, 'session_id' => $session, 'path' => '/',
                'department_id' => $department, 'referrer_host' => null, 'screen' => 'desktop', 'returning' => false,
                'engaged_ms' => 1_000, 'day' => $day, 'viewed_at' => $day.' 01:00:00',
            ]);
        }
    }

    private function props(TestResponse $response): array
    {
        $this->assertSame(1, preg_match('/data-island="'.preg_quote(self::ISLAND, '/').'"\s+data-props="([^"]*)"/', $response->getContent(), $match), 'the island is on the page');

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertTotalsShape(mixed $totals, string $where): void
    {
        $this->assertIsArray($totals, $where);
        $this->assertSame(['pageViews', 'visitors', 'sessions', 'bounceRate', 'avgSessionMs', 'returningVisitors', 'newVisitors'], array_keys($totals), $where);
        foreach (['pageViews', 'visitors', 'sessions', 'returningVisitors', 'newVisitors'] as $key) {
            $this->assertIsInt($totals[$key], "{$where}.{$key}");
        }
        foreach (['bounceRate', 'avgSessionMs'] as $key) {
            $this->assertTrue($totals[$key] === null || is_int($totals[$key]) || is_float($totals[$key]), "{$where}.{$key}");
        }
    }

    public function test_a_signed_out_visitor_is_sent_to_sign_in(): void
    {
        $this->get('/admin/analytics')->assertRedirect(route('login').'?redirect=%2Fadmin%2Fanalytics');
    }

    public function test_a_superadmin_gets_the_island_with_props_matching_the_types(): void
    {
        $this->actingAsSuperadmin();

        $response = $this->get('/admin/analytics')->assertOk();
        $props = $this->props($response);

        $this->assertSame(['range', 'ranges', 'scopeLabel', 'report'], array_keys($props));
        $this->assertSame('30d', $props['range']);
        $this->assertSame([
            ['value' => '7d', 'label' => 'Last 7 days'],
            ['value' => '30d', 'label' => 'Last 30 days'],
            ['value' => '90d', 'label' => 'Last 90 days'],
            ['value' => '12m', 'label' => 'Last 12 months'],
        ], $props['ranges']);
        $this->assertIsString($props['scopeLabel']);

        $report = $props['report'];
        $this->assertSame(['from', 'to', 'approximateBefore', 'totals', 'previous', 'daily', 'topPages', 'referrers', 'screens'], array_keys($report));
        $this->assertSame('2026-05-17', $report['from']);
        $this->assertSame('2026-06-15', $report['to']);
        $this->assertNull($report['approximateBefore']);
        $this->assertTotalsShape($report['totals'], 'totals');
        $this->assertTotalsShape($report['previous'], 'previous');

        $this->assertCount(30, $report['daily']);
        foreach ($report['daily'] as $i => $point) {
            $this->assertSame(['date', 'pageViews', 'visitors', 'sessions', 'bounceRate', 'avgSessionMs', 'returningVisitors'], array_keys($point), "daily.{$i}");
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $point['date']);
            foreach (['pageViews', 'visitors', 'sessions', 'returningVisitors'] as $key) {
                $this->assertIsInt($point[$key], "daily.{$i}.{$key}");
            }
            foreach (['bounceRate', 'avgSessionMs'] as $key) {
                $this->assertTrue($point[$key] === null || is_int($point[$key]) || is_float($point[$key]), "daily.{$i}.{$key}");
            }
        }
        $this->assertSame(['date' => '2026-06-15', 'pageViews' => 6, 'visitors' => 3, 'sessions' => 3, 'bounceRate' => 1 / 3, 'avgSessionMs' => 2_000, 'returningVisitors' => 0], $report['daily'][29]);

        $this->assertSame([['path' => '/', 'pageViews' => 6, 'visitors' => 3]], $report['topPages']);
        $this->assertSame([['host' => null, 'sessions' => 3]], $report['referrers']);
        $this->assertSame([
            ['screen' => 'desktop', 'sessions' => 3],
            ['screen' => 'tablet', 'sessions' => 0],
            ['screen' => 'mobile', 'sessions' => 0],
        ], $report['screens']);
        $this->assertSame(6, $report['totals']['pageViews']);
    }

    public function test_a_department_user_sees_only_their_department_whatever_the_scope_cookie(): void
    {
        $this->actingAsDepartmentUser($this->cit);

        $props = $this->props($this->get('/admin/analytics')->assertOk());
        $this->assertSame(2, $props['report']['totals']['pageViews']);
        $this->assertSame('College of IT', $props['scopeLabel']);

        foreach (['main', 'all', (string) $this->cba->id] as $cookie) {
            $props = $this->props($this->withHeader('Cookie', "admin_scope={$cookie}")->get('/admin/analytics')->assertOk());
            $this->assertSame(2, $props['report']['totals']['pageViews'], $cookie);
        }
    }

    public function test_the_superadmin_scope_cookie_narrows_the_report(): void
    {
        $this->actingAsSuperadmin();

        $cases = [
            'all' => [6, 'All departments'],
            'main' => [1, 'Main page'],
            (string) $this->cit->id => [2, 'College of IT'],
            (string) $this->cba->id => [3, 'College of Business'],
            // An unknown Department is the whole site.
            '999' => [6, 'All departments'],
        ];
        foreach ($cases as $cookie => [$views, $label]) {
            $response = $this->withHeader('Cookie', "admin_scope={$cookie}")->get('/admin/analytics')->assertOk();
            $props = $this->props($response);
            $this->assertSame($views, $props['report']['totals']['pageViews'], (string) $cookie);
            $this->assertSame($label, $props['scopeLabel'], (string) $cookie);
            $response->assertSee('Visitors to the public site, '.$label.'.');
        }
    }

    public function test_the_range_query_is_validated_and_defaults_to_thirty_days(): void
    {
        $this->actingAsSuperadmin();
        // Day 31 before today: outside 30d, inside 90d.
        $this->pageView(null, 4, '2026-05-16');

        $cases = [
            '' => ['30d', '2026-05-17', 30, 6],
            '?range=7d' => ['7d', '2026-06-09', 7, 6],
            '?range=30d' => ['30d', '2026-05-17', 30, 6],
            '?range=90d' => ['90d', '2026-03-18', 90, 10],
            '?range=12m' => ['12m', '2025-06-16', 365, 10],
            '?range=1y' => ['30d', '2026-05-17', 30, 6],
            '?range[]=7d' => ['30d', '2026-05-17', 30, 6],
        ];
        foreach ($cases as $query => [$range, $from, $days, $views]) {
            $props = $this->props($this->get('/admin/analytics'.$query)->assertOk());
            $this->assertSame($range, $props['range'], $query);
            $this->assertSame($from, $props['report']['from'], $query);
            $this->assertCount($days, $props['report']['daily'], $query);
            $this->assertSame($views, $props['report']['totals']['pageViews'], $query);
        }
    }

    public function test_the_sidebar_shows_analytics_to_both_kinds_of_user_and_marks_it_active(): void
    {
        $active = '/data-active="true"\s+href="\/admin\/analytics"\s+aria-current="page"/';
        $inactive = '/data-active="false"\s+href="\/admin\/analytics"\s*>/';

        foreach (['superadmin' => fn () => $this->actingAsSuperadmin(), 'department user' => fn () => $this->actingAsDepartmentUser($this->cit)] as $who => $signIn) {
            $signIn();
            $this->assertMatchesRegularExpression($active, $this->get('/admin/analytics')->assertOk()->getContent(), $who);
            $this->assertMatchesRegularExpression($inactive, $this->get('/dashboard')->assertOk()->getContent(), $who);
        }
    }
}
