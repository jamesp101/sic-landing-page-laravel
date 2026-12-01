/** Pure bucketing of the daily series for display (days, calendar weeks or calendar months). */
import { formatDay, formatMonth, formatPeriod, parseDay } from './analytics-format';
import type { DailyPoint, RangeValue } from './types';

export type Granularity = 'day' | 'week' | 'month';

export interface Bucket {
    /** First and last day in the bucket ('YYYY-MM-DD', inclusive). */
    start: string;
    end: string;
    /** Axis label: "3 Nov" (day, week) or "Nov 2026" (month). */
    label: string;
    /** Full label for tooltips and the table: "3 Nov 2026", "3–9 Nov 2026", "Nov 2026". */
    title: string;
    days: number;
    pageViews: number;
    visitors: number;
    sessions: number;
    returningVisitors: number;
    /** Session-weighted average of the days' rates; null when the bucket has no sessions. */
    bounceRate: number | null;
    avgSessionMs: number | null;
}

/** 7 and 30 days chart daily, 90 days weekly, 12 months monthly. */
export function granularityFor(range: RangeValue): Granularity {
    if (range === '90d') return 'week';
    if (range === '12m') return 'month';
    return 'day';
}

/** Days since 1970-01-01 of a 'YYYY-MM-DD' date (UTC arithmetic: no time zone involved). */
function dayNumber(iso: string): number {
    const { year, month, day } = parseDay(iso);
    return Math.floor(Date.UTC(year, month - 1, day) / 86_400_000);
}

/** The key of the bucket a day falls in: the day, its week's Monday, or its month. */
function bucketKey(iso: string, granularity: Granularity): string {
    if (granularity === 'day') return iso;
    if (granularity === 'month') return iso.slice(0, 7);
    // 1970-01-01 was a Thursday: (n + 3) % 7 is 0 on Mondays.
    return String(dayNumber(iso) - ((dayNumber(iso) + 3) % 7));
}

function bucketTitle(start: string, end: string, granularity: Granularity): string {
    if (granularity === 'month') return formatMonth(start);
    return formatPeriod(start, end);
}

/**
 * Groups `daily` (oldest first) into buckets: counts are summed, bounce rate and session duration are averaged
 * weighted by each day's sessions. Days without sessions do not weigh in.
 */
export function bucketSeries(daily: DailyPoint[], granularity: Granularity): Bucket[] {
    const buckets: Bucket[] = [];
    let key: string | null = null;
    let bounceWeight = 0;
    let durationWeight = 0;
    let bounceSum = 0;
    let durationSum = 0;

    const close = () => {
        const last = buckets[buckets.length - 1];
        if (!last) return;
        last.bounceRate = bounceWeight > 0 ? bounceSum / bounceWeight : null;
        last.avgSessionMs = durationWeight > 0 ? durationSum / durationWeight : null;
        last.title = bucketTitle(last.start, last.end, granularity);
    };

    for (const point of daily) {
        const next = bucketKey(point.date, granularity);
        if (next !== key) {
            close();
            key = next;
            bounceWeight = durationWeight = bounceSum = durationSum = 0;
            buckets.push({
                start: point.date,
                end: point.date,
                label: granularity === 'month' ? formatMonth(point.date) : formatDay(point.date, false),
                title: '',
                days: 0,
                pageViews: 0,
                visitors: 0,
                sessions: 0,
                returningVisitors: 0,
                bounceRate: null,
                avgSessionMs: null,
            });
        }
        const bucket = buckets[buckets.length - 1];
        bucket.end = point.date;
        bucket.days += 1;
        bucket.pageViews += point.pageViews;
        bucket.visitors += point.visitors;
        bucket.sessions += point.sessions;
        bucket.returningVisitors += point.returningVisitors;
        if (point.sessions > 0 && point.bounceRate != null) {
            bounceSum += point.bounceRate * point.sessions;
            bounceWeight += point.sessions;
        }
        if (point.sessions > 0 && point.avgSessionMs != null) {
            durationSum += point.avgSessionMs * point.sessions;
            durationWeight += point.sessions;
        }
    }
    close();
    return buckets;
}
