<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Frame;
use App\Content\Blocks\Limits;
use App\Content\Blocks\PageData;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\Urls;
use App\Content\Blocks\Z;
use App\Content\Js;
use Closure;
use stdClass;

/**
 * An Org chart: People nested under their Managers, from one of three `source`s. `page` (the default, and what a
 * stored Block without `source` reads as): the Members of the Page's own Department, so a Main site Page may not hold
 * it ({@see mainSiteIssue()}: `pages.save` refuses it, a Main site Page that still holds one prints nothing).
 * `department`: the Members of the Department `departmentId`, anywhere. `custom`: the `people` typed into the Block,
 * anywhere. Its HTML needs the Page's data, so it renders only with a data context (`$ctx->data`): the `org-chart`
 * partial, which prints nothing while the chart has no People. Without a data context it prints `''` publicly and a
 * placeholder card on the canvas, which `org-chart.ts` prints byte-identically.
 *
 * Every Org chart of the same Department prints the same Members, read once ({@see MEMO}, per Department); the
 * Department page's JSON-LD reuses the read of the Page's own Department. Only the first one carries the `#org-chart`
 * anchor and the chart's `<style>`: each Block renders on its own, so Blade's `@once` cannot keep the style to one copy.
 */
final class OrgChartBlock extends BlockType
{
    public const TYPE = 'org-chart';

    /** Memo key ({@see PageData::once()}) of the Page's Department's Members; the Department page's JSON-LD reads it too. */
    public const MEMO = 'orgChart';

    /** The heading when the Block stores none. */
    public const HEADING = 'Leadership & faculty';

    public const SOURCES = ['page', 'department', 'custom'];

    /** At most this many People in a custom chart; normalising keeps the first ones. */
    public const MAX_PEOPLE = 60;

    /** A Person's id: at most this many characters. */
    public const PERSON_ID = 32;

    public function meta(): array
    {
        return ['label' => 'Org chart', 'group' => 'Page', 'description' => 'The People of a Department, or a chart of your own.'];
    }

    public function rootOnly(): bool
    {
        return true;
    }

    /** Posts render without the Page's data, so it stays page-only. */
    public function pageOnly(): bool
    {
        return true;
    }

    /** Only the chart of the Page's own Department needs a Department's Page. */
    public function mainSiteIssue(array $props): ?string
    {
        return ($props['source'] ?? 'page') === 'page' ? "This element can only be used on a Department's Page." : null;
    }

    /** The chart prints its own `<section>` and page frame, so it sits outside the framed content flow. */
    public function frame(): Frame
    {
        return Frame::Bleed;
    }

    /** A data Block outside the page-wide plan: the editor canvas still shows the server's HTML for it. */
    public function serverPreview(): bool
    {
        return true;
    }

    public function defaults(): array
    {
        return ['heading' => '', 'source' => 'page', 'departmentId' => null, 'people' => []];
    }

    public function schema(): array
    {
        return Z::object([
            'heading' => Z::str(Limits::LABEL),
            'source' => Z::enum(self::SOURCES, 'page'),
            'departmentId' => Z::int(1, Limits::ID, null, true),
            'people' => Z::transform(Z::array(Z::object([
                'id' => Z::str(self::PERSON_ID),
                'name' => Z::str(Limits::LABEL),
                'role' => Z::str(Limits::LABEL),
                'imageUrl' => Z::str(Limits::URL),
                'parentId' => Z::nullableStr(self::PERSON_ID),
            ])), self::normalisePeople(...)),
        ]);
    }

    public function rules(array $props, Closure $report): void
    {
        if ($props['source'] === 'department' && $props['departmentId'] === null) {
            $report('Choose a department.', ['departmentId']);
        }
        if ($props['source'] !== 'custom') {
            return;
        }
        foreach ($props['people'] as $i => $person) {
            $n = $i + 1;
            if (Js::blank($person['name'])) {
                $report("Person {$n}: Enter a name.", ['people', $i, 'name']);
            }
            if ($person['imageUrl'] !== '' && Urls::safeImageSrc($person['imageUrl']) === null) {
                $report("Person {$n}: This photo address is not allowed.", ['people', $i, 'imageUrl']);
            }
        }
    }

    /**
     * The People as stored: those with an empty or repeated id dropped, at most {@see MAX_PEOPLE}; a `parentId` that
     * names nobody else becomes null (a top-level Person), and each cycle is broken at its first Person in list
     * order. Twin of `normaliseOrgPeople` in `org-chart.ts`.
     *
     * @param  list<array{id: string, name: string, role: string, imageUrl: string, parentId: ?string}>  $people
     * @return list<array{id: string, name: string, role: string, imageUrl: string, parentId: ?string}>
     */
    public static function normalisePeople(array $people): array
    {
        $kept = [];
        foreach ($people as $person) {
            if (count($kept) >= self::MAX_PEOPLE) {
                break;
            }
            if ($person['id'] !== '' && ! isset($kept[$person['id']])) {
                $kept[$person['id']] = $person;
            }
        }
        foreach ($kept as $id => $person) {
            $parent = $person['parentId'];
            if ($parent !== null && ($parent === (string) $id || ! isset($kept[$parent]))) {
                $kept[$id]['parentId'] = null;
            }
        }
        foreach (array_keys($kept) as $id) {
            $id = (string) $id;
            $cursor = $kept[$id]['parentId'];
            for ($steps = 0; $cursor !== null && $steps < count($kept); $steps++) {
                if ($cursor === $id) {
                    $kept[$id]['parentId'] = null;
                    break;
                }
                $cursor = $kept[$cursor]['parentId'];
            }
        }

        return array_values($kept);
    }

    /**
     * The People of a custom chart as the partial's nodes (`id`, `name`, `role`, `imageUrl`, `imageSmallUrl`,
     * `children`): top-level People and each Person's reports in list order, every photo filtered. Twin of
     * `orgPeopleTree` in `org-chart.ts`.
     *
     * @param  list<array{id: string, name: string, role: string, imageUrl: string, parentId: ?string}>  $people
     * @return list<array<string, mixed>>
     */
    public static function peopleTree(array $people): array
    {
        $reports = [];
        foreach ($people as $person) {
            $reports[$person['parentId'] === null ? '' : 'p'.$person['parentId']][] = $person;
        }
        $seen = [];
        $build = static function (array $person) use (&$build, &$seen, $reports): array {
            $seen[$person['id']] = true;
            $children = [];
            foreach ($reports['p'.$person['id']] ?? [] as $child) {
                if (! isset($seen[$child['id']])) {
                    $children[] = $build($child);
                }
            }

            return [
                'id' => $person['id'],
                'name' => $person['name'],
                'role' => $person['role'],
                'imageUrl' => Urls::safeImageSrc($person['imageUrl']) ?? '',
                'imageSmallUrl' => null,
                'children' => $children,
            ];
        };

        return array_map($build, $reports[''] ?? []);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $data = $ctx->data;
        if ($data === null) {
            return $ctx->editor ? self::placeholder($block, $ctx) : '';
        }
        $props = $block['props'];
        $notice = null;
        $members = match ($props['source'] ?? 'page') {
            'custom' => self::peopleTree($props['people']),
            'department' => self::departmentMembers($props['departmentId'], $data, $notice),
            default => self::pageMembers($data, $notice),
        };
        if ($members === []) {
            // Nothing to print publicly; the canvas still needs something to select.
            return $ctx->editor ? self::placeholder($block, $ctx, $notice) : '';
        }
        $first = $ctx->plan?->isFirstOfType($block) ?? true;
        $heading = Js::trim($props['heading']);
        $html = trim($data->reader->partial('org-chart', [
            'key' => $block['id'],
            'first' => $first,
            'styles' => $first,
            'heading' => $heading !== '' ? $heading : null,
            'members' => $members,
        ]));
        if ($ctx->editor) {
            return $html === '' ? self::placeholder($block, $ctx) : '<div'.$ctx->hooks($block).'>'.$html.'</div>';
        }

        return $ctx->wrap($block, $html);
    }

    /** The chart's heading and People never enter `search_text`: they are not the Page's own prose. */
    public function text(stdClass $props): array
    {
        return [];
    }

    /**
     * The Members of the Page's own Department (read once per render, {@see MEMO}); `[]` on the Main site.
     *
     * @return list<array<string, mixed>>
     */
    private static function pageMembers(PageData $data, ?string &$notice): array
    {
        $departmentId = $data->departmentId();
        if ($departmentId === null) {
            $notice = 'A Main site page has no department of its own. Choose a department or a custom chart.';

            return [];
        }

        return $data->once(self::MEMO, fn (): array => $data->reader->orgChart($departmentId));
    }

    /**
     * The Members of the chosen Department, read once per render and Department; `[]` without one or when it no
     * longer exists (the canvas then says so).
     *
     * @return list<array<string, mixed>>
     */
    private static function departmentMembers(?int $departmentId, PageData $data, ?string &$notice): array
    {
        if ($departmentId === null) {
            return [];
        }
        if ($departmentId === $data->departmentId()) {
            return $data->once(self::MEMO, fn (): array => $data->reader->orgChart($departmentId));
        }
        $members = $data->once(self::MEMO.':'.$departmentId, fn (): ?array => $data->reader->departmentOrgChart($departmentId));
        if ($members === null) {
            $notice = 'The chosen department no longer exists. Choose another one.';

            return [];
        }

        return $members;
    }

    /**
     * The canvas card: without a data context `org-chart.ts` prints the same bytes; with one the server may add a
     * `$notice` (why the chart is empty).
     */
    private static function placeholder(array $block, RenderContext $ctx, ?string $notice = null): string
    {
        $props = $block['props'];
        $heading = $props['heading'];
        $count = count($props['people'] ?? []);
        $title = match ($props['source'] ?? 'page') {
            'department' => 'Org chart · A department',
            'custom' => 'Org chart · '.$count.' '.($count === 1 ? 'person' : 'people'),
            default => 'Org chart',
        };
        $note = $notice === null ? '' : '<p class="mt-2 text-destructive">'.RenderKit::esc($notice).'</p>';

        return '<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"'.$ctx->hooks($block).'>'
            .'<p class="font-semibold">'.$title.'</p><p class="mt-1">'.RenderKit::esc(Js::blank($heading) ? self::HEADING : $heading).'</p>'.$note.'</div>';
    }
}
