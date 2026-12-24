@php
    use App\Game\Economy;
    use App\Game\Rules;
@endphp
<section id="tile-panel" class="rounded-lg border border-stone-800 bg-stone-900/60 p-4 text-sm" data-tile="{{ $selected['tile']->id ?? '' }}">
@if (! $selected)
    <h2 class="font-semibold">Select a tile</h2>
    <p class="mt-1 text-stone-400">Click any tile on the map to inspect it, manage a city, found a new one, or attack a neighbour.</p>
@elseif ($selected['unexplored'] ?? false)
    <h2 class="font-semibold">🌫️ Unexplored</h2>
    <div class="text-xs text-stone-500">({{ $selected['tile']->x }}, {{ $selected['tile']->y }})</div>
    <p class="mt-2 text-stone-400">No one from your empire has seen this land. Borders reveal {{ Rules::FOG_BORDER_RADIUS }} tiles around your territory each turn, a new city reveals {{ Rules::FOG_CITY_RADIUS }}, and <b>Send scouts</b> from a city reveals {{ Rules::SCOUT_RADIUS }} for {{ Rules::SCOUT_COST }} gold.</p>
@else
    @php $tile = $selected['tile']; $city = $selected['city']; @endphp
    <div class="flex items-start justify-between gap-2">
        <div>
            <h2 class="font-semibold">
                @if ($city)
                    {{ $city->name }} <span class="text-stone-400">· size {{ $city->population }}</span> @if ($city->is_capital) <span title="Capital">★</span> @endif
                    @if ($city->empire_id === $player->id && $game->isActive())
                        <form method="POST" action="{{ route('games.rename', [$game, $city]) }}" class="inline" onsubmit="const n = prompt('Rename ' + @js($city->name) + ' to:', @js($city->name)); if (!n || !n.trim()) return false; this.querySelector('[name=name]').value = n.trim(); return true;">
                            @csrf
                            <input type="hidden" name="name" value="">
                            <button class="ml-1 text-xs text-stone-500 hover:text-stone-200" title="Rename this city">✎</button>
                        </form>
                    @endif
                @else
                    @if ($selected['feature']) {{ $selected['feature']['glyph'] }} {{ $selected['feature']['name'] }} <span class="text-stone-400">· natural wonder on {{ strtolower($selected['terrain']['name']) }}</span> @else {{ $selected['terrain']['name'] }} @endif @if ($selected['river']) · 🏞️ River @endif @if ($selected['resource']) · {{ $selected['resource']['icon'] }} {{ $selected['resource']['name'] }}@endif
                @endif
            </h2>
            <div class="text-xs text-stone-500">
                ({{ $tile->x }}, {{ $tile->y }})
                @if ($city) · {{ $selected['terrain']['name'] }}@if ($selected['resource']), {{ $selected['resource']['name'] }}@endif @endif
                @if ($selected['owner']) · <span style="color: {{ $selected['owner']->color }}">{{ $selected['owner']->name }}</span>@if ($selected['ownerCity'] && ! $city) ({{ $selected['ownerCity']->name }})@endif
                @else · unclaimed @endif
                @if ($selected['worked']) · worked @endif
            </div>
        </div>
        <div class="shrink-0 text-right text-xs text-stone-400" title="Tile yield for your empire">
            🌾{{ $selected['yield']['food'] }} ⚒{{ $selected['yield']['prod'] }} 💰{{ $selected['yield']['gold'] }}@if ($selected['yield']['science']) 🔬{{ $selected['yield']['science'] }}@endif @if ($selected['yield']['culture'] ?? 0) 🎭{{ $selected['yield']['culture'] }}@endif
        </div>
    </div>

    @if ($city && $city->empire_id === $player->id)
        @php $y = $selected['cityYields']; @endphp
        <div class="city-skyline mt-2 overflow-hidden rounded">{!! $selected['skyline'] !!}</div>
        @if ($city->buildings)
            <div class="mt-2 flex flex-wrap gap-1">
                @foreach ($city->buildings as $b)
                    @php $bd = Rules::BUILDINGS[$b]; @endphp
                    <span class="inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[11px] {{ $bd['wonder'] ? 'border-amber-700/70 bg-amber-950/40 text-amber-200' : 'border-stone-700 bg-stone-800/60 text-stone-200' }}" title="{{ $bd['name'] }}: {{ $bd['blurb'] }}">{{ $bd['icon'] ?? '🏛️' }} {{ $bd['name'] }}</span>
                @endforeach
            </div>
        @endif
        <div class="mt-2 grid grid-cols-3 gap-1 text-[11px]">
            <div class="rounded bg-stone-950/60 px-1.5 py-1" title="Food (surplus)">🌾 {{ $y['food'] }} <span class="{{ $y['surplus'] < 0 ? 'text-red-400' : 'text-stone-500' }}">({{ $y['surplus'] >= 0 ? '+' : '' }}{{ $y['surplus'] }})</span></div>
            <div class="rounded bg-stone-950/60 px-1.5 py-1" title="Production">⚒ {{ $y['prod'] }}@if ($happiness['unhappy']) <span class="text-red-400">(unrest)</span>@endif</div>
            <div class="rounded bg-stone-950/60 px-1.5 py-1" title="Gold / Science">💰🔬 {{ $y['gold'] }} / {{ $y['science'] }}</div>
            <div class="col-span-2 rounded bg-stone-950/60 px-1.5 py-1" title="Culture">🎭 {{ $city->culture }} <span class="text-stone-500">(+{{ $y['culture'] }})</span>@if (($nb = Rules::nextBorderAt($city->culture)) !== null)<span class="block text-[10px] text-stone-500" title="Borders grow when culture reaches {{ $nb }}">borders grow at {{ $nb }}@if ($y['culture'] > 0) · {{ (int) ceil(($nb - $city->culture) / $y['culture']) }}t @endif</span>@endif</div>
            <div class="rounded bg-stone-950/60 px-1.5 py-1" title="Defence">🛡 {{ Rules::cityDefense($city, $player->garrison(), \App\Game\Economy::empireEffects($player)['defense'] ?? 0) }} <span class="text-stone-500" title="Your army spread over your cities">(garrison {{ $player->garrison() }})</span></div>
            <div class="col-span-3 rounded bg-stone-950/60 px-1.5 py-1" title="Size cap">⬆ Size cap {{ $selected['sizeCap'] }}@if (! $city->has('aqueduct')) <span class="text-stone-500">(Aqueduct → {{ Rules::SIZE_CAP_AQUEDUCT }})</span>@endif</div>
        </div>

        <div class="mt-3">
            <div class="flex justify-between text-xs text-stone-400"><span>Growth</span><span>{{ $city->food_stored }}/{{ $city->foodToGrow() }}@if ($selected['turnsToGrow']) · {{ $selected['turnsToGrow'] }}t @elseif ($y['surplus'] < 0) · <span class="text-red-400">starving</span> @elseif ($happiness['unhappy']) · <span class="text-red-400">halted by unrest</span> @endif</span></div>
            <div class="mt-1 h-1.5 rounded bg-stone-800"><div class="h-1.5 rounded bg-emerald-500" style="width: {{ min(100, 100 * $city->food_stored / $city->foodToGrow()) }}%"></div></div>
        </div>

        <div class="mt-3">
            <div class="flex justify-between text-xs text-stone-400">
                <span>Building: <b class="text-stone-200">{{ Economy::buildName($city->current_build) }}</b></span>
                <span>
                    @if ($selected['buildCost'])
                        {{ $city->production_stored }}/{{ $selected['buildCost'] }}@if ($selected['turnsToBuild']) · {{ $selected['turnsToBuild'] }}t @endif
                    @elseif ($city->current_build === 'wealth') +{{ $y['prod'] }} gold/turn @endif
                </span>
            </div>
            @if ($selected['buildCost'])
                <div class="mt-1 h-1.5 rounded bg-stone-800"><div class="h-1.5 rounded bg-amber-500" style="width: {{ min(100, 100 * $city->production_stored / $selected['buildCost']) }}%"></div></div>
            @endif
            @if ($city->current_build === 'settlers' && $city->population < 2)
                <div class="mt-1 text-xs text-amber-300">Settlers wait until the city reaches size 2.</div>
            @endif
        </div>

        @if ($game->isActive())
            @if ($y['pillaged'] ?? 0)
                <div class="mt-2 rounded border border-red-900 bg-red-950/40 px-2 py-1 text-xs text-red-200">☠ Barbarians nearby pillage −{{ 2 * $y['pillaged'] }} food. Clear the camp.</div>
            @endif
            <form method="POST" action="{{ route('games.build', [$game, $city]) }}" class="build-cards mt-3 max-h-72 overflow-y-auto rounded border border-stone-800 bg-stone-950/40 p-1.5">
                @csrf
                <input type="hidden" name="queue" value="0" class="queue-flag">
                <div class="mb-1 text-[10px] text-stone-500">Click to build now · Shift-click to queue</div>
                @foreach (['building' => 'Buildings', 'wonder' => 'Wonders', 'unit' => 'Units', 'project' => 'Projects'] as $kind => $label)
                    @php $opts = array_filter($selected['buildOptions'], fn ($o) => $o['kind'] === $kind); @endphp
                    @if ($opts)
                        <div class="mt-1 text-[10px] uppercase tracking-wide text-stone-600">{{ $label }}</div>
                        <div class="grid grid-cols-2 gap-1">
                            @foreach ($opts as $key => $o)
                                @php
                                    $turns = $o['cost'] ? (int) ceil(max(0, $o['cost'] - ($key === $city->current_build ? $city->production_stored : 0)) / max(1, $y['prod'])) : null;
                                    $icon = Rules::BUILDINGS[$key]['icon'] ?? ($kind === 'unit' ? '⚔️' : ($key === 'settlers' ? '🏕️' : '💰'));
                                    $isCurrent = $key === $city->current_build;
                                    $tone = ['building' => 'hover:border-sky-700', 'wonder' => 'border-amber-900/60 hover:border-amber-600', 'unit' => 'hover:border-red-700', 'project' => 'hover:border-emerald-700'][$kind];
                                @endphp
                                <button name="build" value="{{ $key }}" class="flex min-w-0 items-start gap-1.5 rounded border border-stone-800 bg-stone-900/80 px-1.5 py-1 text-left {{ $tone }} {{ $isCurrent ? 'ring-1 ring-amber-400' : '' }}" title="{{ $o['name'] }}: {{ $o['blurb'] }}@if ($o['cost']) ({{ $o['cost'] }} production)@endif · Shift-click to queue">
                                    <span class="text-base leading-none">{{ $icon }}</span>
                                    <span class="min-w-0">
                                        <span class="block truncate text-[11px] font-medium text-stone-200">{{ $o['name'] }}</span>
                                        <span class="block truncate text-[10px] text-stone-500">{{ $turns !== null ? $turns.'t · '.$o['cost'].'⚒' : 'ongoing' }}</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </form>
            @if ($city->queue)
                <ol class="mt-2 space-y-0.5 text-xs text-stone-400">
                    @foreach ($city->queue as $i => $q)
                        <li class="flex items-center justify-between gap-2">
                            <span>then {{ Economy::buildName($q) }} <span class="text-stone-600">({{ Economy::buildCost($q) ?? '—' }})</span></span>
                            <form method="POST" action="{{ route('games.dequeue', [$game, $city]) }}">
                                @csrf
                                <input type="hidden" name="position" value="{{ $i }}">
                                <button class="rounded px-1 text-stone-500 hover:bg-stone-800 hover:text-red-300" title="Remove">✕</button>
                            </form>
                        </li>
                    @endforeach
                </ol>
            @endif
            @if ($city->current_build !== 'settlers' && isset($selected['buildOptions']['settlers']))
                <form method="POST" action="{{ route('games.build', [$game, $city]) }}" class="mt-2">
                    @csrf
                    <input type="hidden" name="build" value="settlers">
                    <button class="w-full rounded border border-emerald-800 px-3 py-1.5 text-xs text-emerald-200 hover:bg-emerald-950" title="Settlers found a new city. Costs {{ Rules::SETTLER_COST }} production and 1 population when complete (city must be size 2+).">🏕️ Train settlers to found a new city ({{ Rules::SETTLER_COST }} ⚒{{ $city->population < 2 ? ', needs size 2' : '' }})</button>
                </form>
            @endif
            @if ($selected['scoutable'] ?? 0)
                <form method="POST" action="{{ route('games.scout', [$game, $city]) }}" class="mt-2">
                    @csrf
                    <button class="w-full rounded border px-3 py-1.5 text-xs {{ $player->gold >= Rules::SCOUT_COST ? 'border-sky-800 text-sky-200 hover:bg-sky-950' : 'cursor-not-allowed border-stone-800 text-stone-500' }}" @disabled($player->gold < Rules::SCOUT_COST) title="Reveal the land within {{ Rules::SCOUT_RADIUS }} tiles of {{ $city->name }}">🧭 Send scouts: map {{ $selected['scoutable'] }} unexplored tiles ({{ Rules::SCOUT_COST }} gold)</button>
                </form>
            @endif
            @if ($selected['buyPrice'])
                <form method="POST" action="{{ route('games.buy', [$game, $city]) }}" class="mt-2">
                    @csrf
                    <button class="w-full rounded border px-3 py-1.5 text-xs {{ $player->gold >= $selected['buyPrice'] ? 'border-amber-700 text-amber-200 hover:bg-amber-950' : 'cursor-not-allowed border-stone-800 text-stone-500' }}" @disabled($player->gold < $selected['buyPrice'])>
                        Buy now for {{ $selected['buyPrice'] }} gold
                    </button>
                </form>
            @endif
            <details class="city-options mt-3 rounded border border-stone-800 text-xs">
                <summary class="cursor-pointer select-none px-2 py-1.5 text-stone-400 hover:text-stone-200">City options <span class="text-stone-600">· focus, trade route, queue by list</span></summary>
                <div class="space-y-3 border-t border-stone-800 p-2">
            <form method="POST" action="{{ route('games.focus', [$game, $city]) }}" class="flex items-center gap-2 text-xs">
                @csrf
                <span class="text-stone-400">Focus</span>
                <select name="focus" onchange="this.form.requestSubmit()" class="min-w-0 flex-1 rounded border border-stone-700 bg-stone-900 px-2 py-1 focus:border-amber-500 focus:outline-none">
                    @foreach (Rules::FOCUS as $key => $f)
                        <option value="{{ $key }}" @selected($key === ($city->focus ?? 'balanced'))>{{ $f['name'] }}</option>
                    @endforeach
                </select>
                <noscript><button class="rounded border border-stone-600 px-2 py-1">Set</button></noscript>
            </form>
            @if (($selected['routeOptions'] ?? null) !== null)
                <div class="rounded border border-amber-900/50 bg-amber-950/20 p-2 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-amber-200">🐪 Trade route</span>
                        @if ($selected['route'])
                            @php $ry = $selected['route']['yield']; @endphp
                            <span class="text-stone-300">to <b>{{ $selected['route']['to']->name }}</b>: +{{ $ry['gold'] }} 💰@if ($ry['science']) +{{ $ry['science'] }} 🔬@endif @if ($ry['food']) +{{ $ry['food'] }} 🌾@endif</span>
                        @else
                            <span class="text-stone-500">none yet</span>
                        @endif
                    </div>
                    @if ($selected['routeOptions'] && $game->isActive())
                        <form method="POST" action="{{ route('games.route', [$game, $city]) }}" class="mt-2 flex gap-2">
                            @csrf
                            <select name="to" class="min-w-0 flex-1 rounded border border-stone-700 bg-stone-900 px-2 py-1 focus:border-amber-500 focus:outline-none">
                                @foreach ($selected['routeOptions'] as $o)
                                    @continue($selected['route'] && $selected['route']['to']->id === $o['city']->id)
                                    <option value="{{ $o['city']->id }}">{{ $o['city']->name }}@if ($o['owner']->id !== $player->id) ({{ $o['owner']->name }})@endif · +{{ $o['yield']['gold'] }} 💰@if ($o['yield']['science']) +{{ $o['yield']['science'] }} 🔬@endif @if ($o['yield']['food']) +{{ $o['yield']['food'] }} 🌾@endif</option>
                                @endforeach
                            </select>
                            <button class="shrink-0 rounded border border-amber-800 px-2 py-1 text-amber-200 hover:bg-amber-950 disabled:opacity-40" @disabled($player->gold < Rules::TRADE_ROUTE_COST)>{{ $selected['route'] ? 'Redirect' : 'Send caravan' }} ({{ Rules::TRADE_ROUTE_COST }} 💰)</button>
                        </form>
                    @elseif (! $selected['routeOptions'])
                        <p class="mt-1 text-stone-500">No city within {{ Rules::TRADE_ROUTE_RANGE }} tiles to trade with yet.</p>
                    @endif
                </div>
            @endif
            <form method="POST" action="{{ route('games.build', [$game, $city]) }}" class="flex gap-2">
                @csrf
                <select name="build" class="min-w-0 flex-1 rounded border border-stone-700 bg-stone-900 px-2 py-1.5 text-xs focus:border-amber-500 focus:outline-none">
                    @foreach (['building' => 'Buildings', 'wonder' => 'Wonders', 'unit' => 'Units', 'project' => 'Projects'] as $kind => $label)
                        @php $opts = array_filter($selected['buildOptions'], fn ($o) => $o['kind'] === $kind); @endphp
                        @if ($opts)
                            <optgroup label="{{ $label }}">
                                @foreach ($opts as $key => $o)
                                    <option value="{{ $key }}" @selected($key === $city->current_build) title="{{ $o['blurb'] }}">{{ Rules::BUILDINGS[$key]['icon'] ?? ($kind === 'unit' ? '⚔' : ($key === 'settlers' ? '🏕️' : '💰')) }} {{ $o['name'] }}@if ($o['cost']) ({{ $o['cost'] }})@endif — {{ $o['blurb'] }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    @endforeach
                </select>
                <button class="rounded border border-stone-600 px-3 py-1.5 text-xs hover:bg-stone-800" title="Build this now">Set</button>
                <button name="queue" value="1" class="rounded border border-stone-700 px-2 py-1.5 text-xs text-stone-300 hover:bg-stone-800" title="Add to the queue">+Q</button>
            </form>
            @php $sellable = collect($city->buildings ?? [])->filter(fn ($b) => ! Rules::BUILDINGS[$b]['wonder'] && ! collect($city->buildings)->contains(fn ($o) => (Rules::BUILDINGS[$o]['requires'] ?? null) === $b)); @endphp
            @if ($sellable->isNotEmpty())
                <form method="POST" action="{{ route('games.sell', [$game, $city]) }}" class="sell-form mt-2 flex gap-2">
                    @csrf
                    <select name="building" aria-label="Building to sell" class="w-full rounded border border-stone-700 bg-stone-950 px-2 py-1 text-xs text-stone-200">
                        @foreach ($sellable as $b)
                            <option value="{{ $b }}">{{ Rules::BUILDINGS[$b]['icon'] ?? '🏛️' }} {{ Rules::BUILDINGS[$b]['name'] }} → +{{ \App\Game\Actions::sellPrice($b) }} gold</option>
                        @endforeach
                    </select>
                    <button class="shrink-0 rounded border border-red-900 px-2 py-1 text-xs text-red-200 hover:bg-red-950" title="Sell for a third of its cost and save its upkeep">Sell</button>
                </form>
            @endif
                </div>
            </details>
        @endif

    @elseif ($city)
        <div class="mt-3">{!! $selected['skyline'] !!}</div>
        <p class="mt-2 text-stone-400">A city of <span style="color: {{ $selected['owner']->color }}">{{ $selected['owner']->name }}</span>.</p>
        @if ($city->buildings)
            <div class="mt-1 flex flex-wrap gap-1">
                @foreach ($city->buildings as $b)
                    @php $bd = Rules::BUILDINGS[$b]; @endphp
                    <span class="inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[11px] {{ $bd['wonder'] ? 'border-amber-700/70 bg-amber-950/40 text-amber-200' : 'border-stone-700 bg-stone-800/60 text-stone-300' }}" title="{{ $bd['name'] }}: {{ $bd['blurb'] }}">{{ $bd['icon'] ?? '🏛️' }} {{ $bd['name'] }}</span>
                @endforeach
            </div>
        @endif
        <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
            <dt class="text-stone-400">Its defence</dt><dd>{{ $selected['defense'] }}</dd>
            <dt class="text-stone-400">Your army</dt><dd>{{ $player->army }}</dd>
        </dl>
        @if ($game->isActive())
            <div class="mt-3">
                @if (! $selected['atWar'])
                    @if ($selected['warProblem'] === null)
                        <form method="POST" action="{{ route('games.war', [$game, $selected['owner']]) }}" onsubmit="return confirm(@js('Declare war on '.$selected['owner']->name.'? War costs '.Rules::WAR_WEARINESS.' happiness per turn and they may strike back.'.(($al = $game->alliesOf($selected['owner']->id, $player->id)) ? ' Their allies will join them: '.implode(', ', $al).'.' : '')))">
                            @csrf
                            <input type="hidden" name="tile" value="{{ $tile->id }}">
                            <button class="w-full rounded border border-red-800 px-3 py-1.5 text-sm text-red-200 hover:bg-red-950">Declare war on {{ $selected['owner']->name }}</button>
                        </form>
                        <p class="mt-1 text-xs text-stone-500">At peace. You must declare war before attacking.</p>
                    @else
                        <p class="text-xs text-stone-500">{{ $selected['warProblem'] }}</p>
                    @endif
                @elseif ($selected['attackProblem'] === null)
                    @php
                        $oddsText = ['win' => 'Likely to fall.', 'close' => 'Too close to call: an attack that fails costs half your army.', 'lose' => 'You would be repelled and lose half your army.'][$selected['attackOdds']];
                        $oddsClass = ['win' => 'bg-red-600 hover:bg-red-500', 'close' => 'bg-amber-700 hover:bg-amber-600', 'lose' => 'bg-stone-700 hover:bg-stone-600'][$selected['attackOdds']];
                    @endphp
                    <form method="POST" action="{{ route('games.attack', [$game, $city]) }}" onsubmit="return confirm(@js('Attack '.$city->name.'? '.$oddsText))">
                        @csrf
                        <button class="w-full rounded px-3 py-1.5 text-sm font-medium text-white {{ $oddsClass }}">⚔ Attack {{ $city->name }}</button>
                    </form>
                    <p class="mt-1 text-xs text-stone-500">{{ $oddsText }} Capturing takes the city and its land.</p>
                @else
                    <p class="text-xs text-stone-500">{{ $selected['attackProblem'] }}</p>
                @endif
                @if ($selected['atWar'] && $selected['raidProblem'] === null)
                    <form method="POST" action="{{ route('games.raid', [$game, $city]) }}" class="mt-2">
                        @csrf
                        <button class="w-full rounded border border-orange-700 px-3 py-1.5 text-xs text-orange-200 hover:bg-orange-950">🔥 Raid {{ $city->name }} — loot ~{{ $selected['raidGold'] }} gold, burn its food (costs 1 army)</button>
                    </form>
                @endif
            </div>
        @endif
    @elseif ($tile->village && $selected['village'])
        @php $vil = $selected['village']; @endphp
        <p class="mt-2 text-stone-300">🛖 <b>{{ $tile->village['name'] }}</b>, a {{ strtolower($vil['kind']['name']) }}. {{ $vil['kind']['blurb'] }}</p>
        <p class="mt-1 text-xs text-stone-400">Patron: {!! $vil['patron'] ? '<b style="color:'.e($vil['patron']->color).'">'.e($vil['patron']->name).'</b>' : 'none' !!}. The empire with the most favour ({{ Rules::VILLAGE_PATRON_FAVOR }}+) is its patron. Favour fades by 1 a turn.</p>
        @if ($vil['quest'])
            <div class="mt-2 rounded border border-sky-900 bg-sky-950/40 px-2 py-1 text-xs text-sky-200">📜 <b>Request:</b> {{ $vil['quest']['text'] }} <span class="text-sky-400/80">+{{ Rules::VILLAGE_QUEST_FAVOR }} favour to the first to deliver · {{ max(0, $vil['quest']['left']) }} turns left</span></div>
        @endif
        <div class="mt-2 text-xs">
            <div class="flex items-center gap-2"><span class="w-20 text-stone-400">Your favour</span><span class="h-2 flex-1 rounded bg-stone-800"><span class="block h-2 rounded bg-amber-400" style="width: {{ $vil['favor'] }}%"></span></span><span class="w-10 text-right">{{ $vil['favor'] }}</span></div>
            @foreach ($vil['rivals'] as $r)
                <div class="mt-1 flex items-center gap-2"><span class="w-20 truncate text-stone-500">{{ $r['empire']->name }}</span><span class="h-2 flex-1 rounded bg-stone-800"><span class="block h-2 rounded" style="width: {{ $r['favor'] }}%; background: {{ $r['empire']->color }}"></span></span><span class="w-10 text-right text-stone-500">{{ $r['favor'] }}</span></div>
            @endforeach
        </div>
        @if ($game->isActive())
            <div class="mt-3 space-y-2">
                @if ($vil['giftProblem'] === null)
                    <form method="POST" action="{{ route('games.village.gift', $game) }}">
                        @csrf
                        <input type="hidden" name="tile" value="{{ $tile->id }}">
                        <button class="w-full rounded bg-amber-600 px-3 py-1.5 text-sm font-medium text-stone-950 hover:bg-amber-500">🎁 Send a gift ({{ Rules::VILLAGE_GIFT_GOLD }} gold, +{{ Rules::VILLAGE_GIFT_FAVOR }} favour)</button>
                    </form>
                @else
                    <p class="text-xs text-stone-500">{{ $vil['giftProblem'] }}</p>
                @endif
                @if ($vil['annexProblem'] === null)
                    <form method="POST" action="{{ route('games.village.annex', $game) }}">
                        @csrf
                        <input type="hidden" name="tile" value="{{ $tile->id }}">
                        <button class="w-full rounded bg-emerald-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-600">🏘 Annex {{ $tile->village['name'] }} as a new city</button>
                    </form>
                @else
                    <p class="text-xs text-stone-500">Annex: {{ $vil['annexProblem'] }}</p>
                @endif
            </div>
        @endif
    @elseif ($tile->camp)
        <p class="mt-2 text-stone-300">☠ A barbarian camp. It pillages 2 food from any city within 2 tiles and blocks borders from growing over it.</p>
        @if ($game->isActive())
            <div class="mt-3">
                @if ($selected['campProblem'] === null)
                    <form method="POST" action="{{ route('games.clear-camp', $game) }}">
                        @csrf
                        <input type="hidden" name="tile" value="{{ $tile->id }}">
                        <button class="w-full rounded bg-red-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-600">Clear the camp (costs {{ Rules::CAMP_CLEAR_LOSS }} army, loots gold)</button>
                    </form>
                @else
                    <p class="text-xs text-stone-500">{{ $selected['campProblem'] }}</p>
                @endif
            </div>
        @endif
    @else
        @if ($game->isActive())
            <div class="mt-3">
                @if ($selected['foundingProblem'] === null)
                    <form method="POST" action="{{ route('games.found', $game) }}">
                        @csrf
                        <input type="hidden" name="tile" value="{{ $tile->id }}">
                        <button class="w-full rounded bg-emerald-600 px-3 py-2 text-sm font-semibold text-white shadow hover:bg-emerald-500">🏕️ Found city here</button>
                    </form>
                    <p class="mt-1 text-xs text-stone-500">Uses 1 band of settlers ({{ $player->settlers }} ready). The new city claims the land around it.</p>
                @elseif ($player->settlers > 0)
                    <p class="text-xs text-amber-300/90">Cannot found here: {{ $selected['foundingProblem'] }} Green tiles on the map are valid.</p>
                @else
                    <p class="text-xs text-stone-500">To found a city here you need settlers: open one of your cities (size 2+) and choose <b>Train settlers</b>.</p>
                @endif
            </div>
        @endif
    @endif
@endif
</section>
