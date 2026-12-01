<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One public page view (App\Telemetry), kept 90 days. `day` is the Asia/Manila date of `viewed_at` as a plain
 * 'YYYY-MM-DD' string (no date cast: Eloquent would store a time with it and break the string comparisons).
 */
class PageView extends Model
{
    protected $table = 'page_views';

    public $timestamps = false;

    protected $fillable = ['view_id', 'visitor_id', 'session_id', 'path', 'department_id', 'referrer_host', 'screen', 'returning', 'engaged_ms', 'day', 'viewed_at'];

    protected function casts(): array
    {
        return [
            'department_id' => 'integer',
            'returning' => 'boolean',
            'engaged_ms' => 'integer',
            'viewed_at' => 'datetime',
        ];
    }
}
