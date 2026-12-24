<?php

namespace App\Http\Controllers;

use App\Game\Actions;
use App\Game\Choices;
use App\Game\Economy;
use App\Game\Quests;
use App\Game\Rules;
use App\Game\TurnProcessor;
use App\Models\City;
use App\Models\Empire;
use App\Models\Game;
use App\Models\Tile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class GameActionController extends Controller
{
    public function __construct(private Actions $actions) {}

    public function endTurn(Request $request, Game $game, TurnProcessor $turns): RedirectResponse
    {
        $this->own($request, $game);
        if (! $game->isActive()) {
            return $this->back($game, 'This game is over.');
        }
        // A repeated submit (double press, resent form) must not play a second turn.
        if ($request->filled('turn') && $request->integer('turn') !== $game->turn) {
            return redirect()->route('games.show', ['game' => $game, 'tile' => $request->integer('tile') ?: null]);
        }

        $auto = app(\App\Game\Autopilot::class)->endOfTurn($game);
        $turns->endTurn($game->fresh());
        $redirect = redirect()->route('games.show', ['game' => $game, 'tile' => $request->integer('tile') ?: null]);

        return $auto ? $redirect->with('status', '🤖 Auto-managed: '.implode(' ', $auto)) : $redirect;
    }

    /** Switch auto-manage on or off for this game. */
    public function auto(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $game->update(['auto_manage' => ! $game->auto_manage]);

        return $this->back($game, $game->auto_manage
            ? 'Auto-manage is on: research, pantheon, policies and settlers you leave open are decided for you.'
            : 'Auto-manage is off: every choice is yours.', $request->integer('tile') ?: null, 'status');
    }

    public function found(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $tile = Tile::where('game_id', $game->id)->findOrFail($request->integer('tile'));
        $game->load(['cities', 'tiles']);
        $empire = $game->empires()->where('is_ai', false)->with('cities')->firstOrFail();

        try {
            $city = $this->actions->foundCity($game, $empire, $tile, $game->tiles);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $tile->id);
        }

        return $this->back($game, "{$city->name} has been founded.", $tile->id, 'status');
    }

    public function policy(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $game->playerEmpire();
        $key = (string) $request->input('policy');
        try {
            $this->actions->adoptPolicy($empire, $key);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage());
        }

        return $this->back($game, Rules::POLICIES[$key]['icon'].' '.Rules::POLICIES[$key]['name'].' adopted: '.Rules::POLICIES[$key]['blurb'], null, 'status');
    }

    public function promote(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $key = (string) $request->input('promotion');
        try {
            $this->actions->promote($game->playerEmpire(), $key);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage());
        }
        $p = Rules::PROMOTIONS[$key];

        return $this->back($game, "{$p['icon']} The army earns {$p['name']}: {$p['blurb']}", null, 'status');
    }

    public function build(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $this->ownCity($game, $city);
        $key = (string) $request->input('build');

        try {
            $this->actions->setBuild($city, $empire, $key, $this->wondersBuilt($game), $request->boolean('queue'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }
        // From the city list: stay on the list rather than jumping to the city.
        if ($request->input('from') === 'list') {
            return $this->back($game, 'Set '.$city->name.' to build '.Economy::buildName($key).'.', null, 'status');
        }

        return $this->back($game, null, $city->tile_id);
    }

    public function buy(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $this->ownCity($game, $city);

        try {
            $price = $this->actions->buyBuild($city, $empire);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }

        return $this->back($game, "Paid {$price} gold. It will be finished at the end of the turn.", $city->tile_id, 'status');
    }

    public function sell(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $this->ownCity($game, $city);
        $key = (string) $request->input('building');

        try {
            $gold = $this->actions->sellBuilding($city, $empire, $key);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }

        return $this->back($game, 'Sold the '.Rules::BUILDINGS[$key]['name']." for {$gold} gold.", $city->tile_id, 'status');
    }

    public function attack(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $game->load(['empires.cities', 'cities', 'tiles']);
        $empire = $game->playerEmpire();
        abort_unless($city->game_id === $game->id, 404);
        $target = $game->cities->firstWhere('id', $city->id);

        try {
            $result = $this->actions->attack($game, $empire, $target, $game->tiles);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }

        $text = $result['text'];
        if ($result['eliminated']) {
            $text .= " {$result['eliminated']->name} has been wiped from the map.";
        }

        return $this->back($game, $text, $city->tile_id, $result['captured'] ? 'status' : 'error');
    }

    public function dequeue(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $this->ownCity($game, $city);

        try {
            $this->actions->removeFromQueue($city, $request->integer('position'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }

        return $this->back($game, null, $city->tile_id);
    }

    public function focus(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $this->ownCity($game, $city);

        try {
            $this->actions->setFocus($city, (string) $request->input('focus'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }

        return $this->back($game, null, $city->tile_id);
    }

    public function war(Request $request, Game $game, Empire $empire): RedirectResponse
    {
        $this->own($request, $game);
        abort_unless($empire->game_id === $game->id, 404);
        $game->load('empires');
        $player = $game->playerEmpire();

        $betrayal = $game->allied($player->id, $empire->id);
        try {
            $this->actions->declareWar($game, $player, $empire);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }
        $joined = collect($this->actions->lastAlliesJoined)->pluck('name');
        $msg = ($betrayal ? "You have betrayed your ally {$empire->name}. The world will remember. " : '')
            ."You are now at war with {$empire->name}. War weariness costs ".Rules::WAR_WEARINESS.' happiness.'
            .($joined->isNotEmpty() ? ' Their allies join them: '.$joined->join(', ').'.' : '');

        return $this->back($game, $msg, $request->integer('tile') ?: null, 'status');
    }

    public function alliance(Request $request, Game $game, Empire $empire): RedirectResponse
    {
        $this->own($request, $game);
        abort_unless($empire->game_id === $game->id, 404);
        $game->load('empires');
        $player = $game->playerEmpire();

        try {
            if ($request->boolean('dissolve')) {
                $this->actions->dissolveAlliance($game, $player, $empire);

                return $this->back($game, "You have ended the alliance with {$empire->name}.", $request->integer('tile') ?: null, 'status');
            }
            $this->actions->formAlliance($game, $player, $empire);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, "🤝 {$empire->name} is now your ally. Each of you joins any war declared on the other, and you share maps.", $request->integer('tile') ?: null, 'status');
    }

    public function peace(Request $request, Game $game, Empire $empire): RedirectResponse
    {
        $this->own($request, $game);
        abort_unless($empire->game_id === $game->id, 404);
        $game->load('empires');
        $player = $game->playerEmpire();

        try {
            $accepted = $this->actions->proposePeace($game, $player, $empire);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $accepted
            ? $this->back($game, "{$empire->name} accepts peace.", $request->integer('tile') ?: null, 'status')
            : $this->back($game, "{$empire->name} refuses: they think they are winning. Try again when the war has dragged on or their army is smaller.", $request->integer('tile') ?: null);
    }

    public function government(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $game->load('empires.cities');
        $player = $game->playerEmpire();

        try {
            $this->actions->setGovernment($game, $player, (string) $request->input('government'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, 'The old order falls. '.Rules::ANARCHY_TURNS.' turns of anarchy, then '.Rules::GOVERNMENTS[$player->government]['name'].'.', $request->integer('tile') ?: null, 'status');
    }

    public function gift(Request $request, Game $game, Empire $empire): RedirectResponse
    {
        $this->own($request, $game);
        abort_unless($empire->game_id === $game->id, 404);
        $game->load('empires');
        $player = $game->playerEmpire();

        try {
            $delta = $this->actions->gift($game, $player, $empire, $request->integer('gold'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }
        Quests::giftSent($game, $empire->id, $request->integer('gold'));

        return $this->back($game, "{$empire->name} accepts your gift. Relations improve by {$delta}.", $request->integer('tile') ?: null, 'status');
    }

    public function tribute(Request $request, Game $game, Empire $empire): RedirectResponse
    {
        $this->own($request, $game);
        abort_unless($empire->game_id === $game->id, 404);
        $game->load('empires.cities');
        $player = $game->playerEmpire();

        try {
            $r = $this->actions->demandTribute($game, $player, $empire);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $r['paid']
            ? $this->back($game, "{$empire->name} pays {$r['gold']} gold in tribute, and resents it.", $request->integer('tile') ?: null, 'status')
            : $this->back($game, "{$empire->name} refuses to pay. Relations sour.", $request->integer('tile') ?: null);
    }

    public function raid(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $game->load(['empires.cities', 'cities', 'tiles']);
        $empire = $game->playerEmpire();
        abort_unless($city->game_id === $game->id, 404);
        $target = $game->cities->firstWhere('id', $city->id);

        try {
            $r = $this->actions->raid($game, $empire, $target, $game->tiles);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }

        return $this->back($game, $r['text'], $city->tile_id, 'status');
    }

    public function villageGift(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $tile = Tile::where('game_id', $game->id)->findOrFail($request->integer('tile'));
        try {
            $line = app(\App\Game\Villages::class)->gift($game, $game->playerEmpire(), $tile);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $tile->id);
        }

        return $this->back($game, $line, $tile->id, 'status');
    }

    public function villageAnnex(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $tile = Tile::where('game_id', $game->id)->findOrFail($request->integer('tile'));
        $game->load(['empires.cities', 'cities', 'tiles']);
        $tile = $game->tiles->firstWhere('id', $tile->id);
        $player = $game->playerEmpire();
        try {
            $name = $tile->village['name'] ?? '';
            $city = app(\App\Game\Villages::class)->annex($game, $player, $tile, $game->tiles);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $tile->id);
        }

        return $this->back($game, "🛖 {$name} joins your empire as the city of {$city->name}.", $tile->id, 'status');
    }

    public function clearCamp(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $tile = Tile::where('game_id', $game->id)->findOrFail($request->integer('tile'));
        $game->load(['empires', 'tiles']);
        $player = $game->playerEmpire();

        try {
            $loot = $this->actions->clearCamp($player, $tile, $game->tiles);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $tile->id);
        }
        Quests::campCleared($game, $tile->id);

        return $this->back($game, "The camp is destroyed. Your troops loot {$loot} gold.", $tile->id, 'status');
    }

    public function research(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $game->empires()->where('is_ai', false)->firstOrFail();

        try {
            $this->actions->setResearch($empire, (string) $request->input('tech'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, null, $request->integer('tile') ?: null);
    }

    public function scout(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $this->ownCity($game, $city);
        $game->load('tiles');

        try {
            $n = $this->actions->sendScouts($game, $empire, $city, $game->tiles);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }

        $found = $this->actions->lastDiscoveries;

        return $this->back($game, "Scouts from {$city->name} map {$n} new tiles."
            .($found ? ' They discover '.implode(' and ', $found).' (+'.Rules::WONDER_DISCOVERY_GOLD * count($found).' gold, +5 culture each).' : ''), $city->tile_id, 'status');
    }

    public function route(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $this->ownCity($game, $city);
        $game->load(['empires.cities', 'tiles']);
        $empire = $game->empires->firstWhere('id', $empire->id);
        $to = City::where('game_id', $game->id)->find($request->integer('to'));
        if (! $to) {
            return $this->back($game, 'Pick a destination.', $city->tile_id);
        }

        try {
            $line = $this->actions->setTradeRoute($game, $empire, $city, $to, $game->tiles);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $city->tile_id);
        }

        return $this->back($game, $line, $city->tile_id, 'status');
    }

    public function belief(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $game->load('empires.cities');
        $player = $game->playerEmpire();

        try {
            $this->actions->adoptBelief($player, (string) $request->input('belief'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }
        $b = Rules::BELIEFS[$player->belief];

        return $this->back($game, "🛐 Your people now worship the {$b['name']}: {$b['blurb']}", $request->integer('tile') ?: null, 'status');
    }

    public function rename(Request $request, Game $game, City $city): RedirectResponse
    {
        $this->own($request, $game);
        $this->ownCity($game, $city);
        $name = trim(strip_tags((string) $request->input('name')));
        if ($name === '' || mb_strlen($name) > 24) {
            return $this->back($game, 'A city name needs 1 to 24 characters.', $city->tile_id);
        }
        $old = $city->name;
        $city->update(['name' => $name]);

        return $this->back($game, "{$old} is now called {$name}.", $city->tile_id, 'status');
    }

    public function upgrade(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $game->empires()->where('is_ai', false)->firstOrFail();

        try {
            $line = $this->actions->upgradeUnits($empire, (string) $request->input('from'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, $line, $request->integer('tile') ?: null, 'status');
    }

    public function trade(Request $request, Game $game, Empire $empire): RedirectResponse
    {
        $this->own($request, $game);
        abort_unless($empire->game_id === $game->id, 404);
        $game->load('empires');
        $player = $game->playerEmpire();
        $give = $request->filled('give') ? (string) $request->input('give') : null;

        try {
            $line = $this->actions->tradeTech($game, $player, $empire, (string) $request->input('get'), $give);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, $line, $request->integer('tile') ?: null, 'status');
    }

    public function callToArms(Request $request, Game $game, Empire $empire, Empire $enemy): RedirectResponse
    {
        $this->own($request, $game);
        abort_unless($empire->game_id === $game->id && $enemy->game_id === $game->id, 404);
        $game->load('empires');
        $player = $game->playerEmpire();
        $friend = $game->empires->firstWhere('id', $empire->id);
        $foe = $game->empires->firstWhere('id', $enemy->id);

        try {
            $line = $this->actions->callToArms($game, $player, $friend, $foe);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, $line, $request->integer('tile') ?: null, 'status');
    }

    public function spy(Request $request, Game $game, Empire $empire): RedirectResponse
    {
        $this->own($request, $game);
        abort_unless($empire->game_id === $game->id, 404);
        $game->load('empires');
        $player = $game->playerEmpire();

        try {
            [$ok, $line] = $this->actions->stealTech($game, $player, $empire);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, $line, $request->integer('tile') ?: null, $ok ? 'status' : 'error');
    }

    public function choose(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $game->load(['empires.cities', 'cities']);
        $player = $game->playerEmpire();

        try {
            $line = Choices::resolve($game, $player, (string) $request->input('option'));
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, $line, $request->integer('tile') ?: null, 'status');
    }

    public function greatPerson(Request $request, Game $game): RedirectResponse
    {
        $this->own($request, $game);
        $empire = $game->empires()->where('is_ai', false)->with('cities')->firstOrFail();
        $city = $request->filled('city') ? City::where('game_id', $game->id)->find($request->integer('city')) : null;

        try {
            $line = $this->actions->useGreatPerson($game, $empire, (string) $request->input('kind'), $city);
        } catch (InvalidArgumentException $e) {
            return $this->back($game, $e->getMessage(), $request->integer('tile') ?: null);
        }

        return $this->back($game, $line, $request->integer('tile') ?: null, 'status');
    }

    private function own(Request $request, Game $game): void
    {
        abort_unless($game->user_id === $request->user()->id, 403);
        abort_unless($game->isActive(), 409, 'This game is over.');
    }

    private function ownCity(Game $game, City $city)
    {
        $empire = $game->empires()->where('is_ai', false)->firstOrFail();
        abort_unless($city->game_id === $game->id && $city->empire_id === $empire->id, 403);

        return $empire;
    }

    private function wondersBuilt(Game $game): array
    {
        $built = [];
        foreach ($game->cities()->get() as $c) {
            foreach ($c->buildings ?? [] as $b) {
                if (Rules::isWonder($b)) {
                    $built[] = $b;
                }
            }
        }

        return $built;
    }

    private function back(Game $game, ?string $message, ?int $tile = null, string $key = 'error'): RedirectResponse
    {
        $r = redirect()->route('games.show', ['game' => $game, 'tile' => $tile]);

        return $message ? $r->with($key, $message) : $r;
    }
}
