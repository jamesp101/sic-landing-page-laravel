import { describe, expect, it } from 'vitest';
import {
    compareMetric,
    formatCount,
    formatDuration,
    formatMetric,
    formatPercent,
    formatPeriod,
    rangeHref,
    returningShare,
} from './analytics-format';
import type { Totals } from './types';

const totals = (over: Partial<Totals> = {}): Totals => ({
    pageViews: 0,
    visitors: 0,
    sessions: 0,
    bounceRate: null,
    avgSessionMs: null,
    returningVisitors: 0,
    newVisitors: 0,
    ...over,
});

describe('formatting', () => {
    it('formats counts with thousands separators', () => {
        expect(formatCount(0)).toBe('0');
        expect(formatCount(1234567)).toBe('1,234,567');
        expect(formatCount(12.6)).toBe('13');
        expect(formatCount(null)).toBe('—');
    });

    it('formats rates as percentages with one decimal', () => {
        expect(formatPercent(0.4237)).toBe('42.4%');
        expect(formatPercent(1)).toBe('100.0%');
        expect(formatPercent(0)).toBe('0.0%');
        expect(formatPercent(0.25, 0)).toBe('25%');
        expect(formatPercent(null)).toBe('—');
    });

    it('formats durations in seconds, minutes and hours', () => {
        expect(formatDuration(0)).toBe('0s');
        expect(formatDuration(45_400)).toBe('45s');
        expect(formatDuration(134_000)).toBe('2m 14s');
        expect(formatDuration(60_000)).toBe('1m 0s');
        expect(formatDuration(3_900_000)).toBe('1h 5m');
        expect(formatDuration(null)).toBe('—');
        expect(formatDuration(-5)).toBe('—');
    });

    it('formats by metric kind', () => {
        expect(formatMetric('count', 1500)).toBe('1,500');
        expect(formatMetric('percent', 0.5)).toBe('50.0%');
        expect(formatMetric('duration', 5000)).toBe('5s');
    });

    it('formats periods compactly', () => {
        expect(formatPeriod('2026-11-01', '2026-11-30')).toBe('1–30 Nov 2026');
        expect(formatPeriod('2026-09-02', '2026-11-30')).toBe('2 Sep – 30 Nov 2026');
        expect(formatPeriod('2025-12-01', '2026-11-30')).toBe('1 Dec 2025 – 30 Nov 2026');
        expect(formatPeriod('2026-11-30', '2026-11-30')).toBe('30 Nov 2026');
    });
});

describe('compareMetric', () => {
    it('reports a rise as good and a fall as bad', () => {
        expect(compareMetric(150, 100)).toEqual({ ratio: 0.5, direction: 'up', tone: 'good', text: '+50.0%' });
        expect(compareMetric(75, 100)).toMatchObject({ direction: 'down', tone: 'bad', text: '−25.0%' });
    });

    it('reverses the tone when lower is better (bounce rate)', () => {
        expect(compareMetric(0.4, 0.5, true)).toMatchObject({ direction: 'down', tone: 'good', text: '−20.0%' });
        expect(compareMetric(0.6, 0.5, true)).toMatchObject({ direction: 'up', tone: 'bad' });
    });

    it('shows a dash when the previous value is zero or null, or the current one is null', () => {
        for (const [current, previous] of [
            [10, 0],
            [10, null],
            [null, 10],
        ] as const) {
            expect(compareMetric(current, previous)).toEqual({
                ratio: null,
                direction: 'flat',
                tone: 'neutral',
                text: '—',
            });
        }
    });

    it('treats a change that rounds to zero as flat', () => {
        expect(compareMetric(1000, 1000)).toMatchObject({ direction: 'flat', tone: 'neutral', text: '0.0%' });
        expect(compareMetric(100_001, 100_000)).toMatchObject({ direction: 'flat', text: '0.0%' });
    });
});

describe('returningShare', () => {
    it('is the share of unique visitors', () => {
        expect(returningShare(totals({ visitors: 200, returningVisitors: 50 }))).toBe(0.25);
        expect(returningShare(totals())).toBeNull();
    });
});

describe('rangeHref', () => {
    it('sets the range and keeps the other parameters', () => {
        expect(rangeHref('http://x.test/admin/analytics?range=30d&foo=1', '7d')).toBe(
            '/admin/analytics?range=7d&foo=1',
        );
        expect(rangeHref('http://x.test/admin/analytics', '12m')).toBe('/admin/analytics?range=12m');
    });
});
