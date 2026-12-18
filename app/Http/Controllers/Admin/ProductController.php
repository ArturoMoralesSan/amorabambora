<?php

namespace App\Http\Controllers\Admin;

use App\Models\GalleryImage;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\PublicUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends CatalogController
{
    protected string $model = Product::class;

    protected string $module = 'products';

    protected string $title = 'Productos';

    protected string $subtitle = 'Café, galletas y alimento que se venden en mostrador y junto con la reservación.';

    protected string $createLabel = 'Nuevo producto';

    protected array $searchable = ['name', 'sku', 'category'];

    protected function query(): Builder
    {
        return Product::query()->orderBy('category')->orderBy('name');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'image', 'label' => '', 'type' => 'image'],
            ['key' => 'name', 'label' => 'Producto'],
            ['key' => 'category', 'label' => 'Categoría'],
            ['key' => 'price', 'label' => 'Precio', 'type' => 'money'],
            ['key' => 'stock', 'label' => 'Existencia', 'type' => 'stock'],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'active'],
        ];
    }

    protected function row(Model $record): array
    {
        return $record->only(['image', 'name', 'category', 'price', 'stock', 'min_stock', 'track_stock', 'is_active']);
    }

    protected function fields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true],
            ['key' => 'category', 'label' => 'Categoría', 'type' => 'text', 'required' => true, 'half' => true, 'suggestions' => Product::query()->distinct()->orderBy('category')->pluck('category')],
            ['key' => 'sku', 'label' => 'Código de barras o clave', 'type' => 'text', 'half' => true],
            ['key' => 'price', 'label' => 'Precio', 'type' => 'money', 'required' => true, 'half' => true],
            ['key' => 'min_stock', 'label' => 'Avisar cuando queden', 'type' => 'number', 'default' => 5, 'half' => true],
            ['key' => 'description', 'label' => 'Descripción', 'type' => 'textarea'],
            ['key' => 'image', 'label' => 'Imagen principal', 'type' => 'image'],
            ['key' => 'gallery', 'label' => 'Galería de fotos', 'type' => 'gallery', 'max' => GalleryImage::MAX, 'help' => 'Se ven en el sitio al tocar la foto. Sin fotos se muestra el icono de siempre.'],
            ['key' => 'track_stock', 'label' => 'Controlar existencia', 'type' => 'switch', 'default' => true, 'help' => 'Apágalo en lo que se prepara al momento, como el café.'],
            ['key' => 'is_active', 'label' => 'A la venta', 'type' => 'switch', 'default' => true],
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:60'],
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('products', 'sku')->ignore($record)],
            'price' => ['required', 'numeric', 'min:0', 'max:99999'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:99999'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => PublicUpload::RULES,
            ...$this->galleryRules($record),
            'track_stock' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /* ---------- Inventario ---------- */

    public function inventory(Request $request): Response
    {
        return Inertia::render('admin/Inventory', [
            'products' => Product::query()->where('track_stock', true)->orderBy('name')->get(['id', 'name', 'stock', 'min_stock']),
            'movements' => StockMovement::query()->with(['product:id,name', 'user:id,name'])
                ->when($request->integer('product'), fn ($q, $id) => $q->where('product_id', $id))
                ->latest('id')->paginate(20)->withQueryString(),
            'types' => StockMovement::TYPES,
            'product' => $request->integer('product') ?: null,
        ]);
    }

    public function move(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'type' => ['required', 'in:entry,adjust,waste'],
            'quantity' => ['required', 'integer', 'min:0', 'max:99999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($data) {
            $product = Product::query()->lockForUpdate()->findOrFail($data['product_id']);

            // Entrada suma, merma resta y ajuste captura lo que se contó.
            $delta = (int) match ($data['type']) {
                'entry' => $data['quantity'],
                'waste' => -$data['quantity'],
                default => $data['quantity'] - $product->stock,
            };

            if ($data['type'] !== 'adjust' && $product->stock + $delta < 0) {
                throw ValidationException::withMessages(['quantity' => "Solo hay {$product->stock} en existencia."]);
            }

            StockMovement::record($product, $data['type'], $delta, $data['note'] ?? null);
        });

        return $this->toast('success', 'Existencia actualizada.');
    }
}
