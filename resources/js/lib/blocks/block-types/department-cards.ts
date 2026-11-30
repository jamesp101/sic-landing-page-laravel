import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { esc } from '../render-kit';
import { ids, label } from '../schema-kit';

/** The heading when the Block stores none (`DepartmentCardsBlock::HEADING`); the Inspector shows it as the placeholder. */
export const DEPARTMENT_CARDS_HEADING = 'Our departments';

/** How many Department ids `departmentIds` keeps (`DepartmentCardsBlock::MAX_DEPARTMENTS`). */
export const DEPARTMENT_CARDS_MAX = 100;

/**
 * The site's Departments as cards: `departmentIds` null shows every one (also those added later), a list only those
 * (in the site's order), `[]` none. Its public HTML needs the site's Departments, which only the server has, so here it
 * prints `''` publicly and a placeholder card on the canvas, byte-identical to `DepartmentCardsBlock.php`.
 */
export const departmentCards: BlockTypeModule<'department-cards'> = {
    meta: { label: 'Department cards', group: 'Page', description: 'Every Department as a card.' },
    rootOnly: true,
    pageOnly: true,
    serverPreview: true,
    defaults: () => ({ heading: '', departmentIds: null }),
    schema: z.object({ heading: label, departmentIds: ids(DEPARTMENT_CARDS_MAX) }),
    html(block, ctx) {
        if (!ctx.editor) return '';
        const { heading } = block.props;
        return `<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"${ctx.hooks(block)}><p class="font-semibold">Department cards</p><p class="mt-1">${esc(heading.trim() ? heading : DEPARTMENT_CARDS_HEADING)}</p></div>`;
    },
    // The cards' heading never enters `search_text`: it is not the Page's own prose.
    text: () => [],
};
