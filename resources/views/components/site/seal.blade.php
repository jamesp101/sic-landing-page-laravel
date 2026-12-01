{{--
    The college seal on public pages, as right-sized WebP files built by Vite (`resources/images/seal-{width}.webp`,
    fingerprinted, so they are cached for a year like the other build assets). Props: `widths` (the files offered,
    smallest first), `sizes` (its displayed width), `size` (width and height attributes), `alt` (empty: decorative),
    `priority` (the page's LCP image: fetched early, never lazily), `lazy`, `class`.
--}}
@props(['widths' => [44, 88], 'sizes' => '44px', 'size' => 44, 'alt' => '', 'priority' => false, 'lazy' => false, 'class' => ''])
@php
    $url = fn (int $width): string => \Illuminate\Support\Facades\Vite::asset("resources/images/seal-{$width}.webp");
    $srcset = implode(', ', array_map(fn (int $width): string => $url($width)." {$width}w", $widths));
@endphp
<img
    src="{{ $url($widths[count($widths) - 1]) }}"
    srcset="{{ $srcset }}"
    sizes="{{ $sizes }}"
    alt="{{ $alt }}"
    width="{{ $size }}"
    height="{{ $size }}"
    @if ($priority) fetchpriority="high" @elseif ($lazy) loading="lazy" @endif
    decoding="async"
    class="{{ $class }}"
/>
