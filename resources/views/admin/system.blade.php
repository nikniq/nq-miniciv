@extends('layouts.app')
@section('title', 'System · Admin · '.config('app.name'))
@section('noindex', '1')

@section('content')
<div class="mx-auto max-w-5xl">
    @include('admin._nav')

    @foreach ($warnings as $w)
        <div class="mb-3 rounded border border-red-800 bg-red-950/60 px-4 py-2 text-sm text-red-200">⚠ {{ $w }}</div>
    @endforeach

    <section class="mb-6 rounded-lg border border-stone-800 p-4">
        <h2 class="mb-3 font-semibold">Server</h2>
        <dl class="grid gap-y-1 text-sm sm:grid-cols-[10rem_1fr]">
            @foreach ($info as $label => $value)
                <dt class="text-stone-500">{{ $label }}</dt><dd>{{ $value }}</dd>
            @endforeach
        </dl>
    </section>

    <section class="rounded-lg border border-stone-800 p-4">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-semibold">Log @if ($file)<span class="text-xs font-normal text-stone-500">{{ $file['name'] }} · {{ $file['size'] }} · updated {{ $file['modified'] }}</span>@endif</h2>
            <div class="flex gap-1 text-xs">
                @foreach (['error' => 'Errors', 'warning' => 'Warnings+', 'all' => 'All'] as $v => $label)
                    <a href="{{ route('admin.system', ['level' => $v]) }}" @class(['rounded px-2.5 py-1', 'bg-stone-700 text-white' => $level === $v, 'text-stone-400 hover:bg-stone-800' => $level !== $v])>{{ $label }}</a>
                @endforeach
            </div>
        </div>
        @if ($counts)
            <p class="mb-3 text-xs text-stone-500">In the last 512 KB: @foreach ($counts as $lvl => $n){{ $n }} {{ $lvl }}@if (! $loop->last), @endif @endforeach</p>
        @endif
        @forelse ($entries as $e)
            <details class="border-t border-stone-800 py-2 text-sm">
                <summary class="flex cursor-pointer gap-2 [&::-webkit-details-marker]:hidden">
                    <span @class(['shrink-0 rounded px-1.5 text-xs uppercase', 'bg-red-900/70 text-red-200' => in_array($e['level'], ['error', 'critical', 'alert', 'emergency']), 'bg-amber-900/60 text-amber-200' => $e['level'] === 'warning', 'bg-stone-800 text-stone-300' => ! in_array($e['level'], ['error', 'critical', 'alert', 'emergency', 'warning'])])>{{ $e['level'] }}</span>
                    <span class="shrink-0 font-mono text-xs text-stone-500">{{ $e['time'] }}</span>
                    <span class="break-all">{{ $e['message'] }}</span>
                </summary>
                @if ($e['detail'])
                    <pre class="mt-2 max-h-80 overflow-auto rounded bg-stone-950 p-2 text-xs text-stone-400">{{ $e['detail'] }}</pre>
                @endif
            </details>
        @empty
            <p class="text-sm text-stone-500">{{ $file ? 'No entries at this level. 🎉' : 'No log file yet.' }}</p>
        @endforelse
    </section>
</div>
@endsection
