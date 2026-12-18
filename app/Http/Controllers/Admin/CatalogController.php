<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GalleryImage;
use App\Support\PublicUpload;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Altas, bajas y cambios de los catálogos. Cada catálogo solo describe sus
 * columnas, sus campos y sus reglas; las pantallas admin/catalog son comunes.
 */
abstract class CatalogController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;

    /** Nombre del módulo: sirve para rutas, permisos y carpeta de imágenes. */
    protected string $module;

    protected string $title;

    protected string $subtitle = '';

    protected string $createLabel = 'Nuevo';

    /** @var array<int, string> */
    protected array $searchable = ['name'];

    /** @return array<int, array{key: string, label: string, type?: string}> */
    abstract protected function columns(): array;

    /** @return array<string, mixed> */
    abstract protected function row(Model $record): array;

    /** @return array<int, array<string, mixed>> */
    abstract protected function fields(): array;

    /** @return array<string, mixed> */
    abstract protected function rules(?Model $record): array;

    protected function query(): Builder
    {
        return $this->model::query()->latest('id');
    }

    /** @return array<string, mixed> */
    protected function values(Model $record): array
    {
        return $record->only(array_column($this->fields(), 'key'));
    }

    /** @param  array<string, mixed>  $data */
    protected function saved(Model $record, array $data): void {}

    /**
     * Reglas de los catálogos con galería (modelos con HasGallery).
     *
     * @return array<string, mixed>
     */
    protected function galleryRules(?Model $record): array
    {
        $kept = $record ? $record->gallery()->whereKeyNot((array) request('gallery_remove', []))->count() : 0;

        return [
            'gallery' => ['nullable', 'array', function (string $attribute, mixed $value, Closure $fail) use ($kept) {
                if (is_array($value) && $kept + count($value) > GalleryImage::MAX) {
                    $fail('La galería admite hasta '.GalleryImage::MAX.' fotos. Quita alguna antes de agregar más.');
                }
            }],
            'gallery.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'gallery_remove' => ['nullable', 'array'],
            'gallery_remove.*' => ['integer'],
        ];
    }

    /** Motivo por el que no se puede eliminar, o null si sí se puede. */
    protected function blocked(Model $record): ?string
    {
        return null;
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));

        return Inertia::render('admin/catalog/Index', [
            'meta' => $this->meta(),
            'columns' => $this->columns(),
            'rows' => $this->query()
                ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($search) {
                    foreach ($this->searchable as $column) {
                        $q->orWhere($column, 'like', "%$search%");
                    }
                }))
                ->paginate(15)->withQueryString()
                ->through(fn (Model $r) => ['id' => $r->getKey(), ...$this->row($r)]),
            'search' => $search,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/catalog/Form', [
            'meta' => $this->meta(),
            'fields' => $this->fields(),
            'record' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function edit(string $id): Response
    {
        $record = $this->model::query()->findOrFail($id);

        return Inertia::render('admin/catalog/Form', [
            'meta' => $this->meta(),
            'fields' => $this->fields(),
            'record' => ['id' => $record->getKey(), ...$this->values($record)],
        ]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        return $this->save($request, $this->model::query()->findOrFail($id));
    }

    public function destroy(string $id): RedirectResponse
    {
        $record = $this->model::query()->findOrFail($id);

        if ($reason = $this->blocked($record)) {
            return $this->toast('error', $reason);
        }

        $image = in_array('image', $record->getFillable(), true) ? $record->getAttribute('image') : null;
        $record->delete();
        PublicUpload::delete($image);

        return $this->toast('success', 'Se eliminó correctamente.');
    }

    protected function toast(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }

    private function save(Request $request, ?Model $record): RedirectResponse
    {
        $data = $request->validate($this->rules($record));
        $record ??= new $this->model;

        if (in_array('image', $record->getFillable(), true)) {
            $data['image'] = PublicUpload::replace($request->file('image'), $record->getAttribute('image'), $this->module);
        }

        $record->fill($data)->save();
        $this->saved($record, $data);

        if (method_exists($record, 'syncGallery')) {
            $record->syncGallery($request->file('gallery', []), $data['gallery_remove'] ?? []);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó correctamente.']);

        return redirect("/admin/{$this->module}");
    }

    /** @return array<string, mixed> */
    private function meta(): array
    {
        return [
            'module' => $this->module,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'createLabel' => $this->createLabel,
        ];
    }
}
