<?php

namespace Tests\Unit\Site;

use App\Models\Setting;
use App\Site\SiteDetails;
use App\Support\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The site's contact details: telephone and social link rules, the defaults, and reading a missing or invalid row. */
class SiteDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_e164_normalises_philippine_and_international_numbers(): void
    {
        $this->assertSame('+63888135541', SiteDetails::e164('(088) 813-5541'));
        $this->assertSame('+639171234567', SiteDetails::e164('+63 917 123 4567'));
        $this->assertSame('+639171234567', SiteDetails::e164('0917 123 4567'));
        $this->assertSame('+639171234567', SiteDetails::e164('09171234567'));
        $this->assertSame('+12025550123', SiteDetails::e164(' +1 (202) 555-0123 '));
    }

    public function test_e164_rejects_too_short_too_long_and_digitless_numbers(): void
    {
        $this->assertNull(SiteDetails::e164('12345'));
        $this->assertNull(SiteDetails::e164('+1234567'));
        $this->assertNull(SiteDetails::e164('+1234567890123456'));
        $this->assertNull(SiteDetails::e164('0917 123 4567 8901 2'));
        $this->assertNull(SiteDetails::e164(''));
        $this->assertNull(SiteDetails::e164('call us'));
        $this->assertSame('+12345678', SiteDetails::e164('+12345678'));
        $this->assertSame('+123456789012345', SiteDetails::e164('+123456789012345'));
    }

    public function test_social_label_names_facebook_and_tiktok_else_the_host(): void
    {
        $this->assertSame('Facebook', SiteDetails::socialLabel('https://www.facebook.com/sanisidrocollegeofficial'));
        $this->assertSame('Facebook', SiteDetails::socialLabel('https://facebook.com/x'));
        $this->assertSame('TikTok', SiteDetails::socialLabel('https://www.tiktok.com/@sanisidrocollege'));
        $this->assertSame('youtube.com', SiteDetails::socialLabel('https://www.youtube.com/@sic'));
        $this->assertSame('x.com', SiteDetails::socialLabel('https://x.com/sic'));
        $this->assertSame('', SiteDetails::socialLabel('not a url'));
    }

    public function test_defaults_are_the_built_in_site_values(): void
    {
        $site = Site::SITE;

        $this->assertSame([
            'tagline' => $site['tagline'],
            'address' => [
                'streetAddress' => 'Impalambong',
                'addressLocality' => 'Malaybalay City',
                'addressRegion' => 'Bukidnon',
                'postalCode' => '8700',
            ],
            'email' => 'info@sic.edu.ph',
            'telephone' => '(088) 813-5541',
            'socials' => [
                ['label' => 'Facebook', 'url' => 'https://www.facebook.com/sanisidrocollegeofficial'],
                ['label' => 'TikTok', 'url' => 'https://www.tiktok.com/@sanisidrocollege'],
            ],
            'quickLinks' => [
                ['label' => 'News & Events', 'url' => '/posts', 'pageId' => null],
                ['label' => 'Downloads', 'url' => '/downloads', 'pageId' => null],
                ['label' => 'Contact & Admissions', 'url' => '/contact', 'pageId' => null],
                ['label' => 'RSS feed', 'url' => '/rss.xml', 'pageId' => null],
            ],
            'showDepartments' => true,
            'copyright' => '',
        ], SiteDetails::defaults());
        $this->assertSame($site['telephoneE164'], SiteDetails::e164(SiteDetails::defaults()['telephone']));
        $this->assertSame($site['sameAs'], array_column(SiteDetails::defaults()['socials'], 'url'));
    }

    public function test_a_missing_setting_gives_the_defaults(): void
    {
        $this->assertSame($this->defaultsAsStored(), SiteDetails::stored());

        $read = SiteDetails::read();
        $this->assertSame('+63888135541', $read['telephoneE164']);
        $this->assertSame('PH', $read['address']['addressCountry']);
        $this->assertSame(array_map(fn (array $l): array => ['label' => $l['label'], 'href' => $l['url']], SiteDetails::defaults()['quickLinks']), $read['quickLinks']);
    }

    public function test_an_invalid_setting_gives_the_defaults(): void
    {
        foreach (['not json', '"a string"', '42', 'null', '[]', '{}'] as $value) {
            Setting::query()->updateOrCreate(['key' => SiteDetails::KEY], ['value' => $value]);
            $this->assertSame($this->defaultsAsStored(), SiteDetails::stored(), $value);
        }
    }

    public function test_invalid_fields_fall_back_one_by_one(): void
    {
        Setting::query()->create(['key' => SiteDetails::KEY, 'value' => json_encode([
            'tagline' => 42,
            'address' => ['streetAddress' => 'Sayre Highway', 'postalCode' => null],
            'email' => 'office@sic.example',
            'telephone' => '123',
            'socials' => [['label' => 'YouTube', 'url' => 'https://youtube.com/@sic'], ['label' => 1], 'junk'],
            'quickLinks' => 'junk',
            'showDepartments' => 'no',
            'copyright' => 'Custom',
        ])]);

        $stored = SiteDetails::stored();
        $defaults = SiteDetails::defaults();
        $this->assertSame($defaults['tagline'], $stored['tagline']);
        $this->assertSame(['streetAddress' => 'Sayre Highway', ...array_slice($defaults['address'], 1)], $stored['address']);
        $this->assertSame('office@sic.example', $stored['email']);
        $this->assertSame($defaults['telephone'], $stored['telephone']);
        $this->assertSame([['label' => 'YouTube', 'url' => 'https://youtube.com/@sic']], $stored['socials']);
        $this->assertSame($this->defaultsAsStored()['quickLinks'], $stored['quickLinks']);
        $this->assertTrue($stored['showDepartments']);
        $this->assertSame('Custom', $stored['copyright']);
    }

    /** `defaults()` with each Quick link's `pageStatus` (null: none targets a Page), as `stored()` returns it. */
    private function defaultsAsStored(): array
    {
        $defaults = SiteDetails::defaults();
        $defaults['quickLinks'] = array_map(fn (array $l): array => [...$l, 'pageStatus' => null], $defaults['quickLinks']);

        return $defaults;
    }
}
