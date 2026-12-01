{{-- A Page (`App\Site\Pages::present()`), the home page (`HomePage::read()`) or a Department page
     (`DepartmentPages::read()`): `page` (null for a default layout), `department`, `document` (its rendered document,
     App\Site\PageDocument), `needsHeading`, `heading`, `layout`, plus `seo`. The data Blocks arrive with their data;
     the partials only print. --}}
<x-layouts.public :seo="$seo" :layout="$layout">
    @if ($needsHeading)
        <h1 class="sr-only">{{ $heading }}</h1>
    @endif
    <x-site.page-document :document="$document" />
</x-layouts.public>
