<?php

namespace App\Pages;

use App\Admin\ActionField;
use App\Content\ContentField;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The `sections` input of `pages.save`: a list of `{id?, type, enabled, settings?, content?}` in display order.
 * `field()` declares its shape and limits, `read()` turns the validated list into what is stored.
 */
final class SectionInput
{
    public const MAX_SECTIONS = 40;

    /** Longest text of each settings key. */
    public const TEXT_LIMITS = ['eyebrow' => 80, 'title' => 160, 'lead' => 400, 'heading' => 120];

    /** A multipart form sends the list as one JSON string: the decoded list replaces it on the request. */
    public static function decode(Request $request): void
    {
        $raw = $request->input('sections');
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $request->merge(['sections' => is_array($decoded) ? $decoded : $raw]);
        }
    }

    public static function field(): ActionField
    {
        $nested = [
            '*.id' => ['nullable', ActionField::jsonInt()],
            '*.type' => ['required', Rule::in(SectionTypes::TYPES)],
            '*.enabled' => ['required', 'boolean'],
            '*.settings' => ['nullable', 'array'],
            '*.settings.departmentIntro' => ['nullable', 'boolean'],
            '*.settings.limit' => ['nullable', 'integer'],
            '*.content' => ['nullable', 'string', ...ContentField::rules(false)],
        ];
        foreach (self::TEXT_LIMITS as $key => $max) {
            $nested["*.settings.{$key}"] = ['nullable', 'string', "max:{$max}"];
        }

        return ActionField::items(self::MAX_SECTIONS, $nested, [
            '*.type.required' => 'Choose a section type.',
            '*.type.in' => 'Choose a section type.',
            '*.enabled.required' => 'Invalid input: expected boolean, received undefined',
        ]);
    }

    /**
     * The validated list as stored values: settings normalised to the type's own keys, Rich content only for the
     * type that carries it. A type only a Department's Page may hold is a field error on a Main site Page.
     *
     * @return list<array{id: ?int, type: string, enabled: bool, settings: array, content: ?string}>
     */
    public static function read(array $sections, ?int $departmentId): array
    {
        // The validator returns the list keyed in the order its rules matched (a section without an `id` comes
        // after those with one): the display order is the order of the original indexes.
        ksort($sections);
        $read = [];
        $errors = [];
        foreach (array_values($sections) as $index => $section) {
            $type = $section['type'];
            if ($departmentId === null && SectionTypes::departmentOnly($type)) {
                $errors["sections.{$index}.type"] = ['An '.SectionTypes::LABELS[$type].' section belongs on a Department page.'];
            }
            $read[] = [
                'id' => isset($section['id']) ? (int) $section['id'] : null,
                'type' => $type,
                'enabled' => (bool) $section['enabled'],
                'settings' => SectionTypes::normalise($type, $section['settings'] ?? null),
                'content' => SectionTypes::hasContent($type) ? ($section['content'] ?? null) : null,
            ];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $read;
    }
}
