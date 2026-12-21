<?php

namespace Tests\Feature\Views;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;
use TypiCMS\Modules\Menus\Models\Menu;

/**
 * The old footer in the public master view (social / footer / legal menus) is a Blade
 * comment: it is not rendered and does not look the menus up, so a public page writes
 * no "No menu found" line to the log. The menus the page does use exist here.
 */
class FooterMenusLogTest extends TestCase
{
    public function test_public_pages_write_no_menu_not_found_line_to_the_log()
    {
        foreach (['main', 'academy-header', 'academy-footer', 'useful_links'] as $name) {
            Menu::create(['name' => $name, 'status' => ['sr' => 1, 'sr-latn' => 1, 'en' => 1]]);
        }
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
            $logged[] = $event->message;
        });

        foreach (['/', '/sr-latn', '/en'] as $url) {
            app()->setLocale('sr');
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('site-footer-nav', $html);
        }

        $this->assertSame([], array_values(array_filter($logged, function ($message) {
            return str_contains($message, 'No menu found');
        })));
    }
}
