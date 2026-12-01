<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visitor telemetry (App\Telemetry). `page_views` holds one row per public page view for 90 days; `analytics_daily`
 * holds the daily totals (per Department and dimension) forever, written by `sic:analytics-rollup`. No IP address,
 * user agent or other personal data is stored: the visitor and session IDs are random IDs from the browser.
 * `day` is the Asia/Manila date of `viewed_at` (UTC), so reports group by a stored column on every database.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('page_views')) {
            Schema::create('page_views', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->char('view_id', 36)->unique();
                $table->char('visitor_id', 36)->index();
                $table->char('session_id', 36)->index();
                $table->string('path', 512);
                // No foreign key: a deleted Department keeps its history.
                $table->unsignedBigInteger('department_id')->nullable();
                $table->string('referrer_host', 255)->nullable();
                // mobile | tablet | desktop
                $table->string('screen', 10);
                $table->boolean('returning')->default(false);
                $table->unsignedInteger('engaged_ms')->default(0);
                $table->date('day');
                $table->timestamp('viewed_at');
                $table->index(['day', 'department_id']);
            });
        }

        if (! Schema::hasTable('analytics_daily')) {
            Schema::create('analytics_daily', function (Blueprint $table) {
                $table->id();
                $table->date('day');
                $table->unsignedBigInteger('department_id')->nullable();
                // total | page | referrer | screen
                $table->string('dimension', 16);
                $table->string('value', 512)->default('');
                $table->unsignedInteger('page_views');
                $table->unsignedInteger('visitors');
                $table->unsignedInteger('sessions');
                $table->unsignedInteger('bounces');
                $table->unsignedInteger('returning_visitors');
                $table->unsignedBigInteger('duration_ms');
                $table->index(['day', 'department_id', 'dimension']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily');
        Schema::dropIfExists('page_views');
    }
};
