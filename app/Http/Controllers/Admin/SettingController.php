<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MercadoPagoService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SettingController extends Controller
{
    public function edit(Settings $settings): Response
    {
        $values = [];

        foreach (array_keys(Settings::DEFAULTS) as $key) {
            // Las credenciales nunca se mandan al navegador: solo si ya están capturadas.
            $values[$key] = in_array($key, Settings::SECRETS, true) ? '' : $settings->get($key);
        }

        return Inertia::render('admin/Settings', [
            'values' => $values,
            'saved' => collect(Settings::SECRETS)->mapWithKeys(fn ($k) => [$k => $settings->get($k) !== '']),
            'webhookUrl' => route('webhooks.mercadopago'),
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $time = ['required', 'date_format:H:i'];
        $count = ['required', 'integer', 'min:0', 'max:500'];
        $url = ['nullable', 'url:http,https', 'max:500'];

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'whatsapp' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:300'],
            'hours' => ['nullable', 'string', 'max:300'],
            'maps_url' => $url, 'facebook' => $url, 'instagram' => $url, 'tiktok' => $url,
            'hotel_capacity' => $count, 'daycare_capacity' => $count, 'grooming_capacity' => $count,
            'grooming_start' => $time,
            'grooming_end' => [...$time, 'after:grooming_start'],
            'grooming_interval' => ['required', 'integer', 'min:15', 'max:480'],
            'checkin_time' => $time, 'checkout_time' => $time,
            'closed_weekdays' => ['nullable', 'string', 'regex:/^[0-6](,[0-6])*$/'],
            'blocked_dates' => ['nullable', 'string', 'max:5000', 'regex:/^[\d\-\s,]*$/'],
            'hold_minutes' => ['required', 'integer', 'min:10', 'max:1440'],
            'max_days_ahead' => ['required', 'integer', 'min:1', 'max:730'],
            'point_terminal_id' => ['nullable', 'string', 'max:120'],
            ...array_fill_keys(Settings::SECRETS, ['nullable', 'string', 'max:500']),
            'clear' => ['nullable', 'array'],
            'clear.*' => ['in:'.implode(',', Settings::SECRETS)],
        ]);

        foreach (Settings::SECRETS as $key) {
            // Vacío significa "déjala como está"; para quitarla se marca explícitamente.
            if (blank($data[$key] ?? null)) {
                unset($data[$key]);
            }

            if (in_array($key, $data['clear'] ?? [], true)) {
                $data[$key] = '';
            }
        }

        $settings->put($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuración guardada.']);

        return back();
    }

    public function terminals(MercadoPagoService $mp): JsonResponse
    {
        return $this->attempt(fn () => ['terminals' => collect($mp->terminals())->map(fn ($t) => [
            'id' => $t['id'], 'mode' => $t['operating_mode'] ?? null,
        ])]);
    }

    public function enableTerminal(Request $request, MercadoPagoService $mp, Settings $settings): JsonResponse
    {
        $id = $request->validate(['id' => ['required', 'string', 'max:120']])['id'];

        return $this->attempt(function () use ($mp, $settings, $id) {
            $mp->enableTerminal($id);
            $settings->put(['point_terminal_id' => $id]);

            return ['id' => $id];
        });
    }

    private function attempt(callable $action): JsonResponse
    {
        try {
            return response()->json($action());
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
