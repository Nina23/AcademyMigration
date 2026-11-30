<?php

namespace Tests\Feature\Admin;

use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use TypiCMS\Modules\Classschedules\Models\Classschedule;
use TypiCMS\Modules\Classschedules\Models\ClassScheduleItems;
use TypiCMS\Modules\Roles\Models\Role;
use TypiCMS\Modules\Users\Http\Requests\FormRequest as UserFormRequest;
use TypiCMS\Modules\Users\Models\User;

/**
 * Who sees and may open what in the admin, per role type (ROLES_REVIEW.md,
 * R1–R7). The roles are created here through the admin role form, with the
 * permissions the owner plans to give them (UPGRADE_PLAN O19): the test
 * database has no roles of its own.
 */
class RolePermissionsTest extends TestCase
{
    private const CRUD = ['read', 'create', 'update', 'delete'];

    private const EDITOR_MODULES = ['news', 'announcements', 'biographies', 'classschedules', 'files', 'galleries'];

    private const ADMIN_MODULES = ['news', 'announcements', 'biographies', 'classschedules', 'files', 'galleries', 'pages', 'page_sections', 'banners'];

    /**
     * Admin index page, API list and the fields its list asks for
     * (the item-list attributes in each module's admin index view), by module.
     */
    private const MODULES = [
        'pages' => ['/admin/pages', '/api/pages', 'id,position,parent_id,module,redirect,is_home,private,status,title,slug,uri'],
        'news' => ['/admin/news', '/api/news', 'id,image_id,date,status,title'],
        'announcements' => ['/admin/announcements', '/api/announcements', 'id,image_id,status,title'],
        'biographies' => ['/admin/biographies', '/api/biographies', 'id,image_id,status,title'],
        'classschedules' => ['/admin/classschedules', '/api/classschedules', 'id,status,title,announcement_department_id,year'],
        'banners' => ['/admin/banners', '/api/banners', 'id,image_id,status,title'],
        'files' => ['/admin/files', '/api/files', null],
        'galleries' => ['/admin/galleries', '/api/galleries', 'id,image_id,status,title'],
        'categories' => ['/admin/categories', '/api/categories', 'id,image_id,status,title'],
        'departments' => ['/admin/departments', '/api/departments', 'id,status,title'],
        'tags' => ['/admin/tags', '/api/tags', 'id,tag,slug'],
        'menus' => ['/admin/menus', '/api/menus', 'id,image_id,name,status'],
        'translations' => ['/admin/translations', '/api/translations', 'id,key,translation'],
        'users' => ['/admin/users', '/api/users', 'id,first_name,last_name,email,activated,superuser'],
        'roles' => ['/admin/roles', '/api/roles', 'id,name'],
    ];

    public function test_superuser_opens_every_module()
    {
        $user = $this->createSuperUser();

        $this->assertAccess($user, array_keys(self::MODULES));
        $this->actingAs($user)->get('/admin/settings')->assertOk();
    }

    public function test_admin_role_opens_its_modules_only()
    {
        $user = $this->userWithRole('Administrator akademije', self::ADMIN_MODULES);

        $this->assertAccess($user, ['pages', 'news', 'announcements', 'biographies', 'classschedules', 'banners', 'files', 'galleries']);
    }

    public function test_editor_role_opens_its_modules_only()
    {
        $user = $this->userWithRole('Urednik', self::EDITOR_MODULES);

        $this->assertAccess($user, ['news', 'announcements', 'biographies', 'classschedules', 'files', 'galleries']);
    }

    public function test_user_without_permissions_gets_403_everywhere()
    {
        $user = $this->createUser();

        $this->actingAs($user);
        $response = $this->get('/admin/dashboard')->assertForbidden();
        $this->assertStringNotContainsString('sidebar-item-', $response->getContent());
        $this->assertAccess($user, []);
    }

    public function test_admin_role_sidebar()
    {
        $this->actingAs($this->userWithRole('Administrator akademije', self::ADMIN_MODULES));
        $this->assertSame([
            'dashboard' => ['dashboard'],
            'main' => ['news', 'announcements', 'biographies', 'pages', 'banners', 'classschedules'],
            'media' => ['files', 'galleries'],
        ], $this->sidebar());
    }

    public function test_editor_role_sidebar()
    {
        $this->actingAs($this->userWithRole('Urednik', self::EDITOR_MODULES));
        $this->assertSame([
            'dashboard' => ['dashboard'],
            'main' => ['news', 'announcements', 'biographies', 'classschedules'],
            'media' => ['files', 'galleries'],
        ], $this->sidebar());
    }

    public function test_a_heading_is_not_shown_when_all_its_items_are_hidden()
    {
        $this->actingAs($this->userWithRole('Urednik', self::EDITOR_MODULES));
        $html = $this->get('/admin/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('sidebar-panel-media', $html);
        $this->assertStringNotContainsString('sidebar-panel-configuration', $html);
        $this->assertStringNotContainsString('sidebar-panel-access', $html);
        $this->assertStringNotContainsString(e(__('Configuration')), $html);
        $this->assertStringNotContainsString(e(__('Access')), $html);
    }

    public function test_editor_can_open_and_save_a_class_schedule()
    {
        $user = $this->userWithRole('Urednik', self::EDITOR_MODULES);
        $schedule = $this->createSchedule();

        $this->actingAs($user);
        $this->get('/admin/classschedules/create')->assertOk();
        $this->get("/admin/classschedules/{$schedule->id}/edit")->assertOk();
        $this->get("/admin/class/schedules/item?day_id=1&schedule_id={$schedule->id}", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    }

    public function test_editor_can_edit_a_class_schedule_item()
    {
        $user = $this->userWithRole('Urednik', self::EDITOR_MODULES);
        $item = $this->createScheduleItem();

        $this->actingAs($user)->get("/admin/class/schedules/item/{$item->id}/confirm-edit")->assertOk();
    }

    public function test_editor_gets_the_page_list_for_editor_links()
    {
        $this->getJson('/api/pages/links-for-editor')->assertUnauthorized();

        $user = $this->userWithRole('Urednik', self::EDITOR_MODULES);
        $this->getJson('/api/pages/links-for-editor', $this->apiHeaders($user))->assertOk();
    }

    public function test_editor_can_save_sidebar_preferences()
    {
        $user = $this->userWithRole('Urednik', self::EDITOR_MODULES);

        $this->postJson('/api/users/current/updatepreferences', ['menus_media_collapsed' => true], $this->apiHeaders($user))->assertSuccessful();
        $this->assertTrue($user->fresh()->preferences['menus_media_collapsed']);
    }

    public function test_a_user_manager_cannot_make_themselves_superuser()
    {
        $user = $this->userManager();

        $this->actingAs($user)->put("/admin/users/{$user->id}", $this->userForm($user, ['superuser' => 1]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertFalse((bool) $user->fresh()->superuser);
    }

    public function test_a_user_manager_cannot_give_themselves_a_role()
    {
        $user = $this->userManager();
        $role = Role::create(['name' => 'Role test '.uniqid()]);

        $this->actingAs($user)->put("/admin/users/{$user->id}", $this->userForm($user, ['roles' => [$role->id]]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([], $user->fresh()->roles()->pluck('id')->all());
    }

    public function test_a_user_manager_creates_users_without_superuser_flag_or_roles()
    {
        $user = $this->userManager();
        $role = Role::create(['name' => 'Role test '.uniqid()]);
        $email = 'new-'.uniqid().'@example.test';

        $this->actingAs($user)->post('/admin/users', $this->userForm(null, [
            'email' => $email, 'superuser' => 1, 'roles' => [$role->id],
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $created = User::where('email', $email)->firstOrFail();
        $this->assertFalse((bool) $created->superuser);
        $this->assertSame([], $created->roles()->pluck('id')->all());
    }

    public function test_a_user_manager_cannot_edit_a_superuser()
    {
        $user = $this->userManager();
        $superuser = $this->createSuperUser();

        $this->actingAs($user);
        $this->get("/admin/users/{$superuser->id}/edit")->assertForbidden();
        $this->put("/admin/users/{$superuser->id}", $this->userForm($superuser, ['first_name' => 'Changed', 'superuser' => 0]))->assertForbidden();

        $this->assertSame('Test', $superuser->fresh()->first_name);
        $this->assertTrue((bool) $superuser->fresh()->superuser);
    }

    public function test_a_superuser_still_sets_the_superuser_flag_and_roles()
    {
        $this->withoutEmailDnsCheck();
        $superuser = $this->createSuperUser();
        $other = $this->createUser();
        $role = Role::create(['name' => 'Role test '.uniqid()]);

        $this->actingAs($superuser);
        $this->get("/admin/users/{$other->id}/edit")->assertOk();
        $this->put("/admin/users/{$other->id}", $this->userForm($other, ['superuser' => 1, 'roles' => [$role->id]]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue((bool) $other->fresh()->superuser);
        $this->assertSame([$role->id], $other->fresh()->roles()->pluck('id')->all());

        $email = 'new-'.uniqid().'@example.test';
        $this->post('/admin/users', $this->userForm(null, [
            'email' => $email, 'superuser' => 1, 'roles' => [$role->id],
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $created = User::where('email', $email)->firstOrFail();
        $this->assertTrue((bool) $created->superuser);
        $this->assertSame([$role->id], $created->roles()->pluck('id')->all());

        $this->put("/admin/users/{$other->id}", $this->userForm($other->fresh(), ['superuser' => 0, 'roles' => []]))
            ->assertSessionHasNoErrors();
        $this->assertFalse((bool) $other->fresh()->superuser);
        $this->assertSame([], $other->fresh()->roles()->pluck('id')->all());
    }

    public function test_tags_list_needs_a_login()
    {
        $this->getJson('/api/tags-list')->assertUnauthorized();
        $this->getJson('/api/tags-list', $this->apiHeaders($this->userWithRole('Urednik', self::EDITOR_MODULES)))->assertOk();
    }

    public function test_whoever_sees_settings_can_clear_the_cache()
    {
        $this->actingAs($this->createUserWithPermissions(['see dashboard', 'read settings']))
            ->get('/admin/cache/clear')->assertRedirect(route('admin::index-settings'));

        $this->actingAs($this->createSuperUser())
            ->get('/admin/cache/clear')->assertRedirect(route('admin::index-settings'));
    }

    public function test_clearing_the_cache_needs_read_settings()
    {
        // Every role saved through the form has "clear cache"; it no longer opens the route.
        $this->actingAs($this->userWithRole('Urednik', self::EDITOR_MODULES))
            ->get('/admin/cache/clear')->assertForbidden();
    }

    public function test_api_lists_without_fields_answer_422_not_500()
    {
        $headers = $this->apiHeaders($this->createSuperUser());

        // Files, users and roles do not select fields: their lists work without parameters.
        foreach (self::MODULES as $module => [, $api]) {
            $response = $this->getJson($api, $headers);
            if (! in_array($module, ['files', 'users', 'roles'], true)) {
                $response->assertStatus(422)->assertJsonValidationErrors('fields');
            } else {
                $response->assertOk();
            }
        }
    }

    /**
     * Index page and API list: 200 for the allowed modules, 403 for the others,
     * and a 403 is a real page or JSON answer, not an empty or 500 response.
     */
    private function assertAccess(User $user, array $allowed): void
    {
        foreach (self::MODULES as $module => [$index, $api, $fields]) {
            $expected = in_array($module, $allowed, true) ? 200 : 403;

            $this->actingAs($user);
            $web = $this->get($index);
            $this->assertSame($expected, $web->status(), "$index for {$this->describe($user)}");
            $this->assertNotSame('', trim($web->getContent()), "$index body");

            $query = $fields ? '?'.http_build_query(['fields' => [$module => $fields], 'locale' => 'sr', 'per_page' => 10]) : '';
            $json = $this->getJson($api.$query, $this->apiHeaders($user));
            $this->assertSame($expected, $json->status(), "$api for {$this->describe($user)}");
        }
    }

    private function describe(User $user): string
    {
        return $user->isSuperUser() ? 'superuser' : ($user->roles->pluck('name')->first() ?? 'no role');
    }

    /**
     * A role saved through the admin form (as the owner creates it), with read,
     * create, update and delete on the given modules plus "see dashboard";
     * the form adds "change locale", "update preferences" and "clear cache" itself.
     */
    private function userWithRole(string $name, array $modules): User
    {
        $permissions = ['see dashboard'];
        foreach ($modules as $module) {
            foreach (self::CRUD as $action) {
                $permissions[] = "$action $module";
            }
        }

        $this->actingAs($this->createSuperUser())
            ->post('/admin/roles', ['name' => $name.' '.uniqid(), 'permissions' => array_merge(['change locale', 'update preferences', 'clear cache'], $permissions)])
            ->assertRedirect();

        $user = $this->createUser();
        $user->roles()->sync([\TypiCMS\Modules\Roles\Models\Role::where('name', 'like', $name.' %')->latest('id')->value('id')]);
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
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

    private function createSchedule(): Classschedule
    {
        return Classschedule::create([
            'title' => ['sr' => 'Распоред I година', 'sr-latn' => 'Raspored I godina', 'en' => 'Schedule year I'],
            'slug' => ['sr' => 'raspored-i-cr', 'sr-latn' => 'raspored-i', 'en' => 'schedule-i'],
            'status' => ['sr' => '1', 'sr-latn' => '1', 'en' => '0'],
            'summary' => ['sr' => '', 'sr-latn' => '', 'en' => ''],
            'year' => 1,
            'day_id' => 1,
            'announcement_category_id' => 1,
            'announcement_department_id' => 1,
            'from_date' => '2026-10-01 00:00:00',
            'to_date' => '2027-01-31 00:00:00',
        ]);
    }

    private function createScheduleItem(): ClassScheduleItems
    {
        return ClassScheduleItems::create([
            'class_schedule_id' => $this->createSchedule()->id, 'day_id' => 1, 'type' => 1, 'position' => 1,
            'title' => ['sr' => 'Цртање', 'sr-latn' => 'Crtanje', 'en' => 'Drawing'],
            'from_date' => '2026-10-05 08:00:00', 'to_date' => '2026-10-05 10:00:00',
        ]);
    }

    /**
     * A non-superuser who may manage users (no planned role has this, R1).
     */
    private function userManager(): User
    {
        $this->withoutEmailDnsCheck();

        return $this->createUserWithPermissions(['see dashboard', 'read users', 'create users', 'update users']);
    }

    /**
     * The fields the users form sends, for an existing user or a new one.
     */
    private function userForm(?User $user, array $changes = []): array
    {
        return array_merge([
            'id' => $user?->id,
            'email' => $user?->email,
            'first_name' => $user->first_name ?? 'Test',
            'last_name' => $user->last_name ?? 'User',
            'activated' => 1,
        ], $changes);
    }

    /**
     * The users form checks the address with "email:rfc,dns", which needs the
     * network (and rejects the reserved .test domain). These tests are about
     * the superuser flag and roles, so the form request is replaced by one
     * that only drops "dns"; every other rule and the controller stay as they are.
     */
    private function withoutEmailDnsCheck(): void
    {
        $this->app->bind(UserFormRequest::class, fn () => new class extends UserFormRequest
        {
            public function rules()
            {
                return ['email' => str_replace('email:rfc,dns', 'email:rfc', parent::rules()['email'])] + parent::rules();
            }
        });
    }
}
