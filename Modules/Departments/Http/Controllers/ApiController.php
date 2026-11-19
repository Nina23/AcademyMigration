<?php

namespace TypiCMS\Modules\Departments\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use TypiCMS\Modules\Core\Filters\FilterOr;
use TypiCMS\Modules\Core\Http\Controllers\BaseApiController;
use TypiCMS\Modules\Departments\Models\Department;

class ApiController extends BaseApiController
{
    public function index(Request $request): LengthAwarePaginator
    {
        // "category_title" (the list's "Study programme" column) is not a column of the table:
        // it is the category's title in the list's language, selected with the departments (one query).
        $fields = explode(',', (string) $request->input('fields.departments'));
        $locale = $request->input('locale', config('app.locale'));

        $data = QueryBuilder::for(Department::class)
            ->selectFields(implode(',', array_diff($fields, ['category_title'])))
            ->when(in_array('category_title', $fields, true), fn ($query) => $query->addSelect([
                'category_title' => DB::table('categories')
                    ->selectRaw('JSON_UNQUOTE(JSON_EXTRACT(`title`, ?))', ['$."'.$locale.'"'])
                    ->whereColumn('categories.id', 'departments.category_id'),
            ]))
            ->allowedSorts(['status_translated', 'title_translated', 'category_title'])
            ->allowedFilters([
                AllowedFilter::custom('title', new FilterOr()),
            ])
            ->allowedIncludes(['image'])
            ->paginate($request->input('per_page'));

        return $data;
    }

    protected function updatePartial(Department $department, Request $request)
    {
        foreach ($request->only('status') as $key => $content) {
            if ($department->isTranslatableAttribute($key)) {
                foreach ($content as $lang => $value) {
                    $department->setTranslation($key, $lang, $value);
                }
            } else {
                $department->{$key} = $content;
            }
        }

        $department->save();
    }

    public function destroy(Department $department)
    {
        $department->delete();
    }
}
