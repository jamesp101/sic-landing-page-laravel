<?php

namespace App\Site;

use App\Models\Page;
use App\Models\Setting;
use App\Pages\PageRoles;
use App\Support\Site;
use Illuminate\Support\Once;

/**
 * The site's contact details and footer settings: the one source the footer, the brand hero and the JSON-LD
 * read. They are stored in the `site_details` setting (a JSON object, written by `footer.save`) and
 * merged over the defaults (`Site::SITE` and the default Quick links), so a missing or invalid row gives the defaults.
 *
 * Stored: ['tagline', 'address' => [streetAddress, addressLocality, addressRegion, postalCode], 'email', 'telephone',
 * 'socials' => list<[label, url]>, 'quickLinks' => list<[label, url, pageId]>, 'showDepartments', 'copyright'].
 * A Quick link that targets a Page (`pageId`) stores the Page's address when saved; reads resolve it again.
 */
final class SiteDetails
{
    public const KEY = 'site_details';

    public const MAX_SOCIALS = 8;

    public const MAX_QUICK_LINKS = 12;

    /**
     * What the public site prints, memoised per request. `quickLinks` leaves out links to a Draft or deleted Page;
     * `copyright` '' means the default line.
     *
     * @return array{tagline: string, address: array{streetAddress: string, addressLocality: string, addressRegion: string, postalCode: string, addressCountry: string}, email: string, telephone: string, telephoneE164: string, socials: list<array{label: string, url: string}>, quickLinks: list<array{label: string, href: string}>, showDepartments: bool, copyright: string}
     */
    public static function read(): array
    {
        return once(function (): array {
            $stored = self::stored();
            $quickLinks = [];
            foreach ($stored['quickLinks'] as $link) {
                if ($link['pageStatus'] === null || $link['pageStatus'] === Page::PUBLISHED) {
                    $quickLinks[] = ['label' => $link['label'], 'href' => $link['url']];
                }
            }

            return [
                'tagline' => $stored['tagline'],
                'address' => [...$stored['address'], 'addressCountry' => Site::SITE['address']['addressCountry']],
                'email' => $stored['email'],
                'telephone' => $stored['telephone'],
                'telephoneE164' => (string) self::e164($stored['telephone']),
                'socials' => $stored['socials'],
                'quickLinks' => $quickLinks,
                'showDepartments' => $stored['showDepartments'],
                'copyright' => $stored['copyright'],
            ];
        });
    }

    /**
     * The stored values merged over the defaults. A Quick link that targets a Page has the Page's current address as
     * its `url` (its stored URL once the Page is gone) and `pageStatus` `published`, `draft` or `missing`; null for a
     * link that is its URL.
     *
     * @return array{tagline: string, address: array{streetAddress: string, addressLocality: string, addressRegion: string, postalCode: string}, email: string, telephone: string, socials: list<array{label: string, url: string}>, quickLinks: list<array{label: string, url: string, pageId: ?int, pageStatus: ?string}>, showDepartments: bool, copyright: string}
     */
    public static function stored(): array
    {
        $defaults = self::defaults();
        $value = Setting::query()->where('key', self::KEY)->value('value');
        $row = is_string($value) ? json_decode($value, true) : null;
        $row = is_array($row) ? $row : [];
        $text = fn (mixed $v, string $default): string => is_string($v) ? $v : $default;

        $address = [];
        foreach ($defaults['address'] as $key => $default) {
            $address[$key] = $text($row['address'][$key] ?? null, $default);
        }
        $telephone = $text($row['telephone'] ?? null, $defaults['telephone']);

        $socials = is_array($row['socials'] ?? null)
            ? array_map(fn (array $s): array => ['label' => $s['label'], 'url' => $s['url']], self::links($row['socials'], self::MAX_SOCIALS))
            : $defaults['socials'];
        $links = is_array($row['quickLinks'] ?? null)
            ? array_map(fn (array $l): array => [
                'label' => $l['label'],
                'url' => $l['url'],
                'pageId' => is_int($l['pageId'] ?? null) ? $l['pageId'] : null,
            ], self::links($row['quickLinks'], self::MAX_QUICK_LINKS))
            : $defaults['quickLinks'];

        return [
            'tagline' => $text($row['tagline'] ?? null, $defaults['tagline']),
            'address' => $address,
            'email' => $text($row['email'] ?? null, $defaults['email']),
            'telephone' => self::e164($telephone) === null ? $defaults['telephone'] : $telephone,
            'socials' => $socials,
            'quickLinks' => self::resolve($links),
            'showDepartments' => is_bool($row['showDepartments'] ?? null) ? $row['showDepartments'] : $defaults['showDepartments'],
            'copyright' => $text($row['copyright'] ?? null, $defaults['copyright']),
        ];
    }

    /**
     * Stores the values (the stored shape, without `pageStatus`); later reads in this request see them.
     *
     * @param  array{tagline: string, address: array<string, string>, email: string, telephone: string, socials: list<array>, quickLinks: list<array>, showDepartments: bool, copyright: string}  $values
     */
    public static function save(array $values): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => json_encode($values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        Once::flush();
    }

    /** The values while nothing is stored: `Site::SITE` and the default Quick links. */
    public static function defaults(): array
    {
        $site = Site::SITE;

        return [
            'tagline' => $site['tagline'],
            'address' => [
                'streetAddress' => $site['address']['streetAddress'],
                'addressLocality' => $site['address']['addressLocality'],
                'addressRegion' => $site['address']['addressRegion'],
                'postalCode' => $site['address']['postalCode'],
            ],
            'email' => $site['email'],
            'telephone' => $site['telephone'],
            'socials' => array_map(fn (string $url): array => ['label' => self::socialLabel($url), 'url' => $url], $site['sameAs']),
            'quickLinks' => array_map(
                fn (array $l): array => ['label' => $l['label'], 'url' => $l['href'], 'pageId' => null],
                SiteNav::footerItems([])['quickLinks'],
            ),
            'showDepartments' => true,
            'copyright' => '',
        ];
    }

    /**
     * The `tel:` number of a telephone as written: a leading `+` is kept, everything but digits is dropped; without
     * `+`, a leading `0` becomes `+63` and other numbers get `+63` in front. Null unless 8 to 15 digits remain.
     */
    public static function e164(string $telephone): ?string
    {
        $telephone = trim($telephone);
        $digits = (string) preg_replace('/\D+/', '', $telephone);
        if ($digits === '') {
            return null;
        }
        if (! str_starts_with($telephone, '+')) {
            $digits = '63'.(str_starts_with($digits, '0') ? substr($digits, 1) : $digits);
        }
        $length = strlen($digits);

        return $length >= 8 && $length <= 15 ? '+'.$digits : null;
    }

    /** The label of a social profile URL: Facebook, TikTok, else its host. */
    public static function socialLabel(string $url): string
    {
        $host = (string) preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST));

        return str_starts_with($host, 'facebook') ? 'Facebook' : (str_starts_with($host, 'tiktok') ? 'TikTok' : $host);
    }

    /**
     * The items of a stored list that have a string `label` and `url`, at most `$max`.
     *
     * @return list<array>
     */
    private static function links(array $items, int $max): array
    {
        $valid = array_filter($items, fn (mixed $item): bool => is_array($item) && is_string($item['label'] ?? null) && is_string($item['url'] ?? null));

        return array_slice(array_values($valid), 0, $max);
    }

    /**
     * Gives each link that targets a Page the Page's current address and status (one query for the Pages; the Home
     * Page is read only when a Main site Page is linked).
     *
     * @param  list<array{label: string, url: string, pageId: ?int}>  $links
     * @return list<array{label: string, url: string, pageId: ?int, pageStatus: ?string}>
     */
    private static function resolve(array $links): array
    {
        $ids = array_values(array_unique(array_filter(array_column($links, 'pageId'), 'is_int')));
        $pages = [];
        if ($ids !== []) {
            $rows = Page::query()->with('department:id,slug,landing_page_id')->whereIn('id', $ids)->get(['id', 'slug', 'status', 'department_id']);
            $homeId = $rows->contains(fn (Page $page): bool => $page->department_id === null) ? PageRoles::homePageId() : null;
            foreach ($rows as $page) {
                $pages[$page->id] = [
                    'status' => $page->status,
                    'address' => Pages::address($page->id, $page->slug, $page->department?->slug, $page->department?->landing_page_id, $homeId),
                ];
            }
        }

        return array_map(function (array $link) use ($pages): array {
            if ($link['pageId'] === null) {
                return [...$link, 'pageStatus' => null];
            }
            $page = $pages[$link['pageId']] ?? null;

            return [...$link, 'url' => $page['address'] ?? $link['url'], 'pageStatus' => $page['status'] ?? 'missing'];
        }, $links);
    }
}
