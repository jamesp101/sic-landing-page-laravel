<?php

namespace App\Site;

use App\Models\Department;
use App\Models\Member;
use App\OrgChart\OrgTree;
use App\Pages\DefaultLayouts;
use App\Storage\Storage;
use App\Storage\Variants;

/** The public Department reads: the Department summary and the Department page (with its Org chart). */
final class DepartmentPages
{
    private const COLUMNS = ['id', 'name', 'slug', 'description', 'logo_path', 'landing_page_id', 'updated_at'];

    /** @return list<array> */
    public static function summaries(): array
    {
        return Department::query()->orderBy('name')->get(self::COLUMNS)
            ->map(fn (Department $row) => self::summary($row))->all();
    }

    /**
     * A Department's page at `/departments/{slug}`: its landing Page while that is Published, else the default
     * Department document ({@see DefaultLayouts::department()}). `page` is null for the default layout. `members` (the
     * Org chart: as the page's first Org chart Block printed it, else read here) and `image` (the first Slide its
     * Carousel Block shows) feed the page SEO whatever the page shows. The Department is looked up first, so an
     * unknown slug costs one query.
     *
     * @return array{page: ?array, department: array, document: array, needsHeading: bool, heading: string, layout: array, members: array, image: ?string}|null
     */
    public static function read(string $slug): ?array
    {
        $row = Department::query()->where('slug', $slug)->first(self::COLUMNS);
        if (! $row) {
            return null;
        }
        $landing = $row->landing_page_id === null
            ? null
            : Pages::published()->where('department_id', $row->id)->find($row->landing_page_id);
        if ($landing) {
            $view = Pages::present($landing, Pages::defaultTitle(self::summary($row)));
            $image = $view['page']['slideImage'];
        } else {
            $layout = SiteLayout::read();
            $department = self::summary($row);
            $heading = Pages::defaultTitle($department);
            $default = PageDocument::fromContent(DefaultLayouts::department(), $heading, $department, $layout);
            $view = [
                'page' => null,
                'department' => $department,
                'document' => $default['document'],
                'needsHeading' => $default['needsHeading'],
                'heading' => $heading,
                'layout' => $layout,
                'members' => $default['members'],
            ];
            $image = $default['slideImage'];
        }

        return [...$view, 'members' => $view['members'] ?? self::orgChart($row->id), 'image' => $image];
    }

    /**
     * A Department's Org chart: Member nodes nested under their Manager, with image URLs resolved. Public: the
     * Department page and a Page's Org chart Block (through `PageReads`) both read it.
     */
    public static function orgChart(int $departmentId): array
    {
        $memberRows = Member::query()->where('department_id', $departmentId)
            ->get(['id', 'name', 'role', 'image_path', 'parent_id', 'order'])
            ->map(fn (Member $m) => [
                'id' => $m->id, 'name' => $m->name, 'role' => $m->role, 'imagePath' => $m->image_path,
                'parentId' => $m->parent_id, 'order' => $m->order,
            ])->all();

        $toNode = function (array $node) use (&$toNode): array {
            $member = $node['member'];

            return [
                'id' => $member['id'],
                'name' => $member['name'],
                'role' => $member['role'],
                'imageUrl' => Storage::publicUrl($member['imagePath']),
                'imageSmallUrl' => Storage::variantUrl($member['imagePath'], Variants::THUMB_WIDTH),
                'children' => array_map($toNode, $node['children']),
            ];
        };

        return array_map($toNode, OrgTree::buildOrgTree($memberRows));
    }

    private static function summary(Department $row): array
    {
        return [
            'id' => $row->id,
            'name' => $row->name,
            'slug' => $row->slug,
            'description' => $row->description,
            'logoUrl' => Storage::publicUrl($row->logo_path),
            'logoSmallUrl' => Storage::variantUrl($row->logo_path, Variants::THUMB_WIDTH),
            // The Page served at the Department's own address, if one is assigned (App\Pages\PageRoles).
            'landingPageId' => $row->landing_page_id,
            'updatedAt' => $row->updated_at,
        ];
    }
}
