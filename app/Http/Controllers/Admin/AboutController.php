<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AboutPage;
use App\Models\AboutPageImage;
use App\Support\PublicUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AboutController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('admin/About', ['about' => AboutPage::current()->load('images')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'text' => ['nullable', 'string', 'max:5000'],
            'mission' => ['nullable', 'string', 'max:3000'],
            'vision' => ['nullable', 'string', 'max:3000'],
            'objectives' => ['nullable', 'string', 'max:3000'],
            'images' => ['nullable', 'array', 'max:12'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $about = AboutPage::current();
        $about->update($data);

        foreach ($request->file('images', []) as $file) {
            $about->images()->create([
                'image' => PublicUpload::store($file, 'about'),
                'sort_order' => (int) $about->images()->max('sort_order') + 1,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó la página Acerca de.']);

        return back();
    }

    public function destroyImage(AboutPageImage $image): RedirectResponse
    {
        $image->delete();
        PublicUpload::delete($image->image);

        return back();
    }
}
