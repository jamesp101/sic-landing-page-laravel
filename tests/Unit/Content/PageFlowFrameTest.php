<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use Tests\TestCase;

/**
 * The frame of a flow part exists twice: `components/site/page-document` prints it on the public page and
 * `flowPart()` in `resources/js/lib/blocks/page-canvas.ts` prints it on the editor canvas. Both must match
 * `fixtures/page-flow-frame.json` (`page-canvas.test.ts` checks the TS side).
 */
final class PageFlowFrameTest extends TestCase
{
    public function test_the_page_document_frames_a_flow_part_as_the_fixture_says(): void
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/fixtures/page-flow-frame.json'), true, 512, JSON_THROW_ON_ERROR);

        $html = (string) $this->blade('<x-site.page-document :document="$document" />', [
            'document' => ['parts' => [['frame' => 'flow', 'html' => $fixture['html']]], 'hasAlbum' => false],
        ]);

        // Blade's indentation between tags is not part of the contract.
        $this->assertSame($fixture['expected'], preg_replace('/>\s+</', '><', trim($html)));
    }
}
