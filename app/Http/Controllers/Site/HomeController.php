<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\HomePage;
use App\Site\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $data = HomePage::read();
        $site = Seo::siteUrl(Seo::context($request));
        $seo = Seo::homePageSeo($site);
        if ($data['page'] !== null) {
            $seo = Seo::withPageSeo($seo, $data['page'], $data['sections']);
        }
        $seo = Seo::withJsonLd($seo, Seo::sectionsItemLists($data['sections'], $site));

        return view('site.pages.show', [...$data, 'seo' => $seo]);
    }
}
