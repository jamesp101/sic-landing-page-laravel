<?php

namespace App\Actions;

use App\Admin\ActionField;
use App\Admin\ActionInput;
use App\Ai\AiSettings;
use App\Ai\AiWriter;
use App\Auth\RateLimit;
use App\Content\Blocks\DocumentContext;
use App\Support\RequestError;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * `ai.*` actions (JSON): AI writing. A Superadmin saves the provider settings (`saveSettings`) and checks them
 * (`test`); any signed-in admin asks for content (`generate`) while it is configured. The API key is never returned.
 */
class AiActions
{
    /** Stores the settings. An empty `apiKey` keeps the stored key; `removeKey` clears it. Returns the screen values. */
    #[Action(Access::Superadmin)]
    public function saveSettings(Request $request): array
    {
        $input = ActionInput::validate($request, [
            'provider' => ActionField::string(['required', Rule::in(AiSettings::PROVIDERS)]),
            'model' => ActionField::string(['nullable', 'string', 'max:120', 'regex:/^[\w.:\/@-]+$/', Rule::requiredIf(fn () => $request->input('provider') === 'openai-compatible')], [
                'required' => 'Enter the model name your provider uses.',
                'regex' => 'Use the model name exactly as your provider writes it.',
            ]),
            'baseUrl' => ActionField::string(['nullable', 'string', 'max:255', 'url:https', Rule::requiredIf(fn () => $request->input('provider') === 'openai-compatible')], [
                'required' => 'Enter the provider\'s API address.',
                'url' => 'Use a full https:// address.',
            ]),
            'apiKey' => ActionField::string(['nullable', 'string', 'max:500']),
            'removeKey' => ActionField::bool(['nullable', 'boolean']),
            'enabled' => ActionField::bool(['required', 'boolean']),
            'guidance' => ActionField::text(['nullable', 'string', 'max:'.AiSettings::MAX_GUIDANCE]),
        ]);

        $key = trim((string) ($input['apiKey'] ?? ''));
        AiSettings::save([
            'provider' => $input['provider'],
            'model' => trim((string) ($input['model'] ?? '')),
            'baseUrl' => rtrim(trim((string) ($input['baseUrl'] ?? '')), '/'),
            'enabled' => $input['enabled'],
            'guidance' => trim((string) ($input['guidance'] ?? '')),
        ], ($input['removeKey'] ?? false) === true ? '' : ($key === '' ? null : $key));

        return ['values' => AiSettings::formValues()];
    }

    /** One small request with the saved settings: the model that answered, or the provider's error. */
    #[Action(Access::Superadmin)]
    public function test(Request $request): array
    {
        return ['ok' => true, 'model' => AiWriter::test()];
    }

    /**
     * Blocks for the editor, validated as a save would be: `write` adds content, `rewrite` replaces `selected` (one
     * Block as JSON). Refused while AI writing is not configured, and past 30 requests an hour per User.
     */
    #[Action(Access::User)]
    public function generate(Request $request): array
    {
        $input = ActionInput::validate($request, [
            'prompt' => ActionField::text(['required', 'string', 'max:'.AiWriter::MAX_PROMPT], ['required' => 'Describe what to write.']),
            'mode' => ActionField::string(['required', Rule::in(['write', 'rewrite'])]),
            'context' => ActionField::string(['required', Rule::in(['post', 'page'])]),
            'selected' => ActionField::text(['nullable', 'string', 'max:20000', Rule::requiredIf(fn () => $request->input('mode') === 'rewrite')]),
            'title' => ActionField::string(['nullable', 'string', 'max:255']),
        ]);
        if (! AiSettings::configured()) {
            throw RequestError::conflict(AiSettings::NOT_SET_UP);
        }
        if (! RateLimit::consumeRateLimit('ai:'.$request->user()->id, RateLimit::RATE_LIMITS['ai'])) {
            throw RequestError::tooManyRequests('You have asked the AI many times this hour. Please try again later.');
        }

        $blocks = AiWriter::generate(
            trim($input['prompt']),
            $input['mode'],
            $input['context'] === 'page' ? DocumentContext::Page : DocumentContext::Post,
            $input['selected'] ?? null,
            $input['title'] ?? null,
        );

        return ['blocks' => $blocks];
    }
}
