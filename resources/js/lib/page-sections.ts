/**
 * Page section types: their names (palette order), labels and the settings each type keeps. Twin of
 * `App\Pages\SectionTypes`; `tests/Unit/Pages/fixtures/section-types.json` holds both to the same rules.
 * Pure and Svelte-free.
 */
export const SECTION_TYPES = ['banner', 'rich', 'carousel', 'posts', 'org-chart', 'departments', 'downloads'] as const;

export type SectionType = (typeof SECTION_TYPES)[number];

export const SECTION_LABELS: Record<SectionType, string> = {
    banner: 'Banner',
    rich: 'Rich content',
    carousel: 'Carousel',
    posts: 'Posts list',
    'org-chart': 'Org chart',
    departments: 'Departments cards',
    downloads: 'Downloads list',
};

interface LimitRange {
    min: number;
    max: number;
    default: number;
}

/** How many Posts a `posts` section lists. */
export const POSTS_LIMIT: LimitRange = { min: 3, max: 12, default: 6 };

/** How many Downloads a `downloads` section lists. */
export const DOWNLOADS_LIMIT: LimitRange = { min: 3, max: 24, default: 6 };

export interface BannerSettings {
    eyebrow: string | null;
    title: string | null;
    lead: string | null;
    departmentIntro: boolean;
}

/** `org-chart` and `departments`; null prints the usual heading. */
export interface HeadingSettings {
    heading: string | null;
}

/** `posts` and `downloads`. */
export interface ListSettings extends HeadingSettings {
    limit: number;
}

export type SectionSettings = BannerSettings | ListSettings | HeadingSettings | Record<string, never>;

export function isSectionType(value: unknown): value is SectionType {
    return typeof value === 'string' && (SECTION_TYPES as readonly string[]).includes(value);
}

/** True for the type that carries Rich content. */
export function hasContent(type: SectionType): boolean {
    return type === 'rich';
}

/** True for a type only a Department's Page may hold. */
export function departmentOnly(type: SectionType): boolean {
    return type === 'org-chart';
}

/** The settings of a new section of `type`. */
export function defaultSettings(type: SectionType): SectionSettings {
    return normaliseSettings(type, null);
}

/**
 * The settings of `type` read from `raw`: only the type's own keys, each coerced (text trimmed, empty text null,
 * limits clamped, anything else the default). Lengths are not cut here: they are validation rules.
 */
export function normaliseSettings(type: SectionType, raw: unknown): SectionSettings {
    const input: Record<string, unknown> =
        typeof raw === 'object' && raw !== null && !Array.isArray(raw) ? (raw as Record<string, unknown>) : {};
    switch (type) {
        case 'banner':
            return {
                eyebrow: text(input.eyebrow),
                title: text(input.title),
                lead: text(input.lead),
                departmentIntro: input.departmentIntro === true,
            };
        case 'posts':
            return { limit: limit(input.limit, POSTS_LIMIT), heading: text(input.heading) };
        case 'downloads':
            return { limit: limit(input.limit, DOWNLOADS_LIMIT), heading: text(input.heading) };
        case 'org-chart':
        case 'departments':
            return { heading: text(input.heading) };
        default:
            return {};
    }
}

function text(value: unknown): string | null {
    if (typeof value !== 'string') return null;
    const trimmed = value.trim();
    return trimmed === '' ? null : trimmed;
}

function limit(value: unknown, range: LimitRange): number {
    if (typeof value !== 'number' || !Number.isInteger(value)) return range.default;
    return Math.max(range.min, Math.min(range.max, value));
}
