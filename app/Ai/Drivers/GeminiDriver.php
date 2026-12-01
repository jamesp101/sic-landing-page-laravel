<?php

namespace App\Ai\Drivers;

/** Google Gemini `generateContent`, with `responseMimeType: application/json`; the key travels in a header, never the URL. */
final class GeminiDriver extends AiDriver
{
    public const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    public function complete(string $system, string $user, int $maxTokens, bool $json = true): string
    {
        $data = $this->post(
            $this->http()->withHeaders(['x-goog-api-key' => $this->apiKey]),
            self::BASE_URL.'/models/'.rawurlencode($this->model).':generateContent',
            [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
                'generationConfig' => [
                    'maxOutputTokens' => $maxTokens,
                    ...($json ? ['responseMimeType' => 'application/json'] : []),
                ],
            ],
        );
        $parts = $data['candidates'][0]['content']['parts'] ?? [];

        return is_array($parts)
            ? implode('', array_map(static fn (mixed $part): string => is_string($part['text'] ?? null) ? $part['text'] : '', $parts))
            : '';
    }
}
