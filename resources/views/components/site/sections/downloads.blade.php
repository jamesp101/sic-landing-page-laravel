{{-- Printed by the Download list Block (App\Content\Blocks\Types\DownloadListBlock, through App\Site\PageReads): the newest
     Downloads of the Page's scope; left out while there are none. Only prints. --}}
@props(['section'])
@php($headingId = 'section-'.$section['key'].'-heading')
@if (count($section['files']) > 0)
    <section class="border-t border-border py-16 md:py-24" aria-labelledby="{{ $headingId }}">
        <div class="page-frame">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <h2 id="{{ $headingId }}" class="text-3xl font-bold text-brand-800 md:text-4xl dark:text-foreground">
                    {{ $section['heading'] }}
                </h2>
                <a href="{{ $section['href'] }}" class="{{ \App\Site\Classes::TEXT_LINK }}">
                    View all files &rarr;
                </a>
            </div>
            <ul class="mt-10 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($section['files'] as $file)
                    <x-site.download-card :file="$file" />
                @endforeach
            </ul>
        </div>
    </section>
@endif
