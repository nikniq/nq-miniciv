<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name'))</title>
    @php $metaDescription = trim($__env->yieldContent('description')) ?: 'Build an empire in minutes a day: found cities, research technologies, court tribal villages and outwit rival civilisations in a free turn-based strategy game you play in the browser.'; @endphp
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="@yield('title', config('app.name'))">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('og-image.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    @hasSection('noindex')<meta name="robots" content="noindex">@endif
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <meta name="theme-color" content="#1c1917">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="MiniCiv">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-stone-950 text-stone-100 antialiased" data-mood="@yield('mood', 'peace')" data-cue="@yield('cue')">
    <nav class="border-b border-stone-800 bg-stone-900/60">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3">
            <div class="flex items-center gap-3">
                <a href="https://nikniq.com" class="flex items-center gap-1 rounded border border-stone-800 px-2 py-1 text-xs text-stone-400 hover:border-stone-600 hover:text-white" title="Back to nikniq.com"><span aria-hidden="true">←</span><span class="hidden sm:inline">nikniq.com</span><span class="sr-only sm:hidden">Back to nikniq.com</span></a>
                <a href="{{ route('home') }}" class="flex items-center gap-2 font-semibold tracking-tight">
                    <span class="text-amber-400">⬢</span> {{ config('app.name') }}
                </a>
            </div>
            <div class="flex items-center gap-3 text-sm">
                <button type="button" id="music-toggle" class="rounded px-2 py-1 text-stone-400 hover:bg-stone-800 hover:text-white" title="Music" aria-label="Toggle music">🔇</button>
                <a href="{{ route('guide') }}" class="hidden rounded px-2 py-1 text-stone-400 hover:bg-stone-800 hover:text-white sm:inline">How to play</a>
                <a href="{{ route('hall') }}" class="hidden rounded px-2 py-1 text-stone-400 hover:bg-stone-800 hover:text-white sm:inline">Hall of Fame</a>
                @auth
                    <a href="{{ route('games.index') }}" class="rounded px-2 py-1 text-stone-300 hover:bg-stone-800 hover:text-white">My games</a>
                    @php $me = auth()->user(); @endphp
                    @if ($me->isGuest())
                        <a href="{{ route('register') }}" class="rounded bg-amber-500 px-3 py-1 font-medium text-stone-950 hover:bg-amber-400" title="You are playing as a guest. Register to keep your games on any device.">Save progress</a>
                    @endif
                    <details class="profile-menu relative">
                        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full py-0.5 pl-0.5 pr-2 text-stone-300 hover:bg-stone-800 hover:text-white [&::-webkit-details-marker]:hidden" aria-label="Profile menu">
                            @if ($me->avatar)
                                <img src="{{ $me->avatar }}" alt="" referrerpolicy="no-referrer" class="h-7 w-7 rounded-full object-cover">
                            @else
                                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-stone-700 text-xs font-semibold text-stone-100">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</span>
                            @endif
                            <span class="hidden max-w-32 truncate sm:inline">{{ $me->name }}</span>
                            <span class="text-xs text-stone-500" aria-hidden="true">▾</span>
                        </summary>
                        <div class="absolute right-0 z-50 mt-2 w-56 overflow-hidden rounded-lg border border-stone-700 bg-stone-900 shadow-xl shadow-black/50">
                            <div class="border-b border-stone-800 px-4 py-3">
                                <p class="truncate font-medium text-stone-100">{{ $me->name }}</p>
                                <p class="truncate text-xs text-stone-500">{{ $me->isGuest() ? 'Guest player' : $me->email }}</p>
                            </div>
                            <a href="{{ route('profile') }}" class="block px-4 py-2 text-stone-300 hover:bg-stone-800 hover:text-white">🏅 Profile and achievements</a>
                            <a href="{{ route('profile') }}#nickname" class="block px-4 py-2 text-stone-300 hover:bg-stone-800 hover:text-white">✏️ Change nickname</a>
                            @if ($me->isAdmin())
                                <a href="{{ route('admin.dashboard') }}" class="block border-t border-stone-800 px-4 py-2 text-amber-300 hover:bg-stone-800 hover:text-amber-200">🛡️ Admin</a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}" class="border-t border-stone-800">
                                @csrf
                                <button class="block w-full px-4 py-2 text-left text-stone-300 hover:bg-stone-800 hover:text-white">↩ Log out</button>
                            </form>
                        </div>
                    </details>
                @else
                    <a href="{{ route('login') }}" @class(['rounded px-2 py-1 hover:bg-stone-800 hover:text-white', 'text-white' => request()->routeIs('login'), 'text-stone-300' => ! request()->routeIs('login')])>Log in</a>
                    <a href="{{ route('register') }}" @class(['hidden rounded px-2 py-1 hover:bg-stone-800 hover:text-white sm:inline', 'text-white' => request()->routeIs('register'), 'text-stone-300' => ! request()->routeIs('register')])>Register</a>
                    <form method="POST" action="{{ route('play') }}">
                        @csrf
                        <button class="rounded bg-amber-500 px-3 py-1 font-medium text-stone-950 hover:bg-amber-400">Play now</button>
                    </form>
                @endauth
            </div>
        </div>
    </nav>

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6">
        @if (session('status'))
            <div class="mb-4 rounded border border-emerald-800 bg-emerald-950/60 px-4 py-2 text-sm text-emerald-200">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="mb-4 rounded border border-red-800 bg-red-950/60 px-4 py-2 text-sm text-red-200">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded border border-red-800 bg-red-950/60 px-4 py-2 text-sm text-red-200">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $e)
                        <li>{{ $e }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    @if (View::getSection('footer') === 'compact')
    <footer class="border-t border-stone-800 px-4 py-2 text-xs text-stone-500">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2">
            <a href="https://nikniq.com" class="hover:text-white">← Back to nikniq.com</a>
            <span><a href="{{ route('guide') }}" class="hover:text-white">How to play</a> · <a href="{{ route('hall') }}" class="hover:text-white">Hall of Fame</a> · © {{ date('Y') }} {{ config('app.name') }}</span>
        </div>
    </footer>
    @else
    <footer class="mt-8 border-t border-stone-800 bg-stone-900/40">
        <div class="mx-auto grid max-w-7xl gap-6 px-4 py-8 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <a href="{{ route('home') }}" class="flex items-center gap-2 font-semibold"><span class="text-amber-400">⬢</span> {{ config('app.name') }}</a>
                <p class="mt-2 text-xs text-stone-500">A turn-based empire game in your browser. Free, no download.</p>
                <a href="https://nikniq.com" class="mt-3 inline-flex items-center gap-1 rounded border border-stone-700 px-2.5 py-1 text-xs text-stone-300 hover:border-stone-500 hover:text-white">← Back to nikniq.com</a>
            </div>
            <nav aria-label="Play">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-stone-500">Play</h2>
                <ul class="mt-2 space-y-1">
                    @auth<li><a href="{{ route('games.index') }}" class="text-stone-300 hover:text-white">My games</a></li>@endauth
                    <li><a href="{{ route('guide') }}" class="text-stone-300 hover:text-white">How to play</a></li>
                    <li><a href="{{ route('hall') }}" class="text-stone-300 hover:text-white">Hall of Fame</a></li>
                </ul>
            </nav>
            <nav aria-label="Account">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-stone-500">Account</h2>
                <ul class="mt-2 space-y-1">
                    @auth
                        <li><a href="{{ route('profile') }}" class="text-stone-300 hover:text-white">Profile</a></li>
                        @if (auth()->user()->isGuest())<li><a href="{{ route('register') }}" class="text-amber-400 hover:text-amber-300">Save progress</a></li>@endif
                        @if (auth()->user()->isAdmin())<li><a href="{{ route('admin.dashboard') }}" class="text-stone-300 hover:text-white">Admin</a></li>@endif
                    @else
                        <li><a href="{{ route('login') }}" class="text-stone-300 hover:text-white">Log in</a></li>
                        <li><a href="{{ route('register') }}" class="text-stone-300 hover:text-white">Register</a></li>
                    @endauth
                </ul>
            </nav>
            <nav aria-label="nikniq">
                <h2 class="text-xs font-semibold uppercase tracking-wider text-stone-500">nikniq</h2>
                <ul class="mt-2 space-y-1">
                    <li><a href="https://nikniq.com" class="text-stone-300 hover:text-white">nikniq.com home</a></li>
                </ul>
                <p class="mt-3 text-xs text-stone-500">Music is generated in your browser. Toggle it with 🔇.</p>
            </nav>
        </div>
        <div class="border-t border-stone-800">
            <p class="mx-auto max-w-7xl px-4 py-3 text-xs text-stone-600">© {{ date('Y') }} {{ config('app.name') }} · a <a href="https://nikniq.com" class="text-stone-400 hover:text-white">nikniq.com</a> game</p>
        </div>
    </footer>
    @endif
</body>
</html>
