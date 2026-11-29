<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminList;
use App\Admin\AdminPage;
use App\Admin\AdminScope;
use App\Admin\DepartmentAccess;
use App\Admin\FormValues;
use App\Carousel\Slides;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Page;
use App\Pages\PageRoles;
use App\Site\Pages;
use App\Site\Seo;
use App\Site\SiteNav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function index(Request $request)
    {
        ['actor' => $actor] = AdminPage::resolve($request);
        $scope = AdminScope::current($request);

        $filters = [
            'status' => AdminList::listFilter(
                fn (?string $raw) => in_array($raw, Page::STATUSES, true) ? $raw : null,
                fn (string $status) => fn (Builder $q) => $q->where('status', $status),
            ),
        ];

        $list = AdminList::runList([
            'url' => $request->getRequestUri(),
            'actor' => $actor,
            'scope' => $scope,
            'spec' => [
                'fields' => [
                    'title' => AdminList::sortColumn('title'),
                    'status' => AdminList::sortColumn('status'),
                    'department' => AdminList::sortBy(fn (string $dir) => fn (Builder $q) => $q->orderBy(
                        Department::query()->select('name')->whereColumn('departments.id', 'pages.department_id'),
                        $dir,
                    )),
                    'updated' => AdminList::sortColumn('updated_at', 'desc'),
                ],
                'defaultSort' => 'updated',
                'tiebreak' => AdminList::orderColumn('id', 'desc'),
                'search' => ['title', 'slug'],
            ],
            'filters' => $filters,
            'count' => fn ($where) => Page::query()->where($where)->count(),
            'fetch' => fn (array $args) => AdminList::apply(
                Page::query()
                    ->select(['id', 'title', 'slug', 'status', 'department_id', 'updated_at'])
                    ->with('department:id,name,slug'),
                $args,
            )->get(),
        ]);

        // Which listed Pages hold a role: the Home Page, and each Department's landing page.
        $homeId = PageRoles::homePageId();
        $landingIds = Department::query()->whereNotNull('landing_page_id')->pluck('landing_page_id')->all();

        return view('admin.pages.index', [
            'list' => $list,
            'pages' => $list->rows,
            'roles' => $list->rows->mapWithKeys(fn (Page $page) => [$page->id => match (true) {
                $page->id === $homeId => 'Home page',
                in_array($page->id, $landingIds, true) => 'Department page',
                default => null,
            }])->all(),
            'hrefs' => $list->rows->mapWithKeys(fn (Page $page) => [$page->id => SiteNav::pageHref($page->slug, $page->department?->slug)])->all(),
        ]);
    }

    public function create(Request $request)
    {
        ['actor' => $actor] = AdminPage::resolve($request);

        return view('admin.pages.create', ['departmentField' => DepartmentAccess::createDepartmentField($actor, $request)]);
    }

    public function edit(Request $request, string $id)
    {
        ['actor' => $actor, 'row' => $page] = AdminPage::resolve($request, [
            'load' => fn ($actor) => DepartmentAccess::loadScoped($actor, Page::class, AdminPage::parseId($id)),
        ]);

        return view('admin.pages.edit', [
            'page' => $page,
            'departmentField' => DepartmentAccess::departmentField($actor, $page->department_id),
            'values' => FormValues::page($page, PageRoles::roleOf($page)),
            // The Slides its carousel sections show, for the Slide designer in the carousel row (only those the actor may change).
            'slides' => Slides::pageDesignerSlides($page->department_id, DepartmentAccess::restrictedDepartmentId($actor)),
        ]);
    }

    /**
     * The saved Page as visitors would see it, whatever its status: the public page view under `/admin`, so it is
     * signed-in only, never cached and never indexed (App\Http\RequestPolicyRules).
     */
    public function preview(Request $request, string $id)
    {
        ['row' => $page] = AdminPage::resolve($request, [
            'load' => fn ($actor) => DepartmentAccess::loadScoped($actor, Page::class, AdminPage::parseId($id)),
        ]);
        $view = Pages::present($page);

        $site = Seo::siteUrl(Seo::context($request));
        $seo = Seo::withJsonLd(
            Seo::sitePageSeo($view['page'], $view['department'], $view['sections']),
            Seo::sectionsItemLists($view['sections'], $site),
        );

        return view('site.pages.show', [...$view, 'seo' => [...$seo, 'noindex' => true]]);
    }
}
