<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\Pages;
use App\Site\Seo;
use App\Support\RequestError;
use Illuminate\Contracts\View\View;

/** A Page at `/{slug}` (Main site) or `/departments/{department}/{slug}`. */
class PageController extends Controller
{
    public function show(string $slug): View
    {
        return $this->render(Pages::read(null, $slug));
    }

    public function department(string $department, string $slug): View
    {
        return $this->render(Pages::read($department, $slug));
    }

    private function render(?array $page): View
    {
        if ($page === null) {
            throw RequestError::notFound();
        }

        $site = Seo::siteUrl(Seo::context(request()));
        $seo = Seo::withJsonLd(
            Seo::sitePageSeo($page['page'], $page['department'], $page['sections']),
            Seo::sectionsItemLists($page['sections'], $site),
        );

        return view('site.pages.show', [...$page, 'seo' => $seo]);
    }
}
