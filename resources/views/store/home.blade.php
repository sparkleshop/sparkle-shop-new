@extends('layouts.store')
@section('title', __('Home'))
@section('content')
    <section class="mb-10 text-center sm:mb-14">
        <p class="eyebrow">{{ __('Small things. Big sparkle.') }}</p>
        <h1 class="mt-3 text-4xl font-black tracking-tight sm:text-6xl">{{ __('Find your next favorite') }}</h1>
        <p class="mx-auto mt-4 max-w-xl text-base text-slate-100">{{ __('Brighten your desk, your devices, and your everyday.') }}</p>
    </section>
    <div class="mb-8 flex flex-wrap justify-center gap-3">
        @php($categories = ['stickers' => __('Stickers'), 'keyboards' => __('Keyboards'), 'sets' => __('Sets')])
        @foreach($categories as $slug => $title)
            <a class="category-pill {{ $category === $slug ? 'bg-violet-700 border-violet-300 shadow-lg' : '' }}" href="{{ route('home', ['category' => $slug]) }}" @if($category === $slug) aria-current="page" @endif>{{ $title }}</a>
        @endforeach
    </div>
    <section id="{{ $category }}" class="mb-12 scroll-mt-8">
        <div class="mb-5 flex items-end justify-between">
            <div>
                <p class="eyebrow">{{ __('Made to make you smile') }}</p>
                <h2 class="text-2xl font-bold sm:text-3xl">{{ $categories[$category] }}</h2>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
            @forelse($products as $product)
                <article class="glass-card product-card overflow-hidden">
                    <div class="product-art">
                            @if($product->image_path)
                                <img src="{{ asset('storage/'.$product->image_path) }}" alt="{{ $product->name }}" class="h-full w-full object-cover">
                            @elseif($product->image_url)
                                <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="h-full w-full object-cover">
                            @elseif($product->image)
                            <img src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->name }}" class="h-full w-full object-cover">
                        @else
                            <span class="placeholder-sparkle">✦</span>
                        @endif
                    </div>
                    <div class="p-4">
                        <h3 class="font-semibold">{{ $product->name }}</h3>
                        <p class="mt-1 text-sm text-slate-100">{{ \App\Support\PriceFormatter::format($product->price, $settings->currency) }}</p>
                            @if($sheetIntegration && $category === 'stickers')
                                @php($stockStatus = $product->stockStatus($settings->low_stock_threshold))
                                <p class="mt-2 text-xs font-semibold text-slate-100">{{ $stockStatus === 'out_of_stock' ? __('Out of stock') : ($stockStatus === 'low_stock' ? __('Low in stock') : __('In stock')) }}</p>
                                @if($stockStatus === 'low_stock')
                                    <p class="mt-1 text-xs text-slate-100">{{ __('Only :quantity left', ['quantity' => $product->availableQuantity()]) }}</p>
                                @endif
                            @endif
                        <form action="{{ route('cart.add', $product) }}" method="POST" class="mt-4">
                            @csrf
                            <input type="hidden" name="category" value="{{ $category }}">
                                @if($sheetIntegration && $category === 'stickers' && $product->availableQuantity() === 0)
                                    <button class="button-primary w-full" type="button" disabled>{{ __('Out of stock') }}</button>
                                @else
                                    <button class="button-primary w-full" type="submit">{{ __('Add') }}</button>
                                @endif
                        </form>
                    </div>
                </article>
            @empty
                <p class="glass-card col-span-full p-6 text-slate-100">{{ __('New favorites are on their way. Check back soon.') }}</p>
            @endforelse
        </div>
    </section>
@endsection
