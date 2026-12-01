<?php

namespace Tests\Feature\Platform;

use App\Models\Page;
use App\Models\Setting;
use App\Site\SiteDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** `sic:contact-page`: `/contact` is an ordinary Page, created once from the site's contact details. */
class ContactPageTest extends TestCase
{
    use RefreshDatabase;

    private function cutoverDone(): void
    {
        Setting::query()->create(['key' => 'pages_cutover_done', 'value' => now()->toISOString()]);
    }

    public function test_it_waits_for_the_pages_cutover(): void
    {
        $this->artisan('sic:contact-page')->expectsOutputToContain('waiting for the Pages cutover')->assertSuccessful();

        $this->assertSame(0, Page::query()->count());
        $this->get('/contact')->assertNotFound();
    }

    public function test_it_creates_an_editable_contact_page_once_from_the_contact_details(): void
    {
        $this->cutoverDone();

        $this->artisan('sic:contact-page')->expectsOutputToContain('Contact page: created.')->assertSuccessful();

        $page = Page::query()->whereNull('department_id')->where('slug', 'contact')->firstOrFail();
        $this->assertSame(['Contact & Admissions', Page::PUBLISHED], [$page->title, $page->status]);
        $details = SiteDetails::read();
        $this->get('/contact')->assertOk()
            ->assertSee('Contact &amp; Admissions', false)
            ->assertSee($details['address']['streetAddress'])
            ->assertSee('mailto:'.$details['email'], false)
            ->assertSee('tel:'.$details['telephoneE164'], false);

        $this->artisan('sic:contact-page')->expectsOutputToContain('already done')->assertSuccessful();
        $this->assertSame(1, Page::query()->count());
    }

    public function test_a_deleted_contact_page_is_not_recreated(): void
    {
        $this->cutoverDone();
        $this->artisan('sic:contact-page')->assertSuccessful();
        Page::query()->where('slug', 'contact')->delete();

        $this->artisan('sic:contact-page')->expectsOutputToContain('already done')->assertSuccessful();

        $this->assertSame(0, Page::query()->count());
    }

    public function test_a_main_site_page_already_at_contact_is_kept(): void
    {
        $this->cutoverDone();
        $mine = Page::query()->create(['title' => 'Reach us', 'slug' => 'contact', 'status' => Page::PUBLISHED]);

        $this->artisan('sic:contact-page')->expectsOutputToContain('kept (a page already uses /contact)')->assertSuccessful();

        $this->assertSame([$mine->id], Page::query()->pluck('id')->all());
    }

    public function test_the_old_contact_form_post_is_gone(): void
    {
        // Signed in: a signed-out POST without a Content-Length is answered 413 by the request policy first.
        $this->actingAsSuperadmin();
        $this->post('/contact', ['name' => 'x'])->assertNotFound();
    }

    public function test_a_main_site_page_may_take_the_contact_slug(): void
    {
        $this->actingAsSuperadmin();

        $this->postJson('/_actions/pages.save', ['title' => 'Contact us', 'slug' => 'contact', 'status' => 'published', 'departmentId' => null])
            ->assertOk()->assertJsonPath('data.slug', 'contact');
    }
}
