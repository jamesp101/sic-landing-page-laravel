{{-- A Page's document (`App\Site\PageDocument`): its parts in order. A flow part (a run of plain Blocks, or Legacy
     Markdown) gets the frame a Rich content section has (`markdown-section`: `data-content-section`, `page-frame`), so
     its text keeps its reading measure (app.css: `[data-sic-blocks]`, `[data-sic-markdown]`); a bleed part prints its
     own section and frame. The album lightbox is printed once when any part has an album. Only prints. --}}
@props(['document'])
@foreach ($document['parts'] as $part)
    @if ($part['frame'] === 'flow')
        <section data-content-section class="border-b border-border bg-surface py-16 md:py-24">
            <div class="page-frame">
                <div class="text-base leading-relaxed text-foreground">{!! $part['html'] !!}</div>
            </div>
        </section>
    @else
        {!! $part['html'] !!}
    @endif
@endforeach
@if ($document['hasAlbum'])
    <x-site.album-lightbox />
@endif
