<?php

namespace App\Telemetry;

use App\Models\AnalyticsDay;
use App\Models\PageView;
use Illuminate\Support\Facades\DB;

/**
 * Daily totals and retention (`sic:analytics-rollup`). A day is rolled up by deleting its `analytics_daily` rows and
 * inserting them again in one transaction, so a re-roll is idempotent. Rows per (day, Department):
 *
 * - `total` (value ''): page views, distinct visitors, sessions, bounces (sessions with one view), distinct returning
 *   visitors, sum of session durations (each view's engaged time capped at 30 minutes).
 * - `page` (value: path): page views, distinct visitors, sessions that viewed it, bounces (one-view sessions on it),
 *   distinct returning visitors, sum of the engaged time of its views.
 * - `referrer` (value: entry view's referrer host, '' = direct) and `screen` (value: entry view's screen): the same
 *   counts as `total`, over the sessions that entered that way.
 *
 * Sessions are counted within the day and the Department, as the Department-scoped report counts them.
 */
final class Rollup
{
    /** Raw page views are kept this many days (older rolled-up days are deleted). */
    public const RETENTION_DAYS = 90;

    private const INSERT_CHUNK = 500;

    /**
     * Rolls up every day before today that has raw views and no rollup, plus yesterday, then prunes.
     *
     * @return array{rolled: list<string>, pruned: int}
     */
    public static function run(?string $today = null): array
    {
        $today ??= Days::today();
        $yesterday = Days::add($today, -1);
        $rolledDays = AnalyticsDay::query()->distinct()->pluck('day')->map(fn ($d) => substr((string) $d, 0, 10))->all();
        $days = PageView::query()->where('day', '<', $today)->distinct()->orderBy('day')->pluck('day')
            ->map(fn ($d) => substr((string) $d, 0, 10))
            ->reject(fn (string $d) => in_array($d, $rolledDays, true))
            ->push($yesterday)->unique()->sort()->values()->all();
        foreach ($days as $day) {
            self::rollDay($day);
        }

        return ['rolled' => $days, 'pruned' => self::prune($today)];
    }

    /** Replaces the rollup rows of `$day` with totals of its raw views. */
    public static function rollDay(string $day): void
    {
        $rows = self::rowsFor($day);
        DB::transaction(function () use ($day, $rows): void {
            AnalyticsDay::query()->where('day', $day)->delete();
            foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
                AnalyticsDay::query()->insert($chunk);
            }
        });
    }

    /** Deletes raw views of days older than the retention whose day has been rolled up; returns the rows deleted. */
    public static function prune(?string $today = null): int
    {
        $cutoff = Days::add($today ?? Days::today(), -self::RETENTION_DAYS);
        $deleted = 0;
        $days = PageView::query()->where('day', '<', $cutoff)->distinct()->pluck('day');
        foreach ($days as $day) {
            if (AnalyticsDay::query()->where('day', $day)->exists()) {
                $deleted += PageView::query()->where('day', $day)->delete();
            }
        }

        return $deleted;
    }

    /** @return list<array<string, mixed>> */
    private static function rowsFor(string $day): array
    {
        $views = PageView::query()->where('day', $day)->orderBy('viewed_at')->orderBy('id')
            ->toBase()->get(['department_id', 'visitor_id', 'session_id', 'path', 'referrer_host', 'screen', 'returning', 'engaged_ms']);

        $byDepartment = [];
        foreach ($views as $view) {
            $byDepartment[$view->department_id === null ? '' : (string) $view->department_id][] = $view;
        }

        $rows = [];
        foreach ($byDepartment as $department => $deptViews) {
            $departmentId = $department === '' ? null : (int) $department;
            $sessions = [];
            foreach ($deptViews as $view) {
                $engaged = min((int) $view->engaged_ms, Collector::MAX_ENGAGED_MS);
                $id = $view->session_id;
                // Views are in time order: the first one seen is the session's entry view.
                $sessions[$id] ??= ['entry' => $view, 'views' => [], 'duration' => 0];
                $sessions[$id]['views'][] = $view;
                $sessions[$id]['duration'] += $engaged;
            }

            $rows[] = self::row($day, $departmentId, 'total', '', self::sessionTotals($sessions));

            $byPath = [];
            foreach ($deptViews as $view) {
                $byPath[$view->path][] = $view;
            }
            foreach ($byPath as $path => $pathViews) {
                $pathSessions = array_unique(array_map(fn ($v) => $v->session_id, $pathViews));
                $bounces = count(array_filter($pathSessions, fn ($s) => count($sessions[$s]['views']) === 1));
                $rows[] = self::row($day, $departmentId, 'page', (string) $path, [
                    'page_views' => count($pathViews),
                    'visitors' => count(array_unique(array_map(fn ($v) => $v->visitor_id, $pathViews))),
                    'sessions' => count($pathSessions),
                    'bounces' => $bounces,
                    'returning_visitors' => self::returningVisitors($pathViews),
                    'duration_ms' => array_sum(array_map(fn ($v) => min((int) $v->engaged_ms, Collector::MAX_ENGAGED_MS), $pathViews)),
                ]);
            }

            foreach (['referrer' => 'referrer_host', 'screen' => 'screen'] as $dimension => $column) {
                $groups = [];
                foreach ($sessions as $id => $session) {
                    $groups[(string) ($session['entry']->{$column} ?? '')][$id] = $session;
                }
                foreach ($groups as $value => $group) {
                    $rows[] = self::row($day, $departmentId, $dimension, (string) $value, self::sessionTotals($group));
                }
            }
        }

        return $rows;
    }

    /** @param  array<string, array{entry: object, views: list<object>, duration: int}>  $sessions */
    private static function sessionTotals(array $sessions): array
    {
        $views = array_merge(...array_values(array_map(fn ($s) => $s['views'], $sessions)));

        return [
            'page_views' => count($views),
            'visitors' => count(array_unique(array_map(fn ($v) => $v->visitor_id, $views))),
            'sessions' => count($sessions),
            'bounces' => count(array_filter($sessions, fn ($s) => count($s['views']) === 1)),
            'returning_visitors' => self::returningVisitors($views),
            'duration_ms' => array_sum(array_map(fn ($s) => $s['duration'], $sessions)),
        ];
    }

    /** @param  list<object>  $views */
    private static function returningVisitors(array $views): int
    {
        return count(array_unique(array_map(fn ($v) => $v->visitor_id, array_filter($views, fn ($v) => (bool) $v->returning))));
    }

    private static function row(string $day, ?int $departmentId, string $dimension, string $value, array $counts): array
    {
        return ['day' => $day, 'department_id' => $departmentId, 'dimension' => $dimension, 'value' => $value, ...$counts];
    }
}
