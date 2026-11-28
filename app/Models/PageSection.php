<?php

namespace App\Models;

use App\Storage\FileOwnership;
use App\Storage\OwnsFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One section of a Page: its type, its place, whether it is shown, the type's settings and (for `rich`) Rich content. */
class PageSection extends Model implements OwnsFiles
{
    protected $table = 'page_sections';

    protected $fillable = ['page_id', 'type', 'position', 'is_enabled', 'settings', 'content', 'search_text'];

    /** A section owns no file column. Images inside its Rich content are reclaimed by the storage cleanup, as for Posts. */
    public static function fileOwnership(): FileOwnership
    {
        return new FileOwnership;
    }

    protected function casts(): array
    {
        return [
            'page_id' => 'integer',
            'position' => 'integer',
            'is_enabled' => 'boolean',
            'settings' => 'array',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
