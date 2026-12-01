<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

/**
 * Admin sidebar order and group headings (App\Composers\AdminSidebarLayout).
 * Each item keeps its module's permission check: a user only sees the items
 * of the modules they may read, in the same order.
 */
class AdminSidebarTest extends TestCase
{
    public function test_superuser_sees_every_item_in_the_agreed_order()
    {
        $this->actingAs($this->createSuperUser());

        $this->assertSame([
            'dashboard' => ['dashboard'],
            'main' => ['news', 'announcements', 'biographies', 'pages', 'banners', 'classschedules'],
            'media' => ['files', 'galleries'],
            'configuration' => ['categories', 'departments', 'tags', 'menus', 'translations', 'settings'],
            'access' => ['users', 'roles'],
        ], $this->sidebar());
    }

    public function test_hidden_modules_are_not_in_the_sidebar_but_still_reachable()
    {
        $this->actingAs($this->createSuperUser());

        $html = $this->get('/admin/dashboard')->assertOk()->getContent();
        $this->assertStringNotContainsString('sidebar-item-newsletters', $html);
        $this->assertStringNotContainsString('sidebar-item-blocks', $html);

        $this->get('/admin/newsletters')->assertOk();
        $this->get('/admin/blocks')->assertOk();
    }

    public function test_only_media_configuration_and_access_have_a_heading()
    {
        $this->actingAs($this->createSuperUser());
        $html = $this->get('/admin/dashboard')->assertOk()->getContent();

        foreach (['media', 'configuration', 'access'] as $id) {
            $this->assertMatchesRegularExpression('~<li class="sidebar-panel sidebar-panel-'.$id.'">\s*<a class="sidebar-title~', $html);
        }
        foreach (['dashboard', 'main'] as $id) {
            $this->assertDoesNotMatchRegularExpression('~<li class="sidebar-panel sidebar-panel-'.$id.'">\s*<a class="sidebar-title~', $html);
        }
    }

    public function test_an_editor_sees_only_the_modules_they_may_read()
    {
        $this->actingAs($this->createUserWithPermissions([
            'see dashboard', 'read news', 'read announcements', 'read biographies',
            'read classschedules', 'read files', 'read galleries',
        ]));

        $this->assertSame([
            'dashboard' => ['dashboard'],
            'main' => ['news', 'announcements', 'biographies', 'classschedules'],
            'media' => ['files', 'galleries'],
        ], $this->sidebar());
    }

    public function test_settings_item_needs_read_settings()
    {
        $this->actingAs($this->createUserWithPermissions(['see dashboard', 'read settings']));

        $this->assertSame([
            'dashboard' => ['dashboard'],
            'configuration' => ['settings'],
        ], $this->sidebar());
    }

    // The Dashboard label (sidebar item and browser tab), one admin language per test: fully
    // Cyrillic in sr. (One page per test: the sidebar is built once per application.)
    public function test_dashboard_label_in_serbian_cyrillic()
    {
        $this->assertDashboardLabel('sr', 'Администрација - АУ УНИБЛ');
    }

    public function test_dashboard_label_in_serbian_latin()
    {
        $this->assertDashboardLabel('sr-latn', 'Administracija - AU UNIBL');
    }

    public function test_dashboard_label_in_english()
    {
        $this->assertDashboardLabel('en', 'Dashboard - AU UNIBL');
    }

    private function assertDashboardLabel(string $locale, string $label): void
    {
        $this->actingAs($this->createSuperUser(['locale' => $locale]));
        $html = $this->get('/admin/dashboard')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<li class="sidebar-item-dashboard[^"]*">\s*<a [^>]*>.*?<div>'.preg_quote($label, '~').'</div>~su', $html);
        $this->assertStringContainsString('<title>[admin] '.$label.' – ', $html);
        if ($locale === 'sr') {
            $this->assertSame(0, preg_match('/[A-Za-z]/', $label));
        }
    }

    /**
     * Group id => item ids, in the order the dashboard page renders them.
     */
    private function sidebar(): array
    {
        $html = $this->get('/admin/dashboard')->assertOk()->getContent();
        preg_match_all('~<li class="sidebar-panel sidebar-panel-([a-z]+)">(.*?)</ul>\s*</li>~s', $html, $groups, PREG_SET_ORDER);
        $sidebar = [];
        foreach ($groups as [, $id, $body]) {
            preg_match_all('~<li class="sidebar-item-([a-z]+)~', $body, $items);
            $sidebar[$id] = $items[1];
        }

        return $sidebar;
    }
}
