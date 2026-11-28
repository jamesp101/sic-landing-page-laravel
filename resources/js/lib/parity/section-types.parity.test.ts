import { describe, expect, test } from 'vitest';
import {
    SECTION_LABELS,
    SECTION_TYPES,
    defaultSettings,
    departmentOnly,
    hasContent,
    isSectionType,
    normaliseSettings,
    type SectionType,
} from '../page-sections';
import { fixture } from './fixtures';

interface TypeEntry {
    type: SectionType;
    label: string;
    departmentOnly: boolean;
    hasContent: boolean;
    defaults: Record<string, unknown>;
}

interface NormaliseCase {
    name: string;
    type: SectionType;
    input: unknown;
    output: Record<string, unknown>;
}

const data = fixture<{ types: TypeEntry[]; normalise: NormaliseCase[] }>('Pages', 'section-types');

describe('page-sections matches the server (App\\Pages\\SectionTypes)', () => {
    test('types, labels, flags and defaults', () => {
        expect([...SECTION_TYPES]).toEqual(data.types.map((entry) => entry.type));
        for (const entry of data.types) {
            expect(SECTION_LABELS[entry.type]).toBe(entry.label);
            expect(departmentOnly(entry.type)).toBe(entry.departmentOnly);
            expect(hasContent(entry.type)).toBe(entry.hasContent);
            expect(defaultSettings(entry.type)).toEqual(entry.defaults);
        }
    });

    test.each(data.normalise.map((c): [string, NormaliseCase] => [c.name, c]))('%s', (_name, c) => {
        expect(normaliseSettings(c.type, c.input)).toEqual(c.output);
    });

    test('only listed names are types', () => {
        expect(isSectionType('org-chart')).toBe(true);
        expect(isSectionType('hero')).toBe(false);
        expect(isSectionType(null)).toBe(false);
    });
});
