<?php

namespace App\Site;

use App\Carousel\Slides;
use App\Content\Blocks\PageReader;
use App\Models\Department;

/**
 * The site reads and partials that data Blocks use while a Page document renders ({@see PageReader}), so
 * `App\Content` never imports `App\Site`. Blocks reach it only through `PageData::$reader`.
 */
final class PageReads implements PageReader
{
    public function partial(string $name, array $section): string
    {
        return view('components.site.sections.'.$name, ['section' => $section])->render();
    }

    public function posts(int $limit, ?int $departmentId): array
    {
        return Posts::newest($limit, $departmentId);
    }

    public function postCount(int $departmentId): int
    {
        return Posts::listed()->where('department_id', $departmentId)->count();
    }

    public function downloads(int $limit, ?int $departmentId, ?string $directory): array
    {
        return Downloads::newest($limit, $departmentId, $directory);
    }

    public function downloadDirectories(?int $departmentId): array
    {
        return Downloads::scopeDirectories($departmentId);
    }

    public function downloadsHref(?int $departmentId, ?string $directory): string
    {
        return PostFilters::downloadsHref(['departmentId' => $departmentId, 'directory' => $directory]);
    }

    public function orgChart(int $departmentId): array
    {
        return DepartmentPages::orgChart($departmentId);
    }

    /** One Members query; the Department's existence is checked only when it has none. */
    public function departmentOrgChart(int $departmentId): ?array
    {
        $members = DepartmentPages::orgChart($departmentId);

        return $members !== [] || Department::query()->whereKey($departmentId)->exists() ? $members : null;
    }

    public function slides(?int $departmentId): array
    {
        return Slides::findSlides(Slides::pageScope($departmentId));
    }
}
