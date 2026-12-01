<?php

namespace App\Site;

use App\Pages\DefaultLayouts;
use App\Pages\PageRoles;

/** The home page's view data: the Page that holds the Home role, or the default home document while none does. */
final class HomePage
{
    /**
     * `page` is null for the default layout ({@see DefaultLayouts::home()}, rendered like a Page's document). Only a
     * Published Main site Page serves the role.
     *
     * @return array{page: ?array, department: null, document: array, needsHeading: bool, heading: string, layout: array}
     */
    public static function read(): array
    {
        $id = PageRoles::homePageId();
        $home = $id === null ? null : Pages::published()->whereNull('department_id')->find($id);
        if ($home) {
            return Pages::present($home, Pages::defaultTitle(null), true);
        }
        $layout = SiteLayout::read();
        $heading = Pages::defaultTitle(null);
        $default = PageDocument::fromContent(DefaultLayouts::home(), $heading, null, $layout);

        return [
            'page' => null,
            'department' => null,
            'document' => $default['document'],
            'needsHeading' => $default['needsHeading'],
            'heading' => $heading,
            'layout' => $layout,
        ];
    }
}
