<?php

namespace App\Http\Controllers;

use App\Models\AboutPage;
use App\Models\Banner;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Páginas públicas del sitio.
 */
class SiteController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('site/Home', [
            'banners' => Banner::forPage('home'),
            'areas' => $this->areas(),
            'offers' => $this->offers()->take(4),
            'products' => $this->products()->take(8)->values(),
            'about' => AboutPage::query()->with('images')->first(),
        ]);
    }

    public function services(): Response
    {
        return Inertia::render('site/Services', [
            'banners' => Banner::forPage('services'),
            'services' => Service::query()->active()->with(['prices', 'gallery'])->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Service $s) => $s->only(['id', 'category', 'name', 'description', 'prices']) + ['photos' => $s->photos()])
                ->groupBy('category'),
            'categories' => Service::CATEGORIES,
            'sizes' => Service::SIZES,
        ]);
    }

    public function shop(): Response
    {
        return Inertia::render('site/Products', [
            'banners' => Banner::forPage('products'),
            'products' => $this->products()->groupBy('category'),
        ]);
    }

    public function offersPage(): Response
    {
        return Inertia::render('site/Offers', [
            'banners' => Banner::forPage('offers'),
            'offers' => $this->offers()->groupBy('group'),
        ]);
    }

    public function about(): Response
    {
        return Inertia::render('site/About', [
            'banners' => Banner::forPage('about'),
            'about' => AboutPage::query()->with('images')->first(),
        ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function areas(): Collection
    {
        return Service::query()->active()->with(['prices', 'gallery'])->get()->groupBy('category')
            ->map(fn (Collection $services, string $category) => [
                'category' => $category,
                'name' => Service::CATEGORIES[$category] ?? $category,
                'photo' => $services->flatMap(fn (Service $s) => $s->photos())->first(),
                'from' => $services->flatMap->prices->min('price'),
            ])->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function offers(): Collection
    {
        return Offer::query()->current()->where('show_on_site', true)->with('service')->latest('value')->get()
            ->map(fn (Offer $o) => $o->only(['id', 'name', 'description', 'image', 'type', 'value']) + [
                'ends_on' => $o->ends_on?->toDateString(),
                'group' => match ($o->scope) {
                    'all' => 'En todo',
                    'service' => Service::CATEGORIES[$o->service?->category] ?? 'Servicios',
                    'category' => Service::CATEGORIES[$o->category] ?? 'Productos',
                    default => 'Productos',
                },
            ]);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function products(): Collection
    {
        // Al público no se le dice cuántas piezas quedan, solo si hay.
        return Product::query()->active()->with('gallery')->orderBy('category')->orderBy('name')->get()
            ->map(fn (Product $p) => $p->only(['id', 'category', 'name', 'description', 'image', 'price']) + ['available' => $p->available(1), 'photos' => $p->photos()]);
    }
}
