{{-- A Page (`App\Site\Pages::present()`), the home page (`HomePage::read()`) or a Department page
     (`DepartmentPages::read()`): `page` (null for a default layout), `department`, `sections`, `needsHeading`, `heading`, `layout`,
     plus `seo`. Each section arrives with its data (App\Site\PageSections); the partials only print. --}}
<x-layouts.public :seo="$seo" :layout="$layout">
    @if ($needsHeading)
        <h1 class="sr-only">{{ $heading }}</h1>
    @endif
    @foreach ($sections as $section)
        <x-dynamic-component :component="'site.sections.'.$section['type']" :section="$section" />
    @endforeach
</x-layouts.public>
