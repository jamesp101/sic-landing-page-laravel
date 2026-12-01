/** Pure SVG geometry for the Analytics charts: scales, ticks, line/area paths, sparklines and donut arcs. */
import type { MetricKind } from './analytics-format';

export type Scale = (value: number) => number;

/** Maps `[d0, d1]` onto `[r0, r1]`; a zero-width domain maps everything to `r0`. */
export function linearScale([d0, d1]: [number, number], [r0, r1]: [number, number]): Scale {
    const span = d1 - d0;
    return (value) => (span === 0 ? r0 : r0 + ((value - d0) / span) * (r1 - r0));
}

/** A "nice" step (1, 2, 2.5 or 5 × 10ⁿ) that splits `span` into at most about `count` parts. */
export function niceStep(span: number, count: number): number {
    if (!(span > 0) || count < 1) return 1;
    const raw = span / count;
    const power = 10 ** Math.floor(Math.log10(raw));
    const fraction = raw / power;
    const nice = fraction <= 1 ? 1 : fraction <= 2 ? 2 : fraction <= 2.5 ? 2.5 : fraction <= 5 ? 5 : 10;
    return nice * power;
}

/** Steps for durations, in ms: whole seconds, then whole minutes, then whole hours. */
const DURATION_STEPS = [1, 2, 5, 10, 15, 30, 60, 120, 300, 600, 900, 1800, 3600, 7200, 18000, 36000].map(
    (s) => s * 1000,
);

/**
 * Ticks for a value axis that starts at zero: `[0, step, …, top]` with `top >= max`. Counts use whole-number steps,
 * percentages (0..1) stay within 1, durations use second/minute/hour steps.
 */
export function valueTicks(max: number, kind: MetricKind = 'count', count = 4): number[] {
    const safeMax = Number.isFinite(max) && max > 0 ? max : 0;
    let step: number;
    if (kind === 'duration') {
        const raw = Math.max(safeMax, 1000) / count;
        step = DURATION_STEPS.find((candidate) => candidate >= raw) ?? Math.ceil(raw / 3_600_000) * 3_600_000;
    } else if (kind === 'percent') {
        step = niceStep(Math.max(safeMax, 0.01), count);
    } else {
        step = Math.max(1, niceStep(Math.max(safeMax, 1), count));
        if (!Number.isInteger(step)) step = Math.ceil(step);
    }
    const top = Math.max(step, Math.ceil(safeMax / step - 1e-9) * step);
    const ticks: number[] = [];
    // Rounding keeps 0.1 + 0.2 style sums exact enough for labels.
    for (let i = 0; i * step <= top + step / 1e6; i++) ticks.push(Math.round(i * step * 1e9) / 1e9);
    if (kind === 'percent') return ticks.filter((tick) => tick <= 1 + 1e-9);
    return ticks;
}

/** Up to `max` evenly spread indexes of `n` points, always including the first and the last. */
export function indexTicks(n: number, max: number): number[] {
    if (n <= 0) return [];
    if (n === 1 || max <= 1) return [0];
    if (n <= max) return Array.from({ length: n }, (_, i) => i);
    const stride = Math.ceil((n - 1) / (max - 1));
    const ticks: number[] = [];
    for (let i = 0; i < n - 1; i += stride) ticks.push(i);
    // Drop a tick that would crowd the last one.
    if (ticks.length > 1 && n - 1 - ticks[ticks.length - 1] < stride / 2) ticks.pop();
    ticks.push(n - 1);
    return ticks;
}

export interface Point {
    x: number;
    /** null: no value; the line breaks there. */
    y: number | null;
}

const round = (n: number) => Math.round(n * 100) / 100;

/** The line through `points` as SVG path data; a null `y` breaks the line, a lone point becomes a dot-sized segment. */
export function linePath(points: Point[]): string {
    let d = '';
    let drawing = false;
    for (const { x, y } of points) {
        if (y == null) {
            drawing = false;
            continue;
        }
        d += `${drawing ? 'L' : d ? ' M' : 'M'}${round(x)},${round(y)}`;
        drawing = true;
    }
    return d;
}

/** The area between the line through `points` and `baseline`, one closed shape per unbroken run. */
export function areaPath(points: Point[], baseline: number): string {
    const runs: { x: number; y: number }[][] = [];
    let run: { x: number; y: number }[] = [];
    for (const { x, y } of points) {
        if (y == null) {
            if (run.length) runs.push(run);
            run = [];
        } else run.push({ x, y });
    }
    if (run.length) runs.push(run);
    return runs
        .filter((r) => r.length > 1)
        .map(
            (r) =>
                `M${round(r[0].x)},${round(baseline)}` +
                r.map((p) => `L${round(p.x)},${round(p.y)}`).join('') +
                `L${round(r[r.length - 1].x)},${round(baseline)}Z`,
        )
        .join(' ');
}

/** The x position of point `index` of `n`, spread over `[left, right]` (a single point sits in the middle). */
export function pointX(index: number, n: number, left: number, right: number): number {
    return n <= 1 ? (left + right) / 2 : left + (index / (n - 1)) * (right - left);
}

/** The index of the point nearest to `x` (the inverse of `pointX`). */
export function nearestIndex(x: number, n: number, left: number, right: number): number {
    if (n <= 1 || right <= left) return 0;
    const index = Math.round(((x - left) / (right - left)) * (n - 1));
    return Math.min(n - 1, Math.max(0, index));
}

/** A sparkline of `values` in a `width` × `height` box (1px inset so the stroke is not clipped). */
export function sparklinePath(values: (number | null)[], width: number, height: number): string {
    const present = values.filter((v): v is number => v != null && Number.isFinite(v));
    if (present.length === 0) return '';
    const max = Math.max(...present);
    const min = Math.min(0, ...present);
    const y = linearScale([min, max === min ? min + 1 : max], [height - 1, 1]);
    return linePath(values.map((v, i) => ({ x: pointX(i, values.length, 1, width - 1), y: v == null ? null : y(v) })));
}

export interface Arc {
    index: number;
    value: number;
    /** 0..1 of the total. */
    fraction: number;
    startAngle: number;
    endAngle: number;
    /** SVG path data of the ring segment. */
    d: string;
}

/** The point at `angle` (radians, 0 = 12 o'clock, clockwise) on a circle. */
function polar(cx: number, cy: number, r: number, angle: number): [number, number] {
    return [round(cx + r * Math.sin(angle)), round(cy - r * Math.cos(angle))];
}

function ringSegment(cx: number, cy: number, outer: number, inner: number, start: number, end: number): string {
    const large = end - start > Math.PI ? 1 : 0;
    const [x0, y0] = polar(cx, cy, outer, start);
    const [x1, y1] = polar(cx, cy, outer, end);
    const [x2, y2] = polar(cx, cy, inner, end);
    const [x3, y3] = polar(cx, cy, inner, start);
    return `M${x0},${y0}A${outer},${outer} 0 ${large} 1 ${x1},${y1}L${x2},${y2}A${inner},${inner} 0 ${large} 0 ${x3},${y3}Z`;
}

/**
 * Ring segments of a donut for `values`, clockwise from 12 o'clock. Zero values get no arc; a single non-zero value
 * is drawn as two half rings (one SVG arc cannot close a full circle). An all-zero list gives no arcs.
 */
export function donutArcs(values: number[], cx: number, cy: number, outer: number, inner: number): Arc[] {
    const total = values.reduce((sum, v) => sum + Math.max(0, v), 0);
    if (total <= 0) return [];
    const arcs: Arc[] = [];
    let angle = 0;
    values.forEach((raw, index) => {
        const value = Math.max(0, raw);
        if (value === 0) return;
        const fraction = value / total;
        const start = angle;
        const end = angle + fraction * 2 * Math.PI;
        angle = end;
        const d =
            fraction >= 1
                ? `${ringSegment(cx, cy, outer, inner, 0, Math.PI)} ${ringSegment(cx, cy, outer, inner, Math.PI, 2 * Math.PI)}`
                : ringSegment(cx, cy, outer, inner, start, end);
        arcs.push({ index, value, fraction, startAngle: start, endAngle: end, d });
    });
    return arcs;
}

/** Shares of `values` (0..1 each); all zero when the total is zero. */
export function shares(values: number[]): number[] {
    const total = values.reduce((sum, v) => sum + Math.max(0, v), 0);
    return values.map((v) => (total > 0 ? Math.max(0, v) / total : 0));
}
