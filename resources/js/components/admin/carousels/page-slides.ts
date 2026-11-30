/**
 * What the Page editor lends to the Inspector of a Carousel Block: how many Slides its scope has and which scope they
 * are, and a way to open them in the Page editor's slides dialog. Shared through Svelte context, so neither
 * `BlockEditor` nor the Inspector's `PanelProps`, which also serve Posts, carry carousel props.
 */
import { getContext, hasContext, setContext } from 'svelte';
import type { DesignerSlide } from '@/lib/designer-slide';
import type { DepartmentField } from '../shared/form-utils';

export interface PageSlidesHost {
    /** `Slides::pageDesignerSlides` for the loaded scope; null = the Page is not created yet. */
    readonly slides: DesignerSlide[] | null;
    /** The Page's Department field: its options name the scopes. */
    readonly departmentField: DepartmentField;
    /** The scope `slides` were loaded for (null = Main site). */
    readonly loadedDepartmentId: number | null;
    /** The Department field as it is now, saved or not. */
    readonly currentDepartmentId: number | null;
    /** The slides dialog is open. */
    readonly editing: boolean;
    /** Opens the slides dialog (the Slide designer); nothing happens before the Page is created. */
    open(): void;
}

const PAGE_SLIDES = Symbol('page-slides');

/** Called by the Page editor while it initialises: its Block editor's Carousel Blocks reach the host. */
export function setPageSlides(host: PageSlidesHost): void {
    setContext(PAGE_SLIDES, host);
}

/** The host of the surrounding Page editor; null anywhere else (a Post's editor). Call while a component initialises. */
export function pageSlides(): PageSlidesHost | null {
    return hasContext(PAGE_SLIDES) ? getContext<PageSlidesHost>(PAGE_SLIDES) : null;
}
