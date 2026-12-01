{{-- Printed by the Department cards Block (App\Content\Blocks\Types\DepartmentCardsBlock, through App\Site\PageReads): the
     Departments it shows, as cards. `#departments` is the Departments menu URL (App\Site\SiteNav::DEPARTMENTS_MENU_URL). Only prints. --}}
@props(['section'])
@php($headingId = 'section-'.$section['key'].'-heading')
<section @if ($section['first']) id="departments" @endif class="scroll-mt-20 py-16 md:py-24" aria-labelledby="{{ $headingId }}">
    <div class="page-frame">
        <h2 id="{{ $headingId }}" class="text-3xl font-bold text-brand-800 md:text-4xl dark:text-foreground">
            {{ $section['heading'] ?? 'Our departments' }}
        </h2>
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
