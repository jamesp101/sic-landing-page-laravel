/** Props of the Analytics screen (`AnalyticsController`); see the telemetry contract. */
export type RangeValue = '7d' | '30d' | '90d' | '12m';
export type Screen = 'desktop' | 'tablet' | 'mobile';

export interface Totals {
    pageViews: number;
    visitors: number;
    sessions: number;
    /** 0..1, null when there are no sessions. */
    bounceRate: number | null;
    avgSessionMs: number | null;
    returningVisitors: number;
    newVisitors: number;
}

export interface DailyPoint {
    /** 'YYYY-MM-DD' (Asia/Manila). */
    date: string;
    pageViews: number;
    visitors: number;
    sessions: number;
    bounceRate: number | null;
    avgSessionMs: number | null;
    returningVisitors: number;
}

export interface AnalyticsReport {
    from: string;
    to: string;
    approximateBefore: string | null;
    totals: Totals;
    previous: Totals;
    daily: DailyPoint[];
    topPages: { path: string; pageViews: number; visitors: number }[];
    referrers: { host: string | null; sessions: number }[];
    screens: { screen: Screen; sessions: number }[];
}

export interface AnalyticsProps {
    range: RangeValue;
    ranges: { value: RangeValue; label: string }[];
    scopeLabel: string;
    report: AnalyticsReport;
}
