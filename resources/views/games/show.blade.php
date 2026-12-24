@extends('layouts.app')
@section('title', $game->name.' · Turn '.$game->turn)
@section('noindex', '1')
@section('mood', $game->status === 'won' ? 'victory' : ($wars > 0 ? 'war' : 'peace'))
@section('cue', $game->status === 'won' ? 'win' : ($raidsIncoming->contains(fn ($r) => ! $r['holds']) ? 'war' : (collect($game->events ?? [])->contains(fn ($e) => str_contains($e, 'Achievement') || str_contains($e, 'A new age dawns')) ? 'achievement' : (collect($game->events ?? [])->contains(fn ($e) => str_contains($e, 'declared war on you')) ? 'war' : (session('status') && str_contains(session('status'), 'founded') ? 'found' : '')))))

@php
    use App\Game\Economy;
    use App\Game\Rules;
    $selTile = $selected['tile'] ?? null;
    $tileUrl = fn ($t) => route('games.show', ['game' => $game, 'tile' => $t->id]);
@endphp

@section('footer', 'compact')

@section('content')
@if (! $game->isActive())
    <div class="mb-4 rounded-lg border {{ $game->status === 'won' ? 'border-amber-600 bg-amber-950/50' : 'border-stone-700 bg-stone-900' }} px-5 py-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-xl font-semibold">
                    @if ($game->status === 'won') 🏆 Victory! @elseif ($game->status === 'lost') Defeat. @else The age has ended. @endif
                    @if ($winner) {{ $winner->name }} {{ $winner->is_ai ? 'wins' : 'prevails' }}. @endif
                </div>
                <div class="mt-1 text-sm text-stone-300">{{ $game->events[0] ?? '' }}</div>
                <ol class="mt-3 space-y-0.5 text-sm">
                    @foreach ($rivals as $i => $r)
                        <li class="{{ $r['empire']->id === $player->id ? 'font-semibold text-amber-200' : 'text-stone-300' }}">
                            {{ $i + 1 }}. <span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm" style="background: {{ $r['empire']->color }}"></span>{{ $r['empire']->name }}
                            <span class="text-stone-500">· {{ $r['cities'] }} cities · {{ $r['share'] }}% land · {{ $r['culture'] }} culture · score</span> {{ $r['empire']->eliminated ? 'eliminated' : $r['score'] }}
                        </li>
                    @endforeach
                </ol>
                <div class="mt-3 flex gap-3 text-sm">
                    @php
                        $sizeKey = collect(Rules::MAP_SIZES)->search(fn ($sz) => $sz['width'] === $game->width && $sz['height'] === $game->height) ?: 'normal';
                        $lengthKey = collect(Rules::LENGTHS)->search(fn ($l) => $l['turns'] === $game->max_turns) ?: 'standard';
                    @endphp
                    <form method="POST" action="{{ route('games.store') }}" class="inline">
                        @csrf
                        <input type="hidden" name="empire" value="{{ $player->name }}">
                        <input type="hidden" name="size" value="{{ $sizeKey }}">
                        <input type="hidden" name="rivals" value="{{ max(1, $game->empires->count() - 1) }}">
                        <input type="hidden" name="difficulty" value="{{ $game->difficulty ?? 'prince' }}">
                        <input type="hidden" name="length" value="{{ $lengthKey }}">
                        <input type="hidden" name="trait" value="{{ $player->trait ?? 'random' }}">
                        <button class="rounded bg-amber-500 px-3 py-1.5 font-medium text-stone-950 hover:bg-amber-400" title="A new world with the same settings">🔁 Rematch</button>
                    </form>
                    <a href="{{ route('games.index') }}" class="rounded border border-stone-700 px-3 py-1.5 hover:bg-stone-800">New game…</a>
                    <a href="{{ route('hall') }}" class="rounded border border-stone-700 px-3 py-1.5 hover:bg-stone-800">Hall of Fame</a>
                    @php
                        $kind = $game->victoryKind();
                        $shareText = ($game->status === 'won' ? 'I won Mini Civilisation' : 'I played Mini Civilisation')
                            .($game->status === 'won' && $kind ? ' by '.strtolower($kind[1]) : '')
                            .' as '.$player->name.' on turn '.min($game->turn, $game->max_turns)
                            .' ('.Rules::DIFFICULTIES[$game->difficulty ?? 'prince']['name'].', '.$game->width.'×'.$game->height.' map). Score '.($rivals->firstWhere('empire.id', $player->id)['score'] ?? 0).'.';
                    @endphp
                    <button type="button" class="share-result rounded border border-stone-700 px-3 py-1.5 hover:bg-stone-800" data-text="{{ $shareText }}" data-url="{{ url('/') }}">📣 Share</button>
                    @if (auth()->user()->isGuest())
                        <a href="{{ route('register') }}" class="rounded border border-stone-700 px-3 py-1.5 hover:bg-stone-800">Save under your name</a>
                    @endif
                </div>
            </div>
            @if ($replay)
                <div class="w-full max-w-md">
                    <div class="mb-1 flex items-center justify-between text-xs text-stone-500"><span>🎞️ Replay: how the world was won</span><span id="replay-turn">turn 0</span></div>
                    <canvas id="replay-canvas" class="w-full rounded border border-stone-700 bg-stone-950" style="image-rendering: pixelated; aspect-ratio: {{ $replay['w'] }} / {{ $replay['h'] }}"></canvas>
                    <div class="mt-1 flex items-center gap-2">
                        <button type="button" id="replay-play" class="rounded bg-amber-500 px-2 py-0.5 text-xs font-medium text-stone-950 hover:bg-amber-400">▶ Play</button>
                        <input type="range" id="replay-slider" min="0" max="{{ count($replay['frames']) - 1 }}" value="{{ count($replay['frames']) - 1 }}" class="flex-1 accent-amber-500">
                    </div>
                    <script type="application/json" id="replay-data">@json($replay)</script>
                </div>
            @endif
            @if ($charts)
                <div class="w-full max-w-sm">
                    <div class="mb-1 text-xs text-stone-500">Over {{ $game->turn - 1 }} turns</div>
                    @include('games._charts', ['charts' => $charts, 'chartId' => 'end'])
                </div>
            @endif
        </div>
    </div>
@endif

{{-- A dilemma waiting for an answer --}}
@if ($choice && $game->isActive())
    <div class="mb-4 rounded-lg border border-fuchsia-700/70 bg-fuchsia-950/40 px-5 py-4">
        <div class="flex flex-wrap items-start gap-4">
            <span class="text-4xl">{{ $choice['icon'] }}</span>
            <div class="min-w-0 flex-1">
                <div class="font-semibold">{{ $choice['title'] }}</div>
                <p class="mt-0.5 text-sm text-stone-300">{{ $choice['text'] }}</p>
                <form method="POST" action="{{ route('games.choose', $game) }}" class="mt-3 flex flex-wrap gap-2 text-sm">
                    @csrf
                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                    <button name="option" value="a" class="rounded bg-fuchsia-600 px-3 py-1.5 font-medium hover:bg-fuchsia-500">{{ $choice['a'] }}</button>
                    <button name="option" value="b" class="rounded border border-stone-600 px-3 py-1.5 hover:bg-stone-800">{{ $choice['b'] }}</button>
                </form>
                <p class="mt-1 text-[11px] text-stone-500">Undecided by the end of next turn, the second answer is taken.</p>
            </div>
        </div>
    </div>
@endif

{{-- Turn toasts: what happened last turn, dismissible, newest first --}}
@if ($toasts->isNotEmpty() && $game->isActive())
    <div id="toasts" class="pointer-events-none fixed bottom-20 right-4 z-40 flex w-80 max-w-[90vw] flex-col gap-2">
        @foreach ($toasts->take(6) as $i => $t)
            @php
                $style = ['war' => 'border-red-700 bg-red-950/90 text-red-100', 'bad' => 'border-orange-700 bg-orange-950/90 text-orange-100', 'great' => 'border-amber-600 bg-amber-950/90 text-amber-100', 'attention' => 'border-sky-700 bg-sky-950/90 text-sky-100', 'info' => 'border-stone-700 bg-stone-900/90 text-stone-200'][$t['kind']];
                $icon = ['war' => '⚔', 'bad' => '⚠', 'great' => '✦', 'attention' => '➜', 'info' => '·'][$t['kind']];
            @endphp
            <div class="toast pointer-events-auto flex items-start gap-2 rounded-lg border px-3 py-2 text-sm shadow-lg backdrop-blur {{ $style }} {{ $i >= 2 ? 'max-sm:hidden' : '' }}" style="animation-delay: {{ $i * 80 }}ms">
                <span class="mt-0.5 shrink-0">{{ $icon }}</span>
                <span class="flex-1">{{ $t['text'] }}</span>
                <button type="button" class="shrink-0 opacity-60 hover:opacity-100" onclick="this.parentElement.remove()" aria-label="Dismiss">✕</button>
            </div>
        @endforeach
        @if ($toasts->count() > 2)
            <div class="pointer-events-auto text-right text-xs text-stone-400 sm:hidden">+{{ $toasts->count() - 2 }} more in the Chronicle below</div>
        @endif
        @if ($toasts->count() > 6)
            <div class="pointer-events-auto text-right text-xs text-stone-500 max-sm:hidden">+{{ $toasts->count() - 6 }} more in the Chronicle below</div>
        @endif
    </div>
@endif

{{-- Top bar --}}
<div class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border border-stone-800 bg-stone-900/60 px-4 py-3 text-sm lg:flex-nowrap">
<div class="flex min-w-0 flex-1 basis-full flex-wrap items-center gap-x-5 gap-y-2 lg:basis-auto">
    <div class="flex items-center gap-2 font-semibold">
        <span class="flex h-6 w-6 items-center justify-center rounded-full text-sm ring-2" style="background: {{ $player->color }}22; --tw-ring-color: {{ $player->color }}">{{ Rules::crest($player->name) }}</span>{{ $player->name }}@if ($player->trait && isset(Rules::TRAITS[$player->trait]))<span class="ml-1 cursor-help text-sm" title="{{ Rules::TRAITS[$player->trait]['name'] }}: {{ Rules::TRAITS[$player->trait]['blurb'] }}">{{ Rules::TRAITS[$player->trait]['icon'] }}</span>@endif @if ($player->belief && isset(Rules::BELIEFS[$player->belief]))<span class="ml-0.5 cursor-help text-sm" title="{{ Rules::BELIEFS[$player->belief]['name'] }}: {{ Rules::BELIEFS[$player->belief]['blurb'] }}">{{ Rules::BELIEFS[$player->belief]['icon'] }}</span>@endif
    </div>
    <div>Turn <b>{{ min($game->turn, $game->max_turns) }}</b><span class="text-stone-500">/{{ $game->max_turns }}</span> <span class="hidden text-stone-500 md:inline">· {{ $era }}</span></div>
    @if ($goldenAge)
        <div class="rounded bg-amber-500/20 px-2 py-0.5 text-amber-200" title="+{{ (int) (Rules::GOLDEN_AGE_BONUS * 100) }}% production and gold">✦ Golden Age · {{ $goldenAge }}t</div>
    @else
        <div class="hidden items-center gap-1 text-stone-500 lg:flex" title="Happiness surplus builds toward a Golden Age ({{ $goldenProgress }}%)"><span>✦</span><span class="h-1.5 w-12 rounded bg-stone-800"><span class="block h-1.5 rounded bg-amber-500" style="width: {{ $goldenProgress }}%"></span></span></div>
    @endif
    <div title="Treasury: income {{ $totals['gold'] }} (incl. trade {{ $tradeGold }} from {{ $tradePartners->count() }} peaceful neighbours{{ $player->knows('currency') ? '' : ', needs Currency' }}) − upkeep {{ $upkeep['total'] }} per turn">💰 <b>{{ $player->gold }}</b> <span class="{{ $netGold < 0 ? 'text-red-400' : 'text-stone-500' }}">{{ $netGold >= 0 ? '+' : '' }}{{ $netGold }}</span></div>
    <div title="Science per turn">🔬 <b>+{{ $totals['science'] }}</b></div>
    <div title="Settlers ready">🏕️ <b>{{ $player->settlers }}</b></div>
    <a href="#army" title="Army strength (upkeep {{ $upkeep['army'] }} gold/turn). Click for the army panel.">⚔ <b>{{ $player->army }}</b></a>
    <div title="{{ $government['blurb'] }}" class="hidden xl:block">{{ $government['icon'] }} {{ $government['name'] }}@if ($anarchy) <span class="text-red-300">(anarchy {{ $anarchy }}t)</span>@endif</div>
    <div title="Happiness: {{ $happiness['supply'] }} supplied (luxuries and natural wonders give {{ (int) $player->luxuries }}), {{ $happiness['demand'] }} demanded">{{ $happiness['unhappy'] ? '😠' : '🙂' }} <b class="{{ $happiness['unhappy'] ? 'text-red-400' : '' }}">{{ $happiness['balance'] >= 0 ? '+' : '' }}{{ $happiness['balance'] }}</b></div>
    @if ($explored < 100)<div title="Share of the world your empire has explored">🧭 <b>{{ $explored }}%</b></div>@endif
    <div title="Share of land">🗺️ <b>{{ $landShare }}%</b> <span class="text-stone-500">of {{ $dominationShare }}%</span></div>
    <div title="Culture toward a cultural victory">🎭 <b>{{ $culture }}</b> <span class="text-stone-500">of {{ $cultureGoal }}</span></div>
    @if ($wars)<div class="text-red-300" title="At war">⚔ at war ({{ $wars }})</div>@endif
    <div title="Score">⭐ <b>{{ $rivals->firstWhere('empire.id', $player->id)['score'] ?? 0 }}</b></div>
</div>
    <div class="ml-auto flex shrink-0 items-center gap-3">
        <button type="button" id="keys-open" class="hidden text-xs text-stone-400 hover:text-white sm:inline" title="Keyboard shortcuts (?)" aria-label="Keyboard shortcuts">⌨</button>
        <a href="{{ route('guide') }}" target="_blank" class="text-xs text-stone-400 hover:text-white" title="How to play" aria-label="How to play">?</a>
        @if ($game->isActive())
            <form method="POST" action="{{ route('games.auto', $game) }}">
                @csrf
                <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                <button class="rounded border px-2 py-1 text-xs {{ $game->auto_manage ? 'border-emerald-700 text-emerald-200 hover:bg-emerald-950' : 'border-stone-700 text-stone-400 hover:bg-stone-800' }}" title="{{ $game->auto_manage ? 'Auto-manage is on: research, pantheon, policies, settlers and idle cities you leave open are decided for you at the end of the turn. You can still choose any of them yourself. Click to turn off.' : 'Auto-manage is off. Click to let the game make the choices you leave open.' }}">🤖 Auto {{ $game->auto_manage ? 'on' : 'off' }}</button>
            </form>
            @php $turnWarn = collect([$researchUnset ? 'No research selected' : null, $settlersWaiting ? 'Settlers waiting to found a city' : null, $idleCities->isNotEmpty() ? 'Cities idling on Wealth' : null, $player->canAdoptPolicy() ? 'A policy is ready to adopt' : null, $pantheonReady ? 'A pantheon is ready to choose' : null])->filter()->values(); if ($game->auto_manage) { $turnWarn = $turnWarn->reject(fn ($w) => \App\Game\Autopilot::handles($w))->values(); } @endphp
            <form method="POST" action="{{ route('games.end-turn', $game) }}" id="end-turn-form"
                  class="fixed bottom-4 right-4 z-50" data-warn="{{ $turnWarn->toJson() }}">
                @csrf
                <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                <input type="hidden" name="turn" value="{{ $game->turn }}">
                <button class="end-turn-btn relative h-12 w-40 rounded-lg bg-amber-500 text-base font-semibold shadow-lg shadow-black/50 ring-2 ring-stone-950 text-stone-950 hover:bg-amber-400" title="{{ $turnWarn->isEmpty() ? 'End turn (Enter)' : 'Before you end the turn: '.$turnWarn->join('; ') }}">End turn ▶@if ($turnWarn->isNotEmpty())<span class="absolute -right-2 -top-2 rounded-full bg-stone-950 px-1.5 text-xs text-amber-300 ring-1 ring-amber-500" aria-label="{{ $turnWarn->count() }} things waiting">{{ $turnWarn->count() }}</span>@endif</button>
                <div class="end-turn-warn absolute bottom-full right-0 z-40 mb-2 hidden w-64 rounded-lg border border-amber-700 bg-stone-900 p-3 text-xs text-stone-200 shadow-xl shadow-black/50" role="alert">
                    <p class="font-semibold text-amber-300">Still to do this turn:</p>
                    <ul class="mt-1 list-inside list-disc space-y-0.5">@foreach ($turnWarn as $w)<li>{{ $w }}</li>@endforeach</ul>
                    <p class="mt-2 text-stone-400">Press <b class="text-stone-200">End turn</b> again to end it anyway.</p>
                </div>
            </form>
        @endif
    </div>
</div>

@php
    // A rival three quarters of the way to any victory.
    $threatHints = ['domination' => ['land', 'Take or raze their cities, or call others to war against them.'], 'culture' => ['culture', 'Capture their cities or out-build them in culture.'], 'science' => ['science', 'Capture the city building the Grand Expedition.'], 'diplomacy' => ['alliances', 'Ally with their partners first, or break them apart with war.']];
    $threats = collect($threatHints)->map(function ($h, $kind) use ($victory, $player) {
        $top = collect($victory[$kind])->first(fn ($r) => $r['empire']->id !== $player->id);

        return $top && $top['pct'] >= 75 ? ['kind' => $kind, 'what' => $h[0], 'hint' => $h[1], 'empire' => $top['empire'], 'pct' => $top['pct']] : null;
    })->filter()->values();
    $alertsActive = $game->isActive() && ($threats->isNotEmpty() || $player->canAdoptPolicy() || ($army['promotionsPending'] > 0) || $pantheonReady || $raidsIncoming->isNotEmpty() || $happiness['unhappy'] || $player->settlers > 0 || $idleCities->isNotEmpty() || $wonderClashes || $tips);
@endphp
@if ($alertsActive)
<div id="alerts" class="mb-4 divide-y divide-stone-800/80 overflow-hidden rounded-lg border border-stone-800 bg-stone-900/60 text-sm">
    @foreach ($threats as $t)
        <div class="flex items-center gap-3 bg-red-950/40 px-3 py-2 text-red-100">
            <span aria-hidden="true">🚨</span>
            <span class="flex-1"><b style="color: {{ $t['empire']->color }}">{{ $t['empire']->name }}</b> is {{ $t['pct'] }}% of the way to a {{ $t['kind'] }} victory ({{ $t['what'] }}). <span class="text-red-200/80">{{ $t['hint'] }}</span></span>
            <a href="#victory" class="shrink-0 rounded border border-red-800 px-2 py-0.5 text-xs hover:bg-red-900">See race</a>
        </div>
    @endforeach
    {{-- Barbarians on the march: the only thing here that costs you a city this turn --}}
    @foreach ($raidsIncoming as $r)
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 {{ $r['holds'] ? '' : 'bg-red-950/50' }}">
            <span aria-hidden="true">☠</span>
            <span class="min-w-0 flex-1">
                <b>Barbarians march on <a href="?tile={{ $r['cityModel']->tile_id }}" data-tile="{{ $r['cityModel']->tile_id }}" class="map-tile-link underline">{{ $r['cityModel']->name }}</a></b>
                <span class="text-stone-400">· {{ $r['strength'] }} vs defence {{ $r['defense'] }} · strike at end of turn ·</span>
                <span class="{{ $r['holds'] ? 'text-emerald-300' : 'text-red-300' }}">{{ $r['holds'] ? 'the city should hold' : 'add '.($r['strength'] - $r['defense']).' defence or it is sacked' }}</span>
            </span>
            <a href="?tile={{ $r['camp'] }}" data-tile="{{ $r['camp'] }}" class="map-tile-link rounded border border-red-800 px-2 py-0.5 text-xs text-red-200 hover:bg-red-950">Show camp</a>
        </div>
    @endforeach

    @if ($happiness['unhappy'])
        <div class="flex items-center gap-3 bg-red-950/30 px-3 py-2 text-red-200">
            <span aria-hidden="true">😠</span>
            <span class="flex-1"><b>Unrest:</b> {{ $happiness['supply'] }} happiness for a demand of {{ $happiness['demand'] }}. No growth and −25% production until you build monuments or temples.</span>
        </div>
    @endif

    @if ($army['promotionsPending'] > 0)
        <div class="flex items-center gap-3 bg-amber-950/30 px-3 py-2">
            <span aria-hidden="true">🎖️</span>
            <span class="flex-1"><b>The army earned a promotion.</b> <span class="text-stone-400">Its new rank lets you choose a lasting edge.</span></span>
            <a href="#army" class="rounded bg-amber-500 px-2.5 py-0.5 text-xs font-medium text-stone-950 hover:bg-amber-400">Choose</a>
        </div>
    @endif

    @if ($player->canAdoptPolicy())
        <div class="flex items-center gap-3 bg-fuchsia-950/30 px-3 py-2">
            <span aria-hidden="true">📜</span>
            <span class="flex-1"><b>A new policy is ready.</b> <span class="text-stone-400">Your culture can support another policy.</span></span>
            <a href="#policies" class="rounded bg-fuchsia-600 px-2.5 py-0.5 text-xs font-medium text-white hover:bg-fuchsia-500">Choose</a>
        </div>
    @endif

    @if ($pantheonReady)
        <details class="group bg-violet-950/30">
            <summary class="flex cursor-pointer list-none items-center gap-3 px-3 py-2 [&::-webkit-details-marker]:hidden">
                <span aria-hidden="true">🛐</span>
                <span class="flex-1"><b>Choose a pantheon.</b> <span class="text-stone-400">Your cities have gathered {{ Rules::PANTHEON_CULTURE }} culture; pick a belief for the rest of the game.</span></span>
                <span class="rounded bg-violet-600 px-2.5 py-0.5 text-xs font-medium text-white group-open:hidden">Choose</span>
                <span class="hidden text-xs text-stone-400 group-open:inline">Hide</span>
            </summary>
            <div class="px-3 pb-3">
                <form method="POST" action="{{ route('games.belief', $game) }}" class="grid grid-cols-2 gap-1.5 text-sm sm:gap-2 lg:grid-cols-3">
                    @csrf
                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                    @foreach (Rules::BELIEFS as $key => $b)
                        <button name="belief" value="{{ $key }}" class="flex items-start gap-1.5 rounded border border-violet-800 bg-stone-900/70 px-2 py-1.5 text-left hover:border-violet-500 hover:bg-violet-950 sm:gap-2 sm:px-3 sm:py-2">
                            <span class="text-base sm:text-xl">{{ $b['icon'] }}</span>
                            <span class="min-w-0"><span class="block text-xs font-medium sm:text-sm">{{ $b['name'] }}</span><span class="block text-[11px] leading-snug text-stone-400 sm:text-xs">{{ $b['blurb'] }}</span></span>
                        </button>
                    @endforeach
                </form>
            </div>
        </details>
    @endif

    @if ($player->settlers > 0)
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-emerald-100">
            <span aria-hidden="true">🏕️</span>
            <span class="min-w-0 flex-1">
                <b>Settlers ready.</b> <span class="text-stone-300">Click a <span class="rounded bg-emerald-500/30 px-1">green tile</span>, then <b>Found city here</b>.@if ($bestSite) ★ marks the best site.@endif</span>
                @if ($foundableCount === 0)<span class="text-amber-300">No legal site in reach: cities need {{ Rules::MIN_CITY_DISTANCE }} tiles between them and unclaimed land.</span>@endif
            </span>
            @if ($bestSite)
                <a href="{{ route('games.show', ['game' => $game, 'tile' => $bestSite->id]) }}" class="map-tile-link text-xs text-emerald-300 underline" data-tile="{{ $bestSite->id }}">show me</a>
                <form method="POST" action="{{ route('games.found', $game) }}">
                    @csrf
                    <input type="hidden" name="tile" value="{{ $bestSite->id }}">
                    <button class="rounded bg-emerald-500 px-2.5 py-0.5 text-xs font-medium text-stone-950 hover:bg-emerald-400">Found at ★</button>
                </form>
            @endif
        </div>
    @endif

    @foreach ($wonderClashes as $w)
        <div class="flex items-center gap-3 px-3 py-2 {{ $w['theirs'] > $w['mine'] ? 'text-orange-200' : 'text-amber-100' }}">
            <span aria-hidden="true">🏁</span>
            <span class="flex-1">Wonder race: <a href="{{ route('games.show', ['game' => $game, 'tile' => $w['city']->tile_id]) }}" data-tile="{{ $w['city']->tile_id }}" class="map-tile-link font-medium underline decoration-amber-500/50 hover:text-white">{{ $w['city']->name }}</a> is {{ $w['mine'] }}% through the {{ $w['name'] }}; <span style="color: {{ $w['rival']->color }}">{{ $w['rival']->name }}</span> is at {{ $w['theirs'] }}%.@if ($w['theirs'] > $w['mine']) <span class="text-orange-300">You are behind: buy it or switch, or the effort turns to gold.</span>@endif</span>
        </div>
    @endforeach

    @if ($idleCities->isNotEmpty())
        <div class="flex items-center gap-3 px-3 py-2 text-sky-200">
            <span aria-hidden="true">🏗️</span>
            <span class="flex-1">{{ $idleCities->count() === 1 ? 'A city is' : $idleCities->count().' cities are' }} making Wealth while buildings are available:
                @foreach ($idleCities as $c)
                    <a href="{{ route('games.show', ['game' => $game, 'tile' => $c->tile_id]) }}" data-tile="{{ $c->tile_id }}" class="map-tile-link font-medium underline decoration-sky-500/50 hover:text-white">{{ $c->name }}</a>@if (! $loop->last), @endif
                @endforeach
            </span>
        </div>
    @endif

    @foreach ($tips as $tip)
        <div class="advisor-tip flex items-start gap-3 px-3 py-2 text-violet-100" data-tip="{{ $tip['id'] }}">
            <span aria-hidden="true">🧙</span>
            <span class="flex-1">{{ $tip['text'] }}</span>
            <button type="button" class="dismiss-tip text-violet-300 hover:text-white" aria-label="Dismiss">✕</button>
        </div>
    @endforeach
</div>
@endif

<div id="game-grid" class="grid gap-4 lg:grid-cols-[1fr_22rem]">
    {{-- Map --}}
    <div class="rounded-lg border border-stone-800 bg-stone-950 p-2 shadow-inner">
        <div class="relative">
            <div id="map" data-panel-url="{{ route('games.panel', $game) }}" data-game="{{ $game->id }}" @if ($known) data-known="{{ $known }}" @endif class="overflow-hidden rounded cursor-grab touch-none" style="aspect-ratio: {{ $game->width }} / {{ $game->height }}; max-height: 78vh;">
                {!! $mapSvg !!}
            </div>
            <div class="absolute left-2 top-2 flex flex-col gap-1 text-sm">
                <button type="button" data-zoom="in" class="h-7 w-7 rounded bg-stone-900/90 text-stone-200 shadow hover:bg-stone-800" title="Zoom in (scroll)">+</button>
                <button type="button" data-zoom="out" class="h-7 w-7 rounded bg-stone-900/90 text-stone-200 shadow hover:bg-stone-800" title="Zoom out">−</button>
                <button type="button" data-zoom="reset" class="h-7 w-7 rounded bg-stone-900/90 text-xs text-stone-200 shadow hover:bg-stone-800" title="Fit whole map">⤢</button>
                <button type="button" data-zoom="home" class="h-7 w-7 rounded bg-stone-900/90 text-xs text-stone-200 shadow hover:bg-stone-800" title="Centre on capital" data-tile="{{ $player->cities->firstWhere('is_capital', true)?->tile_id ?? $player->cities->first()?->tile_id }}">⌂</button>
                <button type="button" data-zoom="wide" class="h-7 w-7 rounded bg-stone-900/90 text-xs text-stone-200 shadow hover:bg-stone-800" title="Big map: full width, panels below (B)">⛶</button>
            </div>
            <div id="minimap" class="absolute bottom-2 right-2 w-24 cursor-crosshair opacity-70 transition hover:opacity-100 sm:w-32" title="Click to pan">
                {!! $minimap !!}
            </div>
        </div>
        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 px-1 text-xs text-stone-400">
            @foreach ($rivals as $r)
                <span class="{{ $r['empire']->eliminated ? 'line-through opacity-50' : '' }}"><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm" style="background: {{ $r['empire']->color }}"></span>{{ $r['empire']->name }}</span>
            @endforeach
            <span class="ml-auto hidden sm:inline">drag or scroll to pan · ⌘/Ctrl+scroll or buttons to zoom · WASD pans, arrows move the selection · circle = city (population) · ★ capital · dashed ring = walls · gold ring = wonder</span>
        </div>
    </div>

    {{-- Side panel --}}
    <aside id="side" class="side-panel min-w-0">
        <nav class="side-tabs" role="tablist" aria-label="Game panels">
            <button type="button" role="tab" id="tab-here" data-tab="here" aria-controls="pane-here" aria-selected="true" title="Here"><span aria-hidden="true">📍</span><span class="side-tab-label">Here</span></button>
            <button type="button" role="tab" id="tab-empire" data-tab="empire" aria-controls="pane-empire" aria-selected="false" title="Empire"><span aria-hidden="true">🏛️</span><span class="side-tab-label">Empire</span></button>
            <button type="button" role="tab" id="tab-research" data-tab="research" aria-controls="pane-research" aria-selected="false" title="Research"><span aria-hidden="true">🔬</span><span class="side-tab-label">Research</span></button>
            <button type="button" role="tab" id="tab-rivals" data-tab="rivals" aria-controls="pane-rivals" aria-selected="false" title="Rivals"><span aria-hidden="true">🤝</span><span class="side-tab-label">Rivals</span></button>
            <button type="button" role="tab" id="tab-progress" data-tab="progress" aria-controls="pane-progress" aria-selected="false" title="Progress"><span aria-hidden="true">🏆</span><span class="side-tab-label">Progress</span></button>
            <button type="button" role="tab" id="tab-log" data-tab="log" aria-controls="pane-log" aria-selected="false" title="Log"><span aria-hidden="true">📜</span><span class="side-tab-label">Log</span></button>
            <button type="button" class="side-map-btn lg:hidden" data-to-map title="Back to the map"><span aria-hidden="true">🗺</span><span class="side-tab-label">Map</span></button>
        </nav>
        <div class="side-panes">
        <div class="side-pane space-y-4" id="pane-here" data-pane="here" role="tabpanel" aria-labelledby="tab-here">
            @if ($checklist)
                @php $doneCount = collect($checklist)->where('done', true)->count(); @endphp
                <section class="advisor-tip rounded-lg border border-emerald-800/60 bg-emerald-950/20 p-4 text-sm" data-tip="first-steps-{{ $game->id }}">
                    <div class="flex items-center justify-between">
                        <h2 class="font-semibold text-emerald-200">🧭 First steps <span class="text-xs font-normal text-stone-400">{{ $doneCount }}/{{ count($checklist) }}</span></h2>
                        <button type="button" class="dismiss-tip text-xs text-stone-500 hover:text-stone-200" title="Hide for this game">✕</button>
                    </div>
                    <div class="mt-2 h-1 w-full rounded bg-stone-800"><div class="h-1 rounded bg-emerald-500" style="width: {{ (int) round(100 * $doneCount / count($checklist)) }}%"></div></div>
                    <ul class="mt-2 space-y-1 text-xs">
                        @foreach ($checklist as $item)
                            <li class="flex gap-2 {{ $item['done'] ? 'text-stone-500 line-through' : 'text-stone-200' }}" @unless ($item['done']) title="{{ $item['hint'] }}" @endunless>
                                <span class="shrink-0">{{ $item['done'] ? '✅' : '⬜' }}</span>
                                <span>{{ $item['text'] }}@unless ($item['done'])<span class="block text-[11px] text-stone-500 no-underline">{{ $item['hint'] }}</span>@endunless</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if ($briefing)
                <section class="rounded-lg border border-sky-900/60 bg-sky-950/20 p-3 text-xs">
                    <h2 class="text-sm font-semibold text-sky-200">⏭ When you end the turn</h2>
                    <ul class="mt-1.5 space-y-0.5">
                        @foreach ($briefing as [$icon, $text, $tileId])
                            <li class="flex gap-2"><span class="w-4 shrink-0 text-center">{{ $icon }}</span>@if ($tileId)<a href="?tile={{ $tileId }}" data-tile="{{ $tileId }}" class="map-tile-link text-stone-200 hover:underline">{{ $text }}</a>@else<span class="text-stone-200">{{ $text }}</span>@endif</li>
                        @endforeach
                    </ul>
                </section>
            @endif
            {{-- Selected tile / city (also served alone by games.panel) --}}
            @include('games._panel')
        </div>
        <div class="side-pane space-y-4" id="pane-empire" data-pane="empire" role="tabpanel" aria-labelledby="tab-empire" hidden>
            {{-- Army --}}
            <section id="army" class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                <div class="flex items-baseline justify-between"><h2 class="font-semibold">Army · strength {{ $army['strength'] }}@if ($army['fighting'] > $army['strength']) <span class="text-amber-300" title="Veterancy lifts fighting strength">→ {{ $army['fighting'] }}</span>@endif</h2><span class="text-xs text-stone-500">upkeep {{ $army['upkeep'] }} gold/turn</span></div>
                <p class="mt-1 text-xs text-stone-400">Your units form one field army. It garrisons every city equally (<b class="text-stone-200">{{ $army['garrison'] }}</b> per city, the shield on each city marker) and can strike any enemy city that borders your land.</p>
                @if ($army['units']->isNotEmpty() || $army['untracked'])
                    <ul class="mt-2 grid grid-cols-2 gap-1 text-xs">
                        @foreach ($army['units'] as $u)
                            <li class="flex items-center justify-between rounded border border-stone-800 bg-stone-900 px-2 py-1"><span>⚔ {{ $u['name'] }} × {{ $u['n'] }}</span><span class="text-stone-500">{{ $u['n'] * $u['strength'] }}</span></li>
                        @endforeach
                        @if ($army['untracked'])<li class="flex items-center justify-between rounded border border-stone-800 bg-stone-900 px-2 py-1"><span>⚔ Levies</span><span class="text-stone-500">{{ $army['untracked'] }}</span></li>@endif
                    </ul>
                @else
                    <p class="mt-2 text-xs text-amber-300/90">No army yet. Choose a unit in a city's build menu; it joins the army when finished.</p>
                @endif
                <div class="mt-2 flex items-center gap-2 text-xs" title="Battles, raids and cleared camps give experience. Each rank adds {{ (int) (Rules::VETERAN_BONUS * 100) }}% fighting strength.">
                    <span class="text-amber-200">🎖️ {{ $army['rank'] }}</span>
                    <span class="flex gap-0.5">@for ($i = 1; $i <= 3; $i++)<span class="inline-block h-2 w-3 rounded-sm {{ $army['rankNum'] >= $i ? 'bg-amber-400' : 'bg-stone-700' }}"></span>@endfor</span>
                    <span class="text-stone-500">{{ $army['nextAt'] !== null ? $army['xp'].'/'.$army['nextAt'].' xp to next rank' : 'highest rank' }}</span>
                </div>
                @if ($army['promotions'])
                    <div class="mt-2 flex flex-wrap gap-1 text-xs">
                        @foreach ($army['promotions'] as $pk)
                            <span class="rounded border border-amber-900 bg-amber-950/40 px-2 py-0.5 text-amber-200" title="{{ Rules::PROMOTIONS[$pk]['blurb'] }}">{{ Rules::PROMOTIONS[$pk]['icon'] }} {{ Rules::PROMOTIONS[$pk]['name'] }}</span>
                        @endforeach
                    </div>
                @endif
                @if ($army['promotionsPending'] > 0 && $game->isActive())
                    <div class="mt-2 rounded border border-amber-800 bg-amber-950/30 p-2">
                        <div class="mb-1 text-xs font-medium text-amber-200">🎖️ Choose a promotion{{ $army['promotionsPending'] > 1 ? ' ('.$army['promotionsPending'].' to pick)' : '' }}. It lasts until the army is destroyed.</div>
                        <div class="grid grid-cols-1 gap-1 sm:grid-cols-2">
                            @foreach (Rules::PROMOTIONS as $pk => $pr)
                                @continue(in_array($pk, $army['promotions'], true))
                                <form method="POST" action="{{ route('games.promote', $game) }}">
                                    @csrf
                                    <input type="hidden" name="promotion" value="{{ $pk }}">
                                    <button class="w-full rounded border border-stone-700 bg-stone-900 px-2 py-1 text-left text-xs hover:border-amber-600"><b>{{ $pr['icon'] }} {{ $pr['name'] }}</b> <span class="text-stone-400">{{ $pr['blurb'] }}</span></button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @endif
                @foreach ($army['upgrades'] as $from => $up)
                    @if ($game->isActive())
                        <form method="POST" action="{{ route('games.upgrade', $game) }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="from" value="{{ $from }}">
                            <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                            <button class="w-full rounded border px-2 py-1 text-xs {{ $player->gold >= $up['gold'] ? 'border-amber-800 text-amber-200 hover:bg-amber-950' : 'cursor-not-allowed border-stone-800 text-stone-500' }}" @disabled($player->gold < $up['gold'])>
                                ⬆ Retrain {{ $up['n'] }} {{ Rules::UNITS[$from]['name'] }} as {{ Rules::UNITS[$up['to']]['name'] }} (+{{ $up['n'] * (Rules::UNITS[$up['to']]['strength'] - Rules::UNITS[$from]['strength']) }} strength) for {{ $up['gold'] }} gold
                            </button>
                        </form>
                    @endif
                @endforeach
                @if ($army['inProduction']->isNotEmpty())
                    <div class="mt-2 text-xs text-stone-500">Training: {{ $army['inProduction']->map(fn ($p) => $p['unit']['name'].' in '.$p['city']->name)->join(', ') }}</div>
                @endif
            </section>

            {{-- Government --}}
            <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                <div class="flex items-baseline justify-between"><h2 class="font-semibold">{{ $government['icon'] }} {{ $government['name'] }}</h2>@if ($anarchy)<span class="text-xs text-red-300">anarchy, {{ $anarchy }}t left</span>@endif</div>
                <p class="mt-1 text-xs text-stone-400">{{ $government['blurb'] }}</p>
                @if ($governments && $game->isActive() && ! $anarchy)
                    <form method="POST" action="{{ route('games.government', $game) }}" class="mt-2 flex gap-2" onsubmit="return confirm('Change government? Production and science are halved for {{ Rules::ANARCHY_TURNS }} turns of anarchy.')">
                        @csrf
                        <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                        <select name="government" class="min-w-0 flex-1 rounded border border-stone-700 bg-stone-900 px-2 py-1.5 text-xs focus:border-amber-500 focus:outline-none">
                            @foreach ($governments as $key => $g)
                                <option value="{{ $key }}">{{ $g['icon'] }} {{ $g['name'] }} — {{ $g['blurb'] }}</option>
                            @endforeach
                        </select>
                        <button class="rounded border border-stone-600 px-3 py-1.5 text-xs hover:bg-stone-800">Adopt</button>
                    </form>
                @elseif (! $governments)
                    <p class="mt-1 text-xs text-stone-500">New governments unlock with Code of Laws, Philosophy, Theology and Economics.</p>
                @endif
            </section>

            {{-- Policies --}}
            @php $policyCost = $player->nextPolicyCost(); $policyReady = $player->canAdoptPolicy() && $game->isActive(); $adopted = $player->policies ?? []; @endphp
            <section id="policies" class="rounded-lg border {{ $policyReady ? 'border-amber-600/70' : 'border-stone-800' }} bg-stone-900/60 p-4 text-sm">
                <div class="flex items-baseline justify-between"><h2 class="font-semibold">📜 Policies</h2><span class="text-xs text-stone-500">{{ count($adopted) }}/{{ count(Rules::POLICIES) }} adopted</span></div>
                @if (count($adopted) < count(Rules::POLICIES))
                    <div class="mt-2 flex justify-between text-xs text-stone-400"><span>Next policy</span><span>{{ min($player->policy_points, $policyCost) }}/{{ $policyCost }} culture</span></div>
                    <div class="mt-1 h-1.5 rounded bg-stone-800"><div class="h-1.5 rounded bg-fuchsia-500" style="width: {{ min(100, (int) round(100 * $player->policy_points / max(1, $policyCost))) }}%"></div></div>
                    <p class="mt-1 text-[11px] text-stone-500">Every point of culture your cities make also fills this meter. Culture victory progress is not spent.</p>
                @endif
                @if ($adopted)
                    <div class="mt-2 flex flex-wrap gap-1">
                        @foreach ($adopted as $k)
                            <span class="rounded border border-fuchsia-800/60 bg-fuchsia-950/30 px-1.5 py-0.5 text-[11px] text-fuchsia-100" title="{{ Rules::POLICIES[$k]['blurb'] }}">{{ Rules::POLICIES[$k]['icon'] }} {{ Rules::POLICIES[$k]['name'] }}</span>
                        @endforeach
                    </div>
                @endif
                @if ($game->isActive() && count($adopted) < count(Rules::POLICIES))
                    <form method="POST" action="{{ route('games.policy', $game) }}" class="mt-3 grid grid-cols-2 gap-1">
                        @csrf
                        @foreach (Rules::POLICIES as $k => $pol)
                            @continue(in_array($k, $adopted, true))
                            <button name="policy" value="{{ $k }}" @disabled(! $policyReady) class="flex items-start gap-1.5 rounded border border-stone-800 bg-stone-950/50 px-1.5 py-1 text-left enabled:hover:border-fuchsia-600 disabled:cursor-not-allowed disabled:opacity-50" title="{{ $policyReady ? 'Adopt '.$pol['name'] : 'Fill the meter to adopt' }}">
                                <span class="leading-none">{{ $pol['icon'] }}</span>
                                <span class="min-w-0"><span class="block text-[11px] font-medium text-stone-200">{{ $pol['name'] }}</span><span class="block text-[10px] leading-snug text-stone-500">{{ $pol['blurb'] }}</span></span>
                            </button>
                        @endforeach
                    </form>
                @endif
            </section>

            {{-- Great people --}}
            <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                <div class="flex items-baseline justify-between"><h2 class="font-semibold">🔭 Great people</h2><span class="text-xs text-stone-500">{{ $greatProgress['have'] }}/{{ $greatProgress['need'] }} points</span></div>
                <div class="mt-2 h-1.5 w-full overflow-hidden rounded bg-stone-800"><div class="h-full bg-violet-500" style="width: {{ min(100, (int) ($greatProgress['have'] / max(1, $greatProgress['need']) * 100)) }}%"></div></div>
                @if ($greatProgress['kinds'])
                    <p class="mt-1 text-[11px] text-stone-500">Leaning: @foreach (collect($greatProgress['kinds'])->sortDesc() as $k => $n){{ Rules::GREAT_PEOPLE[$k]['icon'] }} {{ $n }}@if (! $loop->last) · @endif @endforeach</p>
                @else
                    <p class="mt-1 text-[11px] text-stone-500">Libraries, workshops, markets and temples earn points each turn; wonders earn more.</p>
                @endif
                @foreach ($greatPeople as $kind => $n)
                    @php $gp = Rules::GREAT_PEOPLE[$kind]; @endphp
                    <form method="POST" action="{{ route('games.great-person', $game) }}" class="mt-2 rounded border border-violet-700/60 bg-violet-950/30 p-2">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                        <div class="flex items-center gap-2"><span class="text-xl">{{ $gp['icon'] }}</span><div class="min-w-0 flex-1"><div class="font-medium">{{ $gp['name'] }}@if ($n > 1) <span class="text-stone-400">×{{ $n }}</span>@endif</div><div class="text-[11px] text-stone-400">{{ $gp['blurb'] }}</div></div></div>
                        @if ($game->isActive())
                            <div class="mt-2 flex gap-2">
                                @if (in_array($kind, ['engineer', 'artist'], true))
                                    <select name="city" class="min-w-0 flex-1 rounded border border-stone-700 bg-stone-900 px-2 py-1 text-xs">
                                        @foreach ($player->cities as $c)
                                            <option value="{{ $c->id }}" @selected($selTile && $c->tile_id === $selTile->id)>{{ $c->name }}@if ($kind === 'engineer') — {{ $c->current_build ? \App\Game\Economy::buildName($c->current_build) : 'idle' }}@endif</option>
                                        @endforeach
                                    </select>
                                @endif
                                <button class="rounded bg-violet-700 px-3 py-1 text-xs font-medium hover:bg-violet-600">{{ $gp['verb'] }}</button>
                            </div>
                        @endif
                    </form>
                @endforeach
            </section>

            {{-- Cities list --}}
            <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                <h2 class="font-semibold">Your cities</h2>
                <table class="mt-2 w-full text-xs">
                    <thead class="text-stone-500"><tr><th class="text-left font-normal">City</th><th class="font-normal" title="Food surplus">🌾</th><th class="font-normal" title="Production">⚒</th><th class="font-normal" title="Gold / Science">💰/🔬</th><th class="text-right font-normal">Building</th></tr></thead>
                    <tbody>
                    @foreach ($player->cities as $c)
                        @php $cy = $cityYields[$c->id]; $cost = Economy::buildCost($c->current_build ?? ''); $left = ($cost !== null && $cy['prod'] > 0) ? (int) ceil(max(0, $cost - $c->production_stored) / $cy['prod']) : null; @endphp
                        <tr class="{{ $selTile && $selTile->id === $c->tile_id ? 'text-amber-200' : '' }}">
                            <td><a href="{{ route('games.show', ['game' => $game, 'tile' => $c->tile_id]) }}" class="map-tile-link hover:text-amber-300" data-tile="{{ $c->tile_id }}">{{ $c->name }} <span class="text-stone-500">{{ $c->population }}</span></a></td>
                            <td class="text-center {{ $cy['surplus'] < 0 ? 'text-red-400' : '' }}">{{ $cy['surplus'] >= 0 ? '+' : '' }}{{ $cy['surplus'] }}</td>
                            <td class="text-center">{{ $cy['prod'] }}</td>
                            <td class="text-center text-stone-400">{{ $cy['gold'] }}/{{ $cy['science'] }}</td>
                            <td class="text-right">
                            @if ($game->isActive())
                                <form method="POST" action="{{ route('games.build', [$game, $c]) }}" class="city-build-form inline-flex items-center gap-1">
                                    @csrf
                                    <input type="hidden" name="from" value="list">
                                    <select name="build" aria-label="What {{ $c->name }} builds" onchange="this.form.requestSubmit()" class="max-w-[8.5rem] rounded border border-stone-700 bg-stone-950 py-0.5 pl-1 pr-5 text-xs text-stone-200 focus:border-amber-500 focus:outline-none">
                                        @php $opts = $cityBuildOptions[$c->id] ?? []; @endphp
                                        @if ($c->current_build && ! isset($opts[$c->current_build]))<option value="{{ $c->current_build }}" selected>{{ Economy::buildName($c->current_build) }}</option>@endif
                                        @foreach (['building' => 'Buildings', 'wonder' => 'Wonders', 'unit' => 'Units', 'project' => 'Projects'] as $kind => $label)
                                            @php $group = array_filter($opts, fn ($o) => $o['kind'] === $kind); @endphp
                                            @if ($group)
                                                <optgroup label="{{ $label }}">
                                                    @foreach ($group as $key => $o)
                                                        @php $t = $cy['prod'] > 0 && $o['cost'] ? (int) ceil(max(0, $o['cost'] - ($c->current_build === $key ? $c->production_stored : 0)) / $cy['prod']) : null; @endphp
                                                        <option value="{{ $key }}" @selected($c->current_build === $key)>{{ $o['name'] }}@if ($t) ({{ $t }}t)@endif</option>
                                                    @endforeach
                                                </optgroup>
                                            @endif
                                        @endforeach
                                    </select>
                                    <noscript><button class="text-xs text-amber-400">Set</button></noscript>
                                </form>
                                @if ($left !== null)<span class="block text-[10px] text-stone-600">{{ $left }}t left</span>@endif
                            @else
                                <span class="text-stone-400">{{ Economy::buildName($c->current_build) }}</span>
                            @endif
                        </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>
        </div>
        <div class="side-pane space-y-4" id="pane-research" data-pane="research" role="tabpanel" aria-labelledby="tab-research" hidden>
            {{-- Research --}}
            <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                <h2 class="font-semibold">Research</h2>
                @if ($research)
                    <div class="mt-2 flex justify-between text-xs text-stone-400"><span>{{ $research['name'] }}</span><span>{{ $research['progress'] }}/{{ $research['cost'] }}@if ($research['turns'] !== null) · {{ $research['turns'] }}t @endif</span></div>
                    <div class="mt-1 h-1.5 rounded bg-stone-800"><div class="h-1.5 rounded bg-sky-500" style="width: {{ 100 * $research['progress'] / $research['cost'] }}%"></div></div>
                @elseif ($availableTechs)
                    <p class="mt-1 text-xs text-amber-300">Choose what to research. Science is banked until you do.</p>
                @else
                    <p class="mt-1 text-xs text-stone-400">Everything is known.</p>
                @endif
                @if ($availableTechs && $game->isActive())
                    <form method="POST" action="{{ route('games.research', $game) }}" class="mt-2 flex gap-2">
                        @csrf
                        <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                        <select name="tech" class="min-w-0 flex-1 rounded border border-stone-700 bg-stone-900 px-2 py-1.5 text-xs focus:border-amber-500 focus:outline-none">
                            @foreach ($availableTechs as $key => $t)
                                <option value="{{ $key }}" @selected($key === $player->current_tech)>{{ $t['name'] }} ({{ $t['cost'] }}) — {{ $t['unlocks'] }}</option>
                            @endforeach
                        </select>
                        <button class="rounded border border-stone-600 px-3 py-1.5 text-xs hover:bg-stone-800">{{ $research ? 'Switch' : 'Research' }}</button>
                    </form>
                @endif
                <details class="mt-3 text-xs" @if ($researchUnset) open @endif>
                    <summary class="cursor-pointer text-stone-400 hover:text-white">Tech tree ({{ count($player->technologies ?? []) }}/{{ count(Rules::TECHS) }} known)</summary>
                    <p class="mt-1 text-[10px] text-stone-500"><span class="text-emerald-300">✓ known</span> · <span class="text-sky-300">○ available, click to research</span> · <span class="text-amber-300">gold frame = current</span> · 🔒 locked. Arrows show what each discovery needs. Scroll sideways.</p>
                    <div class="mt-2 overflow-x-auto rounded border border-stone-800 bg-stone-950/60 p-2">{!! $techTreeSvg !!}</div>
                    @if ($game->isActive())
                        <form method="POST" action="{{ route('games.research', $game) }}" id="research-pick" class="hidden">
                            @csrf
                            <input type="hidden" name="tech" value="">
                            <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                        </form>
                    @endif
                </details>
            </section>
        </div>
        <div class="side-pane space-y-4" id="pane-rivals" data-pane="rivals" role="tabpanel" aria-labelledby="tab-rivals" hidden>
            {{-- Empires --}}
            <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                <h2 class="font-semibold">Empires</h2>
                <details class="mt-2 text-xs">
                    <summary class="cursor-pointer text-stone-400 hover:text-white">Relations web <span class="text-stone-600">· who is at war or allied</span></summary>
                    <div class="mx-auto mt-1 max-w-xs">{!! $relationsSvg !!}</div>
                    <p class="text-[10px] text-stone-500"><span class="text-red-400">red dashes = war</span> · <span class="text-blue-300">thick blue = alliance</span> · <span class="text-emerald-300">green = friendly</span>, thicker the warmer · <span class="text-orange-300">orange dots = wary</span> · grey = neutral. Numbers are attitudes toward you. Hover a line for details.</p>
                </details>
                <ul class="mt-2 divide-y divide-stone-800/80">
                    @foreach ($rivals as $r)
                        @php $e = $r['empire']; $me = $e->id === $player->id; @endphp
                        <li class="py-2 {{ $e->eliminated ? 'opacity-50' : '' }}">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span class="inline-block h-3 w-3 shrink-0 rounded-sm" style="background: {{ $e->color }}"></span>
                                    <span class="truncate font-medium {{ $me ? 'text-amber-200' : '' }}">{{ Rules::crest($e->name) }} {{ $e->name }}</span>
                                    @if ($e->eliminated)<span class="text-xs text-stone-500">eliminated</span>
                                    @elseif ($r['relation'] && $r['relation']['state'] === 'war')<span class="rounded bg-red-900/60 px-1.5 text-[10px] text-red-200">at war</span>
                                    @elseif ($r['allied'])<span class="rounded bg-blue-900/60 px-1.5 text-[10px] text-blue-200" title="Allies join each other's defensive wars and share maps">🤝 ally</span>
                                    @elseif ($r['personality'])<span class="rounded bg-stone-800 px-1.5 text-[10px] {{ $r['attitude'] < -10 ? 'text-red-300' : ($r['attitude'] > 15 ? 'text-emerald-300' : 'text-stone-400') }}" title="{{ $r['personality']['trait'] }}: {{ $r['personality']['blurb'] }}@if ($e->trait && isset(Rules::TRAITS[$e->trait])) {{ Rules::TRAITS[$e->trait]['name'] }}: {{ Rules::TRAITS[$e->trait]['blurb'] }}@endif @if ($e->belief && isset(Rules::BELIEFS[$e->belief])) Worships the {{ Rules::BELIEFS[$e->belief]['name'] }}.@endif Attitude {{ $r['attitude'] }}.">@if ($e->trait && isset(Rules::TRAITS[$e->trait])){{ Rules::TRAITS[$e->trait]['icon'] }} @endif @if ($e->belief && isset(Rules::BELIEFS[$e->belief])){{ Rules::BELIEFS[$e->belief]['icon'] }} @endif{{ $r['personality']['trait'] }} · {{ $r['attitudeLabel'] }}</span>@endif
                                </div>
                                <span class="shrink-0 font-semibold">{{ $e->eliminated ? '✝' : $r['score'] }}</span>
                            </div>
                            @if ($r['quest'] && $game->isActive())
                                <div class="mt-1 rounded border border-amber-800/60 bg-amber-950/30 px-2 py-1 text-[11px] text-amber-100" title="Keep it for +{{ \App\Game\Quests::REWARD_ATTITUDE }} attitude">📜 Asks you to {{ $r['quest']['text'] }} · <span class="text-amber-300/80">{{ $r['quest']['left'] }} {{ Str::plural('turn', $r['quest']['left']) }} left</span></div>
                            @endif
                            @if ($r['trades'])
                                <ul class="trades mt-1 hidden space-y-1 rounded border border-sky-900/60 bg-sky-950/20 p-2 text-xs">
                                    @foreach ($r['trades'] as $t)
                                        <li class="flex flex-wrap items-center justify-between gap-1">
                                            <span><b>{{ Rules::TECHS[$t['get']]['name'] }}</b> <span class="text-stone-500">({{ Rules::TECHS[$t['get']]['cost'] }} 🔬)</span></span>
                                            <span class="flex gap-1">
                                                @if ($t['give'])
                                                    <form method="POST" action="{{ route('games.trade', [$game, $e]) }}" class="inline">
                                                        @csrf
                                                        <input type="hidden" name="get" value="{{ $t['get'] }}"><input type="hidden" name="give" value="{{ $t['give'] }}">
                                                        <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                        <button class="rounded border border-sky-800 px-1.5 py-0.5 text-[10px] text-sky-200 hover:bg-sky-900">for {{ Rules::TECHS[$t['give']]['name'] }}</button>
                                                    </form>
                                                @endif
                                                <form method="POST" action="{{ route('games.trade', [$game, $e]) }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="get" value="{{ $t['get'] }}">
                                                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                    <button class="rounded border border-amber-800 px-1.5 py-0.5 text-[10px] text-amber-200 hover:bg-amber-950 disabled:opacity-40" @disabled($player->gold < $t['gold'])>for {{ $t['gold'] }} 💰</button>
                                                </form>
                                            </span>
                                        </li>
                                    @endforeach
                                    <li class="text-[10px] text-stone-500">One deal per {{ Rules::TECH_TRADE_COOLDOWN }} turns with each rival. Friendlier rivals ask less.</li>
                                </ul>
                            @endif
                            <div class="mt-1 flex items-center justify-between gap-2 text-xs text-stone-400">
                                <span>{{ $r['cities'] }} {{ Str::plural('city', $r['cities']) }} · {{ $r['share'] }}% land · ⚔ {{ $r['army'] }} · 🎭 {{ $r['culture'] }} · 🔬 {{ $r['techs'] }}</span>
                                @if ($r['relation'] && ! $e->eliminated && $game->isActive())
                                    <span class="flex shrink-0 items-center gap-1">
                                        @if ($r['relation']['state'] === 'war')
                                            <form method="POST" action="{{ route('games.peace', [$game, $e]) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                <button class="rounded border px-1.5 py-0.5 text-[10px] {{ $r['peaceLikely'] ? 'border-emerald-700 text-emerald-200 hover:bg-emerald-950' : 'border-stone-700 text-stone-400 hover:bg-stone-800' }}" title="{{ $r['peaceLikely'] ? 'They would accept' : 'They may refuse' }}">☮ peace</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('games.gift', [$game, $e]) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="gold" value="50">
                                                <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                <button class="rounded border border-stone-700 px-1.5 py-0.5 text-[10px] text-stone-400 hover:border-emerald-700 hover:text-emerald-200 disabled:opacity-40" title="Gift 50 gold (+5 attitude)" @disabled($player->gold < 50)>🎁 50</button>
                                            </form>
                                            @if ($r['canAlly'])
                                                <form method="POST" action="{{ route('games.alliance', [$game, $e]) }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                    <button class="rounded border border-blue-700 px-1.5 py-0.5 text-[10px] text-blue-200 hover:bg-blue-950" title="They are devoted to you: form an alliance">🤝 ally</button>
                                                </form>
                                            @elseif ($r['allied'])
                                                <form method="POST" action="{{ route('games.alliance', [$game, $e]) }}" class="inline" onsubmit="return confirm(@js('End the alliance with '.$e->name.'? They will resent it.'))">
                                                    @csrf
                                                    <input type="hidden" name="dissolve" value="1">
                                                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                    <button class="rounded border border-stone-700 px-1.5 py-0.5 text-[10px] text-stone-400 hover:bg-stone-800" title="End the alliance">✂ ally</button>
                                                </form>
                                            @endif
                                            @if ($r['trades'])
                                                <button type="button" class="rounded border border-sky-800 px-1.5 py-0.5 text-[10px] text-sky-200 hover:bg-sky-950" onclick="this.closest('li').querySelector('.trades').classList.toggle('hidden')" title="They will trade technologies">🔁 techs</button>
                                            @endif
                                            @foreach ($r['calls'] as $call)
                                                @continue($call['problem'] && str_contains($call['problem'], 'already fighting'))
                                                <form method="POST" action="{{ route('games.call', [$game, $e, $call['enemy']]) }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                    <button @disabled($call['problem']) class="rounded border border-red-800 px-1.5 py-0.5 text-[10px] text-red-200 enabled:hover:bg-red-950 disabled:opacity-40" title="{{ $call['problem'] ?? 'Ask them to declare war on '.$call['enemy']->name.($call['price'] ? ' for '.$call['price'].' gold' : ' (allies come free)') }}">📯 vs {{ $call['enemy']->name }}@if ($call['price']) · {{ $call['price'] }}@endif</button>
                                                </form>
                                            @endforeach
                                            @if ($r['spyProblem'] !== 'self' && $player->knows('writing'))
                                                <form method="POST" action="{{ route('games.spy', [$game, $e]) }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                    <button @disabled($r['spyProblem']) class="rounded border border-stone-600 px-1.5 py-0.5 text-[10px] text-stone-200 enabled:hover:bg-stone-800 disabled:opacity-40" title="{{ $r['spyProblem'] ?? 'Spend '.Rules::SPY_COST.' gold to try to steal a technology ('.Rules::SPY_CHANCE.'% chance). If caught, they will be furious.' }}">🕵️ spy</button>
                                                </form>
                                            @endif
                                            @if ($r['canTribute'])
                                                <form method="POST" action="{{ route('games.tribute', [$game, $e]) }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                    <button class="rounded border border-amber-800 px-1.5 py-0.5 text-[10px] text-amber-200 hover:bg-amber-950" title="Your army dwarfs theirs: demand gold">💰 tribute</button>
                                                </form>
                                            @endif
                                            @if ($r['warProblem'] === null)
                                                <form method="POST" action="{{ route('games.war', [$game, $e]) }}" class="inline" onsubmit="return confirm(@js('Declare war on '.$e->name.'?'.($r['theirAllies'] ? ' Their allies will join them: '.implode(', ', $r['theirAllies']).'.' : '').($r['allied'] ? ' They are your ally: this is a betrayal the world will remember.' : '')))">
                                                    @csrf
                                                    <input type="hidden" name="tile" value="{{ $selTile?->id }}" class="selected-tile-input">
                                                    <button class="rounded border border-stone-700 px-1.5 py-0.5 text-[10px] text-stone-400 hover:border-red-800 hover:text-red-200">⚔ war</button>
                                                </form>
                                            @else
                                                <span class="text-[10px] text-stone-500" title="{{ $r['warProblem'] }}">treaty</span>
                                            @endif
                                        @endif
                                    </span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($wonderRaces->isNotEmpty() && $game->isActive())
                <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                    <h2 class="font-semibold">Wonder races</h2>
                    <ul class="mt-2 space-y-1 text-xs">
                        @foreach ($wonderRaces as $w)
                            <li class="flex items-center gap-2">
                                <span class="inline-block h-2.5 w-2.5 rounded-sm" style="background: {{ $w['empire']?->color }}"></span>
                                <span class="flex-1 truncate">{{ $w['empire']?->name }} · {{ $w['wonder'] }}</span>
                                <span class="h-1.5 w-16 rounded bg-stone-800"><span class="block h-1.5 rounded bg-amber-500" style="width: {{ $w['pct'] }}%"></span></span>
                                <span class="w-8 text-right text-stone-400">{{ $w['pct'] }}%</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
        <div class="side-pane space-y-4" id="pane-progress" data-pane="progress" role="tabpanel" aria-labelledby="tab-progress" hidden>
            @unless ($game->isActive())<p class="px-1 text-sm text-stone-500">The game is over. The final charts and replay are above the map.</p>@endunless
            @if ($charts && $game->isActive())
                <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                    <div class="flex items-baseline justify-between"><h2 class="font-semibold">Over time</h2><span class="text-xs text-stone-500">{{ $difficulty['name'] }}</span></div>
                    <div class="mt-2">@include('games._charts', ['charts' => $charts, 'chartId' => 'side'])</div>
                </section>
            @endif

            @if ($game->isActive())
                <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                    <h2 class="font-semibold">Demographics</h2>
                    <table class="mt-2 w-full text-xs">
                        <thead class="text-stone-500"><tr><th class="text-left font-normal"></th><th class="text-right font-normal">You</th><th class="text-right font-normal">Rank</th><th class="text-right font-normal">Best</th></tr></thead>
                        <tbody>
                            @foreach ($demographics as $d)
                                <tr>
                                    <td class="py-0.5 text-stone-400">{{ $d['icon'] }} {{ $d['label'] }}</td>
                                    <td class="text-right">{{ $d['mine'] }}</td>
                                    <td class="text-right {{ $d['rank'] === 1 ? 'text-emerald-300' : ($d['rank'] === $d['of'] ? 'text-red-300' : 'text-stone-300') }}">#{{ $d['rank'] }}<span class="text-stone-600">/{{ $d['of'] }}</span></td>
                                    <td class="text-right text-stone-500">{{ $d['best'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>

                <section id="victory" class="scroll-mt-16 rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                    <div class="flex items-baseline justify-between"><h2 class="font-semibold">Road to victory</h2><span class="text-xs text-stone-500">{{ $victory['turnsLeft'] }} turns left</span></div>
                    <div class="mt-2 grid gap-3 text-xs sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <div class="text-stone-400" title="Half for knowing every technology, half for building the Grand Expedition">⛵ Science (all techs, then the Grand Expedition)</div>
                            @foreach ($victory['science'] as $v)
                                <div class="mt-1 flex items-center gap-2"><span class="inline-block h-2 w-2 rounded-sm" style="background: {{ $v['empire']->color }}"></span><span class="w-16 truncate {{ $v['empire']->id === $player->id ? 'text-amber-200' : '' }}">{{ $v['empire']->name }}</span><span class="h-1.5 flex-1 rounded bg-stone-800"><span class="block h-1.5 rounded" style="width: {{ $v['pct'] }}%; background: {{ $v['empire']->color }}"></span></span><span class="w-20 text-right {{ $v['launch'] !== null ? 'text-red-300' : 'text-stone-400' }}">{{ $v['launch'] !== null ? '⛵ '.$v['launch'].'% built' : $v['pct'].'%' }}</span></div>
                            @endforeach
                        </div>
                        <div class="sm:col-span-2">
                            <div class="text-stone-400" title="Be allied with every other surviving empire, from turn {{ intdiv($game->max_turns, 2) + 1 }}">🤝 Diplomacy (ally with every nation, from turn {{ intdiv($game->max_turns, 2) + 1 }})</div>
                            @foreach ($victory['diplomacy'] as $v)
                                <div class="mt-1 flex items-center gap-2"><span class="inline-block h-2 w-2 rounded-sm" style="background: {{ $v['empire']->color }}"></span><span class="w-16 truncate {{ $v['empire']->id === $player->id ? 'text-amber-200' : '' }}">{{ $v['empire']->name }}</span><span class="h-1.5 flex-1 rounded bg-stone-800"><span class="block h-1.5 rounded" style="width: {{ $v['pct'] }}%; background: {{ $v['empire']->color }}"></span></span><span class="w-20 text-right text-stone-400">{{ $v['allies'] }}/{{ $v['of'] }} allies</span></div>
                            @endforeach
                        </div>
                        <div>
                            <div class="text-stone-400">🗺️ Domination ({{ $dominationShare }}% of land)</div>
                            @foreach ($victory['domination'] as $v)
                                <div class="mt-1 flex items-center gap-2"><span class="inline-block h-2 w-2 rounded-sm" style="background: {{ $v['empire']->color }}"></span><span class="w-16 truncate {{ $v['empire']->id === $player->id ? 'text-amber-200' : '' }}">{{ $v['empire']->name }}</span><span class="h-1.5 flex-1 rounded bg-stone-800"><span class="block h-1.5 rounded" style="width: {{ $v['pct'] }}%; background: {{ $v['empire']->color }}"></span></span><span class="w-8 text-right text-stone-400">{{ $v['pct'] }}%</span></div>
                            @endforeach
                        </div>
                        <div>
                            <div class="text-stone-400">🎭 Culture ({{ $cultureGoal }})</div>
                            @foreach ($victory['culture'] as $v)
                                <div class="mt-1 flex items-center gap-2"><span class="inline-block h-2 w-2 rounded-sm" style="background: {{ $v['empire']->color }}"></span><span class="w-16 truncate {{ $v['empire']->id === $player->id ? 'text-amber-200' : '' }}">{{ $v['empire']->name }}</span><span class="h-1.5 flex-1 rounded bg-stone-800"><span class="block h-1.5 rounded" style="width: {{ $v['pct'] }}%; background: {{ $v['empire']->color }}"></span></span><span class="w-8 text-right text-stone-400">{{ $v['pct'] }}%</span></div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif
        </div>
        <div class="side-pane space-y-4" id="pane-log" data-pane="log" role="tabpanel" aria-labelledby="tab-log" hidden>
            {{-- Chronicle --}}
            @if ($chronicle)
                <section class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm">
                    <h2 class="font-semibold">Chronicle</h2>
                    @foreach ($chronicle as $i => $entry)
                        <details class="mt-2 text-xs" @if ($i === 0) open @endif>
                            <summary class="cursor-pointer text-stone-400 hover:text-white">Turn {{ $entry['turn'] }} <span class="text-stone-600">· {{ count($entry['events']) }} {{ Str::plural('event', count($entry['events'])) }}</span></summary>
                            <ul class="mt-1 space-y-0.5 text-stone-300">
                                @foreach ($entry['events'] as $e)
                                    <li>· {{ $e }}</li>
                                @endforeach
                            </ul>
                        </details>
                    @endforeach
                </section>
            @endif
            @unless ($chronicle)<p class="px-1 text-sm text-stone-500">Nothing has happened yet. End a turn and the chronicle begins.</p>@endunless
        </div>
        </div>
    </aside>
</div>
<dialog id="keys-dialog" class="m-auto w-80 max-w-[92vw] rounded-lg border border-stone-700 bg-stone-900 p-5 text-sm text-stone-200 shadow-2xl backdrop:bg-black/60">
    <div class="flex items-center justify-between"><h2 class="font-semibold">⌨ Keyboard shortcuts</h2><button type="button" class="text-stone-400 hover:text-white" onclick="this.closest('dialog').close()" aria-label="Close">✕</button></div>
    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-xs">
        <dt><kbd class="rounded border border-stone-600 px-1.5">Enter</kbd></dt><dd>End turn</dd>
        <dt><kbd class="rounded border border-stone-600 px-1.5">← ↑ → ↓</kbd></dt><dd>Move the selected tile</dd>
        <dt><kbd class="rounded border border-stone-600 px-1.5">C</kbd></dt><dd>Next city (Shift+C: previous)</dd>
        <dt><kbd class="rounded border border-stone-600 px-1.5">W A S D</kbd></dt><dd>Pan the map</dd>
        <dt><kbd class="rounded border border-stone-600 px-1.5">[ ]</kbd></dt><dd>Previous / next side panel tab</dd>
        <dt><kbd class="rounded border border-stone-600 px-1.5">Scroll</kbd></dt><dd>Pan the map (Shift for sideways)</dd>
        <dt><kbd class="rounded border border-stone-600 px-1.5">⌘/Ctrl + scroll</kbd></dt><dd>Zoom</dd>
        <dt><kbd class="rounded border border-stone-600 px-1.5">B</kbd></dt><dd>Big map: full width, panels below</dd>
        <dt><kbd class="rounded border border-stone-600 px-1.5">?</kbd></dt><dd>This list</dd>
    </dl>
</dialog>
@if ($game->isActive())<div class="h-20" aria-hidden="true"></div>@endif
@endsection
