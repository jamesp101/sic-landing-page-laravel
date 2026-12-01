<?php

namespace App\Telemetry;

use App\Models\AnalyticsDay;
use App\Models\PageView;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Analytics screen's report (`AnalyticsReport` in the telemetry contract) for a scope and a range of Manila days.
 *
 * Days that still have raw page views are read from `page_views` (exact distinct counts over the whole raw part);
 * older days come from `analytics_daily`, whose distinct counts are daily sums (`approximateBefore`). The raw part
 * starts at the oldest day in `page_views`: pruning only removes whole rolled-up days, so every later day is raw.
 * Queries group by the stored `day` column (no database time functions) and run on SQLite and MariaDB alike.
 *
 * `$where` narrows rows by `department_id` (an `AdminScope::departmentWhere` closure); sessions, bounces and entry
 * views are computed over the narrowed rows only.
 */
final class Report
{
    /** Range value => days ending today (inclusive) and label. */
    public const RANGES = [
        '7d' => ['days' => 7, 'label' => 'Last 7 days'],
        '30d' => ['days' => 30, 'label' => 'Last 30 days'],
        '90d' => ['days' => 90, 'label' => 'Last 90 days'],
        '12m' => ['days' => 365, 'label' => 'Last 12 months'],
    ];

    public const DEFAULT_RANGE = '30d';

    public const TOP_PAGES = 10;

    public const TOP_REFERRERS = 8;

    /** Order of the screens breakdown. */
    public const SCREENS = ['desktop', 'tablet', 'mobile'];

    /** A `?range=` value; anything unknown is the default. */
    public static function parseRange(mixed $value): string
    {
        return is_string($value) && isset(self::RANGES[$value]) ? $value : self::DEFAULT_RANGE;
    }

    /** @return list<array{value: string, label: string}> */
    public static function ranges(): array
    {
        return array_map(fn (string $value) => ['value' => $value, 'label' => self::RANGES[$value]['label']], array_keys(self::RANGES));
    }

    /** The report for a range value ending today (Manila). */
    public static function forRange(Closure $where, string $range, ?string $today = null): array
    {
        $to = $today ?? Days::today();

        return self::build($where, Days::add($to, 1 - self::RANGES[self::parseRange($range)]['days']), $to);
    }

    /** The report for `$from`..`$to` ('YYYY-MM-DD', inclusive). */
    public static function build(Closure $where, string $from, string $to): array
    {
        $length = Days::count($from, $to);
        $firstRaw = self::firstRawDay();
        $split = self::split($from, $to, $firstRaw);

        $approximateBefore = null;
        if ($split['rollup'] !== null && self::rollups($where, ...$split['rollup'])->where('dimension', 'total')->exists()) {
            $approximateBefore = $split['raw'] !== null ? $split['raw'][0] : Days::add($to, 1);
        }

        return [
            'from' => $from,
            'to' => $to,
            'approximateBefore' => $approximateBefore,
            'totals' => self::totals($where, $split),
            'previous' => self::totals($where, self::split(Days::add($from, -$length), Days::add($from, -1), $firstRaw)),
            'daily' => self::daily($where, $from, $to, $split),
            'topPages' => self::topPages($where, $split),
            'referrers' => self::referrers($where, $split),
            'screens' => self::screens($where, $split),
        ];
    }

    /** The oldest day with raw page views (whole table: retention is not per Department), null when there are none. */
    private static function firstRawDay(): ?string
    {
        $day = PageView::query()->min('day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /**
     * The range cut into its rollup part (before the first raw day) and its raw part, each `[from, to]` or null.
     *
     * @return array{rollup: ?array{string, string}, raw: ?array{string, string}}
     */
    private static function split(string $from, string $to, ?string $firstRaw): array
    {
        if ($firstRaw === null || $firstRaw > $to) {
            return ['rollup' => [$from, $to], 'raw' => null];
        }
        if ($firstRaw <= $from) {
            return ['rollup' => null, 'raw' => [$from, $to]];
        }

        return ['rollup' => [$from, Days::add($firstRaw, -1)], 'raw' => [$firstRaw, $to]];
    }

    private static function views(Closure $where, string $from, string $to): Builder
    {
        return PageView::query()->where($where)->whereBetween('day', [$from, $to]);
    }

    private static function rollups(Closure $where, string $from, string $to): Builder
    {
        return AnalyticsDay::query()->where($where)->whereBetween('day', [$from, $to]);
    }

    private static function wrap(string $column): string
    {
        return DB::connection()->getQueryGrammar()->wrap($column);
    }

    /** A view's engaged time, capped (the collector caps it already; this keeps old or hand-written rows honest). */
    private static function engaged(): string
    {
        $cap = Collector::MAX_ENGAGED_MS;

        return "CASE WHEN engaged_ms > {$cap} THEN {$cap} ELSE engaged_ms END";
    }

    private static function returningVisitorExpression(): string
    {
        return 'COUNT(DISTINCT CASE WHEN '.self::wrap('returning').' = 1 THEN visitor_id END)';
    }

    /**
     * @param  array{rollup: ?array{string, string}, raw: ?array{string, string}}  $split
     * @return array{pageViews: int, visitors: int, sessions: int, bounceRate: ?float, avgSessionMs: ?int, returningVisitors: int, newVisitors: int}
     */
    private static function totals(Closure $where, array $split): array
    {
        $sum = ['pageViews' => 0, 'visitors' => 0, 'sessions' => 0, 'bounces' => 0, 'durationMs' => 0, 'returningVisitors' => 0];

        if ($split['raw'] !== null) {
            $views = self::views($where, ...$split['raw'])
                ->selectRaw('COUNT(*) AS page_views, COUNT(DISTINCT visitor_id) AS visitors, '.self::returningVisitorExpression().' AS returning_visitors')
                ->toBase()->first();
            $sessions = DB::query()
                ->fromSub(self::views($where, ...$split['raw'])->groupBy('session_id')
                    ->selectRaw('session_id, COUNT(*) AS views, SUM('.self::engaged().') AS duration'), 's')
                ->selectRaw('COUNT(*) AS sessions, SUM(CASE WHEN views = 1 THEN 1 ELSE 0 END) AS bounces, SUM(duration) AS duration')
                ->first();
            $sum['pageViews'] += (int) $views->page_views;
            $sum['visitors'] += (int) $views->visitors;
            $sum['returningVisitors'] += (int) $views->returning_visitors;
            $sum['sessions'] += (int) $sessions->sessions;
            $sum['bounces'] += (int) $sessions->bounces;
            $sum['durationMs'] += (int) $sessions->duration;
        }
        if ($split['rollup'] !== null) {
            $rolled = self::rollups($where, ...$split['rollup'])->where('dimension', 'total')
                ->selectRaw('SUM(page_views) AS page_views, SUM(visitors) AS visitors, SUM(sessions) AS sessions, SUM(bounces) AS bounces, SUM(returning_visitors) AS returning_visitors, SUM(duration_ms) AS duration_ms')
                ->toBase()->first();
            $sum['pageViews'] += (int) $rolled->page_views;
            $sum['visitors'] += (int) $rolled->visitors;
            $sum['sessions'] += (int) $rolled->sessions;
            $sum['bounces'] += (int) $rolled->bounces;
            $sum['returningVisitors'] += (int) $rolled->returning_visitors;
            $sum['durationMs'] += (int) $rolled->duration_ms;
        }

        return [
            'pageViews' => $sum['pageViews'],
            'visitors' => $sum['visitors'],
            'sessions' => $sum['sessions'],
            'bounceRate' => self::rate($sum['bounces'], $sum['sessions']),
            'avgSessionMs' => self::average($sum['durationMs'], $sum['sessions']),
            'returningVisitors' => $sum['returningVisitors'],
            'newVisitors' => max(0, $sum['visitors'] - $sum['returningVisitors']),
        ];
    }

    /**
     * One point per day, zeros included. A raw day counts the sessions it holds views of (as its rollup would).
     *
     * @param  array{rollup: ?array{string, string}, raw: ?array{string, string}}  $split
     */
    private static function daily(Closure $where, string $from, string $to, array $split): array
    {
        $byDay = [];
        $add = static function (string $day, array $values) use (&$byDay): void {
            $day = substr($day, 0, 10);
            foreach ($values as $key => $value) {
                $byDay[$day][$key] = ($byDay[$day][$key] ?? 0) + (int) $value;
            }
        };

        if ($split['raw'] !== null) {
            $views = self::views($where, ...$split['raw'])->groupBy('day')
                ->selectRaw('day, COUNT(*) AS page_views, COUNT(DISTINCT visitor_id) AS visitors, '.self::returningVisitorExpression().' AS returning_visitors')
                ->toBase()->get();
            foreach ($views as $row) {
                $add((string) $row->day, ['pageViews' => $row->page_views, 'visitors' => $row->visitors, 'returningVisitors' => $row->returning_visitors]);
            }
            $sessions = DB::query()
                ->fromSub(self::views($where, ...$split['raw'])->groupBy('day', 'session_id')
                    ->selectRaw('day, session_id, COUNT(*) AS views, SUM('.self::engaged().') AS duration'), 's')
                ->groupBy('day')
                ->selectRaw('day, COUNT(*) AS sessions, SUM(CASE WHEN views = 1 THEN 1 ELSE 0 END) AS bounces, SUM(duration) AS duration')
                ->get();
            foreach ($sessions as $row) {
                $add((string) $row->day, ['sessions' => $row->sessions, 'bounces' => $row->bounces, 'durationMs' => $row->duration]);
            }
        }
        if ($split['rollup'] !== null) {
            $rolled = self::rollups($where, ...$split['rollup'])->where('dimension', 'total')->groupBy('day')
                ->selectRaw('day, SUM(page_views) AS page_views, SUM(visitors) AS visitors, SUM(sessions) AS sessions, SUM(bounces) AS bounces, SUM(returning_visitors) AS returning_visitors, SUM(duration_ms) AS duration_ms')
                ->toBase()->get();
            foreach ($rolled as $row) {
                $add((string) $row->day, [
                    'pageViews' => $row->page_views, 'visitors' => $row->visitors, 'sessions' => $row->sessions,
                    'bounces' => $row->bounces, 'returningVisitors' => $row->returning_visitors, 'durationMs' => $row->duration_ms,
                ]);
            }
        }

        return array_map(static function (string $day) use ($byDay): array {
            $values = $byDay[$day] ?? [];
            $sessions = $values['sessions'] ?? 0;

            return [
                'date' => $day,
                'pageViews' => $values['pageViews'] ?? 0,
                'visitors' => $values['visitors'] ?? 0,
                'sessions' => $sessions,
                'bounceRate' => self::rate($values['bounces'] ?? 0, $sessions),
                'avgSessionMs' => self::average($values['durationMs'] ?? 0, $sessions),
                'returningVisitors' => $values['returningVisitors'] ?? 0,
            ];
        }, Days::between($from, $to));
    }

    /** @param  array{rollup: ?array{string, string}, raw: ?array{string, string}}  $split */
    private static function topPages(Closure $where, array $split): array
    {
        $pages = [];
        if ($split['raw'] !== null) {
            $rows = self::views($where, ...$split['raw'])->groupBy('path')
                ->selectRaw('path, COUNT(*) AS page_views, COUNT(DISTINCT visitor_id) AS visitors')->toBase()->get();
            foreach ($rows as $row) {
                $pages[$row->path] = ['pageViews' => (int) $row->page_views, 'visitors' => (int) $row->visitors];
            }
        }
        if ($split['rollup'] !== null) {
            $rows = self::rollups($where, ...$split['rollup'])->where('dimension', 'page')->groupBy('value')
                ->selectRaw('value, SUM(page_views) AS page_views, SUM(visitors) AS visitors')->toBase()->get();
            foreach ($rows as $row) {
                $pages[$row->value]['pageViews'] = ($pages[$row->value]['pageViews'] ?? 0) + (int) $row->page_views;
                $pages[$row->value]['visitors'] = ($pages[$row->value]['visitors'] ?? 0) + (int) $row->visitors;
            }
        }
        $list = [];
        foreach ($pages as $path => $counts) {
            $list[] = ['path' => (string) $path, 'pageViews' => $counts['pageViews'], 'visitors' => $counts['visitors']];
        }
        usort($list, fn (array $a, array $b) => [$b['pageViews'], $b['visitors'], $a['path']] <=> [$a['pageViews'], $a['visitors'], $b['path']]);

        return array_slice($list, 0, self::TOP_PAGES);
    }

    /**
     * Sessions per value of the entry (first) view's column: per session the view with the earliest `viewed_at`
     * (then lowest id), raw rows from a window function (SQLite 3.25+, MariaDB 10.2+), rollups from the dimension.
     *
     * @param  array{rollup: ?array{string, string}, raw: ?array{string, string}}  $split
     * @return array<string, int> value ('' = none) => sessions
     */
    private static function entrySessions(Closure $where, array $split, string $column, string $dimension): array
    {
        $counts = [];
        if ($split['raw'] !== null) {
            $entries = self::views($where, ...$split['raw'])
                ->select($column)
                ->selectRaw('ROW_NUMBER() OVER (PARTITION BY session_id ORDER BY viewed_at, id) AS entry_rank');
            $rows = DB::query()->fromSub($entries, 'e')->where('entry_rank', 1)->groupBy($column)
                ->selectRaw(self::wrap($column).' AS value, COUNT(*) AS sessions')->get();
            foreach ($rows as $row) {
                $key = (string) ($row->value ?? '');
                $counts[$key] = ($counts[$key] ?? 0) + (int) $row->sessions;
            }
        }
        if ($split['rollup'] !== null) {
            $rows = self::rollups($where, ...$split['rollup'])->where('dimension', $dimension)->groupBy('value')
                ->selectRaw('value, SUM(sessions) AS sessions')->toBase()->get();
            foreach ($rows as $row) {
                $key = (string) $row->value;
                $counts[$key] = ($counts[$key] ?? 0) + (int) $row->sessions;
            }
        }

        return $counts;
    }

    /** @param  array{rollup: ?array{string, string}, raw: ?array{string, string}}  $split */
    private static function referrers(Closure $where, array $split): array
    {
        $list = [];
        foreach (self::entrySessions($where, $split, 'referrer_host', 'referrer') as $host => $sessions) {
            $list[] = ['host' => $host === '' ? null : (string) $host, 'sessions' => $sessions];
        }
        usort($list, fn (array $a, array $b) => [$b['sessions'], (string) $a['host']] <=> [$a['sessions'], (string) $b['host']]);

        return array_slice($list, 0, self::TOP_REFERRERS);
    }

    /** @param  array{rollup: ?array{string, string}, raw: ?array{string, string}}  $split */
    private static function screens(Closure $where, array $split): array
    {
        $counts = self::entrySessions($where, $split, 'screen', 'screen');

        return array_map(fn (string $screen) => ['screen' => $screen, 'sessions' => $counts[$screen] ?? 0], self::SCREENS);
    }

    private static function rate(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : $part / $whole;
    }

    private static function average(int $total, int $count): ?int
    {
        return $count === 0 ? null : (int) round($total / $count);
    }
}
