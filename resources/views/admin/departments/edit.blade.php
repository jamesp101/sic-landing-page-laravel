<x-admin.editor-page
    :title="'Edit '.$department['name']"
    description="Update the department's description and logo. Its page is edited under Pages."
    :section="['title' => 'Departments', 'href' => '/admin/departments']"
    crumb="Edit"
    island="admin/departments/DepartmentForm"
    :props="['department' => $department]"
/>
