<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use TypiCMS\Modules\Announcements\Models\Announcement;
use TypiCMS\Modules\Announcements\Models\AnnouncementCategory;

/**
 * The announcements admin list (resources/views/vendor/announcements/admin/index.blade.php):
 * thumbnail, category and creation date columns, sorting by creation date.
 */
class AnnouncementsApiTest extends TestCase
{
    private const MARK = 'Zz-list-test';

    public function test_list_has_the_category_in_the_list_language_and_the_creation_date()
    {
        $category = $this->createCategory();
        $this->createAnnouncement('A', '2026-03-01 10:00:00', ['announcement_category_id' => $category->id]);
        $this->createAnnouncement('B', '2026-03-02 10:00:00');
        $headers = $this->apiHeaders($this->createSuperUser());

        foreach (['sr' => 'Конкурси тест', 'sr-latn' => 'Konkursi test', 'en' => 'Competitions test'] as $locale => $title) {
            $rows = collect($this->getJson($this->listUrl('title_translated', $locale), $headers)->assertOk()->json('data'))->keyBy('title_translated');

            $a = $rows[self::MARK.' A '.$locale];
            $this->assertSame($title, $a['category_title']);
            $this->assertSame('2026-03-01T10:00:00.000000Z', $a['created_at']);
            $this->assertSame('', $rows[self::MARK.' B '.$locale]['category_title']);
        }
    }

    public function test_categories_are_loaded_with_one_query_for_the_whole_page()
    {
        $categories = [$this->createCategory(), $this->createCategory()];
        foreach (range(1, 6) as $i) {
            $this->createAnnouncement("N$i", "2026-03-0$i 10:00:00", ['announcement_category_id' => $categories[$i % 2]->id]);
        }
        $headers = $this->apiHeaders($this->createSuperUser());

        DB::enableQueryLog();
        $rows = $this->getJson($this->listUrl('title_translated', 'en'), $headers)->assertOk()->json('data');
        $categoryQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'announcement_categories'));

        $this->assertCount(6, $rows);
        $this->assertLessThanOrEqual(1, $categoryQueries->count());
    }

    public function test_sorting_by_creation_date_in_both_directions()
    {
        $this->createAnnouncement('Second', '2026-02-02 08:00:00');
        $this->createAnnouncement('Third', '2026-02-03 08:00:00');
        $this->createAnnouncement('First', '2026-02-01 08:00:00');
        $headers = $this->apiHeaders($this->createSuperUser());

        $titles = fn (string $sort) => array_map(
            fn ($row) => str_replace([self::MARK.' ', ' en'], '', $row['title_translated']),
            $this->getJson($this->listUrl($sort, 'en'), $headers)->assertOk()->json('data')
        );

        $this->assertSame(['First', 'Second', 'Third'], $titles('created_at'));
        $this->assertSame(['Third', 'Second', 'First'], $titles('-created_at'));
    }

    public function test_thumbnail_is_the_photo_or_empty()
    {
        $path = 'files/'.self::MARK.'-photo.jpg';
        $imageId = DB::table('files')->insertGetId([
            'type' => 'i', 'name' => self::MARK.'-photo.jpg', 'path' => $path, 'extension' => 'jpg',
            'mimetype' => 'image/jpeg', 'width' => 800, 'height' => 600,
            'description' => '{}', 'alt_attribute' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $withPhoto = $this->createAnnouncement('Photo', '2026-03-01 10:00:00', ['image_id' => $imageId]);
        $this->createAnnouncement('NoPhoto', '2026-03-02 10:00:00');

        $this->assertSame($imageId, (int) $withPhoto->fresh()->image_id);   // image_id is mass assignable (the admin form)

        $rows = collect($this->getJson($this->listUrl('title_translated', 'en'), $this->apiHeaders($this->createSuperUser()))
            ->assertOk()->json('data'))->keyBy('title_translated');

        $photo = $rows[self::MARK.' Photo en'];
        $this->assertSame(Storage::url($path), $photo['thumb']);
        $this->assertSame($imageId, $photo['image']['id']);
        $this->assertSame($path, $photo['image']['path']);
        $this->assertSame('', $rows[self::MARK.' NoPhoto en']['thumb']);
    }

    public function test_the_admin_form_saves_the_photo()
    {
        $imageId = DB::table('files')->insertGetId([
            'type' => 'i', 'name' => self::MARK.'-form.jpg', 'path' => 'files/'.self::MARK.'-form.jpg',
            'description' => '{}', 'alt_attribute' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $announcement = $this->createAnnouncement('Form', '2026-03-01 10:00:00');

        $this->actingAs($this->createSuperUser())->put("/admin/announcements/{$announcement->id}", [
            'image_id' => $imageId,
            'title' => $announcement->getTranslations('title'),
            'slug' => $announcement->getTranslations('slug'),
            'status' => $announcement->getTranslations('status'),
            'year' => 1,
            'date' => '2026-03-01 10:00',
            'expiry' => '2026-12-31 10:00',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($imageId, (int) $announcement->fresh()->image_id);
    }

    public function test_public_image_without_a_photo_is_unchanged()
    {
        $announcement = $this->createAnnouncement('Public', '2026-03-01 10:00:00');

        // The core presenter's "image not found" fallback, as before.
        $this->assertStringContainsString('img-not-found', $announcement->present()->image(1200, 630));
    }

    /**
     * The query string ItemList.vue sends for this list.
     */
    private function listUrl(string $sort, string $locale): string
    {
        return '/api/announcements?'.http_build_query([
            'sort' => $sort,
            'fields' => ['announcements' => 'id,image_id,status,title,announcement_category_id,created_at'],
            'include' => 'image',
            'append' => 'thumb,category_title',
            'locale' => $locale,
            'page' => 1,
            'per_page' => 50,
            'filter' => ['title' => self::MARK],
        ]);
    }

    private function createAnnouncement(string $name, string $createdAt, array $attributes = []): Announcement
    {
        $translated = fn (string $suffix = '') => ['sr' => self::MARK." $name sr$suffix", 'sr-latn' => self::MARK." $name sr-latn$suffix", 'en' => self::MARK." $name en$suffix"];

        $announcement = Announcement::create(array_merge([
            'title' => $translated(),
            'slug' => ['sr' => 'zz-'.uniqid(), 'sr-latn' => 'zz-'.uniqid(), 'en' => 'zz-'.uniqid()],
            'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
            'summary' => $translated(), 'body' => $translated(),
            'highlight' => ['sr' => '0', 'sr-latn' => '0', 'en' => '0'],
            'program' => '[]',
        ], $attributes));
        $announcement->forceFill(['created_at' => $createdAt])->save();

        return $announcement;
    }

    private function createCategory(): AnnouncementCategory
    {
        return AnnouncementCategory::create([
            'title' => ['sr' => 'Конкурси тест', 'sr-latn' => 'Konkursi test', 'en' => 'Competitions test'],
            'slug' => ['sr' => 'kt-'.uniqid(), 'sr-latn' => 'kt-'.uniqid(), 'en' => 'ct-'.uniqid()],
            'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
        ]);
    }
}
