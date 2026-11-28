<x-admin.editor-page
    title="New page"
    description="Give the page a title, then add its sections."
    :section="['title' => 'Pages', 'href' => '/admin/pages']"
    crumb="New"
    island="admin/pages/PageEditor"
    :props="['departmentField' => $departmentField]"
/>
