import { describe, expect, it } from 'vitest';
import { bucketSeries, granularityFor } from './analytics-series';
import type { DailyPoint } from './types';

function day(date: string, over: Partial<DailyPoint> = {}): DailyPoint {
    return {
        date,
        pageViews: 10,
        visitors: 4,
        sessions: 5,
        bounceRate: 0.2,
        avgSessionMs: 60_000,
        returningVisitors: 1,
        ...over,
    };
}

/** `count` consecutive days from `start` ('YYYY-MM-DD'). */
function days(start: string, count: number, over: Partial<DailyPoint> = {}): DailyPoint[] {
    const [y, m, d] = start.split('-').map(Number);
    return Array.from({ length: count }, (_, i) =>
        day(new Date(Date.UTC(y, m - 1, d + i)).toISOString().slice(0, 10), over),
    );
}

describe('granularityFor', () => {
    it('charts 7 and 30 days daily, 90 days weekly, 12 months monthly', () => {
        expect(granularityFor('7d')).toBe('day');
        expect(granularityFor('30d')).toBe('day');
        expect(granularityFor('90d')).toBe('week');
        expect(granularityFor('12m')).toBe('month');
    });
});

describe('bucketSeries', () => {
    it('keeps one bucket per day for daily', () => {
        const buckets = bucketSeries(days('2026-11-24', 7), 'day');
        expect(buckets).toHaveLength(7);
        expect(buckets[0]).toMatchObject({ start: '2026-11-24', end: '2026-11-24', label: '24 Nov', days: 1 });
        expect(buckets[0].title).toBe('24 Nov 2026');
        expect(buckets[0].bounceRate).toBeCloseTo(0.2);
    });

    it('groups calendar weeks starting on Monday and sums counts', () => {
        // 2026-11-01 is a Sunday; 2026-11-02 a Monday.
        const buckets = bucketSeries(days('2026-11-01', 15), 'week');
        expect(buckets.map((b) => [b.start, b.end, b.days])).toEqual([
            ['2026-11-01', '2026-11-01', 1],
            ['2026-11-02', '2026-11-08', 7],
            ['2026-11-09', '2026-11-15', 7],
        ]);
        expect(buckets[1]).toMatchObject({ pageViews: 70, visitors: 28, sessions: 35, returningVisitors: 7 });
        expect(buckets[1].title).toBe('2–8 Nov 2026');
    });

    it('groups calendar months across a year boundary', () => {
        const buckets = bucketSeries(days('2025-12-30', 35), 'month');
        expect(buckets.map((b) => [b.label, b.days])).toEqual([
            ['Dec 2025', 2],
            ['Jan 2026', 31],
            ['Feb 2026', 2],
        ]);
        expect(buckets[1].title).toBe('Jan 2026');
    });

    it('averages rates and durations weighted by sessions', () => {
        const buckets = bucketSeries(
            [
                day('2026-11-02', { sessions: 1, bounceRate: 1, avgSessionMs: 10_000 }),
                day('2026-11-03', { sessions: 3, bounceRate: 0, avgSessionMs: 50_000 }),
                // No sessions: does not weigh in even with a value.
                day('2026-11-04', { sessions: 0, bounceRate: null, avgSessionMs: null }),
            ],
            'week',
        );
        expect(buckets).toHaveLength(1);
        expect(buckets[0].bounceRate).toBeCloseTo(0.25);
        expect(buckets[0].avgSessionMs).toBeCloseTo(40_000);
    });

    it('gives null rates for a bucket without sessions', () => {
        const [bucket] = bucketSeries(
            days('2026-11-02', 3, { sessions: 0, pageViews: 0, bounceRate: null, avgSessionMs: null }),
            'week',
        );
        expect(bucket.bounceRate).toBeNull();
        expect(bucket.avgSessionMs).toBeNull();
    });

    it('returns nothing for an empty series', () => {
        expect(bucketSeries([], 'month')).toEqual([]);
    });
});
