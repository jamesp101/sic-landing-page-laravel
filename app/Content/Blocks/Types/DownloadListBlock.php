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
 * The newest Downloads of the Page's scope (its Department, else the Main site) with a link to all files. A
 * `directoryId` narrows the list (and the link) to that Download Directory, but only while the Directory belongs to
 * the Page's scope: one of another scope counts as null (all Directories), so moving a Page to another Department
 * never shows the old scope's files. Its HTML
 * needs the Page, so it renders only with a data context (`$ctx->data`): the `downloads` partial, which prints
 * nothing while the scope has no Downloads. Without a data context it prints `''` publicly and a placeholder card
 * on the canvas, which `download-list.ts` prints byte-identically.
 *
 * The Download lists of a Page that show the same Directory (or all) are cut from one newest-first list read at the
 * widest limit among them ({@see PageData::once()}, keyed by Directory); the scope's Directories are read once, and
 * only when a list names one. A non-empty public list notes itself on the `itemLists` channel (its ItemList
 * JSON-LD). Download cards have no images, so it bids for no priority slot.
 */
final class DownloadListBlock extends BlockType
{
    public const TYPE = 'download-list';

    /** How many Downloads a list shows. @var array{min: int, max: int, default: int} */
    public const LIMIT = ['min' => 3, 'max' => 24, 'default' => 6];

    /** The heading when the Block stores none. */
    public const HEADING = 'Downloads';

    /** Memo key ({@see PageData::once()}): the newest Downloads at the widest limit; a Directory's adds `:<name>`. */
    private const DOWNLOADS = 'downloads';

    /** Memo key ({@see PageData::once()}): the scope's Download Directories, id → name. */
    private const DIRECTORIES = 'downloadDirectories';

    public function meta(): array
    {
        return ['label' => 'Download list', 'group' => 'Page', 'description' => 'The newest Downloads with a link to all files.'];
    }

    public function rootOnly(): bool
    {
        return true;
    }

    public function pageOnly(): bool
    {
        return true;
    }

    /** The list prints its own `<section>` and page frame, so it sits outside the framed content flow. */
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
        return ['heading' => '', 'limit' => self::LIMIT['default'], 'directoryId' => null];
    }

    public function schema(): array
    {
        return Z::object([
            'heading' => Z::str(Limits::LABEL),
            'limit' => Z::int(self::LIMIT['min'], self::LIMIT['max'], self::LIMIT['default']),
            'directoryId' => Z::int(1, Limits::ID, null, true),
        ]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $data = $ctx->data;
        if ($data === null) {
            return $ctx->editor ? self::placeholder($block, $ctx) : '';
        }
        $directory = self::directory($block, $data);
        $files = self::files($block, $directory, $data);
        $heading = self::heading($block);
        $html = trim($data->reader->partial('downloads', [
            'key' => $block['id'],
            'files' => $files,
            'heading' => $heading,
            'href' => $data->reader->downloadsHref($data->departmentId(), $directory),
        ]));
        if ($ctx->editor) {
            // An empty list prints nothing; the canvas still needs something to select.
            return $html === '' ? self::placeholder($block, $ctx) : '<div'.$ctx->hooks($block).'>'.$html.'</div>';
        }
        if ($files !== []) {
            $data->note('itemLists', ['kind' => 'downloads', 'heading' => $heading, 'items' => $files]);
        }

        return $ctx->wrap($block, $html);
    }

    /** The list's heading never enters `search_text`: it is not the Page's own prose. */
    public function text(stdClass $props): array
    {
        return [];
    }

    /**
     * The name of the Directory the Block shows: its `directoryId` while that is a Directory of the Page's scope, else
     * null (all Directories). The scope's Directories are read once per render, and only for a Block that names one.
     *
     * @param  array<string, mixed>  $block
     */
    private static function directory(array $block, PageData $data): ?string
    {
        $id = $block['props']['directoryId'] ?? null;
        if (! is_int($id)) {
            return null;
        }
        $departmentId = $data->departmentId();

        return $data->once(self::DIRECTORIES, fn (): array => $data->reader->downloadDirectories($departmentId))[$id] ?? null;
    }

    /**
     * The Block's Downloads: the memoised newest list of its Directory (or all) at the widest limit of the Page's
     * Download lists that show the same one, cut to this Block's limit. The Block's own limit counts too, for a render
     * whose top level does not hold it.
     *
     * @param  array<string, mixed>  $block
     * @return list<array<string, mixed>>
     */
    private static function files(array $block, ?string $directory, PageData $data): array
    {
        $limit = $block['props']['limit'];
        $widest = $limit;
        foreach ($data->topLevel() as $other) {
            if (($other['type'] ?? null) === self::TYPE && self::directory($other, $data) === $directory) {
                $widest = max($widest, (int) ($other['props']['limit'] ?? 0));
            }
        }
        $departmentId = $data->departmentId();
        $key = $directory === null ? self::DOWNLOADS : self::DOWNLOADS.':'.$directory;

        return array_slice($data->once($key, fn (): array => $data->reader->downloads($widest, $departmentId, $directory)), 0, $limit);
    }

    /** The stored heading (trimmed), else `Downloads`. */
    private static function heading(array $block): string
    {
        $heading = Js::trim($block['props']['heading']);

        return $heading !== '' ? $heading : self::HEADING;
    }

    /** The canvas card without a data context; `download-list.ts` prints the same bytes. */
    private static function placeholder(array $block, RenderContext $ctx): string
    {
        $p = $block['props'];
        $heading = Js::blank($p['heading']) ? '' : '<p class="mt-1">'.RenderKit::esc($p['heading']).'</p>';

        return '<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"'.$ctx->hooks($block).'>'
            .'<p class="font-semibold">Download list · '.$p['limit'].' newest</p>'.$heading.'</div>';
    }
}
