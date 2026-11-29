<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\DepartmentPages;
use App\Site\Seo;
use App\Support\RequestError;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    public function __invoke(Request $request, string $slug): View
    {
        $data = DepartmentPages::read($slug) ?? throw RequestError::notFound();
        $site = Seo::siteUrl(Seo::context($request));
        $seo = Seo::departmentPageSeo($data['department'], $data['members'], $data['image'], $site);
        if ($data['page'] !== null) {
            $seo = Seo::withPageSeo($seo, $data['page'], $data['sections']);
        }
        $seo = Seo::withJsonLd($seo, Seo::sectionsItemLists($data['sections'], $site));

        return view('site.pages.show', [...$data, 'seo' => $seo]);
    }
}
