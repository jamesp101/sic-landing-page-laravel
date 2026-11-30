<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Renderer;
use App\Content\Blocks\Schema;
use App\Content\Content;
use PHPUnit\Framework\Attributes\DataProvider;

/** Every case of `fixtures/content.json` / `editor.json` was rendered by the TS implementation. */
final class ContentParityTest extends FixtureTestCase
{
    public static function contentCases(): array
    {
        return self::cases('content');
    }

    public static function editorCases(): array
    {
        return self::cases('editor');
    }

    public static function scopeCases(): array
    {
        return self::cases('scope-issues');
    }

    /** The document context of a case; absent = `post`. */
    private static function context(array $case): DocumentContext
    {
        return DocumentContext::from($case['context'] ?? 'post');
    }

    #[DataProvider('contentCases')]
    public function test_content_matches_the_ts_implementation(array $case): void
    {
        $input = self::input($case);
        $context = self::context($case);
        $parsed = Content::parseContent($input, $context);

        $this->assertSame($case['format'], $parsed->format);
        $this->assertSame($case['html'], $parsed->html());
        $this->assertSame($case['text'], $parsed->text());
        $this->assertSame($case['excerpt'], $parsed->excerpt());
        $this->assertSame($case['check'], $parsed->check());
        $this->assertSame($case['searchText'], $parsed->text());
        $this->assertSame($case['hasAlbum'], Content::hasAlbum($parsed->html()));
        $this->assertSame($case['html'], Content::renderContent($input, $context));
    }

    #[DataProvider('editorCases')]
    public function test_editor_canvas_html_matches_the_ts_implementation(array $case): void
    {
        $context = self::context($case);
        $result = Schema::parseBlockDocument($case['input'], $context);
        $this->assertTrue($result['ok']);
        $this->assertSame($case['html'], Renderer::renderBlocks($result['document']['blocks'], ['editor' => true, 'context' => $context]));
    }

    #[DataProvider('scopeCases')]
    public function test_scope_issues_match_the_ts_implementation(array $case): void
    {
        $blocks = Content::parseContent($case['input'], DocumentContext::Page)->blocks();

        $this->assertSame($case['issues'], Schema::scopeIssues(['blocks' => $blocks], $case['onDepartment']));
        $this->assertSame(array_column($case['issues'], 'message'), Content::scopeIssues($case['input'], $case['onDepartment']));
    }
}
