<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('owner.dashboard', ['orders' => Order::query()->where('status', 'pending')->with('items')->latest()->get()]);
    }

    public function completed(): View
    {
        return view('owner.completed', ['orders' => Order::query()->where('status', 'done')->with('items')->latest()->get()]);
    }

    public function markDone(Order $order): RedirectResponse
    {
        $order->update(['status' => 'done', 'done_at' => now()]);

        return back()->with('success', __('Order marked done.'));
    }
}
