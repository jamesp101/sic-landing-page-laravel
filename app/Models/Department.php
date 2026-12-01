<?php

namespace App\Models;

use App\Storage\FileOwnership;
use App\Storage\OwnsFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model implements OwnsFiles
{
    protected $table = 'departments';

    // `hero_content` stays fillable: the seeders write it as input of `sic:pages-cutover`. Nothing reads it afterwards.
    protected $fillable = ['name', 'slug', 'description', 'hero_content', 'logo_path', 'landing_page_id'];

    public static function fileOwnership(): FileOwnership
    {
        return new FileOwnership(
            columns: ['logo_path' => ['prefix' => 'departments', 'variants' => true]],
            cascades: ['members', 'carouselItems', 'posts', 'downloads', 'pages'],
        );
    }

    protected function casts(): array
    {
        return [
            'landing_page_id' => 'integer',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function carouselItems(): HasMany
    {
        return $this->hasMany(CarouselItem::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(Download::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    public function directories(): HasMany
    {
        return $this->hasMany(DownloadDirectory::class);
    }
}
