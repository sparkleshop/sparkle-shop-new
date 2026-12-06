@extends('layouts.owner')
@section('title', __('Settings'))
@section('content')
    <div class="mb-8">
        <p class="eyebrow">{{ __('Make Sparkle yours') }}</p>
        <h1 class="mt-2 text-3xl font-bold">{{ __('Settings') }}</h1>
    </div>
    <form action="{{ route('owner.settings.update') }}" method="POST" enctype="multipart/form-data" class="glass-card grid max-w-2xl gap-5 p-5 sm:p-7">
        @csrf
        @method('PUT')
        <label>
            {{ __('WhatsApp number for orders') }}
            <input class="field" name="owner_whatsapp" inputmode="tel" placeholder="+20..." value="{{ $settings->owner_whatsapp }}">
            <span class="mt-1 block text-sm text-slate-100">{{ __('Use the full international number with country code.') }}</span>
        </label>
        <label>
            {{ __('Currency') }}
            <select class="field" name="currency">
                @foreach(['EGP','USD','EUR','SAR','AED','GBP'] as $currency)
                    <option value="{{ $currency }}" @selected($settings->currency === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </label>
        <label>
            {{ __('Sticker price') }}
            <input class="field" name="sticker_price" type="number" min="0" max="99999999.99" step="0.01" required value="{{ old('sticker_price', $settings->sticker_price) }}">
        </label>
        <label>
            {{ __('Low stock threshold') }}
            <input class="field" name="low_stock_threshold" type="number" min="0" step="1" required value="{{ old('low_stock_threshold', $settings->low_stock_threshold) }}">
        </label>
        <label>
            {{ __('Logo image') }}
            <input class="field" type="file" name="logo" accept=".jpg,.jpeg,.png,.webp">
            <span class="mt-1 block text-sm text-slate-100">{{ __('JPG, PNG or WebP · maximum 2 MB') }}</span>
        </label>
        @if($settings->logo)
            <div class="flex items-center gap-4">
                <img src="{{ asset('storage/'.$settings->logo) }}" alt="{{ __('Current Sparkle logo') }}" class="h-16 w-16 rounded-xl object-cover">
                <label class="flex items-center gap-2">
                    <input type="checkbox" name="remove_logo" value="1">
                    {{ __('Remove current logo') }}
                </label>
            </div>
        @endif
        <button class="button-primary sm:w-fit" type="submit">{{ __('Save settings') }}</button>
    </form>
    <section class="glass-card mt-6 max-w-2xl p-5 sm:p-7">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold">{{ __('Google Sheet sync') }}</h2>
                <p class="mt-2 text-sm text-slate-100">{{ __('Integration') }}: {{ $sheetIntegration ? __('On') : __('Off') }}</p>
                <p class="mt-1 text-sm text-slate-100">{{ __('Last sync') }}: {{ $settings->sheet_last_synced_at?->format('M j, Y · H:i:s') ?? __('Never') }}</p>
                <p class="mt-1 text-sm text-slate-100">{{ __('Last error') }}: {{ $settings->sheet_last_error ?: __('OK') }}</p>
                <p class="mt-1 text-sm text-slate-100">{{ __('Stickers') }}: {{ $stickerCount }}</p>
                <p class="mt-1 text-sm text-slate-100">{{ __('Stickers without a photo') }}: {{ $stickerMissingPhotoCount }}</p>
                <p class="mt-3 text-sm text-slate-100">{{ __('Currency is global. Choose the currency for all products here, for example GBP.') }}</p>
            </div>
            <form action="{{ route('owner.settings.sync') }}" method="POST">
                @csrf
                <button class="button-primary" type="submit">{{ __('Sync now') }}</button>
            </form>
        </div>
    </section>
@endsection
