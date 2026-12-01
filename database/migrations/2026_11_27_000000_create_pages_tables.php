<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pages: a public page assembled from ordered sections (`page_sections`). A Page belongs to the Main site
 * (`department_id` null) or to one Department. `departments.landing_page_id` names the Page served at
 * `/departments/{slug}`; the Home Page is named by the `home_page_id` setting (App\Pages\PageRoles).
 * `navigation_links.page_id` lets a Navigation link target a Page; it has no foreign key, so a deleted Page hides
 * the link instead of changing it. Every object is guarded: an adopted database may already hold it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pages')) {
            Schema::create('pages', function (Blueprint $table) {
                $table->increments('id');
                $table->string('title');
                $table->string('slug');
                // draft | published
                $table->string('status')->default('draft');
                $table->string('seo_title')->nullable();
                $table->text('seo_description')->nullable();
                $table->string('image_path')->nullable();
                $table->unsignedInteger('department_id')->nullable();
                $table->timestamps();
                $table->foreign('department_id')->references('id')->on('departments')->cascadeOnDelete();
                // Unique per Department. Main site rows (null) are not covered by the index: `pages.save` checks them.
                $table->unique(['department_id', 'slug']);
                $table->index(['status', 'slug']);
            });
        }

        if (! Schema::hasTable('page_sections')) {
            Schema::create('page_sections', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('page_id');
                // banner | rich | carousel | posts | org-chart | departments | downloads (App\Pages\SectionTypes)
                $table->string('type');
                $table->integer('position')->default(0);
                $table->boolean('is_enabled')->default(true);
                // JSON object of the type's settings (App\Pages\SectionTypes::normalise).
                $table->longText('settings')->nullable();
                // Rich content of a `rich` section, with its plain text (kept by Content::forStorage).
                $table->longText('content')->nullable();
                $table->longText('search_text')->default('');
                $table->timestamps();
                $table->foreign('page_id')->references('id')->on('pages')->cascadeOnDelete();
                $table->index(['page_id', 'position']);
            });
        }

        if (! Schema::hasColumn('departments', 'landing_page_id')) {
            Schema::table('departments', function (Blueprint $table) {
                $table->unsignedInteger('landing_page_id')->nullable()->after('logo_path');
                $table->foreign('landing_page_id')->references('id')->on('pages')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('navigation_links', 'page_id')) {
            Schema::table('navigation_links', function (Blueprint $table) {
                $table->unsignedInteger('page_id')->nullable()->after('parent_id');
                $table->index('page_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('navigation_links', 'page_id')) {
            Schema::table('navigation_links', function (Blueprint $table) {
                $table->dropIndex(['page_id']);
            });
            Schema::table('navigation_links', function (Blueprint $table) {
                $table->dropColumn('page_id');
            });
        }

        if (Schema::hasColumn('departments', 'landing_page_id')) {
            Schema::table('departments', function (Blueprint $table) {
                $table->dropForeign(['landing_page_id']);
            });
            Schema::table('departments', function (Blueprint $table) {
                $table->dropColumn('landing_page_id');
            });
        }

        Schema::dropIfExists('page_sections');
        Schema::dropIfExists('pages');
    }
};
