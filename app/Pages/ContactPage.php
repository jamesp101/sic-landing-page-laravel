<?php

namespace App\Pages;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Registry;
use App\Content\Content;
use App\Models\Page;
use App\Site\SiteDetails;
use RuntimeException;

/**
 * The Main site's Contact Page at `/contact`: an ordinary editable Page, created once by `sic:contact-page` from the
 * site's contact details (`SiteDetails::read()`). After that, editors own it like any other Page.
 */
final class ContactPage
{
    public const SLUG = 'contact';

    public const TITLE = 'Contact & Admissions';

    public const SEO_DESCRIPTION = 'Contact San Isidro College in Impalambong, Malaybalay City, Bukidnon: phone, email and campus address.';

    private int $seq = 0;

    /** Creates the Published Contact Page, or returns null when a Main site Page already uses the slug `contact`. */
    public static function create(): ?Page
    {
        if (Page::query()->whereNull('department_id')->where('slug', self::SLUG)->exists()) {
            return null;
        }
        $document = (new self)->document();
        $stored = Content::forStorage($document, DocumentContext::Page);
        if ($stored->value === '') {
            throw new RuntimeException('The Contact page document did not validate: '.json_encode(Content::checkContent($document, DocumentContext::Page)));
        }

        return Page::query()->create([
            'title' => self::TITLE,
            'slug' => self::SLUG,
            'status' => Page::PUBLISHED,
            'department_id' => null,
            'seo_description' => self::SEO_DESCRIPTION,
            'content' => $stored->value,
            'search_text' => $stored->searchText,
        ]);
    }

    /** The Block document: a Banner, then a section with the campus details and the admissions column. */
    private function document(): string
    {
        $site = SiteDetails::read();
        $a = $site['address'];
        $address = implode(', ', array_filter([$a['streetAddress'], $a['addressLocality'], trim($a['addressRegion'].' '.$a['postalCode'])]));

        $campus = [
            $this->block('heading', ['text' => 'Campus information', 'level' => 2]),
            $this->block('paragraph', ['text' => '**Address:** '.self::text($address)]),
            $this->block('paragraph', ['text' => '**Email:** ['.self::text($site['email']).'](mailto:'.$site['email'].')']),
            $this->block('paragraph', ['text' => '**Phone:** ['.self::text($site['telephone']).'](tel:'.$site['telephoneE164'].')']),
        ];
        if ($site['socials'] !== []) {
            $links = array_map(fn (array $s): string => '['.self::text($s['label']).']('.$s['url'].')', $site['socials']);
            $campus[] = $this->block('paragraph', ['text' => '**Follow us:** '.implode(' · ', $links)]);
        }

        $blocks = [
            $this->block('banner', [
                'eyebrow' => 'Contact',
                'title' => self::TITLE,
                'lead' => 'Get in touch with the college about admissions, programs and campus information.',
            ]),
            $this->block('section', ['background' => 'none', 'padding' => 'md'], [
                $this->block('columns', ['count' => 2, 'ratio' => 'equal', 'gap' => 'lg'], [
                    $this->block('row', ['direction' => 'column'], $campus),
                    $this->block('row', ['direction' => 'column'], [
                        $this->block('heading', ['text' => 'Admissions', 'level' => 2]),
                        $this->block('paragraph', ['text' => 'Find the admission forms, requirements and schedules on the Downloads page, or contact the college with your questions.']),
                        $this->block('button', ['label' => 'Forms and requirements', 'href' => '/downloads', 'variant' => 'primary']),
                    ]),
                ]),
            ]),
        ];

        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * A Block from its type's defaults and the given props (`AuditContentSeeder::block`).
     *
     * @param  array<string, mixed>  $props
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function block(string $type, array $props = [], array $children = []): array
    {
        $defaults = Registry::get($type)->defaults();

        return [
            'id' => 'contact-'.(++$this->seq),
            'type' => $type,
            'props' => (object) array_merge($defaults, array_intersect_key($props, $defaults)),
            ...(Registry::isContainerType($type) ? ['children' => $children] : []),
        ];
    }

    /** Escapes the Markdown characters a contact detail could contain. */
    private static function text(string $value): string
    {
        return preg_replace('/([\\\\`*_\[\]<>#])/', '\\\\$1', $value) ?? $value;
    }
}
