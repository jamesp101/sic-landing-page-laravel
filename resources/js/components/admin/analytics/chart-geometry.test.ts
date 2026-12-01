import { describe, expect, it } from 'vitest';
import {
    areaPath,
    donutArcs,
    indexTicks,
    linearScale,
    linePath,
    nearestIndex,
    niceStep,
    pointX,
    shares,
    sparklinePath,
    valueTicks,
} from './chart-geometry';

describe('scales', () => {
    it('maps a domain onto a range, inverted for SVG y', () => {
        const y = linearScale([0, 100], [200, 0]);
        expect(y(0)).toBe(200);
        expect(y(50)).toBe(100);
        expect(y(100)).toBe(0);
        expect(linearScale([5, 5], [10, 20])(5)).toBe(10);
    });

    it('spreads points and finds the nearest one', () => {
        expect(pointX(0, 5, 0, 100)).toBe(0);
        expect(pointX(4, 5, 0, 100)).toBe(100);
        expect(pointX(0, 1, 0, 100)).toBe(50);
        expect(nearestIndex(60, 5, 0, 100)).toBe(2);
        expect(nearestIndex(-20, 5, 0, 100)).toBe(0);
        expect(nearestIndex(500, 5, 0, 100)).toBe(4);
    });
});

describe('ticks', () => {
    it('picks nice steps', () => {
        expect(niceStep(100, 4)).toBe(25);
        expect(niceStep(1000, 5)).toBe(200);
        expect(niceStep(7, 4)).toBe(2);
        expect(niceStep(0, 4)).toBe(1);
    });

    it('covers the maximum with whole-number count ticks from zero', () => {
        expect(valueTicks(87)).toEqual([0, 25, 50, 75, 100]);
        expect(valueTicks(3)).toEqual([0, 1, 2, 3]);
        expect(valueTicks(0)).toEqual([0, 1]);
        expect(valueTicks(1000)).toEqual([0, 250, 500, 750, 1000]);
    });

    it('keeps percentage ticks within 0..1', () => {
        expect(valueTicks(0.43, 'percent')).toEqual([0, 0.2, 0.4, 0.6]);
        expect(valueTicks(0.07, 'percent')).toEqual([0, 0.02, 0.04, 0.06, 0.08]);
        expect(valueTicks(1, 'percent')).toEqual([0, 0.25, 0.5, 0.75, 1]);
    });

    it('uses second and minute steps for durations', () => {
        expect(valueTicks(134_000, 'duration')).toEqual([0, 60_000, 120_000, 180_000]);
        expect(valueTicks(9_000, 'duration')).toEqual([0, 5_000, 10_000]);
        expect(valueTicks(0, 'duration')).toEqual([0, 1_000]);
    });

    it('spreads axis labels over the points, keeping the first and last', () => {
        expect(indexTicks(5, 6)).toEqual([0, 1, 2, 3, 4]);
        expect(indexTicks(30, 6)).toEqual([0, 6, 12, 18, 24, 29]);
        expect(indexTicks(1, 6)).toEqual([0]);
        expect(indexTicks(0, 6)).toEqual([]);
        const ticks = indexTicks(365, 7);
        expect(ticks[0]).toBe(0);
        expect(ticks[ticks.length - 1]).toBe(364);
        expect(ticks.length).toBeLessThanOrEqual(7);
    });
});

describe('paths', () => {
    it('draws a line and breaks it at missing values', () => {
        expect(
            linePath([
                { x: 0, y: 10 },
                { x: 10, y: 20 },
            ]),
        ).toBe('M0,10L10,20');
        expect(
            linePath([
                { x: 0, y: 10 },
                { x: 10, y: null },
                { x: 20, y: 5 },
                { x: 30, y: 6 },
            ]),
        ).toBe('M0,10 M20,5L30,6');
        expect(linePath([])).toBe('');
    });

    it('closes the area down to the baseline per run', () => {
        expect(
            areaPath(
                [
                    { x: 0, y: 10 },
                    { x: 10, y: 20 },
                ],
                100,
            ),
        ).toBe('M0,100L0,10L10,20L10,100Z');
        expect(areaPath([{ x: 0, y: 10 }], 100)).toBe('');
    });

    it('draws a sparkline inside its box', () => {
        expect(sparklinePath([0, 5, 10], 102, 22)).toBe('M1,21L51,11L101,1');
        expect(sparklinePath([4, 4], 102, 22)).toBe('M1,1L101,1');
        expect(sparklinePath([0, 0], 102, 22)).toBe('M1,21L101,21');
        expect(sparklinePath([null, null], 50, 20)).toBe('');
    });
});

describe('donutArcs', () => {
    it('splits the ring by share, clockwise from the top', () => {
        const arcs = donutArcs([1, 3], 50, 50, 40, 25);
        expect(arcs.map((a) => a.fraction)).toEqual([0.25, 0.75]);
        expect(arcs[0].startAngle).toBe(0);
        expect(arcs[0].endAngle).toBeCloseTo(Math.PI / 2);
        expect(arcs[1].endAngle).toBeCloseTo(2 * Math.PI);
        // The quarter starts at 12 o'clock and ends at 3 o'clock; small arc flag.
        expect(arcs[0].d).toBe('M50,10A40,40 0 0 1 90,50L75,50A25,25 0 0 0 50,25Z');
        // Three quarters: large arc flag.
        expect(arcs[1].d).toContain('A40,40 0 1 1');
    });

    it('skips zero values and draws a full ring as two halves', () => {
        const arcs = donutArcs([0, 7], 50, 50, 40, 25);
        expect(arcs).toHaveLength(1);
        expect(arcs[0]).toMatchObject({ index: 1, fraction: 1 });
        expect(arcs[0].d.match(/Z/g)).toHaveLength(2);
    });

    it('draws nothing when every value is zero', () => {
        expect(donutArcs([0, 0], 50, 50, 40, 25)).toEqual([]);
    });

    it('computes shares', () => {
        expect(shares([1, 1, 2])).toEqual([0.25, 0.25, 0.5]);
        expect(shares([0, 0])).toEqual([0, 0]);
    });
});
