<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('Owner login') }} · {{ __('Sparkle') }}</title>
        @vite(['resources/css/app.css','resources/js/app.js'])
    </head>
    <body class="grid min-h-screen place-items-center px-4 text-white">
        <main class="glass-card w-full max-w-md p-7">
            <a href="{{ route('home') }}" class="font-bold">✦ {{ __('Sparkle') }}</a>
            <p class="eyebrow mt-8">{{ __('Private workspace') }}</p>
            <h1 class="mt-2 text-3xl font-bold">{{ __('Owner login') }}</h1>
            <form action="{{ route('owner.login.submit') }}" method="POST" class="mt-6 grid gap-4">
                @csrf
                <label>
                    {{ __('Email') }}
                    <input class="field" type="email" name="email" required autocomplete="username" value="{{ old('email') }}">
                </label>
                <label>
                    {{ __('Password') }}
                    <input class="field" type="password" name="password" required autocomplete="current-password">
                </label>
                <button class="button-primary mt-2" type="submit">{{ __('Log in') }}</button>
            </form>
            <a class="mt-5 block text-sm text-slate-100 underline" href="{{ route('home') }}">{{ __('Back to the shop') }}</a>
        </main>
    </body>
</html>
