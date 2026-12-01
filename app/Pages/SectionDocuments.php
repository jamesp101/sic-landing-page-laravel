<?php

namespace App\Pages;

use App\Carousel\JsText;
use App\Content\Blocks\Types\DownloadListBlock;
use App\Content\Blocks\Types\PostListBlock;
use App\Content\Content;

/**
 * Page sections → the top-level Blocks of a page-context document. Pure: it reads and writes nothing. It is the one
 * mapping that `sic:page-documents` and `sic:pages-cutover` use.
 *
 * - `banner` → `banner`, `posts` → `post-list`, `downloads` → `download-list`, `org-chart` → `org-chart`,
 *   `departments` → `department-cards`, `carousel` → `carousel`. Text settings are trimmed like JavaScript
 *   (`null` → `''`), limits are clamped to the Block's range (a non-integer takes the default), and an Org chart is
 *   left out on a Main site Page, where it never printed.
 * - `rich`: a Block document's top-level Blocks are spliced in place, Legacy Markdown becomes one `markdown` Block,
 *   and empty content gives nothing. A Block document that does not validate gives nothing and is reported as
 *   unreadable (it printed nothing either).
 * - A switched-off section is left out and counted (its row is kept). An unknown type is left out.
 *
 * Ids must be unique across the whole document: data Blocks get `s1`, `s2`, … (skipping ids already taken), and an
 * id inside Rich content is kept unless an earlier Block took it, nested ones included.
 */
final class SectionDocuments
{
    /** The section type names it reads (the stored `page_sections.type` values). */
    public const BANNER = 'banner';

    public const RICH = 'rich';

    public const CAROUSEL = 'carousel';

    public const POSTS = 'posts';

    public const ORG_CHART = 'org-chart';

    public const DEPARTMENTS = 'departments';

    public const DOWNLOADS = 'downloads';

    /**
     * @param  list<array{type: string, enabled: bool, settings: mixed, content: ?string}>  $sections  display order
     * @param  bool  $onDepartment  the Page belongs to a Department (an Org chart is left out on the Main site)
     */
    public static function convert(array $sections, bool $onDepartment): SectionDocument
    {
        $taken = [];
        $next = 1;
        $fresh = function () use (&$taken, &$next): string {
            do {
                $id = 's'.$next++;
            } while (isset($taken[$id]));
            $taken[$id] = true;

            return $id;
        };
        $blocks = [];
        $kept = [];
        $switchedOff = 0;
        $unreadable = [];

        foreach (array_values($sections) as $index => $section) {
            if (! $section['enabled']) {
                $switchedOff++;

                continue;
            }
            $settings = is_array($section['settings'] ?? null) ? $section['settings'] : [];
            $heading = self::text($settings['heading'] ?? null);
            $made = match ($section['type']) {
                self::BANNER => [self::block($fresh(), 'banner', [
                    'eyebrow' => self::text($settings['eyebrow'] ?? null),
                    'title' => self::text($settings['title'] ?? null),
                    'lead' => self::text($settings['lead'] ?? null),
                    'departmentIntro' => ($settings['departmentIntro'] ?? null) === true,
                ])],
                self::POSTS => [self::block($fresh(), 'post-list', [
                    'heading' => $heading,
                    'limit' => self::limit($settings['limit'] ?? null, PostListBlock::LIMIT),
                ])],
                self::DOWNLOADS => [self::block($fresh(), 'download-list', [
                    'heading' => $heading,
                    'limit' => self::limit($settings['limit'] ?? null, DownloadListBlock::LIMIT),
                ])],
                self::ORG_CHART => $onDepartment ? [self::block($fresh(), 'org-chart', ['heading' => $heading])] : [],
                self::DEPARTMENTS => [self::block($fresh(), 'department-cards', ['heading' => $heading])],
                self::CAROUSEL => [self::block($fresh(), 'carousel', [])],
                self::RICH => self::rich($section['content'] ?? null, $index, $unreadable),
                default => [],
            };
            if ($made === []) {
                continue;
            }
            if ($section['type'] === self::RICH) {
                // Rich content keeps its ids; one that an earlier Block took gets a fresh one. A loop, not an arrow
                // function: that would claim the ids in a copy of `$taken`.
                foreach ($made as $i => $block) {
                    $made[$i] = self::claimIds($block, $taken, $fresh);
                }
            }
            array_push($blocks, ...$made);
            $kept[] = $index;
        }

        return new SectionDocument($blocks, $kept, $switchedOff, $unreadable);
    }

    /**
     * The top-level Blocks a Rich section holds, read as it printed (post context).
     *
     * @param  list<int>  $unreadable
     * @return list<array<string, mixed>>
     */
    private static function rich(?string $content, int $index, array &$unreadable): array
    {
        if ($content === null || JsText::trim($content) === '') {
            return [];
        }
        $parsed = Content::parseContent($content);
        if ($parsed->format === 'markdown') {
            return [['id' => '', 'type' => 'markdown', 'props' => ['source' => $content]]];
        }
        if ($parsed->format !== 'blocks') {
            return [];
        }
        if (! $parsed->check()['ok']) {
            $unreadable[] = $index;

            return [];
        }

        return $parsed->blocks();
    }

    /**
     * `$block` and its subtree with every id unique in the document: a taken (or missing) id gets a fresh one.
     *
     * @param  array<string, true>  $taken
     */
    private static function claimIds(array $block, array &$taken, \Closure $fresh): array
    {
        $id = (string) $block['id'];
        if ($id === '' || isset($taken[$id])) {
            $id = $fresh();
        } else {
            $taken[$id] = true;
        }
        $block['id'] = $id;
        if (isset($block['children'])) {
            foreach ($block['children'] as $i => $child) {
                $block['children'][$i] = self::claimIds($child, $taken, $fresh);
            }
        }

        return $block;
    }

    /** @return array{id: string, type: string, props: array<string, mixed>} */
    private static function block(string $id, string $type, array $props): array
    {
        return ['id' => $id, 'type' => $type, 'props' => $props];
    }

    /** Stored text, trimmed like JavaScript; anything else (null included) is `''`. */
    private static function text(mixed $value): string
    {
        return is_string($value) ? JsText::trim($value) : '';
    }

    /**
     * A stored limit clamped to `$range`, by JavaScript's `Number.isInteger` (a whole float such as 6.0 from JSON
     * counts); anything else is the default.
     *
     * @param  array{min: int, max: int, default: int}  $range
     */
    private static function limit(mixed $value, array $range): int
    {
        // Clamped before the cast: a float beyond the integer range would not convert to a defined integer.
        if (is_float($value) && is_finite($value) && floor($value) === $value) {
            $value = (int) max($range['min'], min($range['max'], $value));
        }
        if (! is_int($value)) {
            return $range['default'];
        }

        return max($range['min'], min($range['max'], $value));
    }
}
