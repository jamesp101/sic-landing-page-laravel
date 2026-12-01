<?php

declare(strict_types=1);

namespace App\Content\Blocks;

use Closure;
use stdClass;

/**
 * The render-time data of a Page document: what data Blocks read ({@see RenderContext::$data}). One render has one
 * scope (the Department, or the Main site), so the memo keys carry none. `null` for Posts and for
 * {@see Renderer::renderBlocks()}.
 *
 * The memo ({@see once()}) and the notes ({@see note()}) live in one store that every {@see withTopLevel()} copy
 * shares: the page-wide plan, the Block HTML and the caller of the render all see the same reads.
 */
final class PageData
{
    /** @var list<array<string, mixed>> */
    private array $topLevel;

    /** The shared memo (`memo`: key → result) and notes (`notes`: channel → values in document order). */
    private readonly stdClass $store;

    /**
     * @param  PageReader  $reader  how data Blocks read the site and print its partials
     * @param  string  $title  the Page heading (what the Block holding the h1 prints)
     * @param  ?array  $department  Department summary (`DepartmentPages`), null on the Main site
     * @param  list<array>  $departments  every Department summary (`SiteLayout::read()['departments']`)
     * @param  list<array<string, mixed>>  $topLevel  the document's validated top-level Blocks
     */
    public function __construct(
        public readonly PageReader $reader,
        public readonly string $title,
        public readonly ?array $department,
        public readonly array $departments,
        array $topLevel = [],
    ) {
        $this->topLevel = $topLevel;
        $this->store = new stdClass;
        $this->store->memo = [];
        $this->store->notes = [];
    }

    /** The Department's id; null on the Main site. */
    public function departmentId(): ?int
    {
        return $this->department['id'] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public function topLevel(): array
    {
        return $this->topLevel;
    }

    /**
     * The same data with these top-level Blocks (set by `PageRenderer`). The copy shares this one's memo and notes.
     *
     * @param  list<array<string, mixed>>  $blocks
     */
    public function withTopLevel(array $blocks): self
    {
        $copy = clone $this;
        $copy->topLevel = $blocks;

        return $copy;
    }

    /**
     * `$read()` for `$key` in this render: read the first time, then reused (null and empty results too).
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function once(string $key, Closure $read): mixed
    {
        if (! array_key_exists($key, $this->store->memo)) {
            $this->store->memo[$key] = $read();
        }

        return $this->store->memo[$key];
    }

    /** Records `$value` on `$channel` for the caller of the render (`RenderedPage::$notes`), in render order. */
    public function note(string $channel, mixed $value): void
    {
        $this->store->notes[$channel][] = $value;
    }

    /** @return array<string, list<mixed>> */
    public function notes(): array
    {
        return $this->store->notes;
    }
}
