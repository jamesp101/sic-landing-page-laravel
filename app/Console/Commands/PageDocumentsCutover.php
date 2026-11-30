<?php

namespace App\Console\Commands;

use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\Setting;
use App\Pages\SectionDocuments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time move of every Page's sections into its Block document (`pages.content`), through
 * {@see SectionDocuments}. Only a Page whose `content` is still null is converted: a Page that already holds a
 * document (saved in the page editor) is never touched. Switched-off sections are left out of the document, and every
 * `page_sections` row is kept. `updated_at` does not move: the public content is the same.
 *
 * Runs on every deploy after `sic:department-landings` and does its work once: a setting records that it ran.
 * `--force` runs it again for the Pages that still have no document. A Page whose converted document does not
 * validate is skipped with a warning; it shows an empty page until its content is rebuilt by hand in the page editor.
 */
class PageDocumentsCutover extends Command
{
    protected $signature = 'sic:page-documents {--force : Run again for the Pages that still have no document}';

    protected $description = 'Turn the sections of every Page without a document into its Block document (does its work once)';

    private const DONE_KEY = 'page_documents_done';

    public function handle(): int
    {
        if (! Schema::hasTable('pages') || ! Schema::hasTable('page_sections') || ! Schema::hasColumn('pages', 'content')) {
            $this->error('The Page document column is missing: run `php artisan migrate` first.');

            return self::FAILURE;
        }
        if (! $this->option('force') && Setting::query()->where('key', self::DONE_KEY)->exists()) {
            $this->info('Page documents: already done.');

            return self::SUCCESS;
        }

        // Read before converting: these Pages held a document already, so their enabled sections stay out of it.
        $untouched = Page::query()->whereNotNull('content')
            ->whereExists(fn ($query) => $query->from('page_sections')
                ->whereColumn('page_sections.page_id', 'pages.id')->where('page_sections.is_enabled', true))
            ->orderBy('id')->get(['id', 'title']);

        $report = DB::transaction(function (): array {
            $report = ['converted' => 0, 'switchedOff' => 0, 'unreadable' => 0, 'skipped' => []];
            // One read, not chunked: each write takes the Page out of the `content IS NULL` set.
            $pages = Page::query()->whereNull('content')->orderBy('id')->get(['id', 'title', 'department_id']);
            foreach ($pages as $page) {
                $sections = $page->sections()->get(['type', 'is_enabled', 'settings', 'content'])
                    ->map(fn (PageSection $section): array => [
                        'type' => $section->type,
                        'enabled' => $section->is_enabled,
                        'settings' => $section->settings,
                        'content' => $section->content,
                    ])->all();
                $document = SectionDocuments::convert($sections, $page->department_id !== null);
                $json = $document->content();
                if ($json === null) {
                    // Nothing to show: the Page keeps `content` null and renders empty either way.
                    $report['switchedOff'] += $document->switchedOff;
                    $report['unreadable'] += count($document->unreadable);

                    continue;
                }
                $check = Content::checkContent($json, DocumentContext::Page);
                if (! $check['ok']) {
                    $report['skipped'][] = "Page #{$page->id} “{$page->title}” was skipped: {$check['message']} It shows an empty page until its content is rebuilt by hand in the page editor.";

                    continue;
                }
                $stored = Content::forStorage($json, DocumentContext::Page);
                Page::withoutTimestamps(fn () => $page->update(['content' => $stored->value, 'search_text' => $stored->searchText]));
                $report['converted']++;
                $report['switchedOff'] += $document->switchedOff;
                $report['unreadable'] += count($document->unreadable);
            }
            Setting::query()->updateOrCreate(['key' => self::DONE_KEY], ['value' => now()->toISOString()]);

            return $report;
        });

        $this->info(sprintf(
            'Page documents: %d page(s) converted, %d switched-off section(s) left out, %d unreadable section(s) left out, %d page(s) skipped.',
            $report['converted'], $report['switchedOff'], $report['unreadable'], count($report['skipped']),
        ));
        foreach ($report['skipped'] as $warning) {
            $this->warn($warning);
        }
        foreach ($untouched as $page) {
            $this->warn("Page #{$page->id} “{$page->title}” already holds a document; its enabled sections were not converted. Copy anything missing by hand in the page editor.");
        }

        return self::SUCCESS;
    }
}
