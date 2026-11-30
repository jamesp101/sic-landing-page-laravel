<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Page's Rich content document (`content`: a Block document or Legacy Markdown, null when empty) and its plain text
 * (`search_text`), written by `pages.save` through `Content::forStorage` in the `page` context. The sections stay
 * until the cutover. Each column is guarded: an adopted database may already hold it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pages', 'content')) {
            Schema::table('pages', function (Blueprint $table) {
                $table->longText('content')->nullable()->after('image_path');
            });
        }

        if (! Schema::hasColumn('pages', 'search_text')) {
            Schema::table('pages', function (Blueprint $table) {
                $table->longText('search_text')->default('')->after('content');
            });
        }
    }

    public function down(): void
    {
        foreach (['search_text', 'content'] as $column) {
            if (Schema::hasColumn('pages', $column)) {
                Schema::table('pages', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
