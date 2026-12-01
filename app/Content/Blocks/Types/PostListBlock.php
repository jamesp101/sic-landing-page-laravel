<?php

declare(strict_types=1);

namespace App\Content\Blocks\Types;

use App\Content\Blocks\BlockType;
use App\Content\Blocks\Frame;
use App\Content\Blocks\HeadingClaim;
use App\Content\Blocks\Limits;
use App\Content\Blocks\PageBlock;
use App\Content\Blocks\PageData;
use App\Content\Blocks\PriorityOffer;
use App\Content\Blocks\RenderContext;
use App\Content\Blocks\RenderKit;
use App\Content\Blocks\Z;
use App\Content\Js;
use stdClass;

/**
 * The newest Posts of the Page's scope (its Department, else the Main site) as cards, with a link to all of them.
 * Its HTML needs the Page, so it renders only with a data context (`$ctx->data`): the `posts` partial, which on the
 * Main site always prints (an empty state when there are no Posts) and on a Department prints nothing while the
 * Department has no Posts. Without a data context it prints `''` publicly and a placeholder card on the canvas,
 * which `post-list.ts` prints byte-identically.
 *
 * Every Post list on a Page is cut from one newest-first list read at the Page's widest Post list limit
 * ({@see PageData::once()}); the Department's Post count is read once too. A non-empty public list notes itself on
 * the `itemLists` channel (its ItemList JSON-LD). Its first pictured card bids for the Page's high-priority image.
 */
final class PostListBlock extends BlockType implements PageBlock
{
    public const TYPE = 'post-list';

    /** How many Posts a list shows. @var array{min: int, max: int, default: int} */
    public const LIMIT = ['min' => 3, 'max' => 12, 'default' => 6];

    /** The heading on the Main site when the Block stores none. */
    public const HEADING_MAIN = 'Latest from San Isidro';

    /** The heading on a Department's Page when the Block stores none. */
    public const HEADING_DEPARTMENT = 'Announcements & events';

    /** Memo keys ({@see PageData::once()}): the newest Posts at the widest limit, the Department's Post count. */
    private const POSTS = 'posts';

    private const POST_COUNT = 'postCount';

    public function meta(): array
    {
        return ['label' => 'Post list', 'group' => 'Page', 'description' => 'The newest Posts of this page’s Department or the Main site.'];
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

    public function defaults(): array
    {
        return ['heading' => '', 'limit' => self::LIMIT['default']];
    }

    public function schema(): array
    {
        return Z::object([
            'heading' => Z::str(Limits::LABEL),
            'limit' => Z::int(self::LIMIT['min'], self::LIMIT['max'], self::LIMIT['default']),
        ]);
    }

    public function html(array $block, RenderContext $ctx): string
    {
        $data = $ctx->data;
        if ($data === null) {
            return $ctx->editor ? self::placeholder($block, $ctx) : '';
        }
        $department = $data->department;
        $departmentId = $data->departmentId();
        $posts = self::posts($block, $data);
        $heading = self::heading($block, $department !== null);
        $html = trim($data->reader->partial('posts', [
            'key' => $block['id'],
            'posts' => $posts,
            'postCount' => $departmentId === null || $posts === []
                ? null
                : $data->once(self::POST_COUNT, fn (): int => $data->reader->postCount($departmentId)),
            'heading' => $heading,
            'department' => $department === null ? null : ['id' => $department['id'], 'name' => $department['name']],
            'priorityIndex' => $ctx->plan?->priority($block),
        ]));
        if ($ctx->editor) {
            // An empty Department list prints nothing; the canvas still needs something to select.
            return $html === '' ? self::placeholder($block, $ctx) : '<div'.$ctx->hooks($block).'>'.$html.'</div>';
        }
        if ($posts !== []) {
            $data->note('itemLists', ['kind' => 'posts', 'heading' => $heading, 'items' => $posts]);
        }

        return $ctx->wrap($block, $html);
    }

    /** The list's heading never enters `search_text`: it is not the Page's own prose. */
    public function text(stdClass $props): array
    {
        return [];
    }

    public function headingClaim(array $block, PageData $data): HeadingClaim
    {
        return HeadingClaim::None;
    }

    /** The first pictured card of this list (tier 2: below a Carousel with Slides, beside a brand hero). */
    public function priorityOffer(array $block, PageData $data, bool $h1): ?PriorityOffer
    {
        foreach (self::posts($block, $data) as $index => $post) {
            if (! empty($post['imageUrl'])) {
                return new PriorityOffer(2, $index);
            }
        }

        return null;
    }

    /**
     * The Block's Posts: the memoised newest list at the Page's widest Post list limit, cut to this Block's limit.
     * The Block's own limit counts too, for a render whose top level does not hold it.
     *
     * @param  array<string, mixed>  $block
     * @return list<array<string, mixed>>
     */
    private static function posts(array $block, PageData $data): array
    {
        $limit = $block['props']['limit'];
        $widest = $limit;
        foreach ($data->topLevel() as $other) {
            if (($other['type'] ?? null) === self::TYPE) {
                $widest = max($widest, (int) ($other['props']['limit'] ?? 0));
            }
        }
        $departmentId = $data->departmentId();

        return array_slice($data->once(self::POSTS, fn (): array => $data->reader->posts($widest, $departmentId)), 0, $limit);
    }

    /** The stored heading (trimmed), else the usual one of the Main site or of a Department. */
    private static function heading(array $block, bool $onDepartment): string
    {
        $heading = Js::trim($block['props']['heading']);
        if ($heading !== '') {
            return $heading;
        }

        return $onDepartment ? self::HEADING_DEPARTMENT : self::HEADING_MAIN;
    }

    /** The canvas card without a data context; `post-list.ts` prints the same bytes. */
    private static function placeholder(array $block, RenderContext $ctx): string
    {
        $p = $block['props'];
        $heading = Js::blank($p['heading']) ? '' : '<p class="mt-1">'.RenderKit::esc($p['heading']).'</p>';

        return '<div class="rounded-xl border border-dashed border-border bg-surface-alt p-6 text-center text-sm text-muted-foreground"'.$ctx->hooks($block).'>'
            .'<p class="font-semibold">Post list · '.$p['limit'].' newest</p>'.$heading.'</div>';
    }
}
