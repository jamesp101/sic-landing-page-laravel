/** Pure formatting and comparison rules of the Analytics screen. */
import type { RangeValue, Totals } from './types';

export type MetricKey = 'pageViews' | 'visitors' | 'sessions' | 'bounceRate' | 'avgSessionMs' | 'returningVisitors';
export type MetricKind = 'count' | 'percent' | 'duration';

export interface MetricDef {
    key: MetricKey;
    label: string;
    /** Short label for the trend tabs. */
    short: string;
    kind: MetricKind;
    /** A fall is the good direction (bounce rate). */
    lowerIsBetter: boolean;
}

export const METRICS: Record<MetricKey, MetricDef> = {
    pageViews: { key: 'pageViews', label: 'Page views', short: 'Page views', kind: 'count', lowerIsBetter: false },
    visitors: { key: 'visitors', label: 'Unique visitors', short: 'Visitors', kind: 'count', lowerIsBetter: false },
    sessions: { key: 'sessions', label: 'Sessions', short: 'Sessions', kind: 'count', lowerIsBetter: false },
    bounceRate: { key: 'bounceRate', label: 'Bounce rate', short: 'Bounce rate', kind: 'percent', lowerIsBetter: true },
    avgSessionMs: {
        key: 'avgSessionMs',
        label: 'Average session duration',
        short: 'Avg. duration',
        kind: 'duration',
        lowerIsBetter: false,
    },
    returningVisitors: {
        key: 'returningVisitors',
        label: 'Returning visitors',
        short: 'Returning',
        kind: 'count',
        lowerIsBetter: false,
    },
};

/** The six cards, in order. */
export const CARD_METRICS: MetricKey[] = [
    'pageViews',
    'visitors',
    'sessions',
    'bounceRate',
    'avgSessionMs',
    'returningVisitors',
];
/** The trend chart's tabs, in order. */
export const TREND_METRICS: MetricKey[] = ['pageViews', 'visitors', 'sessions', 'bounceRate', 'avgSessionMs'];

export const EMPTY = '—';

const countFormat = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 0 });

export function formatCount(value: number | null | undefined): string {
    return value == null || !Number.isFinite(value) ? EMPTY : countFormat.format(Math.round(value));
}

/** A 0..1 rate as a percentage with `digits` decimals: 0.4237 → "42.4%". */
export function formatPercent(rate: number | null | undefined, digits = 1): string {
    return rate == null || !Number.isFinite(rate) ? EMPTY : `${(rate * 100).toFixed(digits)}%`;
}

/** Milliseconds as "45s", "2m 14s" or "1h 5m". */
export function formatDuration(ms: number | null | undefined): string {
    if (ms == null || !Number.isFinite(ms) || ms < 0) return EMPTY;
    const total = Math.round(ms / 1000);
    if (total < 60) return `${total}s`;
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const seconds = total % 60;
    return hours > 0 ? `${hours}h ${minutes}m` : `${minutes}m ${seconds}s`;
}

export function formatMetric(kind: MetricKind, value: number | null | undefined): string {
    if (kind === 'percent') return formatPercent(value);
    if (kind === 'duration') return formatDuration(value);
    return formatCount(value);
}

export interface Change {
    /** Relative change (0.25 = +25%), null when it cannot be computed. */
    ratio: number | null;
    direction: 'up' | 'down' | 'flat';
    tone: 'good' | 'bad' | 'neutral';
    /** "+12.5%", "−3.0%", "0.0%" or "—". */
    text: string;
}

/** The change of `current` versus `previous`: none ("—") when the previous value is zero or missing. */
export function compareMetric(
    current: number | null | undefined,
    previous: number | null | undefined,
    lowerIsBetter = false,
): Change {
    if (current == null || previous == null || previous === 0 || !Number.isFinite(current)) {
        return { ratio: null, direction: 'flat', tone: 'neutral', text: EMPTY };
    }
    const ratio = (current - previous) / Math.abs(previous);
    // Changes that round to 0.0% read as flat.
    const rounded = Math.round(ratio * 1000) / 10;
    if (rounded === 0) return { ratio, direction: 'flat', tone: 'neutral', text: '0.0%' };
    const direction = rounded > 0 ? 'up' : 'down';
    const good = direction === 'up' ? !lowerIsBetter : lowerIsBetter;
    const text = `${rounded > 0 ? '+' : '−'}${Math.abs(rounded).toFixed(1)}%`;
    return { ratio, direction, tone: good ? 'good' : 'bad', text };
}

export function metricValue(totals: Totals, key: MetricKey): number | null {
    return totals[key];
}

/** Returning visitors as a share of unique visitors (0..1), null without visitors. */
export function returningShare(totals: Totals): number | null {
    return totals.visitors > 0 ? Math.min(1, totals.returningVisitors / totals.visitors) : null;
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export interface DayParts {
    year: number;
    month: number;
    day: number;
}

/** 'YYYY-MM-DD' as its calendar parts (no time zone involved). */
export function parseDay(iso: string): DayParts {
    const [year, month, day] = iso.split('-').map(Number);
    return { year, month, day };
}

/** "3 Nov 2026"; `withYear: false` → "3 Nov". */
export function formatDay(iso: string, withYear = true): string {
    const { year, month, day } = parseDay(iso);
    return `${day} ${MONTHS[month - 1]}${withYear ? ` ${year}` : ''}`;
}

/** "Nov 2026". */
export function formatMonth(iso: string): string {
    const { year, month } = parseDay(iso);
    return `${MONTHS[month - 1]} ${year}`;
}

/** An inclusive period: "1–30 Nov 2026", "3 Sep – 30 Nov 2026", "1 Dec 2025 – 30 Nov 2026". */
export function formatPeriod(from: string, to: string): string {
    if (from === to) return formatDay(from);
    const a = parseDay(from);
    const b = parseDay(to);
    if (a.year === b.year && a.month === b.month) return `${a.day}–${b.day} ${MONTHS[b.month - 1]} ${b.year}`;
    if (a.year === b.year) return `${formatDay(from, false)} – ${formatDay(to)}`;
    return `${formatDay(from)} – ${formatDay(to)}`;
}

/** The current address with `range` set, keeping every other query parameter. */
export function rangeHref(href: string, range: RangeValue): string {
    const url = new URL(href);
    url.searchParams.set('range', range);
    return `${url.pathname}${url.search}${url.hash}`;
}
