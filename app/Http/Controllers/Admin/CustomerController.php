<?php

namespace App\Http\Controllers\Admin;

use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\BookingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends CatalogController
{
    protected string $model = Customer::class;

    protected string $module = 'customers';

    protected string $title = 'Clientes y mascotas';

    protected string $subtitle = 'Se registran solos al reservar; aquí puedes corregirlos.';

    protected string $createLabel = 'Nuevo cliente';

    protected array $searchable = ['name', 'phone', 'email'];

    protected function query(): Builder
    {
        return Customer::query()->with('pets:id,customer_id,name')->withCount('reservations')->orderBy('name');
    }

    protected function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Cliente'],
            ['key' => 'phone', 'label' => 'Teléfono'],
            ['key' => 'pets', 'label' => 'Mascotas'],
            ['key' => 'reservations_count', 'label' => 'Reservaciones'],
        ];
    }

    protected function row(Model $record): array
    {
        /** @var Customer $record */
        return [
            ...$record->only(['name', 'phone', 'reservations_count']),
            'pets' => $record->pets->pluck('name')->join(', ') ?: '—',
        ];
    }

    protected function fields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nombre', 'type' => 'text', 'required' => true],
            ['key' => 'phone', 'label' => 'Teléfono (10 dígitos)', 'type' => 'text', 'required' => true, 'half' => true],
            ['key' => 'email', 'label' => 'Correo', 'type' => 'text', 'half' => true],
            ['key' => 'notes', 'label' => 'Notas', 'type' => 'textarea'],
        ];
    }

    protected function rules(?Model $record): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'digits:10', Rule::unique('customers', 'phone')->ignore($record)],
            'email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        return parent::store($request->merge(['phone' => BookingService::phone($request->input('phone'))]));
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        return parent::update($request->merge(['phone' => BookingService::phone($request->input('phone'))]), $id);
    }

    protected function blocked(Model $record): ?string
    {
        return $record->reservations()->exists() ? 'No se puede eliminar: tiene reservaciones registradas.' : null;
    }

    public function show(Customer $customer): Response
    {
        return Inertia::render('admin/Customer', [
            'customer' => $customer->load('pets'),
            'reservations' => $customer->reservations()->latest('id')->limit(30)->get(['id', 'code', 'status', 'starts_on', 'total']),
            'sizes' => Service::SIZES,
            'statuses' => Reservation::STATUSES,
        ]);
    }

    public function savePet(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'breed' => ['nullable', 'string', 'max:80'],
            'size' => ['required', Rule::in(array_keys(Service::SIZES))],
            'long_hair' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $pet = ! empty($data['id']) ? $customer->pets()->findOrFail($data['id']) : $customer->pets()->make();
        unset($data['id']);
        $pet->fill($data)->save();

        return $this->toast('success', 'Mascota guardada.');
    }
}
