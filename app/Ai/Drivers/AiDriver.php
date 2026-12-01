<?php

namespace App\Ai\Drivers;

use App\Support\RequestError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * One AI provider's chat API: sends a system prompt and a user message, returns the reply text. A provider failure
 * is a BAD_REQUEST `RequestError` carrying the provider's own message, trimmed and with the API key masked.
 */
abstract class AiDriver
{
    /** Seconds a request may take: a long answer from a slow model. */
    public const TIMEOUT = 60;

    /** Longest provider error message passed on. */
    private const MAX_ERROR = 300;

    public function __construct(
        protected readonly string $model,
        protected readonly string $apiKey,
    ) {}

    /** The reply text to `$user` under `$system`; `$json` asks for a JSON object where the API can. */
    abstract public function complete(string $system, string $user, int $maxTokens, bool $json = true): string;

    /** @return array<string, mixed> the decoded reply */
    protected function post(PendingRequest $request, string $url, array $body): array
    {
        try {
            $response = $request->timeout(self::TIMEOUT)->acceptJson()->asJson()->post($url, $body);
        } catch (ConnectionException $e) {
            throw RequestError::badRequest($this->clean('Could not reach the AI provider: '.$e->getMessage()));
        }
        $data = $response->json();
        if ($response->failed()) {
            $message = is_array($data) ? self::errorMessage($data) : null;
            throw RequestError::badRequest($this->clean(
                'The AI provider refused the request ('.$response->status().')'.($message !== null ? ': '.$message : '.'),
            ));
        }

        return is_array($data) ? $data : [];
    }

    protected function http(): PendingRequest
    {
        return Http::withOptions([]);
    }

    /** `error.message` (OpenAI, Gemini, Anthropic), a string `error`, or a top-level `message`. */
    private static function errorMessage(array $data): ?string
    {
        $error = $data['error'] ?? null;
        $message = is_array($error) ? ($error['message'] ?? null) : $error;
        $message ??= $data['message'] ?? null;

        return is_string($message) && trim($message) !== '' ? trim($message) : null;
    }

    /** One line, at most MAX_ERROR characters, never the API key. */
    private function clean(string $message): string
    {
        if ($this->apiKey !== '') {
            $message = str_replace($this->apiKey, '••••', $message);
        }
        $message = trim((string) preg_replace('/\s+/', ' ', $message));

        return mb_strlen($message) > self::MAX_ERROR ? mb_substr($message, 0, self::MAX_ERROR - 1).'…' : $message;
    }
}
