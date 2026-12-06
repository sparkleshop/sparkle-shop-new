@extends('layouts.owner')
@section('title', __('Completed orders'))
@section('content')
    <div class="mb-8">
        <p class="eyebrow">{{ __('All wrapped up') }}</p>
        <h1 class="mt-2 text-3xl font-bold">{{ __('Completed orders') }}</h1>
    </div>
    @forelse($orders as $order)
        <article class="glass-card mb-4 p-5">
            <div class="flex justify-between gap-4">
                <div>
                    <h2 class="font-bold">{{ $order->customer_name }} · {{ __('Order #:id', ['id' => $order->public_id]) }}</h2>
                    <p class="mt-1 text-sm text-slate-100">{{ $order->done_at?->format('M j, Y · H:i') }}</p>
                </div>
                <strong>{{ \App\Support\PriceFormatter::format($order->total, $order->currency) }}</strong>
            </div>
            <ul class="mt-4 text-sm text-slate-100">
                @foreach($order->items as $item)
                    <li>{{ $item->quantity }} × {{ $item->product_name }}@if($item->product_code) · {{ __('Code: :code', ['code' => $item->product_code]) }}@endif — {{ \App\Support\PriceFormatter::format($item->unit_price, $item->currency) }}</li>
                @endforeach
            </ul>
        </article>
    @empty
        <p class="glass-card p-6 text-slate-100">{{ __('Completed orders will appear here.') }}</p>
    @endforelse
@endsection
