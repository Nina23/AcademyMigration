<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use TypiCMS\Modules\Announcements\Models\Announcement;
use TypiCMS\Modules\Departments\Models\Department;

/**
 * The Export button of the admin lists (EXPORT_REVIEW.md). The requests are exactly what
 * resources/js/components/ItemList.vue (exportUrl) sends: sort, append and the search, no fields.
 */
class ExportTest extends TestCase
{
    private const LISTS = [
        'announcements' => ['/admin/announcements/export?sort=title_translated&append=thumb,category_title', ['Created at', 'Updated at', 'Published', 'Title', 'Summary', 'Body']],
        'banners' => ['/admin/banners/export?sort=title_translated&append=thumb', ['Created at', 'Updated at', 'Published', 'Title', 'Summary']],
        'biographies' => ['/admin/biographies/export?sort=title_translated&append=thumb', ['Created at', 'Updated at', 'Published', 'Title', 'Summary']],
        'categories' => ['/admin/categories/export?sort=title_translated&append=thumb', ['Created at', 'Updated at', 'Published', 'Title', 'Summary', 'Body']],
        'classschedules' => ['/admin/classschedules/export?sort=title_translated&append=department,formatted_year', ['Created at', 'Updated at', 'Published', 'Title', 'Summary', 'Body']],
        'departments' => ['/admin/departments/export?sort=title_translated&append=thumb', ['Created at', 'Updated at', 'Published', 'Title', 'Study programme']],
        'galleries' => ['/admin/galleries/export?sort=title_translated&append=thumb', ['Created at', 'Updated at', 'Published', 'Title', 'Summary']],
        'news' => ['/admin/news/export?sort=-date&append=thumb', ['Created at', 'Updated at', 'Published', 'Date', 'Title', 'Summary', 'Body']],
        'newsletters' => ['/admin/newsletters/export?sort=&append=thumb', ['Created at', 'Name', 'Email', 'Type']],
    ];

    public function test_every_export_button_downloads_a_spreadsheet()
    {
        $this->actingAs($this->createSuperUser());

        foreach (self::LISTS as $module => [$url, $headings]) {
            $response = $this->get($url)->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertMatchesRegularExpression('/^attachment; filename=".* '.$module.'\.xlsx"$/', $response->headers->get('content-disposition'), $module);
            $this->assertSame($headings, $this->rows($response)[0], $module);
        }

        // Users: unchanged (it never used the list's fields).
        $this->get('/admin/users/export?sort=first_name')->assertOk();
    }

    public function test_rows_are_in_the_list_language_with_its_search_and_sort()
    {
        $this->actingAs($this->createSuperUser());
        $this->createNews(['date' => '2026-01-10', 'title' => ['sr' => 'Зз прва', 'sr-latn' => 'Zz prva', 'en' => 'Zz first'], 'slug' => ['sr' => 'zz-1-cr', 'sr-latn' => 'zz-1', 'en' => 'zz-1-en']]);
        $this->createNews(['date' => '2026-01-20', 'title' => ['sr' => 'Зз друга', 'sr-latn' => 'Zz druga', 'en' => 'Zz second'], 'slug' => ['sr' => 'zz-2-cr', 'sr-latn' => 'zz-2', 'en' => 'zz-2-en']]);
        $this->createNews();   // not matched by the search

        // The list's language buttons keep the language in the session (/admin/_locale/en).
        $titles = fn (string $sort) => array_column(array_slice($this->rows(
            $this->withSession(['locale' => 'en'])->get("/admin/news/export?sort=$sort&append=thumb&filter[title]=Zz")->assertOk()
        ), 1), 4);

        $this->assertSame(['Zz second', 'Zz first'], $titles('-date'));
        $this->assertSame(['Zz first', 'Zz second'], $titles('date'));

        $row = $this->rows($this->withSession(['locale' => 'sr-latn'])->get('/admin/news/export?sort=-date&append=thumb&filter[title]=Zz'))[1];
        $this->assertSame(['1', 'Zz druga', 'Kratak opis', '<p>Tijelo</p>'], [(string) $row[2], $row[4], $row[5], $row[6]]);
    }

    public function test_the_columns_the_lists_can_sort_by_can_be_exported()
    {
        $this->actingAs($this->createSuperUser());

        // Announcements: "Created at" (§21).
        foreach (['2026-02-02', '2026-02-01'] as $i => $createdAt) {
            $announcement = Announcement::create([
                'title' => ['sr' => "Zz објава $i", 'sr-latn' => "Zz objava $i", 'en' => "Zz notice $i"],
                'slug' => ['sr' => "zz-o-$i-cr", 'sr-latn' => "zz-o-$i", 'en' => "zz-o-$i-en"],
                'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
                'highlight' => ['sr' => '0', 'sr-latn' => '0', 'en' => '0'],
                'summary' => ['sr' => '', 'sr-latn' => '', 'en' => ''], 'body' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
                'program' => '[]', 'year' => 1, 'date' => '2026-02-01 10:00:00', 'expiry' => '2026-12-31 10:00:00',
            ]);
            $announcement->forceFill(['created_at' => "$createdAt 10:00:00"])->save();
        }
        $announcements = fn (string $sort) => array_column(array_slice($this->rows(
            $this->withSession(['locale' => 'en'])->get("/admin/announcements/export?sort=$sort&filter[title]=Zz")->assertOk()
        ), 1), 3);
        $this->assertSame(['Zz notice 1', 'Zz notice 0'], $announcements('created_at'));
        $this->assertSame(['Zz notice 0', 'Zz notice 1'], $announcements('-created_at'));

        // Departments: "Study programme" (§22), the category title in the list language.
        foreach (['B' => 'Zz dept one', 'A' => 'Zz dept two'] as $category => $title) {
            Department::create([
                'category_id' => DB::table('categories')->insertGetId([
                    'status' => '{"sr":"1","sr-latn":"1","en":"1"}', 'summary' => '{}', 'body' => '{}', 'connection' => 2,
                    'title' => json_encode(['sr' => "$category програм", 'sr-latn' => "$category program", 'en' => "$category programme"]),
                    'slug' => json_encode(['sr' => 'zz-'.uniqid(), 'sr-latn' => 'zz-'.uniqid(), 'en' => 'zz-'.uniqid()]),
                    'created_at' => now(), 'updated_at' => now(),
                ]),
                'title' => ['sr' => $title, 'sr-latn' => $title, 'en' => $title],
                'slug' => ['sr' => 'zz-'.uniqid(), 'sr-latn' => 'zz-'.uniqid(), 'en' => 'zz-'.uniqid()],
                'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
            ]);
        }
        $departments = fn (string $sort) => array_map(fn ($row) => [$row[3], $row[4]], array_slice($this->rows(
            $this->withSession(['locale' => 'sr-latn'])->get("/admin/departments/export?sort=$sort&filter[title]=Zz")->assertOk()
        ), 1));
        $this->assertSame([['Zz dept two', 'A program'], ['Zz dept one', 'B program']], $departments('category_title'));
        $this->assertSame([['Zz dept one', 'B program'], ['Zz dept two', 'A program']], $departments('-category_title'));
    }

    public function test_newsletters_export_the_subscribers()
    {
        $this->actingAs($this->createSuperUser());
        DB::table('newsletters')->insert(['name' => 'Zz Subscriber', 'email' => 'zz-subscriber@example.test', 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $rows = $this->rows($this->get('/admin/newsletters/export?sort=&append=thumb')->assertOk());

        $this->assertContains(['Zz Subscriber', 'zz-subscriber@example.test', '1'], array_map(fn ($row) => [$row[1], $row[2], (string) $row[3]], array_slice($rows, 1)));
    }

    public function test_export_needs_the_read_permission_of_the_list()
    {
        $this->actingAs($this->createUserWithPermissions(['see dashboard']))->get('/admin/news/export?sort=-date')->assertForbidden();
        $this->actingAs($this->createUserWithPermissions(['see dashboard', 'read news']))->get('/admin/news/export?sort=-date')->assertOk();
    }

    private function rows($response): array
    {
        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
    }
}
