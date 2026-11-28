@php
    use App\Admin\Ui;
    use App\Models\Page;

    $statusClass = [
        Page::PUBLISHED => 'bg-status-event-bg text-status-event-fg',
        Page::DRAFT => 'bg-secondary text-secondary-foreground',
    ];
    $columns = [
        ['title', 'Page'],
        ['status', 'Status'],
        ...($list->showDepartment ? [['department', 'Department']] : []),
        ['updated', 'Updated'],
    ];
@endphp
<x-layouts.app title="Pages" :breadcrumbs="[['title' => 'Dashboard', 'href' => '/dashboard'], ['title' => 'Pages']]">
    <div class="{{ Ui::WIDE_PAGE }}">
        <x-admin.page-header
            :scoped="true"
            title="Pages"
            description="Build pages from sections, and choose the home page and each department's page."
        >
            <x-admin.add-link href="/admin/pages/create">New page</x-admin.add-link>
        </x-admin.page-header>

        <x-admin.list-filter-bar :list="$list" placeholder="Search pages…" label="Search pages">
            <select name="status" aria-label="Filter by status" class="{{ Ui::SELECT }}">
                <option value="">All statuses</option>
                <option value="{{ Page::PUBLISHED }}" @selected($list->values['status'] === Page::PUBLISHED)>Published</option>
                <option value="{{ Page::DRAFT }}" @selected($list->values['status'] === Page::DRAFT)>Draft</option>
            </select>
        </x-admin.list-filter-bar>

        <div class="{{ Ui::CARD }} overflow-hidden">
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Pages table">
                <table class="w-full min-w-3xl border-collapse text-left">
                    <thead>
                        <tr class="border-b border-border bg-surface-alt">
                            @foreach ($columns as [$field, $label])
                                <x-admin.sortable-th :list="$list" :field="$field">{{ $label }}</x-admin.sortable-th>
                            @endforeach
                            <th scope="col" class="{{ Ui::TH }} text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border text-sm">
                        @foreach ($pages as $page)
                            @php
                                $role = $roles[$page->id] ?? null;
                                $published = $page->status === Page::PUBLISHED;
                            @endphp
                            <tr class="hover:bg-surface-alt">
                                <td class="px-4 py-3">
                                    <div class="min-w-0">
                                        <span class="flex items-center gap-2">
                                            <span class="block max-w-72 truncate font-semibold text-foreground" title="{{ $page->title }}">
                                                {{ $page->title }}
                                            </span>
                                            @if ($role)
                                                <span class="{{ Ui::PILL }} shrink-0 bg-file-archive-bg text-file-archive-fg">
                                                    <x-icon name="house" class="h-3 w-3" /> {{ $role }}
                                                </span>
                                            @endif
                                        </span>
                                        <span class="mt-0.5 block max-w-72 truncate text-xs text-muted-foreground" title="{{ $hrefs[$page->id] }}">
                                            {{ $hrefs[$page->id] }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="{{ Ui::PILL }} {{ $statusClass[$page->status] ?? '' }}">
                                        {{ $published ? 'Published' : 'Draft' }}
                                    </span>
                                </td>
                                @if ($list->showDepartment)
                                    <td class="px-4 py-3 text-muted-foreground">
                                        <span class="block max-w-40 truncate" title="{{ $page->department?->name ?? 'Main site' }}">
                                            {{ $page->department?->name ?? 'Main site' }}
                                        </span>
                                    </td>
                                @endif
                                <td class="px-4 py-3 whitespace-nowrap text-muted-foreground">{{ Ui::formatDate($page->updated_at) }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-2">
                                        <a
                                            href="{{ $published ? $hrefs[$page->id] : "/admin/pages/{$page->id}/preview" }}"
                                            class="{{ Ui::ICON_LINK }}"
                                            aria-label="{{ $published ? 'View' : 'Preview' }} page {{ $page->title }}"
                                            title="{{ $published ? 'View page' : 'Preview draft' }}"
                                        >
                                            <x-icon name="eye" class="h-4 w-4" />
                                        </a>
                                        <a
                                            href="/admin/pages/{{ $page->id }}/edit"
                                            class="{{ Ui::ICON_LINK }}"
                                            aria-label="Edit page {{ $page->title }}"
                                            title="Edit page"
                                        >
                                            <x-icon name="pencil" class="h-4 w-4" />
                                        </a>
                                        <x-admin.delete-row-button kind="page" :id="$page->id" :name="$page->title" />
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        @if ($pages->isEmpty())
                            <x-admin.empty-row
                                :colspan="count($columns) + 1"
                                noun="pages"
                                :filtered="$list->filtered"
                                createHref="/admin/pages/create"
                                createLabel="New page"
                            />
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
        <x-admin.list-pagination :list="$list" />
    </div>
    <x-island name="admin/shared/RowDeleteDialog" />
</x-layouts.app>
