<x-admin.editor-page
    title="Edit page"
    :description="'Make changes to “'.$page->title.'”.'"
    :section="['title' => 'Pages', 'href' => '/admin/pages']"
    crumb="Edit"
    island="admin/pages/PageEditor"
    :props="['departmentField' => $departmentField, 'page' => $values, 'slides' => $slides]"
/>
