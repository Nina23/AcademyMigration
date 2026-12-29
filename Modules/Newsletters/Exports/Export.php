<?php

namespace TypiCMS\Modules\Newsletters\Exports;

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
use TypiCMS\Modules\Newsletters\Models\Newsletter;

class Export implements WithColumnFormatting, ShouldAutoSize, FromCollection, WithHeadings, WithMapping
{
    protected $collection;

    public function __construct($request)
    {
        // The list's language (its language buttons keep it in the session) and the columns written
        // below. The Export button sends neither (resources/js/components/ItemList.vue, exportUrl).
        $request->merge(['locale' => $request->input('locale', config('typicms.content_locale'))]);

        $this->collection = QueryBuilder::for(Newsletter::class)
            ->selectFields('created_at,name,email,type')
            ->allowedSorts(['status_translated', 'title_translated'])
            ->allowedFilters([
                AllowedFilter::custom('title', new FilterOr()),
            ])
            ->get();
    }

    // The subscribers, as the list shows them (name, e-mail, type).
    public function map($model): array
    {
        return [
            Date::dateTimeToExcel($model->created_at),
            $model->name,
            $model->email,
            $model->type,
        ];
    }

    public function headings(): array
    {
        return [
            'Created at',
            'Name',
            'Email',
            'Type',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_DATE_DATETIME,
        ];
    }

    public function collection()
    {
        return $this->collection;
    }
}
