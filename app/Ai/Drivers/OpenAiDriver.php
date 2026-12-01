<?php

namespace App\Ai\Drivers;

/**
 * OpenAI chat completions, with `response_format: json_object`. With a Base URL it is the OpenAI-compatible driver
 * (OpenRouter, Groq, Ollama …): the same API at `{baseUrl}/chat/completions`, the key optional.
 */
final class OpenAiDriver extends AiDriver
{
    public const BASE_URL = 'https://api.openai.com/v1';

    public function __construct(string $model, string $apiKey, private readonly string $baseUrl = self::BASE_URL)
    {
        parent::__construct($model, $apiKey);
    }

    public function complete(string $system, string $user, int $maxTokens, bool $json = true): string
    {
        $request = $this->http();
        if ($this->apiKey !== '') {
            $request = $request->withToken($this->apiKey);
        }
        $data = $this->post($request, rtrim($this->baseUrl, '/').'/chat/completions', [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
            'max_tokens' => $maxTokens,
            ...($json ? ['response_format' => ['type' => 'json_object']] : []),
        ]);
        $content = $data['choices'][0]['message']['content'] ?? null;

        return is_string($content) ? $content : '';
    }
}
