<?php

namespace App\Site;

use App\Content\Blocks\PageData;
use App\Content\Content;
use App\Models\Page;
use App\Pages\PageRoles;

/**
 * The Page editor's server previews of its unsaved document (`pages.preview` with `content`): the data Blocks as the
 * public page prints them, in editor mode so the canvas can select them ({@see Content::previewPage()}). Built from
 * the Department summaries, not from a stored Page, because the document is not saved. Nothing is stored.
 */
final class PageDocumentPreview
{
    /**
     * `$content` is the editor's document of its top-level data Blocks. `heading` is what the page's h1 says: the
     * role's title when `$page` holds the Home or landing role of this scope, else the typed title; `needsHeading` is
     * true when no sent Block holds the h1. `blocks` holds one entry per Block that rendered, by Block id.
     *
     * @return array{heading: string, needsHeading: bool, blocks: list<array{id: string, html: string, frame: 'flow'|'bleed'}>}
     */
    public static function render(string $content, string $title, ?int $departmentId, ?Page $page): array
    {
        $departments = DepartmentPages::summaries();
        $department = null;
        foreach ($departments as $summary) {
            if ($summary['id'] === $departmentId) {
                $department = $summary;
            }
        }
        $hasRole = $page !== null && $page->department_id === $departmentId && PageRoles::roleOf($page) !== null;
        $heading = $hasRole ? Pages::defaultTitle($department) : $title;

        $data = new PageData(reader: new PageReads, title: $heading, department: $department, departments: $departments);
        $preview = Content::previewPage($content, $data);

        return ['heading' => $heading, 'needsHeading' => ! $preview->headed, 'blocks' => $preview->blocks];
    }
}
