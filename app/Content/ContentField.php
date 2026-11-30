<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Blocks\DocumentContext;

/**
 * Validation of a content column that holds either a block document or legacy Markdown. Block documents
 * are validated here and stored in normalised form by `Content::forStorage`; Markdown passes through unchanged.
 */
final class ContentField
{
    /**
     * Laravel validation rules. Add `nullable` yourself where the field may be null (the rule accepts
     * null for `$required = false`, and rejects it as "The content is required." otherwise). `$context` is the
     * document context the value is validated in (only a Page document may hold page-only Blocks).
     *
     * @return list<ContentRule>
     */
    public static function rules(bool $required = false, DocumentContext $context = DocumentContext::Post): array
    {
        return [new ContentRule($required, $context)];
    }
}
