<?php

namespace Tests\Feature\Telemetry;

use App\Auth\RateLimit;
use App\Http\RequestPolicyRules;
use App\Models\Department;
use App\Models\PageView;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TelemetryEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const VIEW = '11111111-1111-4111-8111-111111111111';

    private const VISITOR = '22222222-2222-4222-8222-222222222222';

    private const SESSION = '33333333-3333-4333-8333-333333333333';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function send(array $body, array $headers = []): TestResponse
    {
        $json = json_encode($body, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/telemetry', [], [], [], $this->transformHeadersToServerVars($headers + [
            'Content-Type' => 'application/json',
            'Content-Length' => (string) strlen($json),
            'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0',
        ]), $json);
    }

    private function viewBody(array $overrides = []): array
    {
        return [
            'type' => 'view', 'viewId' => self::VIEW, 'visitorId' => self::VISITOR, 'sessionId' => self::SESSION,
            'path' => '/', 'referrer' => 'www.google.com', 'returning' => false, 'screen' => 'mobile', ...$overrides,
        ];
    }

    private function engage(int $ms, array $overrides = []): array
    {
        return ['type' => 'engage', 'viewId' => self::VIEW, 'visitorId' => self::VISITOR, 'sessionId' => self::SESSION, 'path' => '/', 'engagedMs' => $ms, ...$overrides];
    }

    public function test_an_anonymous_view_is_204_without_a_cookie_or_a_session(): void
    {
        $files = storage_path('framework/testing/telemetry-sessions');
        File::deleteDirectory($files);
        File::ensureDirectoryExists($files);

        try {
            foreach (['database', 'file'] as $driver) {
                config(['session.driver' => $driver, 'session.files' => $files]);
                app('session')->forgetDrivers();

                $response = $this->send($this->viewBody(['viewId' => $driver === 'file' ? '44444444-4444-4444-8444-444444444444' : self::VIEW]))
                    ->assertNoContent();

                $this->assertFalse($response->headers->has('Set-Cookie'), $driver);
                $this->assertSame([], $response->baseResponse->headers->getCookies());
                // Symfony adds `private` beside `no-store`.
                $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
                $response->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                    ->assertHeader('X-Content-Type-Options', 'nosniff');
            }
            $this->assertSame(0, DB::table('sessions')->count());
            $this->assertSame([], File::files($files));
            $this->assertSame(2, PageView::count());

            // The control: an ordinary private route does store a session with the same configuration.
            $this->get('/csrf-token')->assertOk();
            $this->assertNotSame([], File::files($files));
        } finally {
            File::deleteDirectory($files);
        }
    }

    public function test_a_signed_in_browser_is_not_read_and_gets_no_staff_hint(): void
    {
        $this->actingAsSuperadmin();

        $response = $this->send($this->viewBody())->assertNoContent();

        $this->assertFalse($response->headers->has('Set-Cookie'));
        // Even with a stale hint, nothing clears it here.
        $this->send($this->viewBody(['viewId' => '55555555-5555-4555-8555-555555555555']), ['Cookie' => RequestPolicyRules::STAFF_HINT_COOKIE.'=1'])
            ->assertNoContent()
            ->assertHeaderMissing('Set-Cookie');
    }

    public function test_a_view_is_stored_with_its_manila_day_and_no_personal_data(): void
    {
        Carbon::setTestNow('2026-11-29 17:30:00'); // 01:30 on November 30 in Manila

        $this->send($this->viewBody(['referrer' => 'WWW.Google.com']))->assertNoContent();

        $row = PageView::query()->sole();
        $this->assertSame('2026-11-30', $row->day);
        $this->assertSame('2026-11-29 17:30:00', $row->viewed_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(['/', 'www.google.com', 'mobile', false, 0, null], [$row->path, $row->referrer_host, $row->screen, $row->returning, $row->engaged_ms, $row->department_id]);
        $this->assertSame(['id', 'view_id', 'visitor_id', 'session_id', 'path', 'department_id', 'referrer_host', 'screen', 'returning', 'engaged_ms', 'day', 'viewed_at'], array_keys($row->getAttributes()));
    }

    public function test_a_repeated_view_id_is_ignored(): void
    {
        $this->send($this->viewBody())->assertNoContent();
        $this->send($this->viewBody(['path' => '/contact']))->assertNoContent();

        $this->assertSame(['/'], PageView::query()->pluck('path')->all());
    }

    public function test_paths_map_to_their_department(): void
    {
        $cit = Department::query()->create(['name' => 'College of IT', 'slug' => 'cit']);
        $user = $this->actingAsDepartmentUser($cit);
        $this->app['auth']->forgetGuards();
        Post::query()->create(['title' => 'Lab', 'slug' => 'lab', 'content' => '', 'type' => 'news', 'department_id' => $cit->id, 'user_id' => $user->id]);
        Post::query()->create(['title' => 'News', 'slug' => 'news', 'content' => '', 'type' => 'news', 'department_id' => null, 'user_id' => $user->id]);

        $cases = [
            '/departments/cit' => $cit->id,
            '/departments/cit/faculty' => $cit->id,
            '/posts/lab' => $cit->id,
            '/posts/news' => null,
            '/posts/unknown' => null,
            '/departments/nope' => null,
            '/about' => null,
            '/' => null,
        ];
        $n = 0;
        foreach ($cases as $path => $expected) {
            $id = sprintf('%08d-0000-4000-8000-000000000000', ++$n);
            $this->send($this->viewBody(['viewId' => $id, 'path' => $path]))->assertNoContent();
            $this->assertSame($expected, PageView::query()->where('view_id', $id)->value('department_id'), $path);
        }
    }

    public function test_engage_raises_the_engaged_time_up_to_the_cap_and_never_lowers_it(): void
    {
        $this->send($this->viewBody())->assertNoContent();

        $this->send($this->engage(12_000))->assertNoContent();
        $this->assertSame(12_000, PageView::query()->value('engaged_ms'));
        $this->send($this->engage(5_000))->assertNoContent();
        $this->assertSame(12_000, PageView::query()->value('engaged_ms'));
        $this->send($this->engage(86_400_000))->assertNoContent();
        $this->assertSame(1_800_000, PageView::query()->value('engaged_ms'));
    }

    public function test_engage_of_an_unknown_mismatched_or_old_view_changes_nothing(): void
    {
        Carbon::setTestNow('2026-11-01 00:00:00');
        $this->send($this->viewBody())->assertNoContent();

        Carbon::setTestNow('2026-11-01 12:00:00');
        $this->send($this->engage(9_000, ['viewId' => '99999999-9999-4999-8999-999999999999']))->assertNoContent();
        $this->send($this->engage(9_000, ['sessionId' => '99999999-9999-4999-8999-999999999999']))->assertNoContent();
        $this->send($this->engage(9_000, ['visitorId' => '99999999-9999-4999-8999-999999999999']))->assertNoContent();
        $this->assertSame(0, PageView::query()->value('engaged_ms'));

        Carbon::setTestNow('2026-11-02 00:00:01');
        $this->send($this->engage(9_000))->assertNoContent();
        $this->assertSame(0, PageView::query()->value('engaged_ms'));
    }

    public function test_an_engage_needs_no_path_and_ignores_view_fields(): void
    {
        $this->send($this->viewBody())->assertNoContent();

        $body = $this->engage(3_000, ['referrer' => null, 'screen' => 'mobile']);
        unset($body['path']);
        $this->send($body)->assertNoContent();

        $this->assertSame(3_000, PageView::query()->value('engaged_ms'));
    }

    public function test_crawlers_are_ignored_but_headless_browsers_are_not(): void
    {
        foreach (['Googlebot/2.1', 'facebookexternalhit/1.1', 'WhatsApp/2.23', 'Mozilla/5.0 (compatible; bingbot/2.0)', 'TelegramBot (like TwitterBot)'] as $i => $agent) {
            $this->send($this->viewBody(['viewId' => sprintf('%08d-0000-4000-8000-000000000000', $i + 1)]), ['User-Agent' => $agent])->assertNoContent();
        }
        $this->assertSame(0, PageView::count());
        // A crawler's invalid body is ignored too.
        $this->send(['type' => 'nope'], ['User-Agent' => 'Googlebot'])->assertNoContent();

        $this->send($this->viewBody(), ['User-Agent' => 'Mozilla/5.0 HeadlessChrome/140.0'])->assertNoContent();
        $this->assertSame(1, PageView::count());
    }

    public function test_invalid_bodies_are_422(): void
    {
        $invalid = [
            'not an object' => ['a', 'b'],
            'unknown type' => $this->viewBody(['type' => 'click']),
            'upper-case id' => $this->viewBody(['viewId' => 'AAAAAAAA-1111-4111-8111-111111111111']),
            'missing visitor' => array_diff_key($this->viewBody(), ['visitorId' => true]),
            'relative path' => $this->viewBody(['path' => 'departments/cit']),
            'query in path' => $this->viewBody(['path' => '/posts?page=2']),
            'admin path' => $this->viewBody(['path' => '/admin/posts']),
            'api path' => $this->viewBody(['path' => '/api/telemetry']),
            'asset path' => $this->viewBody(['path' => '/storage/x.jpg']),
            'long path' => $this->viewBody(['path' => '/'.str_repeat('a', 512)]),
            'referrer url' => $this->viewBody(['referrer' => 'https://www.google.com/']),
            'returning as string' => $this->viewBody(['returning' => 'true']),
            'returning missing' => array_diff_key($this->viewBody(), ['returning' => true]),
            'unknown screen' => $this->viewBody(['screen' => 'watch']),
            'engaged negative' => $this->engage(-1),
            'engaged over a day' => $this->engage(86_400_001),
            'engaged as float' => $this->engage(0, ['engagedMs' => 1.5]),
            'engaged missing' => array_diff_key($this->engage(1), ['engagedMs' => true]),
        ];
        foreach ($invalid as $case => $body) {
            $response = $this->send($body);
            $this->assertSame(422, $response->getStatusCode(), $case);
            $response->assertHeaderMissing('Set-Cookie');
            $this->assertSame(0, PageView::count(), $case);
        }

        $this->call('POST', '/api/telemetry', [], [], [], ['CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => '3'], 'nop')->assertStatus(422);
    }

    public function test_more_than_300_requests_a_minute_from_one_ip_are_429(): void
    {
        $rule = RateLimit::RATE_LIMITS['telemetry'];
        $this->assertSame(['max' => 300, 'window' => 60], $rule);
        for ($i = 0; $i < 299; $i++) {
            RateLimiter::hit('app:telemetry:127.0.0.1', 60);
        }

        $this->send($this->viewBody())->assertNoContent();
        $this->send($this->viewBody(['viewId' => '55555555-5555-4555-8555-555555555555']))->assertStatus(429)->assertHeaderMissing('Set-Cookie');
        $this->assertSame(1, PageView::count());
        // Another address has its own counter.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->send($this->viewBody(['viewId' => '55555555-5555-4555-8555-555555555555']))->assertNoContent();
    }

    public function test_a_signed_out_body_without_a_content_length_is_413(): void
    {
        $this->call('POST', '/api/telemetry', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($this->viewBody()))->assertStatus(413);
        $this->assertSame(0, PageView::count());
    }
}
