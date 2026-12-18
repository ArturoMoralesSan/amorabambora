<?php

namespace App\View\Composers;

use App\Models\Link;
use App\Models\Menu;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/** Menú del panel: sale de la base y solo incluye lo que el usuario tiene permitido. */
class MenuComposer
{
    /** @return Collection<int, Menu> */
    public function getMenus(): Collection
    {
        $user = Auth::user();

        if (! $user) {
            return collect();
        }

        // Sin permiso asignado = visible para todos. SuperAdmin pasa por Gate::before.
        $allowed = fn (Menu|Link $item): bool => ! $item->permission_id || ($item->permission && $user->can($item->permission->name));
        $url = fn (Menu|Link $item): string => $item->route && Route::has($item->route) ? route($item->route) : '#';

        return Menu::with(['permission', 'links.permission'])->orderBy('order')->get()
            ->filter($allowed)
            ->each(function (Menu $menu) use ($allowed, $url) {
                // setRelation: asignar $menu->links dejaba la lista completa al convertir a JSON.
                $menu->setRelation('links', $menu->links->filter($allowed)->values());
                $menu->links->each(fn (Link $link) => $link->url = $url($link));
                $menu->url = $url($menu);
            })
            ->reject(fn (Menu $menu) => $menu->is_submenu && $menu->links->isEmpty())
            ->values();
    }

    public function compose(View $view): void
    {
        $view->with('menus', $this->getMenus());
    }
}
