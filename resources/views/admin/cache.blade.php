@extends('layouts.app')
@section('title', 'Cache · Admin · '.config('app.name'))

@section('content')
<div class="mx-auto max-w-5xl">
    @include('admin._nav')

    <div class="mb-6 grid gap-4 md:grid-cols-2">
        <section class="rounded-lg border border-stone-800 p-4">
            <h2 class="mb-3 font-semibold">Application cache</h2>
            <dl class="grid grid-cols-2 gap-y-1 text-sm">
                @foreach ($summary as $label => $value)
                    <dt class="text-stone-500">{{ $label }}</dt>
                    <dd @class(['text-red-400' => $label === 'Health' && str_starts_with($value, 'FAILING')])>{{ $value }}</dd>
                @endforeach
            </dl>
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($driver === 'database')
                    <form method="POST" action="{{ route('admin.cache.purge') }}">@csrf<button class="rounded bg-stone-800 px-3 py-1.5 text-xs hover:bg-stone-700">Purge expired</button></form>
                @endif
                <form method="POST" action="{{ route('admin.cache.clear') }}" onsubmit="return confirm('Flush the whole application cache?')">@csrf<input type="hidden" name="what" value="app"><button class="rounded bg-red-900/70 px-3 py-1.5 text-xs text-red-100 hover:bg-red-800">Flush all</button></form>
            </div>
        </section>

        <section class="rounded-lg border border-stone-800 p-4">
            <h2 class="mb-3 font-semibold">Framework caches</h2>
            <dl class="grid grid-cols-2 gap-y-1 text-sm">
                @foreach ($framework as $label => $cached)
                    <dt class="text-stone-500">{{ $label }}</dt>
                    <dd class="{{ $cached ? 'text-emerald-400' : 'text-stone-400' }}">{{ $cached ? 'cached' : 'not cached' }}</dd>
                @endforeach
                <dt class="text-stone-500">Compiled views</dt>
                <dd>{{ $compiledViews['count'] }} · {{ $compiledViews['size'] }}</dd>
            </dl>
            <div class="mt-4 flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.cache.clear') }}">@csrf<input type="hidden" name="what" value="views"><button class="rounded bg-stone-800 px-3 py-1.5 text-xs hover:bg-stone-700">Clear views</button></form>
                <form method="POST" action="{{ route('admin.cache.clear') }}">@csrf<input type="hidden" name="what" value="framework"><button class="rounded bg-stone-800 px-3 py-1.5 text-xs hover:bg-stone-700">Clear config/routes/events</button></form>
            </div>
        </section>

        <section class="rounded-lg border border-stone-800 p-4 md:col-span-2">
            <h2 class="mb-3 font-semibold">OPcache</h2>
            @if ($opcache)
                <dl class="grid grid-cols-2 gap-y-1 text-sm md:grid-cols-4">
                    @foreach ($opcache as $label => $value)
                        <dt class="text-stone-500">{{ $label }}</dt><dd>{{ $value }}</dd>
                    @endforeach
                </dl>
                <form class="mt-4" method="POST" action="{{ route('admin.cache.clear') }}">@csrf<input type="hidden" name="what" value="opcache"><button class="rounded bg-stone-800 px-3 py-1.5 text-xs hover:bg-stone-700">Reset OPcache</button></form>
            @else
                <p class="text-sm text-stone-500">OPcache is not enabled for this PHP process.</p>
            @endif
        </section>
    </div>

    @if ($entries)
        <form class="mb-3 flex gap-2" method="GET">
            <input name="q" value="{{ $q }}" placeholder="Filter keys…" class="w-64 rounded border border-stone-700 bg-stone-900 px-3 py-1.5 text-sm">
            <button class="rounded bg-stone-800 px-3 py-1.5 text-sm hover:bg-stone-700">Search</button>
        </form>
        <div class="overflow-x-auto rounded-lg border border-stone-800">
            <table class="w-full text-left text-sm">
                <thead class="bg-stone-900 text-xs text-stone-500">
                    <tr><th class="px-3 py-2">Key</th><th class="px-3 py-2">Size</th><th class="px-3 py-2">Expires</th><th class="px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-stone-800">
                    @forelse ($entries as $e)
                        <tr>
                            <td class="px-3 py-2 font-mono text-xs break-all">{{ $e->key }}</td>
                            <td class="px-3 py-2 text-stone-400">{{ $e->size }}</td>
                            <td @class(['px-3 py-2', 'text-stone-500' => $e->expires !== 'expired', 'text-amber-500' => $e->expires === 'expired'])>{{ $e->expires }}</td>
                            <td class="px-3 py-2 text-right">
                                <form method="POST" action="{{ route('admin.cache.forget') }}">@csrf<input type="hidden" name="key" value="{{ $e->key }}"><button class="rounded px-2 py-1 text-xs text-red-400 hover:bg-red-950">Forget</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-6 text-center text-stone-500">No cache entries.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $entries->links() }}</div>
    @endif
</div>
@endsection
