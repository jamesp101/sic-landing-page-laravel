import { expect, test } from 'vitest';
import { BLOCK_TYPES, DEPARTMENT_ONLY_TYPES, PAGE_ONLY_TYPES, SERVER_PREVIEW_TYPES } from '../blocks/registry';
import { fixture } from './fixtures';

test('the TS registry lists the Block types of the fixture, in palette order', () => {
    expect(BLOCK_TYPES).toEqual(fixture<{ types: string[] }>('Content', 'block-types').types);
});

test('the TS registry lists the page-only Block types of the fixture, in palette order', () => {
    expect(PAGE_ONLY_TYPES).toEqual(fixture<{ pageOnly: string[] }>('Content', 'block-types').pageOnly);
});

test('the TS registry lists the Department-only Block types of the fixture, in palette order', () => {
    expect(DEPARTMENT_ONLY_TYPES).toEqual(
        fixture<{ departmentOnly: string[] }>('Content', 'block-types').departmentOnly,
    );
});

test('the TS registry lists the serverPreview Block types of the fixture, in palette order', () => {
    expect(SERVER_PREVIEW_TYPES).toEqual(fixture<{ serverPreview: string[] }>('Content', 'block-types').serverPreview);
});
