<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The dashboard's History list (resources/views/vendor/dashboard/show.blade.php, History.vue)
 * with rows of a module that was removed (Advertismentboards, 3df2e51): the model class no longer
 * exists. Such a row is listed like the row of a deleted item: no link.
 */
class HistoryApiTest extends TestCase
{
    private const REMOVED_CLASS = 'TypiCMS\Modules\Advertismentboards\Models\Advertismentboard';

    public function test_rows_of_a_removed_module_are_listed_without_a_link()
    {
        $news = $this->createNews();
        $rows = [
            'existing' => $this->historyRow(get_class($news), $news->id, 'Zz existing', '2026-03-03 10:00:00'),
            'removed module' => $this->historyRow(self::REMOVED_CLASS, 12, 'Zz removed module', '2026-03-02 10:00:00'),
            'deleted item' => $this->historyRow(get_class($news), 999999, 'Zz deleted item', '2026-03-01 10:00:00'),
            // A class no autoloader knows (as on the test server, built with a fresh class map).
            'unknown class' => $this->historyRow('TypiCMS\Modules\Zzremoved\Models\Zzremoved', 3, 'Zz unknown class', '2026-02-28 10:00:00'),
        ];

        $data = collect($this->getJson($this->listUrl('-created_at'), $this->apiHeaders($this->createSuperUser()))
            ->assertOk()->json('data'))->keyBy('id');

        $existing = $data[$rows['existing']];
        $this->assertSame(route('admin::edit-news', $news->id), $existing['href']);
        $this->assertSame($news->id, $existing['historable']['id']);

        foreach (['removed module', 'deleted item', 'unknown class'] as $kind) {
            $row = $data[$rows[$kind]];
            $this->assertNull($row['href'], $kind);
            $this->assertNull($row['historable'], $kind);
            $this->assertSame("Zz $kind", $row['title'], $kind);
            $this->assertSame('updated', $row['action'], $kind);
            $this->assertSame('sr', $row['locale'], $kind);
            $this->assertNotNull($row['user_name'], $kind);
        }
        $this->assertSame(self::REMOVED_CLASS, $data[$rows['removed module']]['historable_type']);
    }

    public function test_every_sort_of_the_list_answers_200_with_such_rows()
    {
        $news = $this->createNews();
        $this->historyRow(get_class($news), $news->id, 'Zz existing', '2026-03-03 10:00:00');
        $this->historyRow(self::REMOVED_CLASS, 12, 'Zz removed module', '2026-03-02 10:00:00');
        $headers = $this->apiHeaders($this->createSuperUser());

        foreach (['created_at', 'title', 'historable_type', 'action', 'user_name'] as $column) {
            foreach (['', '-'] as $direction) {
                $this->getJson($this->listUrl($direction.$column), $headers)->assertOk();
            }
        }
    }

    /**
     * The query string History.vue sends for the dashboard list.
     */
    private function listUrl(string $sort): string
    {
        return '/api/history?sort='.$sort
            .'&fields[history]=history.id,history.created_at,history.title,history.locale,history.historable_id,history.historable_type,history.action,history.user_id'
            .'&include=historable&page=1&per_page=100';
    }

    private function historyRow(string $type, int $id, string $title, string $createdAt): int
    {
        return DB::table('history')->insertGetId([
            'historable_id' => $id,
            'historable_type' => $type,
            'historable_table' => 'zz',
            'user_id' => $this->createUser()->id,
            'title' => $title,
            'locale' => 'sr',
            'action' => 'updated',
            'old' => '{}',
            'new' => '{}',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
