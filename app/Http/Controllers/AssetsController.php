<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssetsController extends Controller
{
    public function index(Request $request): View
    {
        // Validazione difensiva del filtro in query string: anche se una
        // where('status', ...) parametrizzata non è a rischio SQL injection,
        // limitiamo comunque l'input ai soli valori validi dell'enum.
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:in_stock,deployed,maintenance,retired'],
        ]);

        $status = $validated['status'] ?? '';

        $assets = Asset::query()
            ->with(['profile', 'currentAssignment.site.customer'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderBy('status')
            ->orderBy('serial_number')
            ->paginate(15)
            ->withQueryString();

        $counts = Asset::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('assets.index', [
            'assets' => $assets,
            'counts' => $counts,
            'currentStatus' => $status,
        ]);
    }
}
