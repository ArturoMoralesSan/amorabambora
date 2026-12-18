<?php

namespace App\Http\Controllers\Admin;

use App\Models\Coupon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CouponController extends CatalogController
{
    protected string $model = Coupon::class;

    protected string $module = 'coupons';

    protected string $title = 'Cupones';

    protected string $subtitle = 'Códigos que el cliente escribe al reservar o que se capturan en el punto de venta.';

    protected string $createLabel = 'Nuevo cupón';

    protected array $searchable = ['code', 'description'];

    protected function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código'],
            ['key' => 'value', 'label' => 'Descuento'],
            ['key' => 'used', 'label' => 'Usos'],
            ['key' => 'dates', 'label' => 'Vigencia'],
            ['key' => 'is_active', 'label' => 'Estado', 'type' => 'active'],
        ];
    }

    protected function row(Model $record): array
    {
        /** @var Coupon $record */
        return [
            ...$record->only(['code', 'is_active']),
            'value' => OfferController::value($record),
            'used' => $record->uses().($record->max_uses ? " de {$record->max_uses}" : ''),
            'dates' => OfferController::dates($record),
        ];
    }

    protected function fields(): array
    {
        return [
            ['key' => 'code', 'label' => 'Código', 'type' => 'text', 'required' => true, 'half' => true, 'help' => 'Letras y números, sin espacios.'],
            ['key' => 'description', 'label' => 'Nota interna', 'type' => 'text', 'half' => true],
            ['key' => 'type', 'label' => 'Tipo de descuento', 'type' => 'select', 'options' => ['percent' => 'Porcentaje', 'fixed' => 'Cantidad fija ($)'], 'default' => 'percent', 'half' => true],
            ['key' => 'value', 'label' => 'Descuento', 'type' => 'money', 'required' => true, 'half' => true],
            ['key' => 'min_total', 'label' => 'Compra mínima', 'type' => 'money', 'default' => 0, 'half' => true],
            ['key' => 'max_uses', 'label' => 'Límite de usos', 'type' => 'number', 'half' => true, 'help' => 'Vacío = sin límite.'],
            ['key' => 'max_uses_per_customer', 'label' => 'Usos por cliente', 'type' => 'number', 'half' => true, 'default' => 1, 'help' => 'Solo en reservaciones; vacío = sin límite.'],
            ['key' => 'starts_on', 'label' => 'Empieza', 'type' => 'date', 'half' => true],
            ['key' => 'ends_on', 'label' => 'Termina', 'type' => 'date', 'half' => true],
            ['key' => 'is_active', 'label' => 'Activo', 'type' => 'switch', 'default' => true],
        ];
    }

    protected function values(Model $record): array
    {
        return [
            ...parent::values($record),
            'starts_on' => $record->starts_on?->toDateString(),
            'ends_on' => $record->ends_on?->toDateString(),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        return parent::store($this->upper($request));
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        return parent::update($this->upper($request), $id);
    }

    private function upper(Request $request): Request
    {
        return $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
    }

    protected function rules(?Model $record): array
    {
        return [
            'code' => ['required', 'alpha_dash:ascii', 'max:40', Rule::unique('coupons', 'code')->ignore($record)],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'gt:0', request('type') === 'percent' ? 'max:100' : 'max:99999'],
            'min_total' => ['required', 'numeric', 'min:0', 'max:99999'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_customer' => ['nullable', 'integer', 'min:1'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['boolean'],
        ];
    }
}
