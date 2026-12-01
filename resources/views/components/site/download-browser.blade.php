{{-- Renders `Site\Downloads::getDownloadsPage()` (downloads, groups, folders, selected, allHref, totalCount). --}}
@props(['downloads', 'groups', 'folders', 'selected', 'allHref', 'totalCount'])
@php
    $folderLink = 'flex min-h-11 items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm transition duration-200 ease-out hover:border-gold-500 hover:shadow-brand-sm';
    $folderOn = 'border-gold-500 bg-surface font-semibold shadow-brand-sm';
    $folderOff = 'border-border bg-surface';
@endphp
<div class="space-y-10">
    @if (count($folders) > 0)
        <nav aria-label="Folders">
            <h2 class="mb-3 font-sans text-xs font-semibold uppercase tracking-[0.2em] text-muted-foreground">
                Folders
            </h2>
            <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <li>
                    <a href="{{ $allHref }}" @if ($selected === '') aria-current="page" @endif @class([$folderLink, $selected === '' ? $folderOn : $folderOff])>
                        <span>All files</span>
                        <span class="text-xs text-muted-foreground">{{ $totalCount }}</span>
                    </a>
                </li>
                @foreach ($folders as $folder)
                    <li>
                        <a href="{{ $folder['href'] }}" @if ($selected === $folder['name']) aria-current="page" @endif @class([$folderLink, $selected === $folder['name'] ? $folderOn : $folderOff])>
                            <span class="truncate">{{ $folder['name'] }}</span>
                            <span class="text-xs text-muted-foreground">{{ $folder['count'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif

    @if (count($downloads) === 0)
        <x-site.empty-state title="No files found" description="No files match your search, department or folder." actionHref="/downloads" actionLabel="Show all files" />
    @else
        @foreach ($groups as $index => $group)
            <section aria-labelledby="folder-{{ $index }}">
                <h2 id="folder-{{ $index }}" class="mb-4 text-2xl font-bold text-brand-800 dark:text-foreground">
                    {{ $group['name'] }} <span class="font-sans text-base font-normal text-muted-foreground">({{ count($group['files']) }})</span>
                </h2>
                <ul class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($group['files'] as $file)
                        <x-site.download-card :file="$file" />
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
</div>
