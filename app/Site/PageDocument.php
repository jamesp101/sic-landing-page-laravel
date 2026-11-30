<?php

namespace App\Site;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\PageData;
use App\Content\Blocks\Types\CarouselBlock;
use App\Content\Blocks\Types\OrgChartBlock;
use App\Content\Content;
use App\Models\Page;

/**
 * The public view data of a page-context document, rendered with its data context: a Page's document
 * (`pages.content`, {@see read()}) or a built-in layout ({@see fromContent()}, `App\Pages\DefaultLayouts`).
 * `document`: the parts (`frame` `flow` or `bleed`, `html`) and whether any has an album
 * (`components/site/page-document` prints them), and `itemLists`: what the Post list and Download list Blocks
 * listed, in page order (their ItemList JSON-LD, {@see Seo::pageItemLists()}); `needsHeading`: no Block holds the
 * h1, so the page view prints a visually hidden one; `members`: the Department's Org chart as the document's first Org
 * chart Block read it (the Department page's JSON-LD reuses that read), null when the document holds none or the
 * scope is the Main site; `slideImage`: the first Slide its Carousel Block shows (the page SEO image), null without one.
 */
final class PageDocument
{
    /**
     * A stored page-context document rendered for a scope. `$title` is the page heading (what the Block holding the
     * h1 prints); `$department` the scope's Department summary (null on the Main site); `$layout` the site layout
     * (`SiteLayout::read()`).
     *
     * @return array{document: array{parts: list<array{frame: string, html: string}>, hasAlbum: bool, itemLists: list<array{kind: 'posts'|'downloads', heading: string, items: list<array>}>}, needsHeading: bool, members: ?array, slideImage: ?string}
     */
    public static function fromContent(?string $content, string $title, ?array $department, array $layout): array
    {
        $data = new PageData(
            reader: new PageReads,
            title: $title,
            department: $department,
            departments: $layout['departments'],
        );
        $rendered = Content::renderPage($content, $data);

        return [
            'document' => [...$rendered->toView(), 'itemLists' => $rendered->notes['itemLists'] ?? []],
            'needsHeading' => ! $rendered->headed,
            'members' => self::members($content, $data),
            'slideImage' => CarouselBlock::firstImage($rendered->data),
        ];
    }

    /**
     * A Page's document: {@see fromContent()} of `$page->content`.
     *
     * @return array{document: array{parts: list<array{frame: string, html: string}>, hasAlbum: bool, itemLists: list<array{kind: 'posts'|'downloads', heading: string, items: list<array>}>}, needsHeading: bool, members: ?array, slideImage: ?string}
     */
    public static function read(Page $page, string $title, ?array $department, array $layout): array
    {
        return self::fromContent($page->content, $title, $department, $layout);
    }

    /**
     * The Members the document's Org chart Blocks printed, from the render's memo (a memo hit: no second read); null
     * when the top level holds no Org chart or the scope is the Main site.
     */
    private static function members(?string $content, PageData $data): ?array
    {
        $departmentId = $data->departmentId();
        if ($departmentId === null) {
            return null;
        }
        $types = array_column(Content::parseContent($content, DocumentContext::Page)->blocks(), 'type');
        if (! in_array(OrgChartBlock::TYPE, $types, true)) {
            return null;
        }

        return $data->once(OrgChartBlock::MEMO, fn (): array => $data->reader->orgChart($departmentId));
    }
}
