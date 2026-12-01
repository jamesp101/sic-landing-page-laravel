<?php

namespace Tests\Feature\Ai;

use App\Ai\AiSettings;
use App\Ai\AiWriter;
use App\Content\Blocks\DocumentContext;
use App\Models\Department;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** AI writing: the Superadmin screen and settings, the drivers, the validation of replies and `ai.generate`. */
class AiWritingTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'sk-test-secret-key-9876';

    protected function setUp(): void
    {
        parent::setUp();
        config(['sic.ai.fake' => false]);
        Http::preventStrayRequests();
    }

    private function settings(array $over = []): array
    {
        return ['provider' => 'openai', 'model' => '', 'baseUrl' => '', 'apiKey' => self::KEY, 'enabled' => true, 'guidance' => '', ...$over];
    }

    /** An OpenAI reply whose message content is `$content`. */
    private static function openAiReply(string $content): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]];
    }

    private static function blocks(array $blocks): string
    {
        return json_encode(['blocks' => $blocks], JSON_THROW_ON_ERROR);
    }

    public function test_the_screen_and_the_settings_actions_are_for_superadmins_only(): void
    {
        $this->get('/admin/ai')->assertRedirect();
        $cit = Department::query()->forceCreate(['name' => 'College of IT', 'slug' => 'cit']);
        $this->actingAsDepartmentUser($cit);
        $this->get('/admin/ai')->assertForbidden();
        $this->postAction('ai.saveSettings', $this->settings())->assertForbidden();
        $this->postAction('ai.test')->assertForbidden();
        $this->assertNull(Setting::query()->where('key', AiSettings::KEY)->first());

        $this->actingAsSuperadmin();
        $this->get('/admin/ai')->assertOk()->assertSee('data-island="admin/ai/AiSettingsForm"', false);
    }

    public function test_the_key_is_stored_encrypted_kept_replaced_and_removed_and_never_sent_back(): void
    {
        $this->actingAsSuperadmin();
        $saved = $this->postAction('ai.saveSettings', $this->settings())->assertOk();
        $this->assertStringNotContainsString(self::KEY, $saved->getContent());
        $saved->assertJsonPath('data.values.keySet', true)->assertJsonPath('data.values.keyHint', '••••9876')
            ->assertJsonPath('data.values.configured', true);
        $this->assertStringNotContainsString(self::KEY, (string) Setting::query()->where('key', AiSettings::KEY)->value('value'));
        $this->assertStringNotContainsString(self::KEY, $this->get('/admin/ai')->getContent());
        $this->assertStringNotContainsString(self::KEY, $this->get('/admin/posts/create')->getContent());

        // An empty key keeps the stored one; removeKey clears it.
        $this->postAction('ai.saveSettings', $this->settings(['apiKey' => '', 'guidance' => 'Be brief.']))->assertOk();
        $this->assertSame(self::KEY, AiSettings::current()['apiKey']);
        $this->assertSame('Be brief.', AiSettings::current()['guidance']);
        $this->postAction('ai.saveSettings', $this->settings(['apiKey' => '', 'removeKey' => true]))->assertOk()
            ->assertJsonPath('data.values.keySet', false)->assertJsonPath('data.values.configured', false);
        $this->assertFalse(AiSettings::configured());
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAsSuperadmin();
        $this->postAction('ai.saveSettings', $this->settings(['provider' => 'other']))->assertStatus(400);
        $this->postAction('ai.saveSettings', $this->settings(['provider' => 'openai-compatible', 'baseUrl' => '']))
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['baseUrl', 'model']]]);
        $this->postAction('ai.saveSettings', $this->settings(['provider' => 'openai-compatible', 'baseUrl' => 'http://insecure.example', 'model' => 'llama3']))
            ->assertStatus(400)->assertJsonPath('error.fields.baseUrl.0', 'Use a full https:// address.');
        $this->postAction('ai.saveSettings', $this->settings(['provider' => 'openai-compatible', 'baseUrl' => 'https://openrouter.ai/api/v1/', 'model' => 'meta/llama-3', 'apiKey' => '']))
            ->assertOk()->assertJsonPath('data.values.configured', true);
    }

    public function test_the_editors_show_ai_only_while_it_is_configured(): void
    {
        $this->actingAsSuperadmin();
        foreach (['/admin/posts/create', '/admin/pages/create'] as $url) {
            $this->get($url)->assertOk()->assertSee('&quot;ai&quot;:{&quot;enabled&quot;:false}', false);
        }
        AiSettings::save($this->settings(), self::KEY);
        foreach (['/admin/posts/create', '/admin/pages/create'] as $url) {
            $this->get($url)->assertOk()->assertSee('&quot;ai&quot;:{&quot;enabled&quot;:true}', false);
        }
        AiSettings::save($this->settings(['enabled' => false]), null);
        $this->get('/admin/posts/create')->assertSee('&quot;ai&quot;:{&quot;enabled&quot;:false}', false);
    }

    public function test_generate_is_refused_until_configured(): void
    {
        $this->actingAsSuperadmin();
        $this->postAction('ai.generate', ['prompt' => 'Hello', 'mode' => 'write', 'context' => 'post'])
            ->assertStatus(409)->assertJsonPath('error.message', AiSettings::NOT_SET_UP);
    }

    public function test_openai_writes_blocks_that_are_validated_and_cleaned(): void
    {
        AiSettings::save($this->settings(['guidance' => 'Use British spelling.']), self::KEY);
        Http::fake(['api.openai.com/*' => Http::response(self::openAiReply(self::blocks([
            ['type' => 'heading', 'props' => ['text' => 'Enrolment week', 'level' => 2, 'color' => 'navy']],
            ['type' => 'paragraph', 'props' => ['text' => 'Doors open at **8 AM**.']],
            ['type' => 'html', 'props' => ['html' => '<script>x</script>']],
            ['type' => 'heading', 'props' => ['text' => '', 'level' => 9]],
            ['type' => 'section', 'props' => [], 'children' => [['type' => 'paragraph', 'props' => ['text' => 'Inside']], ['type' => 'image', 'props' => ['src' => '/x.png']]]],
        ])))]);

        $this->actingAsSuperadmin();
        $blocks = $this->postAction('ai.generate', ['prompt' => 'Enrolment week', 'mode' => 'write', 'context' => 'post', 'title' => 'Enrolment'])
            ->assertOk()->json('data.blocks');

        // The html Block and the invalid heading are dropped; the image inside the section too.
        $this->assertSame(['heading', 'paragraph', 'section'], array_column($blocks, 'type'));
        $this->assertSame('', $blocks[0]['props']['color']);
        $this->assertSame(['paragraph'], array_column($blocks[2]['children'], 'type'));
        foreach ($blocks as $block) {
            $this->assertMatchesRegularExpression('/^ai[a-z0-9]{10}$/', $block['id']);
        }

        Http::assertSent(function (HttpRequest $request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
                && $body['model'] === 'gpt-4o-mini'
                && $body['response_format'] === ['type' => 'json_object']
                && str_contains($body['messages'][0]['content'], 'Use British spelling.')
                && ! str_contains($body['messages'][0]['content'], '"html"')
                && str_contains($body['messages'][1]['content'], 'Title of the post: Enrolment')
                && str_contains($body['messages'][1]['content'], 'Request: Enrolment week');
        });
    }

    public function test_gemini_and_anthropic_send_their_own_request_shapes(): void
    {
        AiSettings::save($this->settings(['provider' => 'gemini']), self::KEY);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => self::blocks([['type' => 'paragraph', 'props' => ['text' => 'Gemini']]])]]]]]]),
            'api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => "Here you go:\n```json\n".self::blocks([['type' => 'paragraph', 'props' => ['text' => 'Claude']]])."\n```"]]]),
        ]);

        $this->assertSame('Gemini', AiWriter::generate('Hi', 'write', DocumentContext::Post)[0]['props']->text);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent'
            && $r->hasHeader('x-goog-api-key', self::KEY)
            && $r->data()['generationConfig']['responseMimeType'] === 'application/json');

        AiSettings::save($this->settings(['provider' => 'anthropic']), self::KEY);
        // A reply wrapped in prose and a code fence still gives its JSON object.
        $this->assertSame('Claude', AiWriter::generate('Hi', 'write', DocumentContext::Post)[0]['props']->text);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.anthropic.com/v1/messages'
            && $r->hasHeader('x-api-key', self::KEY)
            && $r->hasHeader('anthropic-version', '2023-06-01')
            && $r->data()['model'] === 'claude-3-5-haiku-latest');
    }

    public function test_an_unusable_reply_and_a_provider_error_are_refused_without_the_key(): void
    {
        AiSettings::save($this->settings(), self::KEY);
        $this->actingAsSuperadmin();
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(self::openAiReply('Sorry, I cannot help.'))
            ->push(self::openAiReply(self::blocks([['type' => 'html', 'props' => ['html' => 'x']]])))
            ->push(['error' => ['message' => 'Incorrect API key provided: '.self::KEY]], 401)]);

        $input = ['prompt' => 'Hi', 'mode' => 'write', 'context' => 'post'];
        $this->postAction('ai.generate', $input)->assertStatus(400)->assertJsonPath('error.message', AiWriter::UNUSABLE);
        $this->postAction('ai.generate', $input)->assertStatus(400)->assertJsonPath('error.message', AiWriter::UNUSABLE);
        $refused = $this->postAction('ai.generate', $input)->assertStatus(400);
        $this->assertStringContainsString('(401)', $refused->json('error.message'));
        $this->assertStringNotContainsString(self::KEY, $refused->getContent());
    }

    public function test_rewrite_sends_the_selected_element_and_page_context_keeps_page_rules(): void
    {
        AiSettings::save($this->settings(), self::KEY);
        Http::fake(['api.openai.com/*' => Http::response(self::openAiReply(self::blocks([['type' => 'paragraph', 'props' => ['text' => 'Shorter']]])))]);
        $this->actingAsSuperadmin();

        $selected = json_encode(['id' => 'p1', 'type' => 'paragraph', 'props' => ['text' => 'A long paragraph']], JSON_THROW_ON_ERROR);
        $this->postAction('ai.generate', ['prompt' => 'Shorter', 'mode' => 'rewrite', 'context' => 'page', 'selected' => $selected])
            ->assertOk()->assertJsonPath('data.blocks.0.props.text', 'Shorter');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->data()['messages'][1]['content'], 'Element: '.$selected)
            && str_contains($r->data()['messages'][0]['content'], 'for a page'));
        $this->postAction('ai.generate', ['prompt' => 'Shorter', 'mode' => 'rewrite', 'context' => 'page'])
            ->assertStatus(400)->assertJsonStructure(['error' => ['fields' => ['selected']]]);
    }

    public function test_generate_is_limited_per_user_and_the_fake_provider_sends_nothing(): void
    {
        config(['sic.ai.fake' => true]);
        AiSettings::save($this->settings(), self::KEY);
        $user = $this->actingAsSuperadmin();
        $input = ['prompt' => 'Enrolment week', 'mode' => 'write', 'context' => 'post'];

        $this->postAction('ai.generate', $input)->assertOk()->assertJsonPath('data.blocks.0.props.text', 'AI draft: Enrolment week');
        Http::assertNothingSent();

        RateLimiter::clear('app:ai:'.$user->id);
        foreach (range(1, 30) as $ignored) {
            $this->postAction('ai.generate', $input)->assertOk();
        }
        $this->postAction('ai.generate', $input)->assertStatus(429);
    }

    public function test_the_connection_test_reports_the_model_or_the_providers_error(): void
    {
        $this->actingAsSuperadmin();
        $this->postAction('ai.test')->assertStatus(409);
        AiSettings::save($this->settings(['model' => 'gpt-4.1-mini']), self::KEY);
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(self::openAiReply('{"ok": true}'))
            ->push(['error' => ['message' => 'Model not found']], 404)]);

        $this->postAction('ai.test')->assertOk()->assertJsonPath('data.model', 'gpt-4.1-mini');
        $this->postAction('ai.test')->assertStatus(400)->assertJsonPath('error.message', 'The AI provider refused the request (404): Model not found');
    }
}
