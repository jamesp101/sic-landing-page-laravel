<x-admin.editor-page
    title="Edit page"
    :description="'Make changes to “'.$page->title.'”.'"
    :section="['title' => 'Pages', 'href' => '/admin/pages']"
    crumb="Edit"
    bare
    island="admin/pages/PageEditor"
    :props="['departmentField' => $departmentField, 'page' => $values, 'slides' => $slides, 'options' => $options, 'ai' => \App\Ai\AiSettings::editorProps()]"
/>
