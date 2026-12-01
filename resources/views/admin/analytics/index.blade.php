<x-layouts.app title="Analytics" :breadcrumbs="[['title' => 'Dashboard', 'href' => '/dashboard'], ['title' => 'Analytics']]">
    <div class="{{ \App\Admin\Ui::WIDE_PAGE }}">
        <x-admin.page-header
            title="Analytics"
            :description="'Visitors to the public site, '.$scopeLabel.'.'"
            scoped
        />
        <x-island name="admin/analytics/AnalyticsDashboard" :props="$props" />
    </div>
</x-layouts.app>
