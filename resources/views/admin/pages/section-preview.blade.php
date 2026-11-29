{{-- One section of the Page editor's live preview (App\Site\SectionPreview): printed by its public partial. --}}
<x-dynamic-component :component="'site.sections.'.$section['type']" :section="$section" />
