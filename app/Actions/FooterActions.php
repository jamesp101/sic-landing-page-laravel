<?php

namespace App\Actions;

use App\Admin\ActionField;
use App\Admin\ActionInput;
use App\Admin\FormValues;
use App\Admin\NavTree;
use App\Models\Page;
use App\Pages\PageRoles;
use App\Site\Pages;
use App\Site\SiteDetails;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** `footer.*` actions (JSON): the site's contact details and footer settings (`App\Site\SiteDetails`). Superadmins only. */
class FooterActions
{
    public const TELEPHONE_ERROR = 'Enter a phone number such as (088) 813-5541 or +63 88 813 5541 (8 to 15 digits).';

    public const SOCIAL_URL_ERROR = 'Use a full https:// address.';

    public const PAGE_MISSING_ERROR = 'That page no longer exists. Choose another target.';

    /** Stores every field at once; returns the saved values as the Footer screen shows them. */
    #[Action(Access::Superadmin)]
    public function save(Request $request): array
    {
        $input = ActionInput::validate($request, self::fields());

        $quickLinks = [];
        foreach (array_values($input['quickLinks']) as $index => $link) {
            $pageId = $link['pageId'] ?? null;
            $url = trim((string) $link['url']);
            if ($pageId !== null) {
                $url = self::pageAddress($pageId)
                    ?? throw ValidationException::withMessages(["quickLinks.{$index}.url" => [self::PAGE_MISSING_ERROR]]);
            }
            $quickLinks[] = ['label' => trim((string) $link['label']), 'url' => $url, 'pageId' => $pageId];
        }

        SiteDetails::save([
            'tagline' => $input['tagline'],
            'address' => [
                'streetAddress' => $input['streetAddress'],
                'addressLocality' => $input['addressLocality'],
                'addressRegion' => $input['addressRegion'],
                'postalCode' => $input['postalCode'] ?? '',
            ],
            'email' => $input['email'],
            'telephone' => $input['telephone'],
            'socials' => array_map(fn (array $s): array => ['label' => trim((string) $s['label']), 'url' => trim((string) $s['url'])], array_values($input['socials'])),
            'quickLinks' => $quickLinks,
            'showDepartments' => $input['showDepartments'],
            'copyright' => $input['copyright'] ?? '',
        ]);

        return ['values' => FormValues::footer()];
    }

    /** @return array<string, ActionField> */
    private static function fields(): array
    {
        $required = fn (int $max): array => ['bail', 'required', 'string', "max:{$max}"];

        return [
            'tagline' => ActionField::string($required(300), ['required' => 'The tagline is required.']),
            'streetAddress' => ActionField::string($required(120), ['required' => 'The street address is required.']),
            'addressLocality' => ActionField::string($required(120), ['required' => 'The city or town is required.']),
            'addressRegion' => ActionField::string($required(120), ['required' => 'The province is required.']),
            'postalCode' => ActionField::string(['nullable', 'string', 'max:20']),
            'email' => ActionField::string([...$required(255), 'email'], [
                'required' => 'The email address is required.',
                'email' => 'Enter a valid email address.',
            ]),
            'telephone' => ActionField::string([...$required(40), function (string $attribute, mixed $value, Closure $fail): void {
                if (SiteDetails::e164((string) $value) === null) {
                    $fail(self::TELEPHONE_ERROR);
                }
            }], ['required' => 'The phone number is required.']),
            'socials' => ActionField::items(SiteDetails::MAX_SOCIALS, [
                '*' => ['array'],
                '*.label' => $required(60),
                '*.url' => [...$required(255), function (string $attribute, mixed $value, Closure $fail): void {
                    if (preg_match('#^https://[^\s/]+\S*$#i', (string) $value) !== 1) {
                        $fail(self::SOCIAL_URL_ERROR);
                    }
                }],
            ], [
                '*.label.required' => 'The label is required.',
                '*.url.required' => 'The URL is required.',
            ]),
            'quickLinks' => ActionField::items(SiteDetails::MAX_QUICK_LINKS, [
                '*' => ['array'],
                '*.label' => $required(80),
                '*.url' => [...$required(255), function (string $attribute, mixed $value, Closure $fail): void {
                    if (NavTree::navUrlError((string) $value) !== null) {
                        $fail(NavTree::URL_ERROR);
                    }
                }],
                '*.pageId' => ['nullable', ActionField::jsonInt()],
            ], [
                '*.label.required' => 'The label is required.',
                '*.url.required' => 'The URL is required.',
            ]),
            'showDepartments' => ActionField::bool(['required', 'boolean']),
            'copyright' => ActionField::string(['nullable', 'string', 'max:200']),
        ];
    }

    /** The current address of the Page, or null when it does not exist. */
    private static function pageAddress(int $pageId): ?string
    {
        $page = Page::query()->with('department:id,slug,landing_page_id')->find($pageId, ['id', 'slug', 'department_id']);

        return $page ? Pages::address(
            $page->id,
            $page->slug,
            $page->department?->slug,
            $page->department?->landing_page_id,
            $page->department_id === null ? PageRoles::homePageId() : null,
        ) : null;
    }
}
