{{-- Slides when there are any; on a Main site Page without a Banner, the brand hero while there are none. --}}
@props(['section'])
@if (count($section['slides']) > 0)
    <x-island name="site/HeroCarousel" class="contents" :props="['slides' => $section['slides'], 'tall' => $section['tall'], 'label' => $section['label'], 'pageTitle' => $section['pageTitle']]">
        <x-site.hero-carousel-fallback :slides="$section['slides']" :tall="$section['tall']" :label="$section['label']" :pageTitle="$section['pageTitle']" />
    </x-island>
@elseif ($section['brandHero'])
    <x-site.brand-hero />
@endif
