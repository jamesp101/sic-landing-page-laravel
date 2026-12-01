<?php

namespace App\Ai;

use App\Ai\Drivers\AiDriver;
use App\Ai\Drivers\AnthropicDriver;
use App\Ai\Drivers\GeminiDriver;
use App\Ai\Drivers\OpenAiDriver;
use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Limits;
use App\Content\Blocks\Registry;
use App\Content\Content;
use App\Support\RequestError;
use Illuminate\Support\Str;
use stdClass;

/**
 * AI writing: asks the configured provider ({@see AiSettings}) for Blocks and validates every one of them as a save
 * would ({@see Content::checkContent()}), each top-level Block on its own, so one bad Block does not lose the rest.
 * Only the {@see TYPES} are offered and kept; the system prompt describes them from the Block types' own defaults and
 * schemas, so it follows the Block types. With `config('sic.ai.fake')` no request is sent and a fixed draft comes back.
 */
final class AiWriter
{
    /** Most top-level Blocks one answer may add. */
    public const MAX_BLOCKS = 40;

    public const MAX_PROMPT = 2000;

    public const UNUSABLE = 'The AI did not return usable content. Try rephrasing.';

    /** The Block types the AI may write, with what each is for (the schema and defaults come from the type). */
    public const TYPES = [
        'heading' => 'A heading. Use level 2 for the main sections and level 3 below them.',
        'paragraph' => 'A paragraph of running text.',
        'list' => 'A bulleted list (or numbered with "ordered": true); each item is one line.',
        'quote' => 'A quotation, with who said it in "cite".',
        'callout' => 'A highlighted note: "info", "success" or "warning".',
        'table' => 'A table; "rows" is a list of rows, each a list of cell texts; with "header" the first row is the header.',
        'accordion' => 'Questions and answers that open on click (an FAQ).',
        'stats' => 'Key figures, each a short value ("1,200+") with a label.',
        'button' => 'A call-to-action button linking to "href".',
        'link' => 'A text link to "href".',
        'section' => 'A band with a background around other elements; top level only, holds children.',
        'columns' => 'Two or three side-by-side columns; holds one child per column (often "row" or "card").',
        'row' => 'A row or column of elements with a gap; holds children.',
        'card' => 'A card with a title, short body and optional link; may hold children.',
    ];

    /** Props the AI does not set: colours (picked from the site's palette by editors) and images. */
    private const OMITTED_PROPS = ['color', 'background', 'backgroundColor', 'imageUrl', 'imageAlt'];

    /** Narrower choices than the schema allows, by `type.prop`. */
    private const NARROWED = ['heading.level' => [2, 3]];

    /**
     * Blocks for the request, ready to paste: validated in `$context`, fresh ids, at most MAX_BLOCKS. `rewrite`
     * replaces `$selected` (one Block, as the editor holds it). Throws a RequestError when the provider fails or no
     * usable Block comes back.
     *
     * @param  'write'|'rewrite'  $mode
     * @return list<array<string, mixed>>
     */
    public static function generate(string $prompt, string $mode, DocumentContext $context, ?string $selected = null, ?string $title = null): array
    {
        $settings = AiSettings::current();
        $text = config('sic.ai.fake')
            ? self::fakeReply($prompt, $mode)
            : self::driver($settings)->complete(
                self::systemPrompt($context, $settings['guidance']),
                self::userMessage($prompt, $mode, $context, $selected, $title),
                4096,
            );

        $blocks = self::clean(self::decode($text), $context);
        if ($blocks === []) {
            throw RequestError::badRequest(self::UNUSABLE);
        }

        return $blocks;
    }

    /** One tiny request with the saved settings; returns the model that answered. */
    public static function test(): string
    {
        $settings = AiSettings::current();
        if (! AiSettings::callable($settings)) {
            throw RequestError::conflict('Choose a provider and save an API key first.');
        }
        if (! config('sic.ai.fake')) {
            self::driver($settings)->complete('Reply with the JSON object {"ok": true}.', 'Are you there?', 20);
        }

        return AiSettings::model($settings);
    }

    /** The driver of the saved provider. */
    public static function driver(array $settings): AiDriver
    {
        $model = AiSettings::model($settings);

        return match ($settings['provider']) {
            'openai' => new OpenAiDriver($model, $settings['apiKey']),
            'openai-compatible' => new OpenAiDriver($model, $settings['apiKey'], $settings['baseUrl']),
            'gemini' => new GeminiDriver($model, $settings['apiKey']),
            'anthropic' => new AnthropicDriver($model, $settings['apiKey']),
            default => throw RequestError::conflict(AiSettings::NOT_SET_UP),
        };
    }

    /** What the AI is told: the output format, the Block types it may use and the house style. */
    public static function systemPrompt(DocumentContext $context, string $guidance = ''): string
    {
        $where = $context === DocumentContext::Page ? 'a page' : 'a news post or announcement';
        $types = [];
        foreach (self::TYPES as $type => $description) {
            $types[] = self::describeType($type, $description);
        }
        $lines = [
            'You write content for '.$where.' on the website of '.config('sic.name').', a school.',
            'Write clear, friendly, accurate text. Do not invent facts such as dates, fees, names or phone numbers: when one is needed and not given, write a placeholder in square brackets, e.g. [date].',
            '',
            'Answer with ONE JSON object and nothing else: {"blocks": [ ... ]}.',
            'Each block is {"type": "<type>", "props": { ... }} and a block that holds others also has "children": [ ... ].',
            'Use ONLY these block types and props. Leave out a prop to use its default.',
            ...$types,
            '',
            'Inside text props you may use inline Markdown only: **bold**, *italic*, [link text](https://example.org) and a newline for a line break. No headings, lists or HTML inside text: use blocks for those.',
            'Links use https:// addresses, or site paths that start with "/".',
            'Do not use images, raw HTML or Markdown blocks. Do not start with a level 1 heading: the title is shown above the content.',
        ];
        if (trim($guidance) !== '') {
            $lines[] = '';
            $lines[] = 'House style from the site\'s editors (follow it):';
            $lines[] = trim($guidance);
        }

        return implode("\n", $lines);
    }

    /**
     * The Blocks of a decoded reply that are usable: allowed types only (a Block of another type is dropped, also
     * nested), fresh ids, no anchors, each top-level Block validated alone in `$context`; at most MAX_BLOCKS.
     *
     * @return list<array<string, mixed>>
     */
    public static function clean(mixed $reply, DocumentContext $context): array
    {
        $raw = $reply instanceof stdClass && is_array($reply->blocks ?? null) ? $reply->blocks : (is_array($reply) ? $reply : []);
        $out = [];
        foreach ($raw as $item) {
            if (count($out) >= self::MAX_BLOCKS) {
                break;
            }
            $block = self::prune($item, $context);
            if ($block === null) {
                continue;
            }
            $document = json_encode(
                ['type' => Limits::DOCUMENT_TYPE, 'version' => Limits::DOCUMENT_VERSION, 'blocks' => [$block]],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
            );
            if ($document === false) {
                continue;
            }
            $checked = Content::checkContent($document, $context);
            if ($checked['ok']) {
                $out[] = json_decode($checked['value'], false)->blocks[0];
            }
        }

        // Objects (not arrays) so an empty `props` stays `{}` in the response.
        return array_map(static fn (stdClass $block): array => (array) $block, $out);
    }

    /** The reply text as JSON: the object between the first `{` and the last `}` (a model may wrap it in prose or fences). */
    private static function decode(string $text): mixed
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            throw RequestError::badRequest(self::UNUSABLE);
        }
        $decoded = json_decode(substr($text, $start, $end - $start + 1), false, 64);

        return $decoded ?? throw RequestError::badRequest(self::UNUSABLE);
    }

    /** A copy of a raw Block of an allowed type with a fresh id, no anchor, no omitted props and only allowed children. */
    private static function prune(mixed $item, DocumentContext $context): ?stdClass
    {
        if (! $item instanceof stdClass || ! is_string($item->type ?? null) || ! array_key_exists($item->type, self::TYPES)
            || ! Registry::isBlockType($item->type) || ! $context->allows(Registry::get($item->type))) {
            return null;
        }
        $block = new stdClass;
        $block->id = 'ai'.Str::lower(Str::random(10));
        $block->type = $item->type;
        $props = $item->props ?? new stdClass;
        // A model may write empty props as `[]`: the same as `{}`.
        if ($props === []) {
            $props = new stdClass;
        }
        if ($props instanceof stdClass) {
            $props = clone $props;
            foreach (self::OMITTED_PROPS as $name) {
                unset($props->{$name});
            }
        }
        $block->props = $props;
        if (is_array($item->children ?? null)) {
            $block->children = array_values(array_filter(array_map(
                static fn (mixed $child): ?stdClass => self::prune($child, $context),
                $item->children,
            )));
        }

        return $block;
    }

    /** One line of the system prompt: the type, what it is for, its props (from its schema) and its defaults. */
    private static function describeType(string $type, string $description): string
    {
        $kind = Registry::get($type);
        $shape = $kind->schema()['shape'] ?? [];
        $defaults = $kind->defaults();
        $props = [];
        foreach ($shape as $name => $spec) {
            if (in_array($name, self::OMITTED_PROPS, true)) {
                continue;
            }
            $props[] = '"'.$name.'": '.self::describeSpec($spec, self::NARROWED["{$type}.{$name}"] ?? null);
        }
        $example = array_diff_key($defaults, array_flip(self::OMITTED_PROPS));

        return '- "'.$type.'": '.$description
            .($kind->container() ? ' (holds children)' : '')
            .' Props: {'.implode(', ', $props).'}.'
            .' Defaults: '.json_encode((object) $example, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).'.';
    }

    /** A schema node in words: `text`, `true | false`, `"a" | "b"`, `list of …`, `{…}`. */
    private static function describeSpec(array $spec, ?array $values = null): string
    {
        return match ($spec['t'] ?? null) {
            'string' => 'text',
            'bool' => 'true | false',
            'int' => 'integer',
            'enum', 'literals' => implode(' | ', array_map(
                static fn (mixed $v): string => json_encode($v),
                $values ?? $spec['values'],
            )),
            'array' => 'list of '.self::describeSpec($spec['item']),
            'object' => '{'.implode(', ', array_map(
                static fn (string $name, array $inner): string => '"'.$name.'": '.self::describeSpec($inner),
                array_keys($spec['shape']),
                $spec['shape'],
            )).'}',
            'transform' => self::describeSpec($spec['inner'], $values),
            default => 'value',
        };
    }

    private static function userMessage(string $prompt, string $mode, DocumentContext $context, ?string $selected, ?string $title): string
    {
        $lines = [];
        if ($title !== null && trim($title) !== '') {
            $lines[] = 'Title of the '.($context === DocumentContext::Page ? 'page' : 'post').': '.trim($title);
        }
        if ($mode === 'rewrite' && $selected !== null) {
            $lines[] = 'Rewrite this element as the request asks. Answer with the blocks that replace it (usually one block of the same type).';
            $lines[] = 'Element: '.$selected;
        } else {
            $lines[] = 'Write new content as the request asks.';
        }
        $lines[] = 'Request: '.$prompt;

        return implode("\n", $lines);
    }

    /** The fixed reply of the fake provider (`AI_FAKE=1`): what the e2e specs and tests check for. */
    private static function fakeReply(string $prompt, string $mode): string
    {
        $short = mb_substr(trim($prompt), 0, 40);
        $blocks = $mode === 'rewrite'
            ? [['type' => 'paragraph', 'props' => ['text' => "Rewritten: {$short}"]]]
            : [
                ['type' => 'heading', 'props' => ['text' => "AI draft: {$short}", 'level' => 2]],
                ['type' => 'paragraph', 'props' => ['text' => 'This is a draft written for you. **Check every detail** before you publish.']],
                ['type' => 'list', 'props' => ['items' => ['First point', 'Second point', 'Third point']]],
            ];

        return json_encode(['blocks' => $blocks], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
