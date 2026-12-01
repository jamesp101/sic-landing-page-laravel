import { describe, expect, it } from 'vitest';
import { e164, footerErrors } from './site-details';

describe('e164', () => {
    it.each([
        ['(088) 813-5541', '+63888135541'],
        ['088 813 5541', '+63888135541'],
        ['+63 88 813 5541', '+63888135541'],
        ['+1 (555) 123-4567', '+15551234567'],
        ['8135541', '+638135541'],
        ['  (088) 813-5541  ', '+63888135541'],
    ])('%s gives %s', (input, expected) => {
        expect(e164(input)).toBe(expected);
    });

    it.each([[''], ['phone'], ['+123456'], ['+1234567890123456'], ['12']])('%s gives null', (input) => {
        expect(e164(input)).toBeNull();
    });
});

describe('footerErrors', () => {
    it('keeps nested field paths', () => {
        const error = {
            type: 'ActionInputError',
            fields: { 'quickLinks.2.url': ['Bad URL'], email: ['Bad email', 'x'] },
        };
        expect(footerErrors(error)).toEqual({
            fields: { 'quickLinks.2.url': 'Bad URL', email: 'Bad email' },
            message: '',
        });
    });

    it('turns other errors into a general message', () => {
        expect(footerErrors({ message: 'Forbidden' })).toEqual({ fields: {}, message: 'Forbidden' });
        expect(footerErrors(null).message).toBe('Something went wrong. Please try again.');
    });
});
