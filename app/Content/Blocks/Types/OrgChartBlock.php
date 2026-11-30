<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Frame;
use App\Content\Blocks\Limits;
use App\Content\Blocks\PageData;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\Z;
use App\Content\Js;
use stdClass;

/**
 * The Org chart of the Page's Department: its People nested under their Managers. Only a Department's Page may hold
 * it ({@see departmentOnly()}): `pages.save` refuses it on a Main site Page, the palette hides it there, and a Main
 * site Page that still holds one prints nothing. Its HTML needs the Page, so it renders only with a data context
 * (`$ctx->data`): the `org-chart` partial, which prints nothing while the Department has no People. Without a data
 * context it prints `''` publicly and a placeholder card on the canvas, which `org-chart.ts` prints byte-identically.
 *
 * Every Org chart on a Page prints the same Members, read once ({@see MEMO}); the Department page's JSON-LD reuses
 * that read. Only the first one carries the `#org-chart` anchor and the chart's `<style>`: each Block renders on its
 * own, so Blade's `@once` cannot keep the style to one copy.
 */
final class OrgChartBlock extends BlockType
{
    public const TYPE = 'org-chart';

    /** Memo key ({@see PageData::once()}) of the Department's Members; the Department page's JSON-LD reads it too. */
    public const MEMO = 'orgChart';

    /** The heading when the Block stores none. */
    public const HEADING = 'Leadership & faculty';

    public function meta(): array
    {
        return ['label' => 'Org chart', 'group' => 'Page', 'description' => 'The People of this page’s Department.'];
    }

    public function rootOnly(): bool
    {
        return true;
    }

    public function pageOnly(): bool
    {
        return true;
    }

    public function departmentOnly(): bool
    {
        return true;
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
        return ['heading' => ''];
    }

    public function schema(): array
    {
        return Z::object(['heading' => Z::str(Limits::LABEL)]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $data = $ctx->data;
        $departmentId = $data?->departmentId();
        if ($data === null || $departmentId === null) {
            // No data, or a Main site Page (only a Department has People): nothing to print.
            return $ctx->editor ? self::placeholder($block, $ctx) : '';
        }
        $first = $ctx->plan?->isFirstOfType($block) ?? true;
        $heading = Js::trim($block['props']['heading']);
        $html = trim($data->reader->partial('org-chart', [
            'key' => $block['id'],
            'first' => $first,
            'styles' => $first,
            'heading' => $heading !== '' ? $heading : null,
            'members' => $data->once(self::MEMO, fn (): array => $data->reader->orgChart($departmentId)),
        ]));
        if ($ctx->editor) {
            // A Department without People prints nothing; the canvas still needs something to select.
            return $html === '' ? self::placeholder($block, $ctx) : '<div'.$ctx->hooks($block).'>'.$html.'</div>';
        }

        return $html;
    }

    /** The chart's heading never enters `search_text`: it is not the Page's own prose. */
    public function text(stdClass $props): array
    {
        return [];
    }

    /** The canvas card without a data context; `org-chart.ts` prints the same bytes. */
    private static function placeholder(array $block, RenderContext $ctx): string
    {
        $heading = $block['props']['heading'];

        return '<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"'.$ctx->hooks($block).'>'
            .'<p class="font-semibold">Org chart</p><p class="mt-1">'.RenderKit::esc(Js::blank($heading) ? self::HEADING : $heading).'</p></div>';
    }
}
