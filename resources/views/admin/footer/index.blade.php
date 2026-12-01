<x-layouts.app title="Footer" :breadcrumbs="[['title' => 'Dashboard', 'href' => '/dashboard'], ['title' => 'Footer']]">
    <div class="{{ \App\Admin\Ui::FORM_PAGE }}">
        <x-admin.page-header
            title="Footer"
            description="The contact details and links at the bottom of every public page. The contact details are also used in search results."
        />
        <x-island name="admin/footer/FooterForm" :props="['values' => $values, 'suggestions' => $suggestions]" />
    </div>
</x-layouts.app>
