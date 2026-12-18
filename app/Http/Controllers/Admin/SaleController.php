<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Sale;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:40'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return Inertia::render('admin/sales/Index', [
            'sales' => Sale::query()->with(['user:id,name', 'payments:id,sale_id,method,status'])
                ->when($filters['search'] ?? null, fn ($q, $s) => $q->where('folio', 'like', "%$s%"))
                ->when($filters['date'] ?? null, fn ($q, $d) => $q->whereDate('created_at', $d))
                ->latest('id')->paginate(20)->withQueryString(),
            'filters' => (object) $filters,
            'methods' => Payment::METHODS,
        ]);
    }

    public function show(Sale $sale): Response
    {
        return Inertia::render('admin/sales/Show', [
            'sale' => $sale->load(['items', 'payments', 'user:id,name']),
            'methods' => Payment::METHODS,
        ]);
    }

    public function ticket(Sale $sale, Settings $settings): View
    {
        return view('ticket', [
            'sale' => $sale->load(['items', 'payments', 'user:id,name']),
            'business' => $settings->public(),
        ]);
    }
}
