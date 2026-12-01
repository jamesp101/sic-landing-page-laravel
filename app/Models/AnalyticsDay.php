<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One daily total of the telemetry (App\Telemetry\Rollup), kept forever: per day, Department (null = Main site),
 * dimension (`total` | `page` | `referrer` | `screen`) and value. `day` is a plain 'YYYY-MM-DD' string.
 */
class AnalyticsDay extends Model
{
    protected $table = 'analytics_daily';

    public $timestamps = false;

    protected $fillable = ['day', 'department_id', 'dimension', 'value', 'page_views', 'visitors', 'sessions', 'bounces', 'returning_visitors', 'duration_ms'];

    protected function casts(): array
    {
        return [
            'department_id' => 'integer',
            'page_views' => 'integer',
            'visitors' => 'integer',
            'sessions' => 'integer',
            'bounces' => 'integer',
            'returning_visitors' => 'integer',
            'duration_ms' => 'integer',
        ];
    }
}
