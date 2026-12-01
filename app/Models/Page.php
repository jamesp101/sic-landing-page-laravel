<?php

namespace App\Models;

use App\Storage\FileOwnership;
use App\Storage\OwnsFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A public page of the Main site (`department_id` null) or of one Department. It holds one Rich content document
 * (`content`, with its plain text in `search_text`; written by `pages.save` in the `page` context). Its old sections
 * (`sections()`) are kept for `sic:page-documents` and are never rendered; deleting the Page removes them.
 */
class Page extends Model implements OwnsFiles
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const STATUSES = [self::DRAFT, self::PUBLISHED];

    protected $table = 'pages';

    protected $fillable = ['title', 'slug', 'status', 'seo_title', 'seo_description', 'image_path', 'department_id', 'content', 'search_text'];

    public static function fileOwnership(): FileOwnership
    {
        return new FileOwnership(
            // The Open Graph image uses the original: no Image variants.
            columns: ['image_path' => ['prefix' => 'pages', 'variants' => false]],
            cascades: ['sections'],
        );
    }

    protected function casts(): array
    {
        return [
            'department_id' => 'integer',
        ];
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The Page's old sections in display order: read only by `sic:page-documents`. */
    public function sections(): HasMany
    {
        return $this->hasMany(PageSection::class)->orderBy('position')->orderBy('id');
    }
}
