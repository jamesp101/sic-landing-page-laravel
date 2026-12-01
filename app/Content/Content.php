<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Limits;
use App\Content\Blocks\PageData;
use App\Content\Blocks\PagePlan;
use App\Content\Blocks\PageRenderer;
use App\Content\Blocks\PlainText;
use App\Content\Blocks\Registry;
use App\Content\Blocks\Renderer;
use App\Content\Blocks\Schema;
use App\Content\Blocks\Types\AlbumBlock;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Rich content: the one place that decides whether a stored value is a Block document or Legacy Markdown
 * (Posts and Page documents) and what comes out of it. A Block document is
 * validated and rendered in its {@see DocumentContext}: Post (the default) or Page;
 * only a Page document may hold page-only Blocks. A Page's document renders through {@see renderPage()}: parts with
 * the page-wide rules (one h1, first-of-type, one high-priority image) and a data context.
 *
 * Rule: content that opens with `{"type":"sic-blocks"` (leading whitespace ignored) is a Block document.
 * If it does not parse or validate it renders `''`, has an empty Excerpt and fails `check` - its JSON never
 * reaches a page. Anything else is Markdown / MDX-lite, whose headings already sit below the page's single
 * h1 (Markdown `#` renders as h2, block headings are h2-h4), so no further shifting happens here.
 */
final class Content
{
    /** Longest Excerpt (characters, ellipsis included). */
    public const EXCERPT_LENGTH = 200;

    public static function clampExcerpt(string $text): string
    {
        if (Js::length($text) <= self::EXCERPT_LENGTH) {
            return $text;
        }

        return Js::trimEnd(Js::head($text, self::EXCERPT_LENGTH - 1)).'…';
    }

    /** Whether a stored value claims to be a block document (even a truncated or malformed one). */
    public static function isBlockDocument(?string $content): bool
    {
        return $content !== null && $content !== ''
            && (bool) preg_match(Js::rx('/^\s*\{\s*"type"\s*:\s*"'.Limits::DOCUMENT_TYPE.'"/'), $content);
    }

    /**
     * The last parsed value, its context and its parse: validating a value and then storing it (see `forStorage`)
     * parses once. Keyed by the context too, so a parse in one context never answers for the other.
     */
    private static ?string $lastContent = null;

    private static ?DocumentContext $lastContext = null;

    private static ?RichContent $lastParsed = null;

    public static function parseContent(?string $content, DocumentContext $context = DocumentContext::Post): RichContent
    {
        $content ??= '';
        if ($content !== self::$lastContent || $context !== self::$lastContext || self::$lastParsed === null) {
            self::$lastParsed = self::classify($content, $context);
            self::$lastContent = $content;
            self::$lastContext = $context;
        }

        return self::$lastParsed;
    }

    private static function classify(string $content, DocumentContext $context = DocumentContext::Post): RichContent
    {
        $source = Js::scrub($content);
        $format = $source === '' ? 'empty' : (self::isBlockDocument($source) ? 'blocks' : 'markdown');

        if ($format === 'blocks') {
            $parsed = null;
            $parse = static function () use (&$parsed, $source, $context): array {
                return $parsed ??= Schema::parseBlockJson($source, $context);
            };

            return new RichContent(
                $format,
                static function () use ($parse, $context): string {
                    $result = $parse()['result'];

                    return $result['ok'] ? Renderer::renderBlocks($result['document']['blocks'], ['context' => $context]) : '';
                },
                static fn (): string => PlainText::documentToPlainText($parse()['raw']),
                static function () use ($parse): array {
                    $result = $parse()['result'];
                    if (! $result['ok']) {
                        return ['ok' => false, 'message' => $result['issues'][0]['message'] ?? 'Invalid content.'];
                    }
                    if ($result['document']['blocks'] === []) {
                        return ['ok' => true, 'value' => ''];
                    }

                    return ['ok' => true, 'value' => Schema::serialize($result['document'])];
                },
                static function () use ($parse): array {
                    $result = $parse()['result'];

                    return $result['ok'] ? $result['document']['blocks'] : [];
                },
            );
        }

        return new RichContent(
            $format,
            static fn (): string => $format === 'empty' ? '' : Markdown::parseMarkdown($source),
            static fn (): string => $format === 'empty' ? '' : Markdown::stripMarkdown($source),
            static fn (): array => ['ok' => true, 'value' => $source],
            static fn (): array => [],
        );
    }

    /** Stored content → HTML for public pages. */
    public static function renderContent(?string $content, DocumentContext $context = DocumentContext::Post): string
    {
        return self::parseContent($content, $context)->html();
    }

    /**
     * A Page's stored document → its parts, with the page-wide rules and the data context (page document context).
     * Legacy Markdown is one flow part; empty or invalid content has no parts (and no Block holds the h1).
     */
    public static function renderPage(?string $content, PageData $data): RenderedPage
    {
        $parsed = self::parseContent($content, DocumentContext::Page);
        if ($parsed->format === 'blocks') {
            return PageRenderer::render($parsed->blocks(), $data);
        }
        $html = $parsed->html();

        return $html === ''
            ? new RenderedPage([], false, false)
            : new RenderedPage([['frame' => 'flow', 'html' => $html]], false, self::hasAlbum($html));
    }

    /**
     * The editor canvas's server previews of an unsaved Page document (`pages.preview`): each valid top-level
     * `serverPreview` Block of `$json`, in editor mode, with the page-wide plan built over those Blocks. Each Block is
     * validated on its own (page context), so one half-typed Block loses only its own entry; a Block that fails, is
     * not `serverPreview`, or repeats an earlier id gets none. Bad JSON or a bad document shell gives no entries.
     */
    public static function previewPage(string $json, PageData $data): PagePreview
    {
        $raw = Schema::parseBlockJson($json, DocumentContext::Page)['raw'];
        if (! $raw instanceof stdClass || ($raw->type ?? null) !== Limits::DOCUMENT_TYPE || ! is_array($raw->blocks ?? null)) {
            return new PagePreview([], false);
        }
        $blocks = [];
        $seen = [];
        foreach ($raw->blocks as $item) {
            $one = (object) ['type' => Limits::DOCUMENT_TYPE, 'version' => Limits::DOCUMENT_VERSION, 'blocks' => [$item]];
            $result = Schema::validateDocument($one, DocumentContext::Page);
            if (! $result['ok']) {
                continue;
            }
            $block = $result['document']['blocks'][0];
            if (isset($seen[$block['id']]) || ! Registry::get($block['type'])->serverPreview()) {
                continue;
            }
            $seen[$block['id']] = true;
            $blocks[] = $block;
        }
        $headed = PagePlan::build($blocks, $data->withTopLevel($blocks))->headed;

        return new PagePreview(PageRenderer::renderEach($blocks, $data), $headed);
    }

    /** Whether rendered content (`renderContent`/`html()`) contains an album, i.e. needs the public lightbox script. */
    public static function hasAlbum(string $html): bool
    {
        return str_contains($html, ' '.AlbumBlock::ALBUM_ATTR);
    }

    /** Stored content → Excerpt of at most `EXCERPT_LENGTH` characters. */
    public static function excerptOf(?string $content, DocumentContext $context = DocumentContext::Post): string
    {
        return self::parseContent($content, $context)->excerpt();
    }

    /**
     * Save-time gate for a content column (see {@see RichContent::check()}).
     *
     * @return array{ok: true, value: string}|array{ok: false, message: string}
     */
    public static function checkContent(string $content, DocumentContext $context = DocumentContext::Post): array
    {
        return self::parseContent($content, $context)->check();
    }

    /** The message a non-Superadmin gets for a document that adds or changes custom HTML. */
    public const HTML_SUPERADMIN_ONLY = 'Only a superadmin can add or change custom HTML.';

    /**
     * Whether `$new` adds or changes custom HTML (`html` Blocks, at any depth) compared with `$stored`: a Block whose id
     * the stored document does not hold as an `html` Block with the same props. Removing one is not a change. Only a
     * Superadmin may write such a document; `assertHtmlAllowed` is the check every writer calls.
     */
    public static function htmlChanges(?string $new, ?string $stored, DocumentContext $context = DocumentContext::Post): bool
    {
        $before = self::htmlBlocks($stored, $context);
        foreach (self::htmlBlocks($new, $context) as $id => $props) {
            if (! array_key_exists($id, $before) || $before[$id] !== $props) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refuses (a field error on `content`) a document that adds or changes custom HTML unless the actor is a
     * Superadmin. Call it before storing Rich content (`pages.save`, `posts.create`, `posts.update`).
     */
    public static function assertHtmlAllowed(bool $superAdmin, ?string $new, ?string $stored, DocumentContext $context = DocumentContext::Post): void
    {
        if (! $superAdmin && self::htmlChanges($new, $stored, $context)) {
            throw ValidationException::withMessages(['content' => [self::HTML_SUPERADMIN_ONLY]]);
        }
    }

    /**
     * The `html` Blocks of a document, by id, with their props as JSON (the stored form, so key order matters).
     *
     * @return array<string, string>
     */
    private static function htmlBlocks(?string $content, DocumentContext $context): array
    {
        $found = [];
        $walk = function (array $blocks) use (&$walk, &$found): void {
            foreach ($blocks as $block) {
                if (($block['type'] ?? null) === 'html') {
                    $found[(string) $block['id']] = json_encode($block['props'] ?? null);
                }
                $walk($block['children'] ?? []);
            }
        };
        $walk(self::parseContent($content, $context)->blocks());

        return $found;
    }

    /**
     * The messages for the Blocks that may not sit on a Main site Page (a Department-only type, an Org chart of the
     * Page's own Department) of a Page document whose Page is on the Main site
     * (`$onDepartment` false; {@see Schema::scopeIssues()}); `[]` on a Department's Page and for empty, Markdown or
     * invalid content (validation reports those). `pages.save` refuses the document with them.
     *
     * @return list<string>
     */
    public static function scopeIssues(?string $content, bool $onDepartment): array
    {
        $blocks = self::parseContent($content, DocumentContext::Page)->blocks();

        return array_column(Schema::scopeIssues(['blocks' => $blocks], $onDepartment), 'message');
    }

    /**
     * The one write entry for a Rich content column: validated input → what to store (normalised value plus
     * the `search_text` of Posts and Pages), from one parse. Call it after `ContentField::rules()`
     * accepted the input in the same context; an invalid value gives empty strings.
     */
    public static function forStorage(?string $content, DocumentContext $context = DocumentContext::Post): StoredContent
    {
        return self::parseContent($content, $context)->forStorage();
    }
}
