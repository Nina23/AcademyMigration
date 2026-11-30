<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;
use TypiCMS\Modules\News\Models\News;

/**
 * Existing slugs never change on their own, also those generated with lost letters (e.g. "brki").
 *
 * In the browser, resources/js/admin/jquery.slug.js generates a slug while the title is typed only
 * when the title was empty when the form opened (a new item or a new language); for an existing
 * item only the "generate" button replaces it. On the server, SlugObserver keeps a non-empty slug.
 */
class ExistingSlugsTest extends TestCase
{
    public function test_opening_and_saving_with_an_edited_title_keeps_the_slug()
    {
        $this->actingAs($this->createSuperUser());
        $news = News::create([
            'date' => '2026-03-01',
            'category_id' => 1,
            'title' => ['sr' => 'мр Данко Бркић', 'sr-latn' => 'mr Danko Brkić', 'en' => 'Danko Brkic'],
            'slug' => ['sr' => 'mr-danko-brki', 'sr-latn' => 'mr-danko-brkic', 'en' => 'danko-brkic'],
            'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
            'highlight' => ['sr' => '0', 'sr-latn' => '0', 'en' => '0'],
            'summary' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
            'body' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
        ]);

        // The edit form shows the stored slug, with the title filled in (so no slug on typing).
        $this->get("/admin/news/{$news->id}/edit")->assertOk()
            ->assertSee('value="mr-danko-brki"', false)
            ->assertSee('value="мр Данко Бркић"', false);

        // The form sends the slug field back as it is.
        $this->put("/admin/news/{$news->id}", [
            'date' => '2026-03-01',
            'category_id' => 1,
            'image_id' => null,
            'title' => ['sr' => 'мр Данко Бркић, нови наслов', 'sr-latn' => 'mr Danko Brkić, novi naslov', 'en' => 'Danko Brkic, new title'],
            'slug' => $news->getTranslations('slug'),
            'status' => $news->getTranslations('status'),
            'highlight' => ['sr' => '0', 'sr-latn' => '0', 'en' => '0'],
            'summary' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
            'body' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $news->refresh();
        $this->assertSame('мр Данко Бркић, нови наслов', $news->getTranslation('title', 'sr'));
        $this->assertSame(['sr' => 'mr-danko-brki', 'sr-latn' => 'mr-danko-brkic', 'en' => 'danko-brkic'], $news->getTranslations('slug'));
    }
}
