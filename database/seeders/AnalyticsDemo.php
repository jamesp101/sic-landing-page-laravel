<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\PageView;
use App\Models\Post;
use App\Telemetry\Collector;
use App\Telemetry\Days;
use App\Telemetry\Rollup;
use DateTimeImmutable;
use DateTimeZone;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Synthetic page views for the demo database, so the Analytics screen shows realistic graphs: about 120 days ending
 * now, a few hundred visitors, weekday/weekend variation, plausible bounce rates and durations, returning visitors,
 * Main site and Department paths. A fixed seed: the same `$now` and paths always give the same rows. The seeder
 * then rolls up and prunes as the daily command does, so older days only exist as daily totals.
 */
final class AnalyticsDemo
{
    public const SEED = 20261130;

    public const DAYS = 120;

    public const VISITOR_POOL = 700;

    private const INSERT_CHUNK = 500;

    private const REFERRERS = [
        [null, 44], ['www.google.com', 30], ['l.facebook.com', 11], ['www.bing.com', 5], ['www.google.com.ph', 6], ['duckduckgo.com', 4],
    ];

    private const SCREENS = [['mobile', 58], ['desktop', 32], ['tablet', 10]];

    /** Seeds, rolls up and prunes; returns the number of page views generated. */
    public static function seed(?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $rows = self::views($now, self::paths());
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            PageView::query()->insert($chunk);
        }
        Rollup::run(Days::of($now));

        return count($rows);
    }

    /**
     * The public paths to visit, with the Department each belongs to (the collector's own rule).
     *
     * @return array{main: list<string>, departments: array<string, list<string>>, departmentIds: array<string, ?int>}
     */
    public static function paths(): array
    {
        $main = ['/', '/posts', '/downloads', '/contact'];
        $departments = [];
        foreach (Department::query()->orderBy('slug')->pluck('slug') as $slug) {
            $departments["/departments/{$slug}"] = ["/departments/{$slug}"];
        }
        foreach (Post::query()->orderBy('id')->get(['slug', 'department_id']) as $post) {
            $path = "/posts/{$post->slug}";
            $home = $post->department_id === null ? null : Department::query()->whereKey($post->department_id)->value('slug');
            if ($home === null) {
                $main[] = $path;
            } else {
                $departments["/departments/{$home}"][] = $path;
            }
        }
        $ids = [];
        foreach ([...$main, ...array_merge([], ...array_values($departments))] as $path) {
            $ids[$path] = Collector::departmentFor($path);
        }

        return ['main' => $main, 'departments' => $departments, 'departmentIds' => $ids];
    }

    /**
     * Page view rows for the `DAYS` days ending at `$now` (nothing after it), sorted by time.
     *
     * @param  array{main: list<string>, departments: array<string, list<string>>, departmentIds: array<string, ?int>}  $paths
     * @return list<array<string, mixed>>
     */
    public static function views(DateTimeImmutable $now, array $paths): array
    {
        $rng = new Randomizer(new Mt19937(self::SEED));
        $manila = new DateTimeZone(Days::ZONE);
        $today = Days::of($now);
        $nowTs = $now->getTimestamp();
        $areas = ['main' => $paths['main'], ...$paths['departments']];
        $areaKeys = array_keys($areas);

        $pool = [];
        for ($i = 0; $i < self::VISITOR_POOL; $i++) {
            $pool[] = self::uuid($rng);
        }
        $nextNew = 0;
        $seen = [];
        $rows = [];

        foreach (Days::between(Days::add($today, 1 - self::DAYS), $today) as $index => $day) {
            $midnight = new DateTimeImmutable($day.' 00:00:00', $manila);
            $weekend = (int) $midnight->format('N') >= 6;
            // A slow upward trend, quieter weekends, and some day-to-day noise.
            $base = ($weekend ? 7 : 17) * (0.8 + 0.4 * $index / self::DAYS);
            $sessions = max(1, (int) round($base * (0.75 + 0.5 * $rng->nextFloat())));

            for ($s = 0; $s < $sessions; $s++) {
                $returning = $seen !== [] && ($nextNew >= self::VISITOR_POOL || $rng->nextFloat() < 0.42);
                if ($returning) {
                    $visitor = $seen[$rng->getInt(0, count($seen) - 1)];
                } else {
                    $visitor = $pool[$nextNew++];
                    $seen[] = $visitor;
                }
                $session = self::uuid($rng);
                $screen = self::pick($rng, self::SCREENS);
                $referrer = self::pick($rng, self::REFERRERS);
                // Daytime-weighted start: 07:00 to 22:00 Manila, busier around noon.
                $hour = 7 + (int) floor(15 * (($rng->nextFloat() + $rng->nextFloat()) / 2));
                $time = $midnight->getTimestamp() + $hour * 3600 + $rng->getInt(0, 3599);

                $area = $rng->nextFloat() < 0.5 ? 'main' : $areaKeys[$rng->getInt(0, count($areaKeys) - 1)];
                $areaPaths = $areas[$area];
                $bounce = $rng->nextFloat() < ($screen === 'mobile' ? 0.5 : 0.38);
                $count = $bounce ? 1 : 2 + min(6, (int) floor(-log(1 - $rng->nextFloat() * 0.95) * 1.6));

                for ($v = 0; $v < $count; $v++) {
                    if ($time > $nowTs) {
                        break;
                    }
                    $path = $v === 0 ? $areaPaths[0] : $areaPaths[$rng->getInt(0, count($areaPaths) - 1)];
                    if ($v > 0 && $rng->nextFloat() < 0.25) {
                        $path = $paths['main'][$rng->getInt(0, count($paths['main']) - 1)];
                    }
                    $engaged = $bounce ? $rng->getInt(4, 70) * 1000 : $rng->getInt(15, 240) * 1000;
                    $viewedAt = (new DateTimeImmutable('@'.$time))->setTimezone(new DateTimeZone('UTC'));
                    $rows[] = [
                        'view_id' => self::uuid($rng),
                        'visitor_id' => $visitor,
                        'session_id' => $session,
                        'path' => $path,
                        'department_id' => $paths['departmentIds'][$path] ?? null,
                        'referrer_host' => $v === 0 ? $referrer : null,
                        'screen' => $screen,
                        'returning' => $returning,
                        'engaged_ms' => $engaged,
                        'day' => Days::of($viewedAt),
                        'viewed_at' => $viewedAt->format('Y-m-d H:i:s'),
                    ];
                    $time += intdiv($engaged, 1000) + $rng->getInt(2, 30);
                }
            }
        }
        usort($rows, fn (array $a, array $b) => $a['viewed_at'] <=> $b['viewed_at']);

        return $rows;
    }

    /** @param  list<array{0: ?string, 1: int}>  $weighted */
    private static function pick(Randomizer $rng, array $weighted): ?string
    {
        $roll = $rng->getInt(1, array_sum(array_column($weighted, 1)));
        foreach ($weighted as [$value, $weight]) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $value;
            }
        }

        return $weighted[0][0];
    }

    private static function uuid(Randomizer $rng): string
    {
        $hex = bin2hex($rng->getBytes(16));
        $hex[12] = '4';
        $hex[16] = '89ab'[hexdec($hex[16]) & 3];

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20);
    }
}
