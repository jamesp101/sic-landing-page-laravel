<?php

namespace Tests\Feature\Admin;

use App\Actions\FooterActions;
use App\Admin\NavTree;
use App\Models\Department;
use App\Models\Page;
use App\Models\Setting;
use App\Site\SiteDetails;
use App\Site\SiteNav;
use App\Support\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Once;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The Footer screen and `footer.save`: superadmins edit the contact details and footer every public page prints. */
class FooterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Department::query()->forceCreate(['id' => 10, 'name' => 'College of IT', 'slug' => 'cit']);
    }

    /** Valid `footer.save` input, with `$over` replacing top-level fields. */
    private function input(array $over = []): array
    {
        return [
            'tagline' => 'Learning and service since 1949.',
            'streetAddress' => 'Sayre Highway',
            'addressLocality' => 'Valencia City',
            'addressRegion' => 'Bukidnon',
            'postalCode' => '8709',
            'email' => 'office@sic.example',
            'telephone' => '0917 123 4567',
            'socials' => [['label' => 'YouTube', 'url' => 'https://www.youtube.com/@sic']],
            'quickLinks' => [['label' => 'Admissions guide', 'url' => '/admissions', 'pageId' => null]],
            'showDepartments' => true,
            'copyright' => '',
            ...$over,
        ];
    }

    private function save(array $over = []): TestResponse
    {
        return $this->postAction('footer.save', $this->input($over));
    }

    /** The field errors of a rejected `footer.save` (keys keep their dots: `quickLinks.0.url`). */
    private function fieldErrors(array $over): array
    {
        $response = $this->save($over)->assertStatus(400);

        return $response->json('error')['fields'];
    }

    private function props(TestResponse $response, string $name): array
    {
        $this->assertSame(1, preg_match('/data-island="'.preg_quote($name, '/').'"\s+data-props="([^"]*)"/', $response->getContent(), $match), "island {$name} is on the page");

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }

    /** The public footer's markup on `$url` (fresh per-request memo, as a new request has). */
    private function footer(string $url = '/'): string
    {
        Once::flush();
        $html = (string) $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<footer\b.*?</footer>#s', $html, $match), "footer on {$url}");

        return $match[0];
    }

    /** The JSON-LD item on `/` that carries the contact details. */
    private function organization(): array
    {
        Once::flush();
        $html = (string) $this->get('/')->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $scripts);
        foreach ($scripts[1] as $script) {
            $found = $this->findWithTelephone(json_decode($script, true, flags: JSON_THROW_ON_ERROR));
            if ($found !== null) {
                return $found;
            }
        }
        $this->fail('no JSON-LD item with a telephone on /');
    }

    private function findWithTelephone(mixed $node): ?array
    {
        if (! is_array($node)) {
            return null;
        }
        if (isset($node['telephone'])) {
            return $node;
        }
        foreach ($node as $child) {
            if (($found = $this->findWithTelephone($child)) !== null) {
                return $found;
            }
        }

        return null;
    }

    public function test_the_screen_is_for_superadmins_only(): void
    {
        $this->get('/admin/footer')->assertRedirectContains('/login');

        $this->actingAsDepartmentUser();
        $this->get('/admin/footer')->assertForbidden();
    }

    public function test_the_screen_mounts_the_form_with_values_and_suggestions(): void
    {
        Page::query()->create(['title' => 'About the college', 'slug' => 'about', 'status' => Page::PUBLISHED]);
        $this->actingAsSuperadmin();

        $props = $this->props($this->get('/admin/footer')->assertOk(), 'admin/footer/FooterForm');

        $this->assertSame(['values', 'suggestions'], array_keys($props));
        $this->assertSame('(088) 813-5541', $props['values']['telephone']);
        $this->assertSame('Impalambong', $props['values']['streetAddress']);
        $this->assertSame('/posts', $props['values']['quickLinks'][0]['url']);
        $this->assertNotSame([], $props['suggestions']);
        $this->assertContains('/about', array_column($props['suggestions'], 'url'));
        $this->assertNotContains(SiteNav::DEPARTMENTS_MENU_URL, array_column($props['suggestions'], 'url'));
    }

    public function test_save_requires_a_superadmin(): void
    {
        $this->save()->assertUnauthorized();
        $this->actingAsDepartmentUser();
        $this->save()->assertForbidden();
        $this->assertNull(Setting::query()->where('key', SiteDetails::KEY)->first());
    }

    public function test_save_validates_the_contact_fields(): void
    {
        $this->actingAsSuperadmin();

        $errors = $this->fieldErrors(['tagline' => '', 'streetAddress' => '', 'email' => 'not-an-email', 'telephone' => '12345']);
        $this->assertSame(['The tagline is required.'], $errors['tagline']);
        $this->assertSame(['The street address is required.'], $errors['streetAddress']);
        $this->assertSame(['Enter a valid email address.'], $errors['email']);
        $this->assertSame([FooterActions::TELEPHONE_ERROR], $errors['telephone']);

        $this->assertSame([FooterActions::TELEPHONE_ERROR], $this->fieldErrors(['telephone' => '+1234567890123456'])['telephone']);
        $this->assertSame(['The phone number is required.'], $this->fieldErrors(['telephone' => ''])['telephone']);
        $this->assertNull(Setting::query()->where('key', SiteDetails::KEY)->first());
    }

    public function test_save_validates_the_nested_lists(): void
    {
        $this->actingAsSuperadmin();

        $errors = $this->fieldErrors([
            'socials' => [
                ['label' => 'Insecure', 'url' => 'http://example.com/sic'],
                ['label' => '', 'url' => 'https://example.com'],
                ['label' => 'Script', 'url' => 'javascript:alert(1)'],
            ],
            'quickLinks' => [
                ['label' => 'Bad', 'url' => 'javascript:alert(1)', 'pageId' => null],
                ['label' => '', 'url' => '', 'pageId' => null],
                ['label' => 'Spaced', 'url' => '/a b', 'pageId' => null],
                ['label' => 'Id', 'url' => '/ok', 'pageId' => '3'],
            ],
        ]);

        $this->assertSame([FooterActions::SOCIAL_URL_ERROR], $errors['socials.0.url']);
        $this->assertSame(['The label is required.'], $errors['socials.1.label']);
        $this->assertSame([FooterActions::SOCIAL_URL_ERROR], $errors['socials.2.url']);
        $this->assertSame([NavTree::URL_ERROR], $errors['quickLinks.0.url']);
        $this->assertSame(['The label is required.'], $errors['quickLinks.1.label']);
        $this->assertSame(['The URL is required.'], $errors['quickLinks.1.url']);
        $this->assertSame([NavTree::URL_ERROR], $errors['quickLinks.2.url']);
        $this->assertArrayHasKey('quickLinks.3.pageId', $errors);
        $this->assertArrayNotHasKey('socials.1.url', $errors);
    }

    public function test_save_caps_the_lists_at_8_socials_and_12_quick_links(): void
    {
        $this->actingAsSuperadmin();
        $social = ['label' => 'S', 'url' => 'https://example.com'];
        $link = ['label' => 'L', 'url' => '/l', 'pageId' => null];

        $errors = $this->fieldErrors(['socials' => array_fill(0, 9, $social), 'quickLinks' => array_fill(0, 13, $link)]);
        $this->assertSame(['Too big: expected array to have <=8 items'], $errors['socials']);
        $this->assertSame(['Too big: expected array to have <=12 items'], $errors['quickLinks']);

        $this->save(['socials' => array_fill(0, 8, $social), 'quickLinks' => array_fill(0, 12, $link)])->assertOk();
        $this->assertCount(8, SiteDetails::stored()['socials']);
        $this->assertCount(12, SiteDetails::stored()['quickLinks']);
    }

    public function test_save_rejects_a_quick_link_to_a_missing_page(): void
    {
        $this->actingAsSuperadmin();

        $errors = $this->fieldErrors(['quickLinks' => [['label' => 'Gone', 'url' => '/gone', 'pageId' => 999]]]);
        $this->assertSame([FooterActions::PAGE_MISSING_ERROR], $errors['quickLinks.0.url']);
    }

    public function test_saved_values_appear_in_the_footer_and_the_json_ld(): void
    {
        $this->actingAsSuperadmin();
        $this->save()->assertOk()
            ->assertJsonPath('data.values.telephone', '0917 123 4567')
            ->assertJsonPath('data.values.quickLinks.0.label', 'Admissions guide');
        $this->app['auth']->forgetGuards();

        $footer = $this->footer('/');
        foreach (['Learning and service since 1949.', 'Sayre Highway, Valencia City, Bukidnon 8709', 'mailto:office@sic.example', 'tel:+639171234567', '0917 123 4567', 'href="https://www.youtube.com/@sic"', 'YouTube', 'href="/admissions"', 'Admissions guide'] as $text) {
            $this->assertStringContainsString(str_contains($text, '="') ? $text : e($text), $footer, $text);
        }
        $this->assertStringNotContainsString('info@sic.edu.ph', $footer);
        $this->assertStringNotContainsString('facebook.com', $footer);

        $organization = $this->organization();
        $this->assertSame('+639171234567', $organization['telephone']);
        $this->assertSame('office@sic.example', $organization['email']);
        $this->assertSame(['https://www.youtube.com/@sic'], $organization['sameAs']);
        $this->assertSame([
            '@type' => 'PostalAddress',
            'streetAddress' => 'Sayre Highway',
            'addressLocality' => 'Valencia City',
            'addressRegion' => 'Bukidnon',
            'postalCode' => '8709',
            'addressCountry' => 'PH',
        ], $organization['address']);
    }

    public function test_without_a_setting_row_the_footer_prints_the_built_in_values(): void
    {
        $site = Site::SITE;
        $footer = $this->footer('/');

        foreach ([
            $site['tagline'],
            'Impalambong, Malaybalay City, Bukidnon 8700',
            "mailto:{$site['email']}",
            "tel:{$site['telephoneE164']}",
            $site['telephone'],
            ...$site['sameAs'],
            'Facebook', 'TikTok',
            'News & Events', 'href="/posts"', 'href="/downloads"', 'href="/contact"', 'href="/rss.xml"',
            'College of IT', 'href="/departments/cit"',
            '© '.date('Y').' San Isidro College. All rights reserved.',
        ] as $text) {
            $this->assertStringContainsString(str_contains($text, '="') ? $text : e($text), $footer, $text);
        }

        $organization = $this->organization();
        $this->assertSame($site['telephoneE164'], $organization['telephone']);
        $this->assertSame($site['email'], $organization['email']);
        $this->assertSame($site['sameAs'], $organization['sameAs']);
    }

    public function test_a_page_quick_link_follows_the_page_and_hides_when_it_cannot_be_shown(): void
    {
        $about = Page::query()->create(['title' => 'About', 'slug' => 'about', 'status' => Page::PUBLISHED]);
        $this->actingAsSuperadmin();
        $this->save(['quickLinks' => [
            ['label' => 'About us', 'url' => '/typed-anything', 'pageId' => $about->id],
            ['label' => 'Guide', 'url' => '/guide', 'pageId' => null],
        ]])->assertOk()->assertJsonPath('data.values.quickLinks.0.url', '/about');
        $this->app['auth']->forgetGuards();

        $this->assertStringContainsString('href="/about"', $this->footer());

        $about->update(['slug' => 'about-us']);
        $footer = $this->footer();
        $this->assertStringContainsString('href="/about-us"', $footer);
        $this->assertStringNotContainsString('href="/about"', $footer);

        $about->update(['status' => Page::DRAFT]);
        $footer = $this->footer();
        $this->assertStringNotContainsString('About us', $footer);
        $this->assertStringContainsString('href="/guide"', $footer);

        $about->update(['status' => Page::PUBLISHED]);
        $this->assertStringContainsString('About us', $this->footer());

        $about->delete();
        $footer = $this->footer();
        $this->assertStringNotContainsString('About us', $footer);
        $this->assertStringContainsString('href="/guide"', $footer);
        $this->assertSame('missing', SiteDetails::stored()['quickLinks'][0]['pageStatus']);
    }

    public function test_the_departments_and_quick_links_columns_hide(): void
    {
        $this->actingAsSuperadmin();
        $this->save(['showDepartments' => false])->assertOk();
        $footer = $this->footer();
        $this->assertStringNotContainsString('id="footer-departments"', $footer);
        $this->assertStringNotContainsString('href="/departments/cit"', $footer);
        $this->assertStringContainsString('id="footer-links"', $footer);

        $this->save(['showDepartments' => true, 'quickLinks' => []])->assertOk();
        $footer = $this->footer();
        $this->assertStringContainsString('id="footer-departments"', $footer);
        $this->assertStringNotContainsString('id="footer-links"', $footer);
        $this->assertStringContainsString('md:grid-cols-3', $footer);
    }

    public function test_a_custom_copyright_line_is_printed(): void
    {
        $this->actingAsSuperadmin();
        $this->save(['copyright' => 'Copyright 2026 SIC & friends'])->assertOk();

        $footer = $this->footer();
        $this->assertStringContainsString(e('Copyright 2026 SIC & friends'), $footer);
        $this->assertStringNotContainsString('All rights reserved.', $footer);
    }
}
