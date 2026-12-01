<?php

namespace App\Telemetry;

use App\Auth\RateLimit;
use App\Http\RequestPolicyRules;
use App\Models\Department;
use App\Models\PageView;
use App\Models\Post;
use App\Support\RequestError;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The collection side of `POST /api/telemetry`: one call per request. Counts the request against the client IP's
 * `telemetry` rate limit, ignores crawlers, validates the body and records a `view` or an `engage`. Stores no IP
 * address, user agent or other personal data: only the random IDs the browser sends and the page's path.
 */
final class Collector
{
    /** A view's engaged time is capped at 30 minutes. */
    public const MAX_ENGAGED_MS = 1_800_000;

    /** Largest `engagedMs` accepted (a day). */
    public const MAX_REPORTED_MS = 86_400_000;

    /** An `engage` only reaches a view this recent. */
    public const ENGAGE_WINDOW_HOURS = 24;

    public const SCREENS = ['mobile', 'tablet', 'desktop'];

    /** Crawlers and link previews. Headless browsers are not filtered. */
    public const BOT_USER_AGENT = '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|embedly|quora link preview|whatsapp|telegrambot/i';

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** A pathname as `location.pathname` gives it: ASCII (the rest is percent-encoded), no query, hash or space. */
    private const PATH = '#^/[A-Za-z0-9\-._~%!$&\'()*+,;=:@/]*$#';

    private const HOST = '/^[a-z0-9.-]{1,253}(:\d{1,5})?$/i';

    /**
     * Handles one request body (decoded JSON; anything else is invalid). Throws TOO_MANY_REQUESTS over the IP's
     * limit and a ValidationException (422) for an invalid body; returns quietly for an accepted or ignored one.
     */
    public static function collect(mixed $body, string $clientIp, ?string $userAgent): void
    {
        if (! RateLimit::consumeRateLimit("telemetry:{$clientIp}", RateLimit::RATE_LIMITS['telemetry'])) {
            throw RequestError::tooManyRequests('Too many requests. Please wait a minute.');
        }
        if (self::isBot($userAgent)) {
            return;
        }
        $input = self::validate($body);
        if ($input['type'] === 'view') {
            self::recordView($input);
        } else {
            self::recordEngagement($input);
        }
    }

    public static function isBot(?string $userAgent): bool
    {
        return $userAgent !== null && preg_match(self::BOT_USER_AGENT, $userAgent) === 1;
    }

    /**
     * The Department a public path belongs to: `/departments/{slug}` and anything under it (its Department Pages)
     * → that Department; `/posts/{slug}` → the Post's Department; anything else (or an unknown slug) → null.
     */
    public static function departmentFor(string $path): ?int
    {
        if (preg_match('#^/departments/([^/]+)(/|$)#', $path, $match) === 1) {
            $id = Department::query()->where('slug', rawurldecode($match[1]))->value('id');

            return $id === null ? null : (int) $id;
        }
        if (preg_match('#^/posts/([^/]+)/?$#', $path, $match) === 1) {
            $id = Post::query()->where('slug', rawurldecode($match[1]))->value('department_id');

            return $id === null ? null : (int) $id;
        }

        return null;
    }

    /** A path the tracker may report: a public page (not private, not an asset, not a feed). */
    public static function isTrackedPath(string $path): bool
    {
        return preg_match(self::PATH, $path) === 1 && ! str_contains($path, '//') && $path !== '/up'
            && RequestPolicyRules::isPublicPage($path);
    }

    /**
     * @return array{type: string, viewId: string, visitorId: string, sessionId: string, path: string, referrer: ?string, returning: bool, screen: ?string, engagedMs: int}
     */
    public static function validate(mixed $body): array
    {
        if (! is_array($body) || (array_is_list($body) && $body !== [])) {
            throw ValidationException::withMessages(['body' => 'The body must be a JSON object.']);
        }
        $isView = ($body['type'] ?? null) === 'view';
        $isEngage = ($body['type'] ?? null) === 'engage';
        $strictBool = static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_bool($value)) {
                $fail("The {$attribute} field must be true or false.");
            }
        };
        $strictInt = static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_int($value)) {
                $fail("The {$attribute} field must be a whole number.");
            }
        };
        $publicPath = static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || ! self::isTrackedPath($value)) {
                $fail('The path must be the path of a public page.');
            }
        };

        $validated = Validator::make($body, [
            'type' => ['required', 'string', 'in:view,engage'],
            'viewId' => ['required', 'string', 'regex:'.self::UUID],
            'visitorId' => ['required', 'string', 'regex:'.self::UUID],
            'sessionId' => ['required', 'string', 'regex:'.self::UUID],
            // An engage finds its view by ID; a path it sends is still checked.
            'path' => [$isEngage ? 'sometimes' : 'required', 'string', 'max:512', $publicPath],
            // The other type's fields are left out, not refused.
            'referrer' => $isView ? ['nullable', 'string', 'max:255', 'regex:'.self::HOST] : ['exclude'],
            'returning' => $isView ? ['required', $strictBool] : ['exclude'],
            'screen' => $isView ? ['required', 'string', 'in:'.implode(',', self::SCREENS)] : ['exclude'],
            'engagedMs' => $isEngage ? ['required', $strictInt, 'integer', 'min:0', 'max:'.self::MAX_REPORTED_MS] : ['exclude'],
        ])->validate();

        return [
            'type' => $validated['type'],
            'viewId' => $validated['viewId'],
            'visitorId' => $validated['visitorId'],
            'sessionId' => $validated['sessionId'],
            'path' => $validated['path'] ?? '',
            'referrer' => isset($validated['referrer']) && $validated['referrer'] !== '' ? strtolower($validated['referrer']) : null,
            'returning' => (bool) ($validated['returning'] ?? false),
            'screen' => $validated['screen'] ?? null,
            'engagedMs' => (int) ($validated['engagedMs'] ?? 0),
        ];
    }

    /** Inserts the view; a repeated `viewId` is ignored. */
    private static function recordView(array $input): void
    {
        $now = Carbon::now('UTC');
        PageView::query()->insertOrIgnore([
            'view_id' => $input['viewId'],
            'visitor_id' => $input['visitorId'],
            'session_id' => $input['sessionId'],
            'path' => $input['path'],
            'department_id' => self::departmentFor($input['path']),
            'referrer_host' => $input['referrer'],
            'screen' => $input['screen'],
            'returning' => $input['returning'],
            'engaged_ms' => 0,
            'day' => Days::of($now),
            'viewed_at' => $now->format('Y-m-d H:i:s'),
        ]);
    }

    /** `engaged_ms = min(max(engaged_ms, engagedMs), cap)` on the matching recent view; an unknown view is ignored. */
    private static function recordEngagement(array $input): void
    {
        $engaged = min($input['engagedMs'], self::MAX_ENGAGED_MS);
        PageView::query()
            ->where('view_id', $input['viewId'])
            ->where('visitor_id', $input['visitorId'])
            ->where('session_id', $input['sessionId'])
            ->where('viewed_at', '>=', Carbon::now('UTC')->subHours(self::ENGAGE_WINDOW_HOURS)->format('Y-m-d H:i:s'))
            ->where('engaged_ms', '<', $engaged)
            ->update(['engaged_ms' => $engaged]);
    }
}
