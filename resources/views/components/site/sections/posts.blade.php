{{-- Printed by the Post list Block (App\Content\Blocks\Types\PostListBlock, through App\Site\PageReads): the newest Posts.
     Main site: always shown, with an empty state. Department: left out while it has no Posts. Only prints. --}}
@props(['section'])
@php
    $headingId = 'section-'.$section['key'].'-heading';
    $department = $section['department'];
@endphp
@if ($department === null)
    <section class="border-t border-border bg-surface py-16 md:py-24" aria-labelledby="{{ $headingId }}">
        <div class="page-frame">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <x-site.eyebrow>News &amp; events</x-site.eyebrow>
                    <h2 id="{{ $headingId }}" class="mt-3 text-3xl font-bold text-brand-800 md:text-4xl dark:text-foreground">
                        {{ $section['heading'] }}
                    </h2>
                    <p class="mt-3 text-muted-foreground">News, campus events and announcements.</p>
                </div>
                <a href="/posts" class="{{ \App\Site\Classes::TEXT_LINK }}">
                    View all posts &rarr;
                </a>
            </div>
            @if (count($section['posts']) > 0)
                <div class="mt-12 grid grid-cols-1 gap-8 md:grid-cols-3">
                    @foreach ($section['posts'] as $index => $post)
                        <x-site.post-card :post="$post" :priority="$index === $section['priorityIndex']" />
                    @endforeach
                </div>
            @else
                <div class="mt-12">
                    <x-site.empty-state title="No posts yet." description="Check back soon for news and announcements." />
                </div>
            @endif
        </div>
    </section>
@elseif (count($section['posts']) > 0)
    <section class="py-16 md:py-24" aria-labelledby="{{ $headingId }}">
        <div class="page-frame">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <h2 id="{{ $headingId }}" class="text-3xl font-bold text-brand-800 md:text-4xl dark:text-foreground">
                    {{ $section['heading'] }}
                </h2>
                <a href="{{ \App\Site\PostFilters::postsHref(['departmentId' => $department['id']]) }}" class="{{ \App\Site\Classes::TEXT_LINK }}">
                    View all {{ $section['postCount'] }} from this department &rarr;
                </a>
            </div>
            <div class="mt-10 grid grid-cols-1 gap-8 md:grid-cols-3">
                @foreach ($section['posts'] as $index => $post)
                    <x-site.post-card :post="$post" variant="compact" :priority="$index === $section['priorityIndex']" />
                @endforeach
            </div>
        </div>
    </section>
@endif
