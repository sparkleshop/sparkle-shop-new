<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Setting;
use App\Support\CustomerIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private readonly CustomerIdentity $identity) {}

    public function show(Request $request): View
    {
        $customer = $request->attributes->get('sparkle_customer') ?? $this->identity->current($request);

        return view('store.profile', ['customer' => $customer, 'orders' => $customer?->orders()->with('items')->latest()->get() ?? collect(), 'settings' => Setting::current()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:120'], 'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9() .-]{7,32}$/'], 'location' => ['required', 'string', 'max:255']]);
        $phone = preg_replace('/\D+/', '', $validated['phone']);
        if (strlen($phone) < 7 || strlen($phone) > 15) {
            return back()->withErrors(['phone' => __('Enter a valid international phone number.')])->withInput();
        }
        if (! str_starts_with($validated['phone'], '+') && strlen($phone) === 10) {
            $phone = '20'.$phone;
        }

        $customer = $request->attributes->get('sparkle_customer') ?? $this->identity->current($request);
        $token = null;
        if (! $customer) {
            $token = Str::random(80);
            $customer = Customer::query()->create(['token_hash' => hash('sha256', $token)]);
        }
        $customer->fill(['name' => $validated['name'], 'phone' => $phone, 'location' => $validated['location']])->save();

        $response = redirect()->route('profile')->with('success', __('Your profile has been saved.'));
        if ($token) {
            $response->withCookie(cookie(CustomerIdentity::COOKIE, $token, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));
        }

        return $response;
    }
}
