<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminPage;
use App\Admin\FormValues;
use App\Admin\LinkSuggestions;
use App\Http\Controllers\Controller;
use App\Site\SiteNav;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The Footer screen: the site's contact details and footer settings (`App\Site\SiteDetails`). Superadmins only. */
class FooterController extends Controller
{
    public function __invoke(Request $request): View
    {
        AdminPage::resolve($request, ['superAdmin' => true]);

        // The auto Departments menu is a header dropdown, not a footer link target.
        $suggestions = array_values(array_filter(
            LinkSuggestions::build(LinkSuggestions::departments()),
            fn (array $s): bool => $s['url'] !== SiteNav::DEPARTMENTS_MENU_URL,
        ));

        return view('admin.footer.index', [
            'values' => FormValues::footer(),
            'suggestions' => $suggestions,
        ]);
    }
}
