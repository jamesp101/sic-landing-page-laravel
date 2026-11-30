<?php

namespace App\Console\Commands;

use App\Content\Blocks\DocumentContext;
use App\Content\Content;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes `search_text` for every Post and Page from its content, each in the context its content is validated in
 * (a Page's document may hold Page-only Blocks). `updated_at` is left as it was. Run once after a column was added
 * (new rows are filled on save). Safe to re-run.
 */
class BackfillSearchText extends Command
{
    protected $signature = 'sic:backfill-search';

    protected $description = 'Recompute search_text of every post and page';

    private const BATCH = 100;

    public function handle(): int
    {
        $this->backfill('posts', 'posts', DocumentContext::Post);
        $this->backfill('pages', 'pages', DocumentContext::Page);

        return self::SUCCESS;
    }

    private function backfill(string $label, string $table, DocumentContext $context): void
    {
        $afterId = 0;
        $changed = 0;
        $total = 0;
        while (($rows = DB::table($table)->where('id', '>', $afterId)->orderBy('id')->limit(self::BATCH)->get(['id', 'content', 'search_text']))->isNotEmpty()) {
            foreach ($rows as $row) {
                // A row without Rich content has no content: its search text is ''.
                $searchText = Content::forStorage((string) $row->content, $context)->searchText;
                if ($searchText !== $row->search_text) {
                    // The query builder, not the model: it must not touch `updated_at`.
                    DB::table($table)->where('id', $row->id)->update(['search_text' => $searchText]);
                    $changed++;
                }
            }
            $total += $rows->count();
            $afterId = $rows->last()->id;
        }
        $this->info("{$label}: {$changed} of {$total} updated.");
    }
}
