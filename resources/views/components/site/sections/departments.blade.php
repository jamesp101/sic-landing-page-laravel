{{-- Every Department as a card. `#departments` is the Departments menu URL (App\Site\SiteNav::DEPARTMENTS_MENU_URL). --}}
@props(['section'])
@php
    $site = \App\Support\Site::SITE;
    $headingId = 'section-'.$section['key'].'-heading';
@endphp
<section @if ($section['first']) id="departments" @endif class="scroll-mt-20 py-16 md:py-24" aria-labelledby="{{ $headingId }}">
    <div class="page-frame">
        <div class="max-w-2xl">
            <x-site.eyebrow>Academic programs</x-site.eyebrow>
            <h2 id="{{ $headingId }}" class="mt-3 text-3xl font-bold text-brand-800 md:text-4xl dark:text-foreground">
                {{ $section['heading'] ?? 'Our departments' }}
            </h2>
            <p class="mt-4 leading-relaxed text-muted-foreground">
                Explore the academic departments of {{ $site['name'] }}, their programs, announcements and people.
            </p>
        </div>
        @if (count($section['departments']) > 0)
            <div class="mt-12 grid grid-cols-1 gap-8 md:grid-cols-3">
                @foreach ($section['departments'] as $department)
                    <x-site.department-card :department="$department" />
                @endforeach
            </div>
        @else
            <div class="mt-12">
                <x-site.empty-state title="Departments will appear here soon." />
            </div>
        @endif
    </div>
</section>
