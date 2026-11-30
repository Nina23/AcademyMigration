<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use TypiCMS\Modules\Departments\Models\Department;

/**
 * Departments admin: the "Study programme" column of the list (the department's category)
 * and the label of the category field in the form. Only in this module.
 */
class DepartmentsAdminTest extends TestCase
{
    private const MARK = 'Zz-dept-test';

    private const LABELS = ['sr' => 'Студијски програм', 'sr-latn' => 'Studijski program', 'en' => 'Study programme'];

    public function test_list_has_the_category_in_the_list_language()
    {
        $category = $this->createCategory();
        $this->createDepartment('A', $category);
        $this->createDepartment('B');
        $headers = $this->apiHeaders($this->createSuperUser());

        foreach (['sr' => 'Програм тест', 'sr-latn' => 'Program test', 'en' => 'Programme test'] as $locale => $title) {
            $rows = collect($this->getJson($this->listUrl('title_translated', $locale), $headers)->assertOk()->json('data'))
                ->keyBy('title_translated');

            $this->assertSame($title, $rows[self::MARK.' A '.$locale]['category_title']);
            $this->assertNull($rows[self::MARK.' B '.$locale]['category_title']);   // shown as an empty cell
        }
    }

    public function test_categories_are_selected_with_the_departments_in_one_query()
    {
        foreach (range(1, 5) as $i) {
            $this->createDepartment("N$i", $this->createCategory());
        }
        $headers = $this->apiHeaders($this->createSuperUser());

        DB::enableQueryLog();
        $rows = $this->getJson($this->listUrl('title_translated', 'en'), $headers)->assertOk()->json('data');
        $categoryQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'categories'));

        $this->assertCount(5, $rows);
        $this->assertCount(1, $categoryQueries);
        $this->assertStringContainsString('departments', $categoryQueries->first()['query']);
    }

    public function test_sorting_by_study_programme_in_both_directions()
    {
        $this->createDepartment('One', $this->createCategory('B'));
        $this->createDepartment('Two', $this->createCategory('C'));
        $this->createDepartment('Three', $this->createCategory('A'));
        $headers = $this->apiHeaders($this->createSuperUser());

        $titles = fn (string $sort) => array_map(
            fn ($row) => str_replace([self::MARK.' ', ' en'], '', $row['title_translated']),
            $this->getJson($this->listUrl($sort, 'en'), $headers)->assertOk()->json('data')
        );

        $this->assertSame(['Three', 'One', 'Two'], $titles('category_title'));
        $this->assertSame(['Two', 'One', 'Three'], $titles('-category_title'));
    }

    public function test_the_list_without_the_column_is_unchanged()
    {
        $this->createDepartment('A', $this->createCategory());

        $url = '/api/departments?'.http_build_query([
            'sort' => 'title_translated', 'fields' => ['departments' => 'id,status,title'], 'append' => 'thumb',
            'locale' => 'sr', 'filter' => ['title' => self::MARK],
        ]);
        $row = $this->getJson($url, $this->apiHeaders($this->createSuperUser()))->assertOk()->json('data.0');

        $this->assertSame(['id', 'status_translated', 'title_translated', 'thumb'], array_keys($row));
    }

    public function test_list_header_and_form_label_in_each_admin_language()
    {
        $department = $this->createDepartment('A', $this->createCategory());

        foreach (self::LABELS as $locale => $label) {
            $admin = $this->createSuperUser(['locale' => $locale]);

            $this->actingAs($admin)->get('/admin/departments')->assertOk()
                ->assertSee('<item-list-column-header name="category_title" sortable :sort-array="sortArray" label="'.e($label).'">', false);

            foreach (['/admin/departments/create', "/admin/departments/{$department->id}/edit"] as $url) {
                $this->actingAs($admin)->get($url)->assertOk()
                    ->assertSee('<label for="category_id">'.e($label).'</label><select name="category_id"', false);
            }

            // Elsewhere the category field keeps its label.
            $this->actingAs($admin)->get('/admin/news/create')->assertOk()
                ->assertSee('<label for="category_id">'.e(__('Categories', [], $locale)).'</label>', false)
                ->assertDontSee(e($label));
        }
    }

    public function test_the_form_saves_the_category_as_before()
    {
        $department = $this->createDepartment('A', $this->createCategory());
        $other = $this->createCategory('Other');

        $this->actingAs($this->createSuperUser())->put("/admin/departments/{$department->id}", [
            'title' => $department->getTranslations('title'),
            'slug' => $department->getTranslations('slug'),
            'status' => $department->getTranslations('status'),
            'category_id' => $other,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($other, (int) $department->fresh()->category_id);
    }

    private function listUrl(string $sort, string $locale): string
    {
        // The query string ItemList.vue sends for this list.
        return '/api/departments?'.http_build_query([
            'sort' => $sort,
            'fields' => ['departments' => 'id,status,title,category_title'],
            'append' => 'thumb',
            'locale' => $locale,
            'page' => 1,
            'per_page' => 50,
            'filter' => ['title' => self::MARK],
        ]);
    }

    private function createDepartment(string $name, ?int $categoryId = null): Department
    {
        return Department::create([
            'category_id' => $categoryId,
            'title' => ['sr' => self::MARK." $name sr", 'sr-latn' => self::MARK." $name sr-latn", 'en' => self::MARK." $name en"],
            'slug' => ['sr' => 'zz-'.uniqid(), 'sr-latn' => 'zz-'.uniqid(), 'en' => 'zz-'.uniqid()],
            'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
        ]);
    }

    private function createCategory(string $prefix = ''): int
    {
        $title = fn (string $text) => trim("$prefix $text");

        return DB::table('categories')->insertGetId([
            'status' => json_encode(['sr' => '1', 'sr-latn' => '1', 'en' => '1']),
            'title' => json_encode(['sr' => $title('Програм тест'), 'sr-latn' => $title('Program test'), 'en' => $title('Programme test')]),
            'slug' => json_encode(['sr' => 'pt-'.uniqid(), 'sr-latn' => 'pt-'.uniqid(), 'en' => 'pt-'.uniqid()]),
            'summary' => '{}', 'body' => '{}', 'connection' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
