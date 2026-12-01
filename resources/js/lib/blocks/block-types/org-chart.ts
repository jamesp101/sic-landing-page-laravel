import { z } from 'zod';
import type { BlockTypeModule } from '../block-type';
import { esc } from '../render-kit';
import { label, str } from '../schema-kit';
import { LIMITS, type OrgPerson } from '../types';
import { safeImageSrc } from '../urls';

/** The heading when the Block stores none (`OrgChartBlock::HEADING`); the Inspector shows it as the placeholder. */
export const ORG_CHART_HEADING = 'Leadership & faculty';

/** At most this many People in a custom chart (`OrgChartBlock::MAX_PEOPLE`); normalising keeps the first ones. */
export const ORG_CHART_MAX_PEOPLE = 60;

/** A Person's id: at most this many characters (`OrgChartBlock::PERSON_ID`). */
const PERSON_ID = 32;

/**
 * The People as stored: those with an empty or repeated id dropped, at most `ORG_CHART_MAX_PEOPLE`; a `parentId`
 * that names nobody else becomes null (a top-level Person), and each cycle is broken at its first Person in list
 * order. Twin of `OrgChartBlock::normalisePeople`.
 */
export function normaliseOrgPeople(people: readonly OrgPerson[]): OrgPerson[] {
    const kept = new Map<string, OrgPerson>();
    for (const person of people) {
        if (kept.size >= ORG_CHART_MAX_PEOPLE) break;
        if (person.id !== '' && !kept.has(person.id)) kept.set(person.id, { ...person });
    }
    for (const [id, person] of kept) {
        if (person.parentId !== null && (person.parentId === id || !kept.has(person.parentId))) person.parentId = null;
    }
    for (const [id, person] of kept) {
        let cursor = person.parentId;
        for (let steps = 0; cursor !== null && steps < kept.size; steps++) {
            if (cursor === id) {
                person.parentId = null;
                break;
            }
            cursor = kept.get(cursor)?.parentId ?? null;
        }
    }
    return [...kept.values()];
}

/** One node of the chart, as the `org-chart` partial prints it. */
export interface OrgPersonNode {
    id: string;
    name: string;
    role: string;
    imageUrl: string;
    imageSmallUrl: null;
    children: OrgPersonNode[];
}

/**
 * The People of a custom chart as the partial's nodes: top-level People and each Person's reports in list order,
 * every photo filtered. Twin of `OrgChartBlock::peopleTree`.
 */
export function orgPeopleTree(people: readonly OrgPerson[]): OrgPersonNode[] {
    const reports = new Map<string | null, OrgPerson[]>();
    for (const person of people) reports.set(person.parentId, [...(reports.get(person.parentId) ?? []), person]);
    const seen = new Set<string>();
    const build = (person: OrgPerson): OrgPersonNode => {
        seen.add(person.id);
        const children: OrgPersonNode[] = [];
        for (const child of reports.get(person.id) ?? []) if (!seen.has(child.id)) children.push(build(child));
        return {
            id: person.id,
            name: person.name,
            role: person.role,
            imageUrl: safeImageSrc(person.imageUrl) ?? '',
            imageSmallUrl: null,
            children,
        };
    };
    return (reports.get(null) ?? []).map(build);
}

const person = z.object({
    id: str(PERSON_ID),
    name: label,
    role: label,
    imageUrl: str(LIMITS.url),
    parentId: z.string().max(PERSON_ID, `Keep this under ${PERSON_ID} characters.`).nullable().default(null),
});

/** The first line of the canvas card. */
function title(source: string, count: number): string {
    if (source === 'department') return 'Org chart · A department';
    if (source === 'custom') return `Org chart · ${count} ${count === 1 ? 'person' : 'people'}`;
    return 'Org chart';
}

/**
 * An Org chart from one of three `source`s: the Page's own Department (`page`, the default; not on a Main site Page),
 * a chosen Department (`department`) or the Block's own `people` (`custom`). Its public HTML needs the server's
 * partial (and, for a Department, its People), so here it prints `''` publicly and a placeholder card on the canvas,
 * byte-identical to `OrgChartBlock.php`.
 */
export const orgChart: BlockTypeModule<'org-chart'> = {
    meta: { label: 'Org chart', group: 'Page', description: 'The People of a Department, or a chart of your own.' },
    rootOnly: true,
    pageOnly: true,
    serverPreview: true,
    mainSiteIssue: (props) =>
        props.source === 'page' ? "This element can only be used on a Department's Page." : null,
    defaults: () => ({ heading: '', source: 'page', departmentId: null, people: [] }),
    schema: z.object({
        heading: label,
        source: z.enum(['page', 'department', 'custom']).default('page'),
        departmentId: z.number().int().min(1).max(LIMITS.id).nullable().default(null),
        people: z.array(person).default([]).transform(normaliseOrgPeople),
    }),
    rules(props, report) {
        if (props.source === 'department' && props.departmentId === null)
            report('Choose a department.', ['departmentId']);
        if (props.source !== 'custom') return;
        props.people.forEach((p, i) => {
            if (!p.name.trim()) report(`Person ${i + 1}: Enter a name.`, ['people', i, 'name']);
            if (p.imageUrl !== '' && safeImageSrc(p.imageUrl) === null)
                report(`Person ${i + 1}: This photo address is not allowed.`, ['people', i, 'imageUrl']);
        });
    },
    html(block, ctx) {
        if (!ctx.editor) return '';
        const { heading, source, people } = block.props;
        return `<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"${ctx.hooks(block)}><p class="font-semibold">${title(source, people.length)}</p><p class="mt-1">${esc(heading.trim() ? heading : ORG_CHART_HEADING)}</p></div>`;
    },
    // The chart's heading and People never enter `search_text`: they are not the Page's own prose.
    text: () => [],
};
