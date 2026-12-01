<?php

namespace App\Telemetry;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Carbon;

/** Telemetry days: 'YYYY-MM-DD' strings in Asia/Manila (the zone of `App\Support\Format`). `app.timezone` is UTC. */
final class Days
{
    public const ZONE = 'Asia/Manila';

    /** Today in Manila (follows `Carbon::setTestNow`). */
    public static function today(): string
    {
        return self::of(Carbon::now());
    }

    /** The Manila day of an instant. */
    public static function of(DateTimeInterface $instant): string
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone(self::ZONE))->format('Y-m-d');
    }

    /** `$day` moved by `$days` (negative: earlier). */
    public static function add(string $day, int $days): string
    {
        return self::parse($day)->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
    }

    /**
     * Every day from `$from` to `$to`, inclusive, oldest first.
     *
     * @return list<string>
     */
    public static function between(string $from, string $to): array
    {
        $days = [];
        for ($day = $from; $day <= $to; $day = self::add($day, 1)) {
            $days[] = $day;
        }

        return $days;
    }

    /** Number of days from `$from` to `$to`, inclusive. */
    public static function count(string $from, string $to): int
    {
        return (int) self::parse($from)->diff(self::parse($to))->format('%r%a') + 1;
    }

    private static function parse(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 00:00:00', new DateTimeZone('UTC'));
    }
}
