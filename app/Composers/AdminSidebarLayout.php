<?php

namespace App\Composers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Sidebar\SidebarGroup;
use Maatwebsite\Sidebar\SidebarItem;
use Maatwebsite\Sidebar\SidebarManager;

/**
 * Order and group headings of the admin sidebar. Runs after the module
 * composers (registered in AppServiceProvider once every provider has booted)
 * and only moves the items they added: labels, icons, routes and the
 * permission check of each module stay as the module defines them. An item
 * the user may not see was never added, so it cannot appear here either.
 * Items not listed below go to a last group without heading, in their
 * previous order. Groups without items are not shown. Hidden items are not
 * shown to anyone; their module and its URLs stay as they are.
 */
class AdminSidebarLayout
{
    /**
     * Group id => [heading translation key, or null for no heading, item ids in order].
     */
    private const GROUPS = [
        'dashboard' => [null, ['dashboard']],
        'main' => [null, ['news', 'announcements', 'biographies', 'pages', 'banners', 'classschedules']],
        'media' => ['Media', ['files', 'galleries']],
        'configuration' => ['Configuration', ['categories', 'departments', 'tags', 'menus', 'translations', 'settings']],
        'access' => ['Access', ['users', 'roles']],
    ];

    /**
     * Not shown in the sidebar (unused modules, MODULES_REVIEW.md).
     */
    private const HIDDEN = ['newsletters', 'blocks'];

    public function compose(View $view)
    {
        /** @var SidebarManager $sidebar */
        $sidebar = $view->sidebar;

        $items = new Collection();
        foreach ($sidebar->getGroups()->sortBy('weight') as $group) {
            foreach ($group->getItems() as $item) {
                if (! in_array($item->id, self::HIDDEN, true)) {
                    $items->push($item);
                }
            }
        }
        if (Gate::allows('read settings')) {
            $items->push($this->settingsItem($sidebar));
        }

        $sidebar->groups = new Collection();
        $weight = 0;
        foreach (self::GROUPS as $id => [$heading, $ids]) {
            $groupItems = $items->filter(fn (SidebarItem $item) => in_array($item->id, $ids, true))
                ->sortBy(fn (SidebarItem $item) => array_search($item->id, $ids, true));
            $this->addGroup($sidebar, $id, $heading, $groupItems, $weight += 10);
            $items = $items->reject(fn (SidebarItem $item) => in_array($item->id, $ids, true));
        }
        $this->addGroup($sidebar, 'other', null, $items, $weight + 10);
    }

    private function addGroup(SidebarManager $sidebar, string $id, ?string $heading, Collection $items, int $weight): void
    {
        if ($items->isEmpty()) {
            return;
        }
        $sidebar->group($heading ? __($heading) : $id, function (SidebarGroup $group) use ($id, $heading, $items, $weight) {
            $group->id = $id;
            $group->weight = $weight;
            if (! $heading) {
                $group->hideHeading();
            }
            $position = 0;
            foreach ($items as $item) {
                $item->weight = ++$position;
                $group->items->push($item);
            }
        });
    }

    /**
     * Settings, otherwise only in the navbar (read settings), as a sidebar item.
     */
    private function settingsItem(SidebarManager $sidebar): SidebarItem
    {
        $item = app(SidebarItem::class)->init(__('Settings'));
        $item->id = 'settings';
        $item->icon = '<svg width="1em" height="1em" viewBox="0 0 16 16" class="bi bi-gear-fill" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" d="M9.405 1.05c-.413-1.4-2.397-1.4-2.81 0l-.1.34a1.464 1.464 0 0 1-2.105.872l-.31-.17c-1.283-.698-2.686.705-1.987 1.987l.169.311c.446.82.023 1.841-.872 2.105l-.34.1c-1.4.413-1.4 2.397 0 2.81l.34.1a1.464 1.464 0 0 1 .872 2.105l-.17.31c-.698 1.283.705 2.686 1.987 1.987l.311-.169a1.464 1.464 0 0 1 2.105.872l.1.34c.413 1.4 2.397 1.4 2.81 0l.1-.34a1.464 1.464 0 0 1 2.105-.872l.31.17c1.283.698 2.686-.705 1.987-1.987l-.169-.311a1.464 1.464 0 0 1 .872-2.105l.34-.1c1.4-.413 1.4-2.397 0-2.81l-.34-.1a1.464 1.464 0 0 1-.872-2.105l.17-.31c.698-1.283-.705-2.686-1.987-1.987l-.311.169a1.464 1.464 0 0 1-2.105-.872l-.1-.34zM8 10.93a2.929 2.929 0 1 0 0-5.86 2.929 2.929 0 0 0 0 5.858z"/></svg>';
        $item->route('admin::index-settings');

        return $item;
    }
}
