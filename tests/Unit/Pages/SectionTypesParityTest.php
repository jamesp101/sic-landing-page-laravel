<?php

namespace Tests\Unit\Pages;

use App\Pages\SectionTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** `fixtures/section-types.json` is read by `resources/js/lib/parity/section-types.parity.test.ts` too: one list of section types, their defaults and settings rules. */
final class SectionTypesParityTest extends TestCase
{
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/fixtures/section-types.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function cases(): array
    {
        $named = [];
        foreach (self::fixture()['normalise'] as $case) {
            $named[$case['name']] = [$case];
        }

        return $named;
    }

    public function test_types_labels_flags_and_defaults_match_the_fixture(): void
    {
        $types = self::fixture()['types'];
        $this->assertSame(array_column($types, 'type'), SectionTypes::TYPES);
        foreach ($types as $entry) {
            $type = $entry['type'];
            $this->assertSame($entry['label'], SectionTypes::LABELS[$type]);
            $this->assertSame($entry['departmentOnly'], SectionTypes::departmentOnly($type));
            $this->assertSame($entry['hasContent'], SectionTypes::hasContent($type));
            $this->assertSame($entry['defaults'], SectionTypes::defaults($type));
        }
    }

    #[DataProvider('cases')]
    public function test_normalise_matches_the_fixture(array $case): void
    {
        $this->assertSame($case['output'], SectionTypes::normalise($case['type'], $case['input']));
    }

    public function test_only_listed_names_are_types(): void
    {
        $this->assertTrue(SectionTypes::isType('org-chart'));
        $this->assertFalse(SectionTypes::isType('hero'));
        $this->assertFalse(SectionTypes::isType(null));
    }
}
