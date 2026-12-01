/**
 * What the Page editor lends to the Inspector panels of its data Blocks: the Departments (Department cards) and the
 * Download directories the signed-in user sees (Download list), from the island prop `options`
 * (`PageController::editorOptions`), plus the Page's Department as it is now. Shared through Svelte context, so
 * neither `BlockEditor` nor the Inspector's `PanelProps`, which also serve Posts, carry Page props.
 */
import { getContext, hasContext, setContext } from 'svelte';

export interface PageOptions {
    /** Every Department, in the site's order. */
    departments: { id: number; name: string }[];
    /** The Download directories of the Page's scope as loaded (`directoriesDepartmentId`); null = Main site. */
    directories: { id: number; name: string; departmentId: number | null }[];
    /** The scope `directories` belong to: the Page's Department when the screen loaded (null = Main site). */
    directoriesDepartmentId: number | null;
    /** The Page's Department field as it is now, saved or not (null = Main site). Expose it as a getter. */
    readonly currentDepartmentId?: number | null;
}

const PAGE_OPTIONS = Symbol('page-options');

/** Called by the Page editor while it initialises: its Block editor's data Block panels reach the options. */
export function setPageOptions(options: PageOptions): void {
    setContext(PAGE_OPTIONS, options);
}

/** The options of the surrounding Page editor; null anywhere else (a Post's editor). Call while a component initialises. */
export function pageOptions(): PageOptions | null {
    return hasContext(PAGE_OPTIONS) ? getContext<PageOptions>(PAGE_OPTIONS) : null;
}
