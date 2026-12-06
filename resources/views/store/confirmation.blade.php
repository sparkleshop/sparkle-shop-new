@extends('layouts.store')
@section('title', __('Order received'))
@section('content')
    <section class="glass-card mx-auto max-w-2xl p-6 text-center sm:p-10">
        <div class="placeholder-sparkle mx-auto">✓</div>
        <p class="eyebrow mt-5">{{ __('Order #:id', ['id' => $order->public_id]) }}</p>
        <h1 class="mt-2 text-3xl font-bold">{{ __('Your order is in!') }}</h1>
        <p class="mt-3 text-slate-100">{{ __('We saved your order. Thank you for shopping with Sparkle.') }}</p>
        <div class="my-7 rounded-2xl border border-white/15 p-4 text-left">
            @foreach($order->items as $item)
                <div class="flex justify-between gap-4 py-2 text-sm">
                    <span>{{ $item->quantity }} × {{ $item->product_name }}@if($item->product_code) · {{ __('Code: :code', ['code' => $item->product_code]) }}@endif</span>
                    <span>{{ \App\Support\PriceFormatter::format($item->unit_price * $item->quantity, $item->currency) }}</span>
                </div>
            @endforeach
            <div class="mt-2 flex justify-between border-t border-white/15 pt-4 font-bold">
                <span>{{ __('Total') }}</span>
                <span>{{ \App\Support\PriceFormatter::format($order->total, $order->currency) }}</span>
            </div>
        </div>
        @if($settings->owner_whatsapp)
            <a class="button-whatsapp inline-flex" href="https://wa.me/{{ preg_replace('/\D+/', '', $settings->owner_whatsapp) }}?text={{ rawurlencode($message) }}" target="_blank" rel="noopener">{{ __('Send order on WhatsApp') }}</a>
        @else
            <p class="text-emerald-100">{{ __('Your order has been received. We will be in touch soon.') }}</p>
        @endif
        <a class="mt-5 block text-sm text-slate-100 underline" href="{{ route('profile') }}">{{ __('View your profile and orders') }}</a>
    </section>
@endsection
