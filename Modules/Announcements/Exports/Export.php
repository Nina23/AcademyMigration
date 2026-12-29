<?php

namespace TypiCMS\Modules\Announcements\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use TypiCMS\Modules\Core\Filters\FilterOr;
use TypiCMS\Modules\Announcements\Models\Announcement;

class Export implements WithColumnFormatting, ShouldAutoSize, FromCollection, WithHeadings, WithMapping
{
    protected $collection;

    public function __construct($request)
    {
        // The list's language (its language buttons keep it in the session) and the columns written
        // below. The Export button sends neither (resources/js/components/ItemList.vue, exportUrl).
        $request->merge(['locale' => $request->input('locale', config('typicms.content_locale'))]);

        $this->collection = QueryBuilder::for(Announcement::class)
            ->selectFields('created_at,updated_at,status,title,summary,body')
            ->allowedSorts(['status_translated', 'title_translated', 'created_at'])
            ->allowedFilters([
                AllowedFilter::custom('title', new FilterOr()),
            ])
            ->get();
    }

    public function map($model): array
    {
        return [
            Date::dateTimeToExcel($model->created_at),
            Date::dateTimeToExcel($model->updated_at),
            $model->status_translated,
            $model->title_translated,
            $model->summary_translated,
            $model->body_translated,
        ];
    }

    public function headings(): array
    {
        return [
            'Created at',
            'Updated at',
            'Published',
            'Title',
            'Summary',
            'Body',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_DATE_DATETIME,
            'B' => NumberFormat::FORMAT_DATE_DATETIME,
        ];
    }

    public function collection()
    {
        return $this->collection;
    }
}
