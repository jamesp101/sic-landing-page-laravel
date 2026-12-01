<x-layouts.app title="AI writing" :breadcrumbs="[['title' => 'Dashboard', 'href' => '/dashboard'], ['title' => 'AI writing']]">
    <div class="{{ \App\Admin\Ui::FORM_PAGE }}">
        <x-admin.page-header
            title="AI writing"
            description="Let editors draft and rewrite rich content with an AI provider. The AI button appears in the editors once this is set up and switched on."
        />
        <x-island name="admin/ai/AiSettingsForm" :props="['values' => $values, 'providers' => $providers]" />
    </div>
</x-layouts.app>
