/** zod building blocks shared by the Block type modules. */
import { z } from 'zod';
import { LIMITS } from './types';

export const str = (max: number) => z.string().max(max, `Keep this under ${max} characters.`).default('');
export const label = str(LIMITS.label);
export const body = str(LIMITS.text);
export const url = str(LIMITS.url);
export const gap = z.enum(['none', 'sm', 'md', 'lg']).default('md');
export const textAlign = z.enum(['inherit', 'left', 'center', 'right', 'justify']).default('inherit');
/** Alignment of a box (no justify). */
export const boxAlign = z.enum(['inherit', 'left', 'center', 'right']).default('inherit');
/** A Block colour (`colors.ts`); `rules` reject values that are not one. */
export const color = str(LIMITS.label);
export const strings = (max: number, item: z.ZodType<string> = z.string().max(LIMITS.cell)) =>
    z.array(item).max(max).default([]);

/** A list item `ids` keeps: an integer from 1 to `LIMITS.id`. */
const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isInteger(value) && value >= 1 && value <= LIMITS.id;

/**
 * A list of row ids, or null (also when absent); `Z::ids` in PHP. A list is normalised, never refused: only integers
 * from 1 to `LIMITS.id` are kept, each once in first-seen order, at most `max` of them.
 */
export const ids = (max: number) =>
    z
        .array(z.unknown())
        .transform((values) => {
            const kept: number[] = [];
            for (const value of values) {
                if (kept.length >= max) break;
                if (isId(value) && !kept.includes(value)) kept.push(value);
            }
            return kept;
        })
        .nullable()
        .default(null);
