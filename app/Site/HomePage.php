<?php

namespace App\Site;

use App\Pages\PageRoles;

/** The home page's view data: the Page that holds the Home role, or the default sections while none does. */
final class HomePage
{
    /**
     * `page` is null for the default layout. Only a Published Main site Page serves the role.
     *
     * @return array{page: ?array, department: null, sections: list<array>, needsHeading: bool, heading: string, layout: array}
     */
    public static function read(): array
    {
        $id = PageRoles::homePageId();
        $home = $id === null ? null : Pages::published()->whereNull('department_id')->find($id);
        if ($home) {
            return Pages::present($home, PageSections::defaultTitle(null), true);
        }
        $layout = SiteLayout::read();

        return ['page' => null, 'department' => null, ...PageSections::defaults(null, $layout), 'heading' => PageSections::defaultTitle(null), 'layout' => $layout];
    }
}
