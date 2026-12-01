<?php

namespace Database\Seeders;

use App\Admin\Slug;
use App\Content\Blocks\DocumentContext;
use App\Content\Blocks\Registry;
use App\Content\Content;
use App\Models\Department;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Pages\LandingPages;
use App\Pages\PageRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A full-size demo site for audits and load checks (`php artisan db:seed --class=AuditContentSeeder`, after the demo
 * seed): 15 Departments, each with its landing Page and 20 Posts, 150 Main site Posts and 20 more Pages, all holding
 * complex Block documents (sections, columns, cards, stats, tables, accordions, callouts, quotes, events and data
 * Blocks). Deterministic: the same database gives the same content. Every document is stored through
 * `Content::forStorage`, so it passes the editor's own validation. It tops up what exists, so running it twice adds
 * nothing.
 */
final class AuditContentSeeder extends Seeder
{
    public const DEPARTMENTS = 15;

    public const POSTS_PER_DEPARTMENT = 20;

    public const MAIN_POSTS = 150;

    public const EXTRA_PAGES = 20;

    /** Departments added after the demo's own, in this order, until there are DEPARTMENTS. */
    private const MORE_DEPARTMENTS = [
        ['College of Nursing', 'nursing', 'Compassionate, evidence-based care taught in our skills laboratory and partner hospitals across Bukidnon.'],
        ['College of Engineering', 'engineering', 'Civil, electrical and mechanical engineering grounded in design projects that serve Mindanao communities.'],
        ['College of Arts and Sciences', 'arts-sciences', 'Psychology, communication, biology and mathematics in a liberal arts tradition of inquiry and service.'],
        ['College of Criminal Justice', 'criminology', 'Criminology and public safety programs that pair field training with ethics and human rights.'],
        ['College of Hospitality Management', 'hospitality', 'Hotel, restaurant and tourism management with a working training hotel and industry internships.'],
        ['College of Accountancy', 'accountancy', 'A board-focused accountancy program with review classes, mentoring and audit practicums.'],
        ['College of Agriculture', 'agriculture', 'Sustainable farming, agribusiness and food technology on our demonstration farm in Impalambong.'],
        ['Graduate School', 'graduate-school', 'Master\'s and doctoral programs in education and management for working professionals.'],
        ['Senior High School', 'senior-high', 'Academic and technical-vocational strands that prepare learners for college and careers.'],
        ['Junior High School', 'junior-high', 'Grades 7 to 10 with a values-centred curriculum, clubs and a strong reading program.'],
        ['Elementary School', 'elementary', 'Kinder to Grade 6 in small classes, with music, sports and Christian formation.'],
        ['School of Music and the Arts', 'music-arts', 'Choir, band, theatre and visual arts, with recitals and exhibits throughout the year.'],
        ['Institute of Theology', 'theology', 'Religious education and pastoral studies rooted in the Jesuit tradition of the college\'s founding.'],
    ];

    private const TOPICS = [
        'enrolment', 'scholarship', 'research', 'outreach', 'sports', 'board exam', 'library', 'retreat', 'internship',
        'alumni', 'laboratory', 'festival', 'seminar', 'graduation', 'orientation', 'accreditation', 'competition',
    ];

    private const VERBS = ['opens', 'celebrates', 'announces', 'welcomes', 'launches', 'hosts', 'honours', 'completes', 'expands', 'marks'];

    private const SENTENCES = [
        'Students, parents and faculty gathered on the main campus for a morning of talks, exhibits and campus tours.',
        'The program builds on **seven decades of service** to the people of Bukidnon and the wider Mindanao region.',
        'Applicants can submit their requirements at the Registrar\'s Office or through the [online enrolment form](/contact).',
        'Faculty members shared results from the past semester and outlined the priorities for the coming school year.',
        'The college thanks its partner institutions, alumni and benefactors for their continued support.',
        'Sessions run from **8:00 AM to 4:00 PM** at the Fr. Joseph Reith Hall; walk-ins are welcome.',
        'Learners worked in teams to design solutions for real problems raised by barangay partners.',
        'A shuttle leaves the Malaybalay City terminal every hour for guests attending the event.',
        'Scholarship slots are limited, so qualified students are encouraged to apply *before the deadline*.',
        'The new facilities were blessed in a short ceremony led by the college chaplain.',
        'Results will be posted on this site and on the official Facebook page of San Isidro College.',
        'More details are available in the [Downloads](/downloads) section, including forms and schedules.',
    ];

    private int $seq = 0;

    public function run(): void
    {
        mt_srand(1949);
        $author = User::query()->orderBy('id')->firstOrFail();

        DB::transaction(function () use ($author): void {
            $departments = $this->departments();
            foreach ($departments as $index => $department) {
                $this->posts($author, $department, self::POSTS_PER_DEPARTMENT, $index);
            }
            $this->posts($author, null, self::MAIN_POSTS, 99);
            $this->pages($departments);
        });

        $this->command?->info(sprintf(
            'Audit content: %d departments, %d posts (%d Main site), %d pages.',
            Department::query()->count(), Post::query()->count(), Post::query()->whereNull('department_id')->count(), Page::query()->count(),
        ));
    }

    /** @return list<Department> */
    private function departments(): array
    {
        foreach (self::MORE_DEPARTMENTS as [$name, $slug, $description]) {
            if (Department::query()->count() >= self::DEPARTMENTS) {
                break;
            }
            if (Department::query()->where('slug', $slug)->exists()) {
                continue;
            }
            $department = Department::query()->create(['name' => $name, 'slug' => $slug, 'description' => $description]);
            LandingPages::create($department);
        }

        return Department::query()->orderBy('id')->limit(self::DEPARTMENTS)->get()->all();
    }

    /** Tops the scope up to `$target` Posts: articles, events and announcements with complex bodies. */
    private function posts(User $author, ?Department $department, int $target, int $offset): void
    {
        $have = Post::query()->where('department_id', $department?->id)->count();
        $scope = $department?->name ?? 'San Isidro College';
        for ($i = $have; $i < $target; $i++) {
            $type = ['article', 'article', 'event', 'announcement'][$i % 4];
            $topic = self::TOPICS[($i + $offset) % count(self::TOPICS)];
            $title = sprintf('%s %s %s program %d', $department?->name ?? 'SIC', self::VERBS[($i * 3 + $offset) % count(self::VERBS)], $topic, $i + 1);
            $created = Carbon::now()->subHours(($i * 37 + $offset * 11) % (24 * 300));
            $start = $type === 'event' ? Carbon::now('Asia/Manila')->startOfDay()->addDays(($i % 2 === 0 ? 1 : -1) * (3 + $i % 40))->addHours(9)->utc() : null;
            $content = $this->postDocument($scope, $topic, $type, $start);
            $stored = Content::forStorage($content);
            if ($stored->value === '') {
                throw new RuntimeException("Generated post body did not validate: {$title}");
            }
            $post = new Post([
                'title' => $title,
                'slug' => Slug::slugify(($department?->slug ?? 'sic').'-'.$title),
                'content' => $stored->value,
                'search_text' => $stored->searchText,
                'type' => $type,
                'start_date' => $start,
                'end_date' => $start?->copy()->addHours(3),
                'department_id' => $department?->id,
                'user_id' => $author->id,
                'is_featured' => $i % 9 === 0,
            ]);
            $post->created_at = $created;
            $post->updated_at = $created;
            $post->save();
        }
    }

    /** @param  list<Department>  $departments */
    private function pages(array $departments): void
    {
        $main = ['About the College', 'Our History', 'Admissions', 'Scholarships and Grants', 'Tuition and Fees', 'Campus Life',
            'Research and Extension', 'Alumni Relations', 'Careers at SIC', 'Data Privacy Notice', 'Student Services', 'Library'];
        $plans = [];
        foreach ($main as $title) {
            $plans[] = [$title, null];
        }
        foreach (['Programs Offered', 'Faculty and Staff', 'Facilities', 'Student Organizations'] as $n => $title) {
            foreach ([$departments[$n] ?? null, $departments[$n + 4] ?? null] as $department) {
                if ($department !== null) {
                    $plans[] = [$title, $department];
                }
            }
        }
        $made = Page::query()->whereNotIn('id', array_filter([PageRoles::homePageId(), ...Department::query()->pluck('landing_page_id')->all()]))->count();
        foreach (array_slice($plans, 0, max(0, self::EXTRA_PAGES - $made)) as [$title, $department]) {
            $slug = Slug::slugify($title);
            if (Page::query()->where('department_id', $department?->id)->where('slug', $slug)->exists()) {
                continue;
            }
            $stored = Content::forStorage($this->pageDocument($title, $department), DocumentContext::Page);
            if ($stored->value === '') {
                $issues = Content::checkContent($this->pageDocument($title, $department), DocumentContext::Page);
                throw new RuntimeException("Generated page document did not validate: {$title}: ".json_encode($issues));
            }
            Page::query()->create([
                'title' => $title,
                'slug' => $slug,
                'status' => Page::PUBLISHED,
                'department_id' => $department?->id,
                'seo_description' => "{$title} at ".($department?->name ?? 'San Isidro College').' in Malaybalay City, Bukidnon.',
                'content' => $stored->value,
                'search_text' => $stored->searchText,
            ]);
        }
    }

    private function postDocument(string $scope, string $topic, string $type, ?Carbon $start): string
    {
        $blocks = [
            $this->block('paragraph', ['text' => $this->sentences(3), 'size' => 'lg']),
            $this->block('heading', ['text' => ucfirst($topic).' at a glance', 'level' => 2]),
            $this->block('paragraph', ['text' => $this->sentences(4)]),
            $this->block('list', ['items' => array_map(fn () => $this->sentences(1), range(1, 4))]),
            $this->block('stats', ['items' => [
                ['value' => (string) mt_rand(40, 900).'+', 'label' => 'Participants', 'hint' => ''],
                ['value' => mt_rand(70, 99).'%', 'label' => 'Satisfaction', 'hint' => 'Exit survey'],
                ['value' => (string) mt_rand(3, 30), 'label' => 'Partner schools', 'hint' => ''],
            ]]),
            $this->block('quote', ['text' => $this->sentences(2), 'cite' => 'Office of the President, '.$scope]),
        ];
        if ($type === 'event' && $start !== null) {
            $local = $start->copy()->setTimezone('Asia/Manila');
            $blocks[] = $this->block('event', [
                'title' => ucfirst($topic).' day', 'start' => $local->format('Y-m-d\TH:i'), 'end' => $local->copy()->addHours(3)->format('Y-m-d\TH:i'),
                'location' => 'Fr. Joseph Reith Hall, Impalambong', 'note' => $this->sentences(1),
            ]);
        }
        $blocks[] = $this->block('heading', ['text' => 'Schedule', 'level' => 3]);
        $blocks[] = $this->block('table', ['header' => true, 'caption' => 'Programme', 'rows' => [
            ['Time', 'Activity', 'Venue'],
            ['8:00 AM', 'Registration', 'Main lobby'],
            ['9:00 AM', 'Opening program', 'Gymnasium'],
            ['1:00 PM', ucfirst($topic).' sessions', 'Rooms 201–210'],
            ['4:00 PM', 'Closing', 'Gymnasium'],
        ]]);
        $blocks[] = $this->block('callout', ['tone' => ['info', 'success', 'warning'][mt_rand(0, 2)], 'title' => 'Good to know', 'text' => $this->sentences(2)]);
        $blocks[] = $this->block('accordion', ['items' => array_map(fn (int $n) => [
            'title' => ['Who can join?', 'Is there a fee?', 'What should I bring?', 'Where do I ask questions?'][$n],
            'body' => $this->sentences(2),
        ], range(0, 3))]);
        $blocks[] = $this->block('paragraph', ['text' => $this->sentences(3)]);

        return $this->document($blocks);
    }

    private function pageDocument(string $title, ?Department $department): string
    {
        $scope = $department?->name ?? 'San Isidro College';
        $card = fn (string $heading) => $this->block('card', [
            'title' => $heading, 'body' => $this->sentences(2), 'linkLabel' => 'Learn more', 'linkHref' => '/contact',
        ]);
        $blocks = [
            $this->block('banner', ['eyebrow' => $scope, 'title' => $title, 'lead' => $this->sentences(1)]),
            $this->block('section', ['background' => 'none', 'padding' => 'md'], [
                $this->block('heading', ['text' => 'Overview', 'level' => 2]),
                $this->block('paragraph', ['text' => $this->sentences(4), 'size' => 'lg']),
                $this->block('columns', ['count' => 3, 'ratio' => 'equal', 'gap' => 'md'], [
                    $this->block('row', ['direction' => 'column'], [$card('Our mission')]),
                    $this->block('row', ['direction' => 'column'], [$card('What we offer')]),
                    $this->block('row', ['direction' => 'column'], [$card('How to apply')]),
                ]),
            ]),
            $this->block('section', ['background' => 'alt', 'padding' => 'lg'], [
                $this->block('heading', ['text' => 'By the numbers', 'level' => 2, 'align' => 'center']),
                $this->block('stats', ['items' => [
                    ['value' => '1949', 'label' => 'Founded', 'hint' => ''],
                    ['value' => (string) mt_rand(1500, 4000), 'label' => 'Students', 'hint' => 'This school year'],
                    ['value' => (string) mt_rand(80, 220), 'label' => 'Faculty', 'hint' => ''],
                    ['value' => mt_rand(85, 99).'%', 'label' => 'Board passing rate', 'hint' => 'Latest exam'],
                ]]),
            ]),
            $this->block('section', ['background' => 'none', 'padding' => 'md'], [
                $this->block('heading', ['text' => 'Details', 'level' => 2]),
                $this->block('table', ['header' => true, 'caption' => $title, 'rows' => [
                    ['Item', 'Description', 'Office'],
                    ['Requirements', 'Form 138, birth certificate, two ID photos', 'Registrar'],
                    ['Schedule', 'Monday to Friday, 8:00 AM to 5:00 PM', 'Admissions'],
                    ['Assistance', 'Scholarships, grants and payment plans', 'Finance'],
                ]]),
                $this->block('callout', ['tone' => 'info', 'title' => 'Need help?', 'text' => $this->sentences(1)]),
                $this->block('heading', ['text' => 'Frequently asked questions', 'level' => 2]),
                $this->block('accordion', ['items' => array_map(fn (int $n) => [
                    'title' => ['When does enrolment open?', 'Are there scholarships?', 'Can I visit the campus?', 'How do I contact the office?', 'Is there a dormitory?'][$n],
                    'body' => $this->sentences(2),
                ], range(0, 4))]),
                $this->block('quote', ['text' => $this->sentences(2), 'cite' => $scope]),
                $this->block('button', ['label' => 'Contact us', 'href' => '/contact', 'variant' => 'primary']),
            ]),
            $this->block('post-list', ['heading' => 'Latest from '.$scope, 'limit' => 6]),
        ];
        if ($department === null && in_array($title, ['Admissions', 'Student Services'], true)) {
            $blocks[] = $this->block('download-list', ['heading' => 'Forms and guides', 'limit' => 6]);
        }
        if ($department === null && $title === 'About the College') {
            $blocks[] = $this->block('department-cards', ['heading' => 'Our schools']);
        }

        return $this->document($blocks);
    }

    /**
     * A Block of `$type` with its defaults overridden by `$props`.
     *
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function block(string $type, array $props = [], array $children = []): array
    {
        $defaults = Registry::get($type)->defaults();

        return [
            'id' => 'a'.(++$this->seq),
            'type' => $type,
            'props' => (object) array_merge($defaults, array_intersect_key($props, $defaults)),
            ...(Registry::isContainerType($type) ? ['children' => $children] : []),
        ];
    }

    /** @param  list<array<string, mixed>>  $blocks */
    private function document(array $blocks): string
    {
        return json_encode(['type' => 'sic-blocks', 'version' => 1, 'blocks' => $blocks], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function sentences(int $count): string
    {
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = self::SENTENCES[mt_rand(0, count(self::SENTENCES) - 1)];
        }

        return implode(' ', $out);
    }
}
