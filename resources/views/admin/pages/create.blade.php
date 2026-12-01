<x-admin.editor-page
    title="New page"
    description="Give the page a title, then add its content."
    :section="['title' => 'Pages', 'href' => '/admin/pages']"
    crumb="New"
    bare
    island="admin/pages/PageEditor"
    :props="['departmentField' => $departmentField, 'options' => $options, 'ai' => \App\Ai\AiSettings::editorProps()]"
/>
