<?php

declare(strict_types=1);

namespace App\Content\Blocks;

use App\Content\Blocks\Types\AccordionBlock;
use App\Content\Blocks\Types\AlbumBlock;
use App\Content\Blocks\Types\BadgesBlock;
use App\Content\Blocks\Types\BannerBlock;
use App\Content\Blocks\Types\ButtonBlock;
use App\Content\Blocks\Types\CalloutBlock;
use App\Content\Blocks\Types\CardBlock;
use App\Content\Blocks\Types\CarouselBlock;
use App\Content\Blocks\Types\ColumnsBlock;
use App\Content\Blocks\Types\DepartmentCardsBlock;
use App\Content\Blocks\Types\DividerBlock;
use App\Content\Blocks\Types\DownloadListBlock;
use App\Content\Blocks\Types\EventBlock;
use App\Content\Blocks\Types\GridBlock;
use App\Content\Blocks\Types\HeadingBlock;
use App\Content\Blocks\Types\HtmlBlock;
use App\Content\Blocks\Types\ImageBlock;
use App\Content\Blocks\Types\LinkBlock;
use App\Content\Blocks\Types\ListBlock;
use App\Content\Blocks\Types\MarkdownBlock;
use App\Content\Blocks\Types\OrgChartBlock;
use App\Content\Blocks\Types\ParagraphBlock;
use App\Content\Blocks\Types\PostListBlock;
use App\Content\Blocks\Types\QuoteBlock;
use App\Content\Blocks\Types\RowBlock;
use App\Content\Blocks\Types\SectionBlock;
use App\Content\Blocks\Types\SpacerBlock;
use App\Content\Blocks\Types\StatsBlock;
use App\Content\Blocks\Types\TableBlock;
use App\Content\Blocks\Types\VideoBlock;

/**
 * The Block type registry: one class per Block type (`Types/`), looked up by validation, rendering and
 * plain-text extraction. Order is the palette order.
 */
final class Registry
{
    /** @var array<string, class-string<BlockType>> */
    private const CLASSES = [
        'section' => SectionBlock::class,
        'row' => RowBlock::class,
        'grid' => GridBlock::class,
        'columns' => ColumnsBlock::class,
        'spacer' => SpacerBlock::class,
        'divider' => DividerBlock::class,
        'heading' => HeadingBlock::class,
        'paragraph' => ParagraphBlock::class,
        'list' => ListBlock::class,
        'quote' => QuoteBlock::class,
        'button' => ButtonBlock::class,
        'link' => LinkBlock::class,
        'badges' => BadgesBlock::class,
        'card' => CardBlock::class,
        'image' => ImageBlock::class,
        'album' => AlbumBlock::class,
        'table' => TableBlock::class,
        'accordion' => AccordionBlock::class,
        'callout' => CalloutBlock::class,
        'stats' => StatsBlock::class,
        'video' => VideoBlock::class,
        'event' => EventBlock::class,
        'banner' => BannerBlock::class,
        'carousel' => CarouselBlock::class,
        'post-list' => PostListBlock::class,
        'download-list' => DownloadListBlock::class,
        'org-chart' => OrgChartBlock::class,
        'department-cards' => DepartmentCardsBlock::class,
        'markdown' => MarkdownBlock::class,
        'html' => HtmlBlock::class,
    ];

    /** @var array<string, BlockType> */
    private static array $instances = [];

    /** @var array<string, class-string<BlockType>> Test-only extra types ({@see fake()}). */
    private static array $extra = [];

    /** Every Block type in palette order. @return list<string> */
    public static function types(): array
    {
        return array_keys(self::classes());
    }

    /** Page-only Block types ({@see BlockType::pageOnly()}) in palette order. @return list<string> */
    public static function pageOnlyTypes(): array
    {
        return array_values(array_filter(self::types(), static fn (string $type): bool => self::get($type)->pageOnly()));
    }

    /** Department-only Block types ({@see BlockType::departmentOnly()}) in palette order. @return list<string> */
    public static function departmentOnlyTypes(): array
    {
        return array_values(array_filter(self::types(), static fn (string $type): bool => self::get($type)->departmentOnly()));
    }

    public static function isBlockType(mixed $type): bool
    {
        return is_string($type) && array_key_exists($type, self::classes());
    }

    public static function isContainerType(string $type): bool
    {
        return self::get($type)->container();
    }

    public static function get(string $type): BlockType
    {
        return self::$instances[$type] ??= new (self::classes()[$type]);
    }

    /**
     * @internal Tests only: registers extra Block type classes after the real ones, until {@see restore()}.
     *
     * @param  array<string, class-string<BlockType>>  $classes
     */
    public static function fake(array $classes): void
    {
        self::$extra = $classes;
        self::$instances = [];
    }

    /** @internal Tests only: drops the extra types of {@see fake()} and the instance cache. */
    public static function restore(): void
    {
        self::$extra = [];
        self::$instances = [];
    }

    /** @return array<string, class-string<BlockType>> */
    private static function classes(): array
    {
        return self::CLASSES + self::$extra;
    }
}
