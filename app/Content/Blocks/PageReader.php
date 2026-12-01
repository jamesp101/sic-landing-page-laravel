<?php

declare(strict_types=1);

namespace App\Content\Blocks;

/**
 * How data Blocks read the site and print its partials while a Page document renders, so `App\Content` never
 * imports the public-site or carousel modules. {@see PageData::$reader} carries it; the site's `PageReads`
 * implements it. Blocks call the reads through {@see PageData::once()}, so each runs once per render.
 */
interface PageReader
{
    /**
     * The HTML of the public section partial `components/site/sections/<name>` printed with `$section`.
     *
     * @param  array<string, mixed>  $section
     */
    public function partial(string $name, array $section): string;

    /**
     * The newest listed Posts of the scope (`$departmentId` null: the whole site), at most `$limit`: Post summaries
     * with `slug`, `title` and `imageUrl` among their keys.
     *
     * @return list<array<string, mixed>>
     */
    public function posts(int $limit, ?int $departmentId): array;

    /** How many listed Posts the Department has. */
    public function postCount(int $departmentId): int;

    /**
     * The newest Downloads of the scope (`$departmentId` null: the whole site), at most `$limit`, only those in the
     * Directory named `$directory` unless it is null: Download views with `url` and `fileName` among their keys.
     *
     * @return list<array<string, mixed>>
     */
    public function downloads(int $limit, ?int $departmentId, ?string $directory): array;

    /**
     * The Download Directories that belong to exactly this scope (`$departmentId` null: the Main site's own), as
     * id → name.
     *
     * @return array<int, string>
     */
    public function downloadDirectories(?int $departmentId): array;

    /** The address of the public Downloads list of the scope, narrowed to `$directory` unless it is null (its "View all files" link). */
    public function downloadsHref(?int $departmentId, ?string $directory): string;

    /**
     * The Department's Org chart: Member nodes (`id`, `name`, `role`, `imageUrl`, `imageSmallUrl`, `children`)
     * nested under their Manager; `[]` while it has no People.
     *
     * @return list<array<string, mixed>>
     */
    public function orgChart(int $departmentId): array;

    /**
     * The Org chart of any Department, by id ({@see orgChart()}'s nodes); null when there is no such Department.
     *
     * @return list<array<string, mixed>>|null
     */
    public function departmentOrgChart(int $departmentId): ?array;

    /**
     * The public Slides of the scope (`$departmentId` null: every Slide marked for the main page; a Department: its
     * own Slides), in sequence order: Slide views with `imageUrl`, `stage` and `focus` among their keys.
     *
     * @return list<array<string, mixed>>
     */
    public function slides(?int $departmentId): array;
}
