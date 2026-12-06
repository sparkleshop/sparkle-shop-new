@extends('layouts.store')
@section('title', __('Your cart'))
@section('content')
    <div class="mb-8">
        <p class="eyebrow">{{ __('Almost yours') }}</p>
        <h1 class="mt-2 text-3xl font-bold sm:text-4xl">{{ __('Your cart') }}</h1>
    </div>
    @if(count($cart) === 0 || $products->isEmpty())
        <section class="glass-card px-6 py-14 text-center">
            <div class="placeholder-sparkle mx-auto">✦</div>
            <h2 class="mt-4 text-xl font-bold">{{ __('Your cart is waiting for a little sparkle') }}</h2>
            <p class="mt-2 text-slate-100">{{ __('Add something you love and it will show up here.') }}</p>
            <a class="button-primary mt-6 inline-flex" href="{{ route('home') }}">{{ __('Explore the shop') }}</a>
        </section>
    @else
        <div class="grid gap-6 lg:grid-cols-[1fr_320px]">
            <section class="grid gap-4">
                @foreach($cart as $id => $quantity)
                    @if($product = $products->get($id))
                        <article class="glass-card flex gap-4 p-4">
                            <div class="product-art h-24 w-24 shrink-0 rounded-2xl">
                                @if($product->image_path)
                                    <img src="{{ asset('storage/'.$product->image_path) }}" alt="{{ $product->name }}" class="h-full w-full rounded-2xl object-cover">
                                @elseif($product->image_url)
                                    <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="h-full w-full rounded-2xl object-cover">
                                @elseif($product->image)
                                    <img src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->name }}" class="h-full w-full rounded-2xl object-cover">
                                @else
                                    <span class="placeholder-sparkle">✦</span>
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <h2 class="font-semibold">{{ $product->name }}</h2>
                                <p class="mt-1 text-sm text-slate-100">{{ \App\Support\PriceFormatter::format($product->price, $settings->currency) }} {{ __('each') }}</p>
                                <div class="mt-3 flex items-center gap-2">
                                    <form action="{{ route('cart.update', $product) }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="quantity" value="{{ max(1, $quantity - 1) }}">
                                        <button class="quantity-button" aria-label="{{ __('Decrease quantity') }}">−</button>
                                    </form>
                                    <span>{{ $quantity }}</span>
                                    <form action="{{ route('cart.update', $product) }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="quantity" value="{{ min(99, $quantity + 1) }}">
                                        <button class="quantity-button" aria-label="{{ __('Increase quantity') }}">+</button>
                                    </form>
                                    <form action="{{ route('cart.remove', $product) }}" method="POST" class="ml-auto">
                                        @csrf
                                        <button class="text-sm text-rose-100 underline">{{ __('Remove') }}</button>
                                    </form>
                                </div>
                            </div>
                            <strong class="self-center text-right text-sm">{{ \App\Support\PriceFormatter::format($product->price * $quantity, $settings->currency) }}</strong>
                        </article>
                    @endif
                @endforeach
            </section>
            <aside class="glass-card h-fit p-5">
                <h2 class="text-lg font-bold">{{ __('Order summary') }}</h2>
                <div class="mt-5 flex justify-between border-t border-white/15 pt-4">
                    <span>{{ __('Total') }}</span>
                    <strong>{{ \App\Support\PriceFormatter::format($total, $settings->currency) }}</strong>
                </div>
                <form action="{{ route('orders.store') }}" method="POST" class="mt-5">
                    @csrf
                    <button class="button-primary w-full" type="submit">{{ __('Place order') }}</button>
                </form>
                <p class="mt-3 text-xs text-slate-100">{{ __('You will confirm your order with us on WhatsApp.') }}</p>
            </aside>
        </div>
    @endif
@endsection
