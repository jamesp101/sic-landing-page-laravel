{{-- The page editor's "View page" frame when the posted Page does not validate (App\Http\Controllers\Admin\PageController::livePreview): its first problem, in place of the page. --}}
<x-layouts.base :seo="['title' => 'This page cannot be shown yet', 'noindex' => true]" entry="site" body-class="bg-background font-sans text-foreground antialiased">
    <main id="main" class="reading-frame py-16">
        <x-site.empty-state title="This page cannot be shown yet." :description="$message" />
    </main>
</x-layouts.base>
