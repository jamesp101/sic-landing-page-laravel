import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { esc } from '../render-kit';
import { label } from '../schema-kit';

/** The heading when the Block stores none (`OrgChartBlock::HEADING`); the Inspector shows it as the placeholder. */
export const ORG_CHART_HEADING = 'Leadership & faculty';

/**
 * The Org chart of the Page's Department; only a Department's Page may hold it. Its public HTML needs the
 * Department's People, which only the server has, so here it prints `''` publicly and a placeholder card on the
 * canvas, byte-identical to `OrgChartBlock.php`.
 */
export const orgChart: BlockTypeModule<'org-chart'> = {
    meta: { label: 'Org chart', group: 'Page', description: 'The People of this page’s Department.' },
    rootOnly: true,
    pageOnly: true,
    departmentOnly: true,
    serverPreview: true,
    defaults: () => ({ heading: '' }),
    schema: z.object({ heading: label }),
    html(block, ctx) {
        if (!ctx.editor) return '';
        const { heading } = block.props;
        return `<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"${ctx.hooks(block)}><p class="font-semibold">Org chart</p><p class="mt-1">${esc(heading.trim() ? heading : ORG_CHART_HEADING)}</p></div>`;
    },
    // The chart's heading never enters `search_text`: it is not the Page's own prose.
    text: () => [],
};
