<?php

namespace App\Pages;

use App\Content\Blocks\Types\PostListBlock;

/**
 * The built-in layouts as stored page-context documents: what `/` shows while no Page holds the Home role, what
 * `/departments/{slug}` shows while the Department has no landing Page, and what a new landing Page starts with. The
 * ids are fixed and the props are the Block defaults, so the default page and a seeded landing Page store and print
 * the same thing.
 */
final class DefaultLayouts
{
    /** The home page: Carousel, Department cards, Post list. */
    public static function home(): string
    {
        return self::document([
            ['id' => 'default-carousel', 'type' => 'carousel', 'props' => []],
            ['id' => 'default-department-cards', 'type' => 'department-cards', 'props' => ['heading' => '']],
            ['id' => 'default-post-list', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => PostListBlock::LIMIT['default']]],
        ]);
    }

    /** A Department page: Carousel, Banner (introducing the Department), Org chart, Post list. */
    public static function department(): string
    {
        return self::document([
            ['id' => 'default-carousel', 'type' => 'carousel', 'props' => []],
            ['id' => 'default-banner', 'type' => 'banner', 'props' => ['eyebrow' => '', 'title' => '', 'lead' => '', 'departmentIntro' => true]],
            ['id' => 'default-org-chart', 'type' => 'org-chart', 'props' => ['heading' => '', 'source' => 'page', 'departmentId' => null, 'people' => []]],
            ['id' => 'default-post-list', 'type' => 'post-list', 'props' => ['heading' => '', 'limit' => PostListBlock::LIMIT['default']]],
        ]);
    }

    /** @param  list<array{id: string, type: string, props: array}>  $blocks */
    private static function document(array $blocks): string
    {
        return (string) (new SectionDocument($blocks, [], 0, []))->content();
    }
}
