/**
 * The Block type registry: one module per Block type (`block-types/`), looked up by validation, rendering,
 * plain-text extraction, the palette and the editor. The mapped type makes the compiler reject a Block type
 * without a module, so adding one to `PropsByType` forces a module and a line here. The editor's icon and
 * Inspector panel are one module per type in `components/admin/editor/block-types/`, checked against this list.
 * Key order is the palette order.
 */
import { allowedIn, allowedOn, type BlockTypeModule, type DocumentContext } from './block-type';
import { accordion } from './block-types/accordion';
import { album } from './block-types/album';
import { badges } from './block-types/badges';
import { banner } from './block-types/banner';
import { button } from './block-types/button';
import { callout } from './block-types/callout';
import { card } from './block-types/card';
import { carousel } from './block-types/carousel';
import { columns } from './block-types/columns';
import { departmentCards } from './block-types/department-cards';
import { divider } from './block-types/divider';
import { downloadList } from './block-types/download-list';
import { event } from './block-types/event';
import { grid } from './block-types/grid';
import { heading } from './block-types/heading';
import { html } from './block-types/html';
import { image } from './block-types/image';
import { link } from './block-types/link';
import { list } from './block-types/list';
import { markdown } from './block-types/markdown';
import { orgChart } from './block-types/org-chart';
import { paragraph } from './block-types/paragraph';
import { postList } from './block-types/post-list';
import { quote } from './block-types/quote';
import { row } from './block-types/row';
import { section } from './block-types/section';
import { spacer } from './block-types/spacer';
import { stats } from './block-types/stats';
import { table } from './block-types/table';
import { video } from './block-types/video';
import { BLOCK_GROUPS, type BlockMeta, type BlockType } from './types';

export const BLOCK_REGISTRY: { [T in BlockType]: BlockTypeModule<T> } = {
    section,
    row,
    grid,
    columns,
    spacer,
    divider,
    heading,
    paragraph,
    list,
    quote,
    button,
    link,
    badges,
    card,
    image,
    album,
    table,
    accordion,
    callout,
    stats,
    video,
    event,
    banner,
    carousel,
    'post-list': postList,
    'download-list': downloadList,
    'org-chart': orgChart,
    'department-cards': departmentCards,
    markdown,
    html,
};

/** Every Block type in palette order. */
export const BLOCK_TYPES = Object.keys(BLOCK_REGISTRY) as [BlockType, ...BlockType[]];

/** Block types that hold child blocks. */
export const CONTAINER_TYPES = BLOCK_TYPES.filter((type) => 'container' in BLOCK_REGISTRY[type]);

/** Block types that only a Page document may hold (`Registry::pageOnlyTypes` in PHP), in palette order. */
export const PAGE_ONLY_TYPES = BLOCK_TYPES.filter((type) => 'pageOnly' in BLOCK_REGISTRY[type]);

/** Block types that only a Department's Page may hold (`Registry::departmentOnlyTypes` in PHP), in palette order. */
export const DEPARTMENT_ONLY_TYPES = BLOCK_TYPES.filter((type) => 'departmentOnly' in BLOCK_REGISTRY[type]);

/** Block types the editor canvas shows as the server prints them (`pages.preview`), in palette order. */
export const SERVER_PREVIEW_TYPES = BLOCK_TYPES.filter((type) => 'serverPreview' in BLOCK_REGISTRY[type]);

export function isBlockType(type: unknown): type is BlockType {
    return typeof type === 'string' && Object.hasOwn(BLOCK_REGISTRY, type);
}

export function isContainerType(type: BlockType): boolean {
    return CONTAINER_TYPES.includes(type);
}

/** The module of a Block type known only at runtime: its props and blocks are the union over all types. */
export function blockModule(type: BlockType): BlockTypeModule<BlockType> {
    return BLOCK_REGISTRY[type];
}

/**
 * The palette of a document context and a Page scope (`onDepartment`: a Department's Page, the default): each
 * group's allowed Block types in palette order; empty groups dropped.
 */
export function paletteGroups(
    context: DocumentContext,
    onDepartment = true,
): { group: BlockMeta['group']; types: BlockType[] }[] {
    return BLOCK_GROUPS.map((group) => ({
        group,
        types: BLOCK_TYPES.filter(
            (type) =>
                BLOCK_REGISTRY[type].meta.group === group &&
                allowedIn(blockModule(type), context) &&
                allowedOn(blockModule(type), onDepartment),
        ),
    })).filter((entry) => entry.types.length > 0);
}
