<?php

namespace Modules\Lunch\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Lunch\Models\Dish;
use Modules\Lunch\Models\Order;

class LunchController extends Controller
{
    public function index(Request $request): View
    {
        $today = LocalDate::today();
        $manages = $request->user()->can('lunch.manage');
        $month = Order::query()->with(['dish', 'user:id,name'])
            ->whereHas('dish', fn ($query) => $query->whereDate('served_on', '>=', $today->copy()->startOfMonth())->whereDate('served_on', '<=', $today->copy()->endOfMonth()))
            ->when(! $manages, fn ($query) => $query->where('user_id', $request->user()->id))->get();

        return view('lunch::index', [
            'dishes' => Dish::query()->whereDate('served_on', '>=', $today)->orderBy('served_on')->orderBy('name')->get(),
            'mine' => Order::query()->where('user_id', $request->user()->id)->get()->keyBy('dish_id'),
            'todays' => $manages ? $month->filter(fn (Order $order) => $order->dish->served_on->isSameDay($today))->sortBy('dish.name') : collect(),
            'totals' => $month->groupBy('user_id')->map(fn ($orders): array => [
                'name' => $orders->first()->user->name,
                'total' => $orders->reduce(fn (string $sum, Order $order) => bcadd($sum, bcmul((string) $order->price, (string) $order->quantity, 2), 2), '0.00'),
            ])->sortBy('name'),
            'today' => $today,
        ]);
    }

    public function dish(Request $request): RedirectResponse
    {
        Dish::query()->create($request->validate([
            'served_on' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:150'],
            'supplier' => ['nullable', 'string', 'max:150'],
            'price' => ['required', 'decimal:0,2', 'min:0', 'max:1000'],
            'order_by' => ['required', 'date_format:H:i'],
        ]));

        return back()->with('status', 'Piatto aggiunto.');
    }

    /** Quantità zero toglie l'ordine. Il prezzo resta quello del momento in cui si ordina. */
    public function order(Request $request, Dish $lunchDish): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:10'], 'note' => ['nullable', 'string', 'max:255']]);
        if (! $lunchDish->isOpen()) {
            return back()->withErrors(['quantity' => 'L’orario per ordinare è passato.']);
        }
        $where = ['dish_id' => $lunchDish->id, 'user_id' => $request->user()->id];
        if ((int) $data['quantity'] === 0) {
            Order::query()->where($where)->delete();
        } else {
            Order::query()->updateOrCreate($where, ['quantity' => $data['quantity'], 'price' => $lunchDish->price, 'note' => $data['note'] ?? null]);
        }

        return back()->with('status', 'Ordine salvato.');
    }
}
