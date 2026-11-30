{{-- Printed by the Banner Block (App\Content\Blocks\Types\BannerBlock, through App\Site\PageReads). Only prints. --}}
@props(['section'])
<x-site.page-banner :eyebrow="$section['eyebrow']" :title="$section['title']" :lead="$section['lead']" :level="$section['level']" />
