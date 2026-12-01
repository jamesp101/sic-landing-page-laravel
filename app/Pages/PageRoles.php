<?php

namespace App\Pages;

use App\Models\Department;
use App\Models\Page;
use App\Models\Setting;

/**
 * The two roles a Page can hold: Home (served at `/`, one Main site Page, named by the `home_page_id` setting) and
 * Department landing (served at `/departments/{slug}`, one Page of that Department, `departments.landing_page_id`).
 * Everything that reads or writes a role goes through here. The Home pointer has no foreign key: a pointer to a
 * missing Page means no Home Page.
 */
final class PageRoles
{
    public const HOME = 'home';

    public const LANDING = 'landing';

    private const HOME_KEY = 'home_page_id';

    /** Id of the Page assigned as Home, or null while none is. */
    public static function homePageId(): ?int
    {
        $value = Setting::query()->where('key', self::HOME_KEY)->value('value');

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    /** Assigns the Home Page (null: none). */
    public static function assignHome(?int $pageId): void
    {
        Setting::query()->updateOrCreate(['key' => self::HOME_KEY], ['value' => $pageId === null ? null : (string) $pageId]);
    }

    /** Assigns a Department's landing Page (null: none). */
    public static function assignLanding(int $departmentId, ?int $pageId): void
    {
        Department::query()->whereKey($departmentId)->update(['landing_page_id' => $pageId]);
    }

    /** The role the Page holds: `home`, `landing` or null. */
    public static function roleOf(Page $page): ?string
    {
        if ($page->department_id === null) {
            return self::homePageId() === $page->id ? self::HOME : null;
        }

        return Department::query()->whereKey($page->department_id)->where('landing_page_id', $page->id)->exists() ? self::LANDING : null;
    }

    /** Gives up the role the Page holds, if any (before the Page is deleted or moved to another scope). */
    public static function release(Page $page): void
    {
        if ($page->department_id === null) {
            if (self::homePageId() === $page->id) {
                self::assignHome(null);
            }

            return;
        }
        Department::query()->whereKey($page->department_id)->where('landing_page_id', $page->id)->update(['landing_page_id' => null]);
    }
}
