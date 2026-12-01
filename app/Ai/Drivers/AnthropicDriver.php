<?php

namespace App\Ai\Drivers;

/** Anthropic messages API. It has no JSON mode: the reply text is asked for JSON and the object is taken out of it. */
final class AnthropicDriver extends AiDriver
{
    public const URL = 'https://api.anthropic.com/v1/messages';

    public const VERSION = '2023-06-01';

    public function complete(string $system, string $user, int $maxTokens, bool $json = true): string
    {
        $data = $this->post(
            $this->http()->withHeaders(['x-api-key' => $this->apiKey, 'anthropic-version' => self::VERSION]),
            self::URL,
            [
                'model' => $this->model,
                'max_tokens' => $maxTokens,
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $user]],
            ],
        );
        $text = '';
        foreach (is_array($data['content'] ?? null) ? $data['content'] : [] as $part) {
            if (($part['type'] ?? null) === 'text' && is_string($part['text'] ?? null)) {
                $text .= $part['text'];
            }
        }

        return $text;
    }
}
