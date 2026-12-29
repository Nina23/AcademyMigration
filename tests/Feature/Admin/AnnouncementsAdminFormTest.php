<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;
use TypiCMS\Modules\Announcements\Models\Announcement;

/**
 * The announcements create/edit form (resources/views/vendor/announcements/admin/_form.blade.php):
 * year and expiry date required, expiry not before the publication date, program optional,
 * error messages in the admin language, and the public pages of an announcement without a program.
 */
class AnnouncementsAdminFormTest extends TestCase
{
    private const MESSAGES = [
        'sr' => [
            'year' => 'Изаберите годину.',
            'expiry' => 'Унесите датум истицања.',
            'before' => 'Датум истицања не може бити прије датума објаве.',
            'summary' => 'Образац садржи грешке:',
            'labels' => ['Датум објаве', 'Датум истицања'],
        ],
        'sr-latn' => [
            'year' => 'Izaberite godinu.',
            'expiry' => 'Unesite datum isticanja.',
            'before' => 'Datum isticanja ne može biti prije datuma objave.',
            'summary' => 'Obrazac sadrži greške:',
            'labels' => ['Datum objave', 'Datum isticanja'],
        ],
        'en' => [
            'year' => 'Select a year.',
            'expiry' => 'Enter the expiry date.',
            'before' => 'The expiry date cannot be before the publication date.',
            'summary' => 'The form contains errors:',
            'labels' => ['Publication date', 'Expiry date'],
        ],
    ];

    public function test_create_without_year_or_expiry_is_rejected_with_messages_in_the_admin_language()
    {
        foreach (self::MESSAGES as $locale => $messages) {
            $admin = $this->createSuperUser(['locale' => $locale]);
            $count = Announcement::count();

            $this->actingAs($admin)->from('/admin/announcements/create')
                ->post('/admin/announcements', $this->formData(['year' => null, 'expiry' => '']))
                ->assertRedirect('/admin/announcements/create')
                ->assertSessionHasErrors(['year' => $messages['year'], 'expiry' => $messages['expiry']]);
            $this->assertSame($count, Announcement::count());

            $this->actingAs($admin)->from('/admin/announcements/create')
                ->post('/admin/announcements', $this->formData(['expiry' => '2026-02-28T10:00']))
                ->assertSessionHasErrors(['expiry' => $messages['before']]);
            $this->assertSame($count, Announcement::count());
        }
    }

    public function test_edit_without_year_or_expiry_or_with_expiry_before_date_is_rejected()
    {
        $announcement = $this->createAnnouncement(['year' => 2, 'expiry' => '2026-12-31 10:00:00']);
        $admin = $this->createSuperUser(['locale' => 'sr-latn']);
        $url = "/admin/announcements/{$announcement->id}";

        foreach ([
            [['year' => null], 'year', self::MESSAGES['sr-latn']['year']],
            [['expiry' => ''], 'expiry', self::MESSAGES['sr-latn']['expiry']],
            [['expiry' => '2026-02-28T10:00'], 'expiry', self::MESSAGES['sr-latn']['before']],
        ] as [$overrides, $field, $message]) {
            $this->actingAs($admin)->from("$url/edit")->put($url, $this->formData($overrides))
                ->assertRedirect("$url/edit")
                ->assertSessionHasErrors([$field => $message]);

            $fresh = $announcement->fresh();
            $this->assertSame(2, (int) $fresh->year);
            $this->assertSame('2026-12-31 10:00', $fresh->expiry->format('Y-m-d H:i'));
            $this->assertSame('Zz form test sr', $fresh->getTranslation('title', 'sr'));
        }
    }

    public function test_the_form_shows_the_errors_and_keeps_what_was_entered()
    {
        foreach (self::MESSAGES as $locale => $messages) {
            $admin = $this->createSuperUser(['locale' => $locale]);

            $html = $this->actingAs($admin)->from('/admin/announcements/create')->followingRedirects()
                ->post('/admin/announcements', $this->formData([
                    'year' => null,
                    'expiry' => '',
                    'slug' => ['en' => ''],          // published in en without a slug (an existing rule)
                    'program' => ['0', '2'],
                ]))
                ->assertOk()->getContent();

            // The summary at the top and one message under each field.
            $this->assertStringContainsString($messages['summary'], $html);
            $this->assertSame(2, substr_count($html, e($messages['year'])), 'summary + under the year');
            $this->assertSame(2, substr_count($html, e($messages['expiry'])), 'summary + under the expiry date');
            $this->assertStringContainsString('<div class="invalid-feedback d-block">'.e($messages['year']).'</div>', $html);

            // What the user entered is kept.
            $this->assertStringContainsString('value="Zz form test en"', $html);
            $this->assertMatchesRegularExpression('/id="program_0" value="0"\s+checked/', $html);
            $this->assertDoesNotMatchRegularExpression('/id="program_1" value="1"\s+checked/', $html);
            $this->assertMatchesRegularExpression('/id="program_2" value="2"\s+checked/', $html);
            $this->assertStringContainsString('value="2026-03-01T10:00"', $html);
            foreach ($messages['labels'] as $label) {
                $this->assertStringContainsString($label, $html);
            }
        }
    }

    public function test_new_announcement_has_no_year_and_no_expiry_preselected()
    {
        $html = $this->actingAs($this->createSuperUser())->get('/admin/announcements/create')->assertOk()->getContent();

        $this->assertSame(6, preg_match_all('/<input class="form-check-input[^"]*" type="radio" name="year"/', $html));
        $this->assertDoesNotMatchRegularExpression('/name="year" id="year_\d" value="\d"\s+checked/', $html);
        $this->assertStringContainsString('<input type="datetime-local" name="expiry" id="expiry" class="form-control datetimepicker">', $html);
        // The publication date is still pre-filled with now.
        $this->assertMatchesRegularExpression('/name="date" id="date" class="form-control datetimepicker" value="'.now()->format('Y-m-d').'T/', $html);
    }

    public function test_edit_shows_the_stored_year_programs_and_expiry()
    {
        $announcement = $this->createAnnouncement(['year' => 4, 'program' => '["1"]', 'expiry' => '2026-12-31 10:00:00']);

        $html = $this->actingAs($this->createSuperUser())->get("/admin/announcements/{$announcement->id}/edit")->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="year_4" value="4"\s+checked/', $html);
        $this->assertSame(1, preg_match_all('/name="year" id="year_\d" value="\d"\s+checked/', $html));
        $this->assertMatchesRegularExpression('/id="program_1" value="1"\s+checked/', $html);
        $this->assertSame(1, preg_match_all('/name="program\[\]" id="program_\d" value="\d"\s+checked/', $html));
        $this->assertMatchesRegularExpression('/<input type="datetime-local" name="expiry"[^>]* value="2026-12-31T10:00"/', $html);
    }

    public function test_a_valid_announcement_with_everything_is_saved()
    {
        $admin = $this->createSuperUser();

        $this->actingAs($admin)->post('/admin/announcements', $this->formData())
            ->assertSessionHasNoErrors()->assertRedirect();

        $created = Announcement::latest('id')->first();
        $this->assertSame('Zz form test sr', $created->getTranslation('title', 'sr'));
        $this->assertSame('["0","2"]', $created->program);
        $this->assertSame(3, (int) $created->year);
        $this->assertSame('2026-03-01 10:00', $created->date->format('Y-m-d H:i'));
        $this->assertSame('2026-12-31 10:00', $created->expiry->format('Y-m-d H:i'));

        // Edit: change the programs, year and dates.
        $this->actingAs($admin)->put("/admin/announcements/{$created->id}", $this->formData([
            'program' => ['1'], 'year' => '5', 'date' => '2026-04-01T09:00', 'expiry' => '2026-04-01T09:00',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $fresh = $created->fresh();
        $this->assertSame('["1"]', $fresh->program);
        $this->assertSame(5, (int) $fresh->year);
        $this->assertSame('2026-04-01 09:00', $fresh->date->format('Y-m-d H:i'));
        $this->assertSame('2026-04-01 09:00', $fresh->expiry->format('Y-m-d H:i'));   // the same day and time is allowed
    }

    public function test_a_valid_announcement_without_a_program_is_saved()
    {
        // No box ticked: the form sends only the hidden "program" input (empty).
        $this->actingAs($this->createSuperUser())
            ->post('/admin/announcements', $this->formData(['program' => '']))
            ->assertSessionHasNoErrors()->assertRedirect();

        $created = Announcement::latest('id')->first();
        $this->assertSame('null', $created->program);   // as before this change
        $this->assertSame([], $created->formatted_program_output);
        $this->assertSame('', $created->formatted_program);
    }

    public function test_unticking_all_programs_on_edit_clears_the_program()
    {
        $announcement = $this->createAnnouncement(['program' => '["0","1"]']);

        $this->actingAs($this->createSuperUser())
            ->put("/admin/announcements/{$announcement->id}", $this->formData(['program' => '']))
            ->assertSessionHasNoErrors()->assertRedirect();

        $fresh = $announcement->fresh();
        $this->assertSame('[]', $fresh->program);
        $this->assertSame([], $fresh->formatted_program_output);
        $this->assertSame('', $fresh->formatted_program);
    }

    public function test_programs_are_formatted_as_before()
    {
        $announcement = $this->createAnnouncement(['program' => '["0","1","2"]']);

        $this->assertSame(['0', '1', '2'], $announcement->formatted_program_output);
        $this->assertSame(__('Likovni program').', '.__('Muzicki program').', '.__('Dramski program'), $announcement->formatted_program);
    }

    public function test_public_pages_of_an_announcement_saved_without_a_program()
    {
        // As announcement 239 on dev ("null", from the create form).
        $this->assertPublicPagesWork('null');
    }

    public function test_public_pages_of_an_announcement_whose_programs_were_unticked()
    {
        $this->assertPublicPagesWork('[]');
    }

    /**
     * A current, highlighted announcement: in the main list, in the highlighted block and on its page.
     * (sr before en: the test application keeps the last request's locale.)
     */
    private function assertPublicPagesWork(string $program): void
    {
        $this->createAnnouncement([
            'program' => $program,
            'slug' => ['sr' => 'zz-bez-programa', 'sr-latn' => 'zz-bez-programa', 'en' => 'zz-no-program'],
            'highlight' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
            'expiry' => now()->addMonth(),
        ]);

        $this->get('/oglasi')->assertOk()->assertSee('Zz form test sr');
        $this->get('/oglasi/zz-bez-programa')->assertOk()->assertSee('Zz form test sr')->assertDontSee('/images/academy/icons/0.svg');
        $this->get('/sr-latn/oglasi')->assertOk()->assertSee('Zz form test sr-latn');
        $this->get('/en/announcements/zz-no-program')->assertOk()->assertSee('Zz form test en');
    }

    private function formData(array $overrides = []): array
    {
        // The programs are replaced as a whole, not merged index by index.
        $program = array_key_exists('program', $overrides) ? $overrides['program'] : ['0', '2'];
        unset($overrides['program']);

        return array_replace_recursive([
            'announcement_category_id' => 1,
            'image_id' => null,
            'title' => ['sr' => 'Zz form test sr', 'sr-latn' => 'Zz form test sr-latn', 'en' => 'Zz form test en'],
            'slug' => ['sr' => 'zz-form-test-cr', 'sr-latn' => 'zz-form-test', 'en' => 'zz-form-test-en'],
            'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
            'highlight' => ['sr' => '0', 'sr-latn' => '0', 'en' => '0'],
            'program' => $program,
            'year' => '3',
            'tags' => '',
            'date' => '2026-03-01T10:00',
            'expiry' => '2026-12-31T10:00',
            'summary' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
            'body' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
        ], $overrides);
    }

    private function createAnnouncement(array $attributes = []): Announcement
    {
        return Announcement::create(array_merge([
            'announcement_category_id' => 1,   // the public detail page shows the category
            'title' => ['sr' => 'Zz form test sr', 'sr-latn' => 'Zz form test sr-latn', 'en' => 'Zz form test en'],
            'slug' => ['sr' => 'zz-'.uniqid(), 'sr-latn' => 'zz-'.uniqid(), 'en' => 'zz-'.uniqid()],
            'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '1'],
            'highlight' => ['sr' => '0', 'sr-latn' => '0', 'en' => '0'],
            'summary' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
            'body' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
            'program' => '["0"]',
            'year' => 1,
            'date' => '2026-03-01 10:00:00',
            'expiry' => '2026-12-31 10:00:00',
        ], $attributes));
    }
}
