<?php

namespace App\Site;

use App\Models\Page;
use App\Pages\PageRoles;
use App\Pages\SectionTypes;

/**
 * The Page editor's live preview (`pages.preview`): the editor's unsaved sections as the public page prints them,
 * built by `PageSections::ofSpecs` and printed by the same `site.sections.*` partials. Nothing is stored.
 */
final class SectionPreview
{
    /**
     * `$sections` is the validated `sections` input (`SectionInput::previewField`). Each enabled section other than
     * Rich (the editor shows its Block canvas) gets its printed HTML, by the editor's `key`: `''` when the partial
     * prints nothing (an empty Downloads list). A section the scope cannot hold (an Org chart on the Main site) gets
     * no entry. `heading` is what the page's h1 says: the role's title when `$page` holds the Home or landing role
     * of this scope, else the typed title; `needsHeading` is true when no section prints the h1.
     *
     * @param  array<int, array{key: string, type: string, enabled: bool, settings?: ?array}>  $sections
     * @return array{heading: string, needsHeading: bool, sections: list<array{key: string, html: string}>}
     */
    public static function render(array $sections, string $title, ?int $departmentId, ?Page $page): array
    {
        // The validator may return the list keyed out of order: the display order is the order of the original indexes.
        ksort($sections);
        // Only the Department summaries feed the sections (the Departments cards, the Department scope).
        $layout = ['navLinks' => [], 'departments' => DepartmentPages::summaries()];
        $department = null;
        foreach ($layout['departments'] as $summary) {
            if ($summary['id'] === $departmentId) {
                $department = $summary;
            }
        }
        $hasRole = $page !== null && $page->department_id === $departmentId && PageRoles::roleOf($page) !== null;
        $heading = $hasRole ? PageSections::defaultTitle($department) : $title;

        $specs = [];
        foreach ($sections as $section) {
            if (! $section['enabled']) {
                continue;
            }
            $specs[] = [
                'key' => $section['key'],
                'type' => $section['type'],
                'settings' => SectionTypes::normalise($section['type'], $section['settings'] ?? null),
                'content' => null,
            ];
        }
        ['sections' => $built, 'needsHeading' => $needsHeading] = PageSections::ofSpecs($specs, $heading, $department, $layout);

        $previews = [];
        foreach ($built as $section) {
            if ($section['type'] === SectionTypes::RICH) {
                continue;
            }
            $previews[] = ['key' => $section['key'], 'html' => trim(view('admin.pages.section-preview', ['section' => $section])->render())];
        }

        return ['heading' => $heading, 'needsHeading' => $needsHeading, 'sections' => $previews];
    }
}
