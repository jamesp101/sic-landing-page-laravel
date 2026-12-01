{{-- Printed by the Org chart Block (App\Content\Blocks\Types\OrgChartBlock, through App\Site\PageReads): a Department's Org
     chart; left out while it has no People. `#org-chart` is linked from outside. `styles` (default true): false leaves
     the chart's rules to the first Org chart of the page. Only prints. --}}
@props(['section'])
@php($headingId = 'section-'.$section['key'].'-heading')
@if (count($section['members']) > 0)
    <section @if ($section['first']) id="org-chart" @endif class="scroll-mt-24 border-b border-border bg-surface-alt py-16 md:py-24" aria-labelledby="{{ $headingId }}">
        <div class="page-frame">
            <div class="text-center">
                <x-site.eyebrow>People</x-site.eyebrow>
                <h2 id="{{ $headingId }}" class="mt-3 text-3xl font-bold text-brand-800 md:text-4xl dark:text-foreground">
                    {{ $section['heading'] ?? 'Leadership & faculty' }}
                </h2>
            </div>
            <div class="mt-12">
                <x-site.org-chart :nodes="$section['members']" :styles="$section['styles'] ?? true" />
            </div>
        </div>
    </section>
@endif
