<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Frame;
use App\Content\Blocks\Limits;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\Z;
use App\Content\Js;
use stdClass;

/**
 * The site's Departments as cards (`departmentIds` null: every one, also those added later; a list: only those, in the
 * site's order, ids of removed Departments ignored; `[]`: none), with an empty state while none are shown. Its HTML needs the site's Departments, so
 * it renders only with a data context (`$ctx->data->departments`): the `departments` partial. Without a data context
 * it prints `''` publicly and a placeholder card on the canvas, which `department-cards.ts` prints byte-identically.
 * Only the first one carries the `#departments` anchor (the Departments menu links to it).
 */
final class DepartmentCardsBlock extends BlockType
{
    public const TYPE = 'department-cards';

    /** The heading when the Block stores none. */
    public const HEADING = 'Our departments';

    /** How many Department ids `departmentIds` keeps. */
    public const MAX_DEPARTMENTS = 100;

    public function meta(): array
    {
        return ['label' => 'Department cards', 'group' => 'Page', 'description' => 'Every Department as a card.'];
    }

    public function rootOnly(): bool
    {
        return true;
    }

    public function pageOnly(): bool
    {
        return true;
    }

    /** The cards print their own `<section>` and page frame, so they sit outside the framed content flow. */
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
        return ['heading' => '', 'departmentIds' => null];
    }

    public function schema(): array
    {
        return Z::object([
            'heading' => Z::str(Limits::LABEL),
            'departmentIds' => Z::ids(self::MAX_DEPARTMENTS),
        ]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $data = $ctx->data;
        if ($data === null) {
            return $ctx->editor ? self::placeholder($block, $ctx) : '';
        }
        $heading = Js::trim($block['props']['heading']);
        $html = trim($data->reader->partial('departments', [
            'key' => $block['id'],
            'first' => $ctx->plan?->isFirstOfType($block) ?? true,
            'heading' => $heading !== '' ? $heading : null,
            'departments' => self::shown($block['props']['departmentIds'] ?? null, $data->departments),
        ]));

        return $ctx->editor ? '<div'.$ctx->hooks($block).'>'.$html.'</div>' : $html;
    }

    /** The cards' heading never enters `search_text`: it is not the Page's own prose. */
    public function text(stdClass $props): array
    {
        return [];
    }

    /**
     * The Department summaries the cards show: all of them for `null`, else those whose id is listed, in the site's
     * order (the list's own order and unknown ids do not count).
     *
     * @param  ?list<int>  $ids
     * @param  list<array>  $departments
     * @return list<array>
     */
    private static function shown(?array $ids, array $departments): array
    {
        if ($ids === null) {
            return $departments;
        }
        $wanted = array_flip($ids);

        return array_values(array_filter($departments, static fn (array $d): bool => isset($wanted[$d['id']])));
    }

    /** The canvas card without a data context; `department-cards.ts` prints the same bytes. */
    private static function placeholder(array $block, RenderContext $ctx): string
    {
        $heading = $block['props']['heading'];

        return '<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"'.$ctx->hooks($block).'>'
            .'<p class="font-semibold">Department cards</p><p class="mt-1">'.RenderKit::esc(Js::blank($heading) ? self::HEADING : $heading).'</p></div>';
    }
}
