{{-- One Download as a list item (`Site\Downloads` download view): used by the Downloads page and the Downloads list section. --}}
@props(['file'])
<li class="flex flex-col justify-between rounded-2xl border border-border bg-surface p-5 shadow-brand-sm transition duration-200 ease-out hover:border-border-strong hover:shadow-brand-md">
    <div class="flex items-start gap-3">
        <x-site.file-kind-badge :kind="$file['kind']" :extension="$file['extension']" />
        <div class="min-w-0 flex-1">
            <h3 class="break-words font-sans text-sm font-semibold text-foreground">
                {{ $file['fileName'] }}
            </h3>
            <p class="mt-1 text-xs text-muted-foreground">
                {{ \App\Support\Format::formatFileSize($file['size']) }} ·
                <time datetime="{{ \App\Site\Seo::iso($file['createdAt']) }}">
                    {{ \App\Support\Format::formatDate($file['createdAt'], ['short' => true]) }}
                </time>
            </p>
        </div>
    </div>
    @if ($file['department'])
        <p class="mt-3 text-xs text-muted-foreground">
            Department:
            <span class="font-semibold text-foreground">{{ $file['department']['name'] }}</span>
        </p>
    @endif
    @if (count($file['tags']) > 0)
        <ul class="mt-3 flex flex-wrap gap-2" aria-label="Tags">
            @foreach ($file['tags'] as $tag)
                <li>
                    <a href="{{ \App\Site\PostFilters::downloadsHref(['search' => $tag]) }}" class="inline-flex min-h-8 items-center rounded-md bg-surface-alt px-2.5 py-1 text-xs font-medium text-muted-foreground transition-colors duration-200 hover:text-link">
                        {{ $tag }}
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
    <div class="mt-5 flex items-center justify-end gap-3 border-t border-border pt-4">
        <a href="{{ $file['url'] }}" target="_blank" rel="noopener" class="{{ \App\Site\Classes::BTN_OUTLINE_COMPACT }}">
            View<span class="sr-only"> {{ $file['fileName'] }} (opens in new tab)</span>
        </a>
        <a href="{{ $file['downloadUrl'] }}" download="{{ $file['fileName'] }}" class="{{ \App\Site\Classes::BTN_PRIMARY_COMPACT }}">
            Download<span class="sr-only"> {{ $file['fileName'] }}</span>
        </a>
    </div>
</li>
