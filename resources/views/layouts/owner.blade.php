<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title', __('Owner area')) · {{ __('Sparkle') }}</title>
        @vite(['resources/css/app.css','resources/js/app.js'])
    </head>
    <body class="min-h-screen text-white antialiased">
        <header class="site-header">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-4 sm:px-6">
                <a href="{{ route('owner.dashboard') }}" class="text-xl font-bold">
                    {{ __('Sparkle') }}
                    <span class="text-sm font-normal text-slate-100">{{ __('Owner') }}</span>
                </a>
                <nav class="flex flex-wrap items-center gap-3 text-sm">
                    <a class="nav-link" href="{{ route('owner.dashboard') }}">{{ __('Dashboard') }}</a>
                    <a class="nav-link" href="{{ route('owner.completed') }}">{{ __('Completed orders') }}</a>
                    <a class="nav-link" href="{{ route('owner.settings') }}">{{ __('Settings') }}</a>
                    <form action="{{ route('owner.logout') }}" method="POST">
                        @csrf
                        <button class="nav-link">{{ __('Log out') }}</button>
                    </form>
                </nav>
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
            @if(session('success'))
                <div class="glass-card mb-5 p-4 text-emerald-100">{{ __(session('success')) }}</div>
            @endif
            @if($errors->any())
                <div class="glass-card mb-5 p-4 text-rose-100">
                    @foreach($errors->all() as $error)
                        <p>{{ __($error) }}</p>
                    @endforeach
                </div>
            @endif
            @yield('content')
        </main>
    </body>
</html>
