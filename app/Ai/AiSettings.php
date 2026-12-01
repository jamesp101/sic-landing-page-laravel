<?php

namespace App\Ai;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The AI writing settings (`settings.ai_settings`, JSON): provider, model, Base URL, API key, enabled, guidance.
 * The API key is stored encrypted (`Crypt::encryptString`) and never leaves the server: the settings screen gets
 * only `keySet` and `keyHint` ({@see formValues()}), the editors only `enabled` ({@see editorProps()}).
 */
final class AiSettings
{
    public const KEY = 'ai_settings';

    public const PROVIDERS = ['openai', 'gemini', 'anthropic', 'openai-compatible'];

    /** The model used when none is saved; `openai-compatible` has none (its model is required). */
    public const DEFAULT_MODELS = [
        'openai' => 'gpt-4o-mini',
        'gemini' => 'gemini-2.0-flash',
        'anthropic' => 'claude-3-5-haiku-latest',
    ];

    public const MAX_GUIDANCE = 2000;

    public const NOT_SET_UP = 'AI writing is not set up.';

    /**
     * The saved settings with the API key decrypted ('' when none, or when it no longer decrypts). Server-side only:
     * never print this array or send it to the browser.
     *
     * @return array{provider: ?string, model: string, baseUrl: string, apiKey: string, enabled: bool, guidance: string}
     */
    public static function current(): array
    {
        $row = self::row();
        $provider = in_array($row['provider'] ?? null, self::PROVIDERS, true) ? $row['provider'] : null;
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';

        return [
            'provider' => $provider,
            'model' => $text($row['model'] ?? null),
            'baseUrl' => $provider === 'openai-compatible' ? $text($row['baseUrl'] ?? null) : '',
            'apiKey' => self::decrypt($text($row['apiKey'] ?? null)),
            'enabled' => ($row['enabled'] ?? false) === true,
            'guidance' => $text($row['guidance'] ?? null),
        ];
    }

    /** The model requests use: the saved one, else the provider's default ('' when there is neither). */
    public static function model(array $settings): string
    {
        return $settings['model'] !== '' ? $settings['model'] : (self::DEFAULT_MODELS[$settings['provider'] ?? ''] ?? '');
    }

    /** Whether the provider can be called: a provider, a model and a key (an OpenAI-compatible one needs a Base URL; its key is optional). */
    public static function callable(array $settings): bool
    {
        if ($settings['provider'] === null || self::model($settings) === '') {
            return false;
        }

        return $settings['provider'] === 'openai-compatible' ? $settings['baseUrl'] !== '' : $settings['apiKey'] !== '';
    }

    /** AI writing is enabled and can be called: only then do the editors show it and `ai.generate` run. */
    public static function configured(): bool
    {
        $settings = self::current();

        return $settings['enabled'] && self::callable($settings);
    }

    /** What the Block editors get: whether to show AI writing. Nothing else about the settings reaches them. */
    public static function editorProps(): array
    {
        return ['enabled' => self::configured()];
    }

    /**
     * The values of the AI writing screen: everything but the key, of which only whether it is set and its last four
     * characters are shown.
     *
     * @return array{provider: string, model: string, baseUrl: string, enabled: bool, guidance: string, keySet: bool, keyHint: string, configured: bool}
     */
    public static function formValues(): array
    {
        $settings = self::current();
        $key = $settings['apiKey'];

        return [
            'provider' => $settings['provider'] ?? 'openai',
            'model' => $settings['model'],
            'baseUrl' => $settings['baseUrl'],
            'enabled' => $settings['enabled'],
            'guidance' => $settings['guidance'],
            'keySet' => $key !== '',
            'keyHint' => $key !== '' ? '••••'.mb_substr($key, -4) : '',
            'configured' => $settings['enabled'] && self::callable($settings),
        ];
    }

    /**
     * Stores the settings. `$apiKey` null keeps the stored key, '' removes it, any other value replaces it.
     *
     * @param  array{provider: string, model: string, baseUrl: string, enabled: bool, guidance: string}  $values
     */
    public static function save(array $values, ?string $apiKey): void
    {
        $stored = is_string(self::row()['apiKey'] ?? null) ? self::row()['apiKey'] : '';
        $encrypted = match (true) {
            $apiKey === null => $stored,
            $apiKey === '' => '',
            default => Crypt::encryptString($apiKey),
        };

        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => json_encode([
            'provider' => $values['provider'],
            'model' => $values['model'],
            'baseUrl' => $values['provider'] === 'openai-compatible' ? $values['baseUrl'] : '',
            'apiKey' => $encrypted,
            'enabled' => $values['enabled'],
            'guidance' => $values['guidance'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }

    /** @return array<string, mixed> */
    private static function row(): array
    {
        $value = Setting::query()->where('key', self::KEY)->value('value');
        $row = is_string($value) ? json_decode($value, true) : null;

        return is_array($row) ? $row : [];
    }

    private static function decrypt(string $encrypted): string
    {
        if ($encrypted === '') {
            return '';
        }
        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            // Encrypted with another APP_KEY: as good as no key; saving a new one replaces it.
            return '';
        }
    }
}
