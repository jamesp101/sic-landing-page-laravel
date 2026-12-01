<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use App\Content\Blocks\Types\OrgChartBlock;
use PHPUnit\Framework\Attributes\DataProvider;

/** A custom Org chart's People: normalising and the tree the partial prints, as `org-chart.ts` does (`fixtures/org-people.json`). */
final class OrgPeopleParityTest extends FixtureTestCase
{
    public static function peopleCases(): array
    {
        return self::cases('org-people');
    }

    #[DataProvider('peopleCases')]
    public function test_people_normalise_and_nest_as_in_ts(array $case): void
    {
        $normalised = OrgChartBlock::normalisePeople($case['people']);

        $this->assertSame($case['normalised'], $normalised);
        $this->assertSame($case['tree'], OrgChartBlock::peopleTree($normalised));
    }
}
