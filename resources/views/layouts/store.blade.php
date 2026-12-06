<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', __('Sparkle')) · {{ __('Sparkle') }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen text-white antialiased">
        <header class="site-header">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 sm:px-6">
                <a href="{{ route('home') }}" class="flex items-center gap-3 text-xl font-bold tracking-wide">
                    @if(!empty($settings?->logo))
                        <img src="{{ asset('storage/'.$settings->logo) }}" alt="{{ __('Sparkle logo') }}" class="h-10 w-10 rounded-xl object-cover">
                    @else
                        <span class="logo-mark">✦</span>
                    @endif
                    <span>{{ __('Sparkle') }}</span>
                </a>
                <nav class="flex items-center gap-2 text-sm sm:gap-5">
                    <a class="nav-link" href="{{ route('home') }}">{{ __('Home') }}</a>
                    <a class="nav-link" href="{{ route('cart') }}">
                        {{ __('Cart') }}
                        <span class="cart-count">{{ collect(session('cart', []))->sum() }}</span>
                    </a>
                    <a class="nav-link" href="{{ route('profile') }}">{{ __('Profile') }}</a>
                </nav>
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-12">
            @if(session('success'))
                <div class="glass-card mb-6 p-4 text-emerald-100" role="status">{{ __(session('success')) }}</div>
            @endif
            @if($errors->any())
                <div class="glass-card mb-6 p-4 text-rose-100" role="alert">
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ __($error) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </main>
        @if(empty($customer?->name))
            <div id="welcome-dialog" class="welcome-backdrop" role="dialog" aria-modal="true" aria-labelledby="welcome-title">
                <section class="glass-card w-full max-w-md p-6 sm:p-8">
                    <button type="button" class="float-right text-2xl text-white/80" aria-label="{{ __('Dismiss') }}" onclick="document.getElementById('welcome-dialog').remove()">×</button>
                    <p class="eyebrow">{{ __('A little sparkle, just for you') }}</p>
                    <h2 id="welcome-title" class="mt-2 text-2xl font-bold">{{ __('Welcome to Sparkle') }}</h2>
                    <p class="mt-2 text-sm text-slate-100">{{ __('Save your details for a smooth checkout. You can do this later from your profile.') }}</p>
                    <form action="{{ route('profile.update') }}" method="POST" class="mt-6 grid gap-4">
                        @csrf
                        @method('PUT')
                        <label>
                            {{ __('Your name') }}
                            <input class="field" name="name" required maxlength="120" value="{{ old('name') }}">
                        </label>
                        <label>
                            {{ __('WhatsApp phone') }}
                            <input class="field" name="phone" required inputmode="tel" placeholder="+20 100 000 0000" value="{{ old('phone') }}">
                        </label>
                        <label>
                            {{ __('Location') }}
                            <input class="field" name="location" required maxlength="255" value="{{ old('location') }}">
                        </label>
                        <button class="button-primary" type="submit">{{ __('Save my details') }}</button>
                    </form>
                </section>
            </div>
        @endif
    </body>
</html>
