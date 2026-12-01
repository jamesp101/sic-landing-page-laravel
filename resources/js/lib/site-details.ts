/**
 * Client twin of `App\Site\SiteDetails::e164` (the Footer screen's `tel:` hint) and the field errors of `footer.save`.
 * The cases in `site-details.test.ts` match `tests/Unit/Site/SiteDetailsTest.php`.
 */

/**
 * The `tel:` number of a telephone as written: a leading `+` is kept, everything but digits is dropped; without `+`,
 * a leading `0` becomes `+63` and other numbers get `+63` in front. Null unless 8 to 15 digits remain.
 */
export function e164(telephone: string): string | null {
    const trimmed = telephone.trim();
    let digits = trimmed.replace(/\D+/g, '');
    if (digits === '') return null;
    if (!trimmed.startsWith('+')) digits = '63' + (digits.startsWith('0') ? digits.slice(1) : digits);
    return digits.length >= 8 && digits.length <= 15 ? `+${digits}` : null;
}

/** The input error of an action (`fields: {name: string[]}`), checked structurally. */
function inputFields(error: unknown): Record<string, string[]> | null {
    const candidate = error as { type?: string; fields?: unknown } | null;
    return candidate?.type === 'ActionInputError' && typeof candidate.fields === 'object' && candidate.fields !== null
        ? (candidate.fields as Record<string, string[]>)
        : null;
}

/**
 * Splits a `footer.save` error into messages by full field path (`quickLinks.2.url` stays on its row) and a
 * general message.
 */
export function footerErrors(error: unknown): { fields: Record<string, string>; message: string } {
    const fields = inputFields(error);
    if (fields) {
        const result: Record<string, string> = {};
        for (const [name, messages] of Object.entries(fields)) if (messages[0]) result[name] = messages[0];
        return { fields: result, message: '' };
    }
    const message = (error as { message?: string } | null)?.message;
    return { fields: {}, message: message || 'Something went wrong. Please try again.' };
}
