<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use App\Content\Blocks\PageData;
use App\Content\Blocks\PagePlan;
use App\Content\Blocks\Registry;
use Tests\TestCase;
use Tests\Unit\Content\Fakes\BleedProbeBlock;
use Tests\Unit\Content\Fakes\FakePageReader;
use Tests\Unit\Content\Fakes\PageProbeBlock;

/** The page-wide rules of a Page document (one h1, first-of-type, one high-priority image), with probe types. */
final class PagePlanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Registry::fake([PageProbeBlock::TYPE => PageProbeBlock::class, BleedProbeBlock::TYPE => BleedProbeBlock::class]);
        PageProbeBlock::reset();
    }

    protected function tearDown(): void
    {
        Registry::restore();
        PageProbeBlock::reset();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $props */
    private static function probe(string $id, array $props = [], string $type = PageProbeBlock::TYPE): array
    {
        return ['id' => $id, 'type' => $type, 'props' => [...(new PageProbeBlock)->defaults(), 'text' => $id, ...$props]];
    }

    private static function paragraph(string $id): array
    {
        return ['id' => $id, 'type' => 'paragraph', 'props' => ['text' => 'Words']];
    }

    /** @param  list<array<string, mixed>>  $blocks */
    private static function plan(array $blocks): PagePlan
    {
        $data = (new PageData(new FakePageReader, 'Title', null, []))->withTopLevel($blocks);

        return PagePlan::build($blocks, $data);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<string> ids of the Blocks the plan gives the h1
     */
    private static function headed(PagePlan $plan, array $blocks): array
    {
        return array_values(array_map(fn (array $b): string => $b['id'], array_filter($blocks, fn (array $b): bool => $plan->heading($b) === 'h1')));
    }

    public function test_a_primary_claimant_gets_the_h1_wherever_it_sits(): void
    {
        $blocks = [self::probe('f', ['claim' => 'fallback']), self::paragraph('a'), self::probe('p', ['claim' => 'primary'])];
        $plan = self::plan($blocks);

        $this->assertTrue($plan->headed);
        $this->assertSame(['p'], self::headed($plan, $blocks));
    }

    public function test_a_fallback_claimant_gets_the_h1_only_without_a_primary(): void
    {
        $blocks = [self::probe('n'), self::probe('f1', ['claim' => 'fallback']), self::probe('f2', ['claim' => 'fallback'])];
        $plan = self::plan($blocks);

        $this->assertTrue($plan->headed);
        $this->assertSame(['f1'], self::headed($plan, $blocks));
    }

    public function test_only_the_first_of_several_primary_claimants_gets_the_h1(): void
    {
        $blocks = [self::probe('p1', ['claim' => 'primary']), self::probe('p2', ['claim' => 'primary'], BleedProbeBlock::TYPE)];

        $this->assertSame(['p1'], self::headed(self::plan($blocks), $blocks));
    }

    public function test_without_a_claimant_no_block_is_headed(): void
    {
        $blocks = [self::paragraph('a'), self::probe('n')];
        $plan = self::plan($blocks);

        $this->assertFalse($plan->headed);
        $this->assertSame([], self::headed($plan, $blocks));
        $this->assertFalse(self::plan([])->headed);
    }

    public function test_first_of_type_is_true_only_for_the_first_top_level_block_of_each_type(): void
    {
        $blocks = [self::paragraph('a'), self::probe('p1'), self::paragraph('b'), self::probe('b1', [], BleedProbeBlock::TYPE), self::probe('p2')];
        $plan = self::plan($blocks);

        $this->assertSame([true, true, false, true, false], array_map(fn (array $b): bool => $plan->isFirstOfType($b), $blocks));
        // A Block outside the top level gets no answer.
        $this->assertFalse($plan->isFirstOfType(self::probe('nested')));
    }

    public function test_the_lowest_tier_takes_the_priority_slot_then_the_earliest_block(): void
    {
        $blocks = [
            self::probe('t2a', ['tier' => 2, 'index' => 3]),
            self::probe('t1a', ['tier' => 1, 'index' => 1]),
            self::probe('t1b', ['tier' => 1]),
            self::probe('none'),
        ];
        $plan = self::plan($blocks);

        $this->assertSame([null, 1, null, null], array_map(fn (array $b): ?int => $plan->priority($b), $blocks));

        $sameTier = [self::probe('a', ['tier' => 2, 'index' => 4]), self::probe('b', ['tier' => 2])];
        $this->assertSame([4, null], array_map(fn (array $b): ?int => self::plan($sameTier)->priority($b), $sameTier));
    }

    public function test_offers_receive_the_h1_flag_of_their_block(): void
    {
        self::plan([self::probe('n', ['tier' => 2]), self::probe('f', ['claim' => 'fallback']), self::probe('p', ['claim' => 'primary'])]);

        $this->assertSame(['n' => false, 'f' => false, 'p' => true], PageProbeBlock::$offers);
    }

    public function test_plain_blocks_never_take_the_priority_slot(): void
    {
        $blocks = [self::paragraph('a'), self::probe('n')];
        $plan = self::plan($blocks);

        $this->assertSame([null, null], array_map(fn (array $b): ?int => $plan->priority($b), $blocks));
    }
}
