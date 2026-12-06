@extends('layouts.store')
@section('title', __('Your profile'))
@section('content')
    <div class="mb-8">
        <p class="eyebrow">{{ __('Your details, your orders') }}</p>
        <h1 class="mt-2 text-3xl font-bold sm:text-4xl">{{ __('Your profile') }}</h1>
    </div>
    @if(session('profile_required'))
        <div class="glass-card mb-5 p-4 text-amber-100">{{ __(session('profile_required')) }}</div>
    @endif
    <section class="glass-card p-5 sm:p-7">
        <h2 class="text-xl font-bold">{{ __('Saved details') }}</h2>
        <form action="{{ route('profile.update') }}" method="POST" class="mt-5 grid gap-4 sm:grid-cols-2">
            @csrf
            @method('PUT')
            <label>
                {{ __('Your name') }}
                <input class="field" name="name" required maxlength="120" value="{{ old('name', $customer?->name) }}">
            </label>
            <label>
                {{ __('WhatsApp phone') }}
                <input class="field" name="phone" required inputmode="tel" value="{{ old('phone', $customer?->phone) }}">
            </label>
            <label class="sm:col-span-2">
                {{ __('Location') }}
                <input class="field" name="location" required maxlength="255" value="{{ old('location', $customer?->location) }}">
            </label>
            <div class="sm:col-span-2">
                <button class="button-primary" type="submit">{{ __('Save changes') }}</button>
            </div>
        </form>
    </section>
    <section class="mt-10">
        <div class="mb-5 flex items-end justify-between">
            <div>
                <p class="eyebrow">{{ __('Every good thing, in one place') }}</p>
                <h2 class="text-2xl font-bold">{{ __('Order history') }}</h2>
            </div>
            <a class="nav-link" href="{{ route('owner.login') }}">{{ __('Owner login') }}</a>
        </div>
        @forelse($orders as $order)
            <article class="glass-card mb-4 p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-slate-100">{{ $order->created_at->format('M j, Y · H:i') }}</p>
                        <p class="mt-1 font-semibold">{{ __('Order #:id', ['id' => $order->public_id]) }}</p>
                    </div>
                    <span class="status-pill {{ $order->status === 'done' ? 'status-done' : '' }}">{{ $order->status === 'done' ? __('Done') : __('Pending') }}</span>
                </div>
                <ul class="my-4 grid gap-1 text-sm text-slate-100">
                    @foreach($order->items as $item)
                        <li>{{ $item->quantity }} × {{ $item->product_name }}@if($item->product_code) · {{ __('Code: :code', ['code' => $item->product_code]) }}@endif · {{ \App\Support\PriceFormatter::format($item->unit_price, $item->currency) }}</li>
                    @endforeach
                </ul>
                <div class="flex flex-wrap items-center justify-between gap-4 border-t border-white/15 pt-4">
                    <strong>{{ __('Total') }}: {{ \App\Support\PriceFormatter::format($order->total, $order->currency) }}</strong>
                    @if($settings->owner_whatsapp)
                        <a class="button-whatsapp" href="https://wa.me/{{ preg_replace('/\D+/', '', $settings->owner_whatsapp) }}?text={{ rawurlencode(app(\App\Support\OrderWhatsAppMessage::class)->build($order)) }}" target="_blank" rel="noopener">{{ __('Send order on WhatsApp') }}</a>
                    @else
                        <span class="text-sm text-slate-100">{{ __('Your order has been received. We will be in touch soon.') }}</span>
                    @endif
                </div>
            </article>
        @empty
            <p class="glass-card p-6 text-slate-100">{{ __('Your orders will appear here.') }}</p>
        @endforelse
    </section>
@endsection
