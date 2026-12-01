{{-- Printed by the Carousel Block (App\Content\Blocks\Types\CarouselBlock, through App\Site\PageReads).
     Slides when there are any; on a Main site Page whose Carousel holds the h1 (no Banner), the brand hero while there are none. `priority`: this Carousel holds the Page's one high-priority image. Only prints. --}}
@props(['section'])
@if (count($section['slides']) > 0)
    <x-island name="site/HeroCarousel" class="contents" :props="['slides' => $section['slides'], 'tall' => $section['tall'], 'label' => $section['label'], 'pageTitle' => $section['pageTitle'], 'priority' => $section['priority']]">
        <x-site.hero-carousel-fallback :slides="$section['slides']" :tall="$section['tall']" :label="$section['label']" :pageTitle="$section['pageTitle']" :priority="$section['priority']" />
    </x-island>
@elseif ($section['brandHero'])
    <x-site.brand-hero :priority="$section['priority']" />
@endif
