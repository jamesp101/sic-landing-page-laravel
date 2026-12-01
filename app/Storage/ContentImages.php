<?php

namespace App\Storage;

use Illuminate\Validation\ValidationException;

/**
 * The media library: Rich content image originals uploaded earlier (the `content` image intake directory), newest
 * first, for reuse in another Block. Variants and unfinished temporary files are never listed. The files are public,
 * so the listing is the same for every signed-in user.
 *
 * Paging uses an opaque cursor holding the last item's `(mtime, key)`: the next page starts after it in the same
 * order, so uploads made between two pages never shift or repeat items.
 */
final class ContentImages
{
    public const DEFAULT_LIMIT = 48;

    public const MAX_LIMIT = 96;

    private const IMAGE_NAME = '/^[^\/]+\.(webp|jpe?g|png|gif|avif)$/iD';

    public static function directory(): string
    {
        return ImageIntake::IMAGE_INTAKES['content']['prefix'];
    }

    /**
     * One page of the library. `$query` is matched (case-insensitive) against the file name.
     *
     * @return array{items: list<array{url: string, key: string, thumbUrl: string, width: ?int, height: ?int, uploadedAt: string}>, next: ?string}
     */
    public static function page(?string $cursor, ?string $query, int $limit): array
    {
        $after = $cursor === null ? null : self::decodeCursor($cursor);
        $directory = self::directory();
        $files = Storage::files($directory);
        $stored = array_fill_keys(array_column($files, 'key'), true);
        $needle = $query === null ? '' : mb_strtolower($query);

        $page = [];
        $more = false;
        foreach ($files as $file) {
            $name = substr($file['key'], strlen($directory) + 1);
            if (! str_starts_with($file['key'], $directory.'/') || preg_match(self::IMAGE_NAME, $name) !== 1 || Variants::isVariantKey($file['key'])) {
                continue;
            }
            if ($needle !== '' && ! str_contains(mb_strtolower($name), $needle)) {
                continue;
            }
            if ($after !== null && ([$after[0], $file['key']] <=> [$file['mtime'], $after[1]]) <= 0) {
                // Not after the cursor in (mtime desc, key asc) order.
                continue;
            }
            if (count($page) === $limit) {
                $more = true;
                break;
            }
            $page[] = $file;
        }

        $items = array_map(function (array $file) use ($stored): array {
            $key = $file['key'];
            $size = Storage::imageSize($key);

            return [
                'url' => Storage::storedUrl($key),
                'key' => $key,
                'thumbUrl' => self::thumbUrl($key, $stored),
                'width' => $size['width'] ?? null,
                'height' => $size['height'] ?? null,
                'uploadedAt' => gmdate('Y-m-d\TH:i:s\Z', $file['mtime']),
            ];
        }, $page);
        $last = end($page);

        return ['items' => $items, 'next' => $more && $last !== false ? self::encodeCursor($last['mtime'], $last['key']) : null];
    }

    /**
     * URL of the smallest stored variant of `$key`, else of the original.
     *
     * @param  array<string, true>  $stored
     */
    private static function thumbUrl(string $key, array $stored): string
    {
        $widths = Variants::variantWidths($key);
        sort($widths);
        foreach ($widths as $width) {
            $variant = Variants::variantKeyOf($key, $width);
            if ($variant !== null && isset($stored[$variant])) {
                return Storage::storedUrl($variant);
            }
        }

        return Storage::storedUrl($key);
    }

    private static function encodeCursor(int $mtime, string $key): string
    {
        return rtrim(strtr(base64_encode(json_encode([$mtime, $key], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /** @return array{0: int, 1: string} */
    private static function decodeCursor(string $cursor): array
    {
        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $value = $json === false ? null : json_decode($json, true);
        if (! is_array($value) || count($value) !== 2 || ! is_int($value[0] ?? null) || ! is_string($value[1] ?? null)) {
            throw ValidationException::withMessages(['cursor' => 'Invalid cursor.']);
        }

        return [$value[0], $value[1]];
    }
}
