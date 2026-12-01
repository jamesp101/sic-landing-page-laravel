/**
 * Block document model. Pure types and constants (no zod, no DOM) so the public renderer,
 * the server-side validator and the admin editor share one contract.
 *
 * Storage: a JSON string `{"type":"sic-blocks","version":1,"blocks":[…]}` in the existing text columns.
 * Anything else stored in those columns is legacy Markdown / MDX-lite.
 */

export const DOCUMENT_TYPE = 'sic-blocks' as const;
export const DOCUMENT_VERSION = 1 as const;

/** Hard limits enforced on save. */
export const LIMITS = {
    documentChars: 400_000,
    blocks: 400,
    depth: 6,
    text: 5_000,
    label: 300,
    url: 2_000,
    listItems: 50,
    tableRows: 60,
    tableColumns: 10,
    cell: 500,
    accordionItems: 30,
    statItems: 12,
    badgeItems: 20,
    markdown: 100_000,
    albumImages: 48,
    html: 20_000,
    /** The largest row id a Block may store (a signed 32-bit key). */
    id: 2_147_483_647,
} as const;

export type Gap = 'none' | 'sm' | 'md' | 'lg';
export type CrossAlign = 'start' | 'center' | 'end' | 'stretch';
export type TextAlign = 'inherit' | 'left' | 'center' | 'right' | 'justify';
export type BoxAlign = 'inherit' | 'left' | 'center' | 'right';
/** `''`, a Brand palette name or `#rrggbb` (`colors.ts`). */
export type BlockColor = string;
export type CalloutTone = 'info' | 'success' | 'warning';
export type ButtonVariant = 'primary' | 'secondary' | 'ghost';

export interface SectionProps {
    background: 'none' | 'surface' | 'alt' | 'accent' | 'gold';
    padding: 'none' | 'sm' | 'md' | 'lg';
    align: TextAlign;
    /** Replaces the `background` preset when set. */
    backgroundColor: BlockColor;
}
export interface RowProps {
    /** `responsive` stacks on small screens and lays out in a row from `md`. */
    direction: 'row' | 'column' | 'responsive';
    gap: Gap;
    align: CrossAlign;
    justify: 'start' | 'center' | 'end' | 'between';
    wrap: boolean;
}
export interface GridProps {
    columns: 1 | 2 | 3 | 4 | 5 | 6;
    gap: Gap;
}
export interface ColumnsProps {
    count: 2 | 3;
    ratio: 'equal' | 'wide-left' | 'wide-right';
    gap: Gap;
}
export interface SpacerProps {
    size: 'sm' | 'md' | 'lg' | 'xl';
}
export interface DividerProps {
    tone: 'default' | 'strong' | 'gold';
}
export interface HeadingProps {
    text: string;
    level: 2 | 3 | 4;
    align: TextAlign;
    color: BlockColor;
}
export interface ParagraphProps {
    /** Inline markup: `**bold**`, `*italic*`, `[label](url)`, `\` escapes. */
    text: string;
    size: 'sm' | 'base' | 'lg';
    tone: 'default' | 'muted';
    align: TextAlign;
    /** Overrides `tone` when set. */
    color: BlockColor;
    background: BlockColor;
}
export interface ListProps {
    ordered: boolean;
    /** Inline markup per item; a newline is a line break. */
    items: string[];
    /** Space between items; `sm` is the spacing lists had before the option. */
    gap: Gap;
    size: 'sm' | 'base' | 'lg';
    weight: 'normal' | 'medium' | 'semibold' | 'bold';
    font: 'sans' | 'serif';
    align: TextAlign;
}
export interface QuoteProps {
    text: string;
    cite: string;
}
export interface ButtonProps {
    label: string;
    href: string;
    variant: ButtonVariant;
    align: BoxAlign;
}
/** A plain text link. */
export interface LinkProps {
    /** Plain text; a newline is a line break. */
    label: string;
    href: string;
    /** Opens in a new tab (an external `href` always does). */
    newTab: boolean;
    align: BoxAlign;
    size: 'sm' | 'base' | 'lg';
    color: BlockColor;
}
export interface BadgesProps {
    items: string[];
}
export interface CardProps {
    title: string;
    body: string;
    imageUrl: string;
    imageAlt: string;
    linkLabel: string;
    linkHref: string;
    /** Text colour of the title, body and link. */
    color: BlockColor;
    background: BlockColor;
}
export interface ImageProps {
    src: string;
    alt: string;
    /** Purely decorative images get `alt=""`; otherwise `alt` is required. */
    decorative: boolean;
    caption: string;
    width: number | null;
    height: number | null;
    /** Click-through link (`safeHref` rules); `''` = none. */
    link: string;
    /** Caption colour. */
    color: BlockColor;
    /** Frame behind the image; `''` = no frame. */
    background: BlockColor;
    /** Figure width in percent of the column (10 to 100); null = the image's natural size, as before. */
    displayWidth: number | null;
    /** Crop to a shape; `auto` keeps the image's own. */
    aspect: 'auto' | '1:1' | '4:3' | '3:2' | '16:9' | '21:9' | '3:4' | '2:3';
    /** `object-fit` inside an aspect crop. */
    fit: 'cover' | 'contain' | 'fill';
    /** Focus point (`object-position`, percent) shown when an aspect crops the image with `fit = cover`. */
    focusX: number;
    focusY: number;
    /** Figure placement; only with a `displayWidth`. */
    align: 'left' | 'center' | 'right';
}
export interface AlbumImage {
    src: string;
    alt: string;
    caption: string;
}
export interface AlbumProps {
    images: AlbumImage[];
    columns: 2 | 3 | 4;
}
export interface TableProps {
    header: boolean;
    caption: string;
    rows: string[][];
}
export interface AccordionItem {
    title: string;
    body: string;
}
export interface AccordionProps {
    items: AccordionItem[];
}
export interface CalloutProps {
    tone: CalloutTone;
    title: string;
    text: string;
}
export interface StatItem {
    value: string;
    label: string;
    hint: string;
}
export interface StatsProps {
    items: StatItem[];
}
export interface VideoProps {
    url: string;
    title: string;
    caption: string;
}
export interface EventProps {
    title: string;
    /** `YYYY-MM-DD` or `YYYY-MM-DDTHH:mm` (local school time, no zone). */
    start: string;
    end: string;
    location: string;
    note: string;
}
export interface MarkdownProps {
    source: string;
}
/** Custom HTML, printed as written; only a Superadmin may add or change it (`pages.save`, `posts.*`). */
export interface HtmlProps {
    html: string;
}
/** A Page's banner; `''` = none (an empty title prints the Page title). */
export interface BannerProps {
    eyebrow: string;
    title: string;
    lead: string;
    /** On a Department's Page: print the Department's name and description instead. */
    departmentIntro: boolean;
}
/** A Page's Carousel stores no props: its Slides and display follow the Page's scope. */
export type CarouselProps = Record<string, never>;
/** The newest Posts of the Page's scope; `heading` `''` = the usual one. */
export interface PostListProps {
    heading: string;
    /** How many Posts: 3 to 12. */
    limit: number;
}
/** The newest Downloads of the Page's scope; `heading` `''` = `Downloads`. */
export interface DownloadListProps {
    heading: string;
    /** How many Downloads: 3 to 24. */
    limit: number;
    /** One Download directory of the Page's scope; null (or a directory of another scope) = all of them. */
    directoryId: number | null;
}
/** Where an Org chart's People come from: the Page's own Department, a chosen Department, or the Block's `people`. */
export type OrgChartSource = 'page' | 'department' | 'custom';
/** One Person of a custom Org chart; `parentId` null = top level. */
export interface OrgPerson {
    id: string;
    name: string;
    role: string;
    /** A safe image address, or `''` (no photo). */
    imageUrl: string;
    parentId: string | null;
}
/** An Org chart; `heading` `''` = the usual one. */
export interface OrgChartProps {
    heading: string;
    source: OrgChartSource;
    /** The Department shown when `source` is `department`. */
    departmentId: number | null;
    /** The People shown when `source` is `custom`, in list order (at most `ORG_CHART_MAX_PEOPLE`). */
    people: OrgPerson[];
}
/** Every Department as a card; `heading` `''` = the usual one. */
export interface DepartmentCardsProps {
    heading: string;
    /** The Departments shown, in the site's order whatever the list's: null = every one (also those added later). */
    departmentIds: number[] | null;
}

export interface PropsByType {
    section: SectionProps;
    row: RowProps;
    grid: GridProps;
    columns: ColumnsProps;
    spacer: SpacerProps;
    divider: DividerProps;
    heading: HeadingProps;
    paragraph: ParagraphProps;
    list: ListProps;
    quote: QuoteProps;
    button: ButtonProps;
    link: LinkProps;
    badges: BadgesProps;
    card: CardProps;
    image: ImageProps;
    table: TableProps;
    accordion: AccordionProps;
    callout: CalloutProps;
    stats: StatsProps;
    video: VideoProps;
    event: EventProps;
    banner: BannerProps;
    carousel: CarouselProps;
    'post-list': PostListProps;
    'download-list': DownloadListProps;
    'org-chart': OrgChartProps;
    'department-cards': DepartmentCardsProps;
    markdown: MarkdownProps;
    html: HtmlProps;
    album: AlbumProps;
}

export type BlockType = keyof PropsByType;

export type Block<T extends BlockType = BlockType> = {
    [K in T]: {
        id: string;
        type: K;
        props: PropsByType[K];
        /** The `id` its root element prints (`anchors.ts`); absent = none. */
        anchor?: string;
        /** Only for container types (see `CONTAINER_TYPES` in `registry.ts`). */
        children?: Block[];
    };
}[T];

export interface BlockDocument {
    type: typeof DOCUMENT_TYPE;
    version: typeof DOCUMENT_VERSION;
    blocks: Block[];
}

export interface BlockMeta {
    label: string;
    group: 'Layout' | 'Content' | 'Media' | 'Page' | 'Advanced' | 'Legacy';
    description: string;
}

export const BLOCK_GROUPS = ['Layout', 'Content', 'Media', 'Page', 'Advanced', 'Legacy'] as const;
