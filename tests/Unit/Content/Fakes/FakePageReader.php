<?php

declare(strict_types=1);

namespace Tests\Unit\Content\Fakes;

use App\Content\Blocks\PageReader;

/**
 * A test {@see PageReader}: returns canned values and counts calls, so unit tests build `PageData` without the
 * database or the views. A phase that adds a read to `PageReader` adds its method here: {@see record()} the call,
 * then return `$this->returns[<method>]` or a default.
 */
final class FakePageReader implements PageReader
{
    /** @var list<array{method: string, args: list<mixed>}> every call, in order */
    public array $calls = [];

    /**
     * @param  array<string, mixed>  $returns  canned result by method name; `partial` maps a partial name to its HTML
     *                                         (an unlisted name prints `<div data-partial="name"></div>`)
     */
    public function __construct(private readonly array $returns = []) {}

    public function partial(string $name, array $section): string
    {
        $this->record('partial', [$name, $section]);

        return $this->returns['partial'][$name] ?? '<div data-partial="'.$name.'"></div>';
    }

    /** `returns['posts']` cut to `$limit` (none by default). */
    public function posts(int $limit, ?int $departmentId): array
    {
        $this->record('posts', [$limit, $departmentId]);

        return array_slice($this->returns['posts'] ?? [], 0, $limit);
    }

    public function postCount(int $departmentId): int
    {
        $this->record('postCount', [$departmentId]);

        return $this->returns['postCount'] ?? 0;
    }

    /** `returns['downloads']` cut to `$limit` (none by default). */
    public function downloads(int $limit, ?int $departmentId, ?string $directory): array
    {
        $this->record('downloads', [$limit, $departmentId, $directory]);

        return array_slice($this->returns['downloads'] ?? [], 0, $limit);
    }

    /** `returns['downloadDirectories']` (id → name; none by default). */
    public function downloadDirectories(?int $departmentId): array
    {
        $this->record('downloadDirectories', [$departmentId]);

        return $this->returns['downloadDirectories'] ?? [];
    }

    public function downloadsHref(?int $departmentId, ?string $directory): string
    {
        $this->record('downloadsHref', [$departmentId, $directory]);

        return $this->returns['downloadsHref'] ?? '/downloads';
    }

    /** `returns['orgChart']` (no People by default). */
    public function orgChart(int $departmentId): array
    {
        $this->record('orgChart', [$departmentId]);

        return $this->returns['orgChart'] ?? [];
    }

    /** `returns['departmentOrgChart'][$departmentId]` (null, no such Department, by default). */
    public function departmentOrgChart(int $departmentId): ?array
    {
        $this->record('departmentOrgChart', [$departmentId]);

        return $this->returns['departmentOrgChart'][$departmentId] ?? null;
    }

    /** `returns['slides']` (no Slides by default). */
    public function slides(?int $departmentId): array
    {
        $this->record('slides', [$departmentId]);

        return $this->returns['slides'] ?? [];
    }

    /** How many times `$method` was called. */
    public function count(string $method): int
    {
        return count(array_filter($this->calls, fn (array $call): bool => $call['method'] === $method));
    }

    /** @param  list<mixed>  $args */
    private function record(string $method, array $args): void
    {
        $this->calls[] = ['method' => $method, 'args' => $args];
    }
}
