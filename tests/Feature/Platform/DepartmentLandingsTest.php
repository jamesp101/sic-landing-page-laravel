<?php

namespace Tests\Feature\Platform;

use App\Models\Department;
use App\Models\Page;
use App\Models\Setting;
use App\Pages\LandingPages;
use App\Pages\PageRoles;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Site\SeedsSite;
use Tests\TestCase;

/** `sic:department-landings`: once the Pages cutover ran, every Department without a landing Page gets one, once. */
class DepartmentLandingsTest extends TestCase
{
    use RefreshDatabase, SeedsSite;

    private Department $cit;

    private Department $cba;

    private Department $nursing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cit = $this->makeDepartment('College of IT', 'cit');
        $this->cba = $this->makeDepartment('Business', 'cba');
        $this->nursing = $this->makeDepartment('Nursing', 'nursing');
    }

    private function cutoverDone(): void
    {
        Setting::query()->create(['key' => 'pages_cutover_done', 'value' => now()->toISOString()]);
    }

    public function test_it_does_nothing_before_the_pages_cutover(): void
    {
        $this->artisan('sic:department-landings')->expectsOutputToContain('waiting for the Pages cutover')->assertSuccessful();

        $this->assertSame(0, Page::query()->count());
        $this->assertFalse(Setting::query()->where('key', 'department_landings_done')->exists());
    }

    public function test_after_the_cutover_it_seeds_only_the_departments_without_a_landing_page(): void
    {
        $this->cutoverDone();
        $existing = LandingPages::create($this->cit);

        $this->artisan('sic:department-landings')->expectsOutputToContain('2 created')->assertSuccessful();

        $this->assertSame($existing->id, $this->cit->fresh()->landing_page_id);
        $this->assertSame(1, Page::query()->where('department_id', $this->cit->id)->count());
        foreach ([$this->cba, $this->nursing] as $department) {
            $landing = Page::query()->findOrFail($department->fresh()->landing_page_id);
            $this->assertSame([$department->id, Page::PUBLISHED], [$landing->department_id, $landing->status]);
        }
        $this->assertTrue(Setting::query()->where('key', 'department_landings_done')->exists());
    }

    public function test_it_does_its_work_once_even_after_a_role_is_given_up(): void
    {
        $this->cutoverDone();
        $this->artisan('sic:department-landings')->assertSuccessful();
        $pages = Page::query()->count();
        PageRoles::release(Page::query()->findOrFail($this->cba->fresh()->landing_page_id));

        $this->artisan('sic:department-landings')->expectsOutputToContain('already done')->assertSuccessful();

        $this->assertSame($pages, Page::query()->count());
        $this->assertNull($this->cba->fresh()->landing_page_id);
    }

    public function test_it_no_longer_needs_the_page_sections_table(): void
    {
        $this->cutoverDone();
        Schema::drop('page_sections');

        $this->artisan('sic:department-landings')->expectsOutputToContain('3 created')->assertSuccessful();
    }

    public function test_it_fails_without_the_page_document_column(): void
    {
        $this->cutoverDone();
        Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('content'));

        $this->artisan('sic:department-landings')->expectsOutputToContain('run `php artisan migrate` first')->assertFailed();
        $this->assertSame(0, Page::query()->count());
    }

    public function test_the_landing_pages_it_seeds_hold_the_default_document(): void
    {
        $this->cutoverDone();

        $this->artisan('sic:department-landings')->assertSuccessful();

        $landing = Page::query()->findOrFail($this->nursing->fresh()->landing_page_id);
        $this->assertSame(['carousel', 'banner', 'org-chart', 'post-list'], array_column(json_decode((string) $landing->content, true)['blocks'], 'type'));
        $this->assertSame(0, $landing->sections()->count());
    }
}
