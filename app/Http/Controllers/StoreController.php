<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Support\CustomerIdentity;
use App\Support\OrderWhatsAppMessage;
use App\Support\StickerSheetSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StoreController extends Controller
{
    private const CATEGORIES = ['stickers', 'keyboards', 'sets'];

    public function __construct(
        private readonly CustomerIdentity $identity,
        private readonly StickerSheetSync $stickerSheetSync,
    ) {}

    public function index(Request $request): View
    {
        $category = $request->query('category', 'stickers');
        if (! in_array($category, self::CATEGORIES, true)) {
            $category = 'stickers';
        }
        $settings = Setting::current();
        $this->scheduleSyncIfDue($settings);

        $products = Product::query()->where('category', $category);
        if ($category === 'stickers' && $this->stickerSheetSync->isEnabled()) {
            $products->where('source', 'sheet')->where('is_active', true);
        }

        return view('store.home', [
            'category' => $category,
            'products' => $products->orderBy('name')->get(),
            'settings' => $settings,
            'sheetIntegration' => $this->stickerSheetSync->isEnabled(),
            'customer' => $this->identity->current($request),
        ]);
    }

    public function add(Request $request, Product $product): RedirectResponse
    {
        $cart = session('cart', []);
        $category = $request->input('category', $product->category);
        if (! in_array($category, self::CATEGORIES, true)) {
            $category = $product->category;
        }

        $currentQuantity = (int) ($cart[$product->id] ?? 0);
        if ($this->stickerSheetSync->isEnabled() && $product->category === 'stickers') {
            if ($product->source !== 'sheet' || ! $product->is_active) {
                return redirect()->route('home', ['category' => 'stickers'])
                    ->withErrors(['cart' => __('This sticker is no longer available.')]);
            }
            if ($currentQuantity + 1 > $product->availableQuantity()) {
                return redirect()->route('home', ['category' => $category])
                    ->withErrors(['cart' => __('Only :quantity left of :code', ['quantity' => $product->availableQuantity(), 'code' => $product->sheet_code])]);
            }
        }

        $cart[$product->id] = min(99, $currentQuantity + 1);
        session(['cart' => $cart]);

        return redirect()->route('home', ['category' => $category])->with('success', __('Added to your cart.'));
    }

    public function cart(): View
    {
        $settings = Setting::current();
        $this->scheduleSyncIfDue($settings);
        $cart = session('cart', []);
        $products = Product::query()->whereIn('id', array_keys($cart))->get()->keyBy('id');
        $total = 0;
        foreach ($cart as $id => $quantity) {
            $total += (float) ($products[$id]->price ?? 0) * $quantity;
        }

        return view('store.cart', ['products' => $products, 'cart' => $cart, 'total' => $total, 'settings' => $settings, 'customer' => $this->identity->current(request())]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate(['quantity' => ['required', 'integer', 'between:1,99']]);
        $cart = session('cart', []);
        if ($this->stickerSheetSync->isEnabled() && $product->category === 'stickers') {
            $available = $product->source === 'sheet' && $product->is_active
                ? $product->availableQuantity()
                : 0;
            if ((int) $validated['quantity'] > $available) {
                return back()->withErrors([
                    'cart' => __('Only :quantity left of :code', [
                        'quantity' => $available,
                        'code' => $product->sheet_code ?: $product->name,
                    ]),
                ]);
            }
        }
        if (isset($cart[$product->id])) {
            $cart[$product->id] = (int) $validated['quantity'];
            session(['cart' => $cart]);
        }

        return back();
    }

    public function remove(Product $product): RedirectResponse
    {
        $cart = session('cart', []);
        unset($cart[$product->id]);
        session(['cart' => $cart]);

        return back();
    }

    public function placeOrder(Request $request): RedirectResponse
    {
        $customer = $this->identity->current($request);
        if (! $customer || ! $customer->name || ! $customer->phone || ! $customer->location) {
            return redirect()->route('profile')->with('profile_required', __('Please save your details before placing an order.'));
        }

        $cart = session('cart', []);
        $products = Product::query()->whereIn('id', array_keys($cart))->get()->keyBy('id');
        if ($cart === [] || $products->isEmpty() || count($cart) !== $products->count()) {
            return redirect()->route('cart')->withErrors(['cart' => __('Your cart is empty or contains unavailable products.')]);
        }

        $settings = Setting::current();
        $sheetIntegration = $this->stickerSheetSync->isEnabled();
        $order = DB::transaction(function () use ($customer, $cart, $settings, $sheetIntegration): Order {
            $products = Product::query()
                ->whereIn('id', array_keys($cart))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($products->isEmpty() || count($cart) !== $products->count()) {
                throw ValidationException::withMessages(['cart' => __('Your cart contains unavailable products.')]);
            }

            foreach ($cart as $productId => $quantity) {
                $product = $products[$productId];
                if ($sheetIntegration && $product->category === 'stickers') {
                    $available = $product->source === 'sheet' && $product->is_active
                        ? $product->availableQuantity()
                        : 0;
                    if ($quantity > $available) {
                        throw ValidationException::withMessages([
                            'cart' => __('Only :quantity left of :code', [
                                'quantity' => $available,
                                'code' => $product->sheet_code ?: $product->name,
                            ]),
                        ]);
                    }
                }
            }

            $total = 0;
            foreach ($cart as $productId => $quantity) {
                $total += (float) $products[$productId]->price * $quantity;
            }
            $order = Order::query()->create(['public_id' => (string) Str::ulid(), 'customer_id' => $customer->id, 'customer_name' => $customer->name, 'customer_phone' => $customer->phone, 'customer_location' => $customer->location, 'total' => number_format($total, 2, '.', ''), 'currency' => $settings->currency, 'status' => 'pending']);
            foreach ($cart as $productId => $quantity) {
                $product = $products[$productId];
                $order->items()->create(['product_id' => $product->id, 'product_name' => $product->name, 'product_code' => $product->source === 'sheet' ? $product->sheet_code : null, 'unit_price' => $product->price, 'quantity' => $quantity, 'currency' => $settings->currency]);
                if ($sheetIntegration && $product->source === 'sheet' && $product->category === 'stickers') {
                    $product->increment('pending_sheet_delta', $quantity);
                }
            }

            return $order;
        });

        session()->forget('cart');
        if ($sheetIntegration) {
            $this->scheduleAfterResponse('push');
        }

        return redirect()->route('orders.confirmation', $order->public_id);
    }

    public function confirmation(Request $request, Order $order): View
    {
        abort_unless($this->identity->current($request)?->id === $order->customer_id, 404);

        return view('store.confirmation', ['order' => $order->load('items'), 'settings' => Setting::current(), 'message' => app(OrderWhatsAppMessage::class)->build($order->load('items'))]);
    }

    private function scheduleSyncIfDue(Setting $settings): void
    {
        if ($this->stickerSheetSync->isEnabled()
            && (! $settings->sheet_last_synced_at || $settings->sheet_last_synced_at->lte(now()->subSeconds(60)))) {
            $this->scheduleAfterResponse('syncIfDue');
        }
    }

    private function scheduleAfterResponse(string $operation): void
    {
        app()->terminating(static function () use ($operation): void {
            app(StickerSheetSync::class)->{$operation}();
        });
    }
}
