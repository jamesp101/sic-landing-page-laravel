<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminList;
use App\Admin\AdminPage;
use App\Admin\AdminScope;
use App\Admin\DepartmentAccess;
use App\Admin\FormValues;
use App\Carousel\Slides;
use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Limits;
use App\Content\Content;
use App\Content\ContentField;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\DownloadDirectory;
use App\Models\Page;
use App\Models\User;
use App\Pages\PageRoles;
use App\Pages\RootPages;
use App\Site\Pages;
use App\Site\Seo;
use App\Site\SiteNav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PageController extends Controller
{
    public function index(Request $request)
    {
        ['actor' => $actor] = AdminPage::resolve($request);
        // Every scope keeps its root page: a missing one is created before the list is read.
        RootPages::ensure();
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
            'roots' => self::rootPages($actor, $scope, $homeId),
        ]);
    }

    /**
     * The root pages the actor sees in the Admin scope ({@see RootPages}): the Home Page first, then each Department's
     * page by Department name. Each row: id, title, address, Department name (null = Main site), role label, status.
     *
     * @param  array{kind: string, id?: int}  $scope
     * @return list<array{id: int, title: string, href: string, department: ?string, role: string, published: bool}>
     */
    private static function rootPages(User $actor, array $scope, ?int $homeId): array
    {
        $pages = Page::query()
            ->whereIn('id', RootPages::ids())
            ->where(AdminScope::departmentWhere($actor, $scope))
            ->with('department:id,name,slug')
            ->get(['id', 'title', 'slug', 'status', 'department_id'])
            ->sortBy(fn (Page $page) => $page->id === $homeId ? '' : '1'.($page->department?->name ?? ''))
            ->values();

        return $pages->map(fn (Page $page): array => [
            'id' => $page->id,
            'title' => $page->title,
            // A root page holds its role: `/` or the Department's own address.
            'href' => Pages::address($page->id, $page->slug, $page->department?->slug, $page->id, $homeId),
            'department' => $page->department?->name,
            'role' => $page->id === $homeId ? 'Home page' : 'Department page',
            'published' => $page->status === Page::PUBLISHED,
        ])->all();
    }

    public function create(Request $request)
    {
        ['actor' => $actor] = AdminPage::resolve($request);

        $departmentField = DepartmentAccess::createDepartmentField($actor, $request);

        return view('admin.pages.create', [
            'departmentField' => $departmentField,
            'options' => self::editorOptions($actor, $departmentField['value']),
        ]);
    }

    public function edit(Request $request, string $id)
    {
        ['actor' => $actor, 'row' => $page] = AdminPage::resolve($request, [
            'load' => fn ($actor) => DepartmentAccess::loadScoped($actor, Page::class, AdminPage::parseId($id)),
        ]);

        return view('admin.pages.edit', [
            'page' => $page,
            // A root page stays in its scope: its Department field is locked.
            'departmentField' => [
                ...DepartmentAccess::departmentField($actor, $page->department_id),
                ...(RootPages::isRoot($page) ? ['locked' => true] : []),
            ],
            'values' => FormValues::page($page, PageRoles::roleOf($page)),
            // The Slides of the Page's scope, for the Slide designer of its Carousel Block (only those the actor may change).
            'slides' => Slides::pageDesignerSlides($page->department_id, DepartmentAccess::restrictedDepartmentId($actor)),
            'options' => self::editorOptions($actor, $page->department_id),
        ]);
    }

    /**
     * What the data Blocks' Inspector panels offer (`page-options.ts`): every Department in the site's order (the
     * Department cards Block may show any of them), and the Download Directories of the Page's own scope (a Download
     * list shows only those), among the ones the actor sees. Other scopes' directories never reach the screen: after a
     * Department change the panel asks for a save first.
     *
     * @return array{departments: list<array{id: int, name: string}>, directories: list<array{id: int, name: string, departmentId: ?int}>, directoriesDepartmentId: ?int}
     */
    private static function editorOptions(User $actor, ?int $departmentId): array
    {
        return [
            'departments' => Department::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Department $d): array => ['id' => (int) $d->id, 'name' => $d->name])->all(),
            'directories' => DownloadDirectory::query()
                ->where(AdminScope::departmentWhere($actor, ['kind' => 'all'], ['includeGeneral' => true]))
                ->where(fn ($query) => $departmentId === null
                    ? $query->whereNull('department_id')
                    : $query->where('department_id', $departmentId))
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'department_id'])
                ->map(fn (DownloadDirectory $d): array => ['id' => (int) $d->id, 'name' => $d->name, 'departmentId' => $d->department_id])->all(),
            'directoriesDepartmentId' => $departmentId,
        ];
    }

    /**
     * The Page as the editor holds it, unsaved, as visitors would see it: the page editor's "View page" frame posts
     * its fields and document here. Scope and Department are decided as `pages.save` decides them (an `id` must be the
     * actor's Page; a Department user always views their own Department). Nothing is stored. Only this route may be
     * framed, by this site only (`App\Http\RequestPolicyRules::SELF_FRAMED`); it is signed-in, never cached and never
     * indexed. A document that does not validate prints its first problem instead of the page.
     */
    public function livePreview(Request $request)
    {
        ['actor' => $actor] = AdminPage::resolve($request);
        $validator = Validator::make($request->all(), [
            'id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'departmentId' => DepartmentAccess::departmentIdRules(),
            'seoTitle' => ['nullable', 'string', 'max:255'],
            'seoDescription' => ['nullable', 'string', 'max:500'],
            'content' => ['nullable', 'string', 'max:'.Limits::DOCUMENT_CHARS, ...ContentField::rules(false, DocumentContext::Page)],
        ]);
        $id = AdminPage::parseId(is_scalar($request->input('id')) ? (string) $request->input('id') : null);
        // A new Page is shown with id 0, which no stored Page has: it holds no role, and its address is its slug's.
        $page = $id !== null
            ? DepartmentAccess::loadScoped($actor, Page::class, $id)
            : (new Page)->forceFill(['id' => 0, 'status' => Page::DRAFT]);
        if ($validator->fails()) {
            return response()->view('admin.pages.live-preview-error', ['message' => $validator->errors()->first()], 422);
        }
        $input = $validator->validated();
        $departmentId = DepartmentAccess::resolveWriteDepartment($actor, $input['departmentId'] ?? null);
        $stored = Content::forStorage($input['content'] ?? '', DocumentContext::Page);
        // Filled on the loaded model, never saved: the image and status stay as stored.
        $page->forceFill([
            'title' => trim((string) ($input['title'] ?? '')) !== '' ? trim((string) $input['title']) : 'Untitled page',
            'slug' => (string) ($input['slug'] ?? $page->slug ?? ''),
            'department_id' => $departmentId,
            'seo_title' => $input['seoTitle'] ?? null,
            'seo_description' => $input['seoDescription'] ?? null,
            'content' => $stored->value === '' ? null : $stored->value,
            'search_text' => $stored->searchText,
        ]);
        $view = Pages::present($page);

        $site = Seo::siteUrl(Seo::context($request));
        $seo = Seo::withJsonLd(
            Seo::sitePageSeo($view['page'], $view['department']),
            Seo::pageItemLists($view, $site),
        );

        return view('site.pages.show', [...$view, 'seo' => [...$seo, 'noindex' => true]]);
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
            Seo::sitePageSeo($view['page'], $view['department']),
            Seo::pageItemLists($view, $site),
        );

        return view('site.pages.show', [...$view, 'seo' => [...$seo, 'noindex' => true]]);
    }
}
