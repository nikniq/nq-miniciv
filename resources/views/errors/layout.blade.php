{{-- Standalone on purpose: no Vite, database or session, so it renders even when the app is broken. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('code') · {{ config('app.name') }}</title>
<meta name="theme-color" content="#1c1917">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0c0a09;color:#e7e5e4;font:16px/1.5 system-ui,sans-serif;text-align:center;padding:1.5rem}
.code{font-size:4rem;font-weight:700;color:#f59e0b;line-height:1}.hex{color:#f59e0b;font-size:1.5rem}
h1{font-size:1.5rem;margin:.75rem 0 .25rem}p{color:#a8a29e;max-width:28rem;margin:0 auto}
.actions{margin-top:1.5rem;display:flex;gap:.5rem;justify-content:center;flex-wrap:wrap}
a,button{border-radius:.375rem;padding:.55rem 1.1rem;font:inherit;font-weight:600;text-decoration:none;cursor:pointer}
.primary{background:#f59e0b;color:#0c0a09;border:0}.ghost{border:1px solid #44403c;color:#d6d3d1;background:none}
</style>
</head>
<body>
<main>
<div class="hex">⬢</div>
<div class="code">@yield('code')</div>
<h1>@yield('heading')</h1>
<p>@yield('message')</p>
<div class="actions">
    @yield('actions')
    <a class="primary" href="/">Home</a>
</div>
</main>
</body>
</html>
