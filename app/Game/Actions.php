<?php

namespace App\Game;

use App\Models\City;
use App\Models\Empire;
use App\Models\Game;
use App\Models\Tile;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Things an empire can do between turns: found a city, choose what a city
 * builds, rush-buy it, choose research. Shared by the controller and the AI,
 * so every rule is enforced in one place.
 */
final class Actions
{
    /**
     * Why a city cannot be founded on $tile, or null if it can.
     *
     * @param  Collection<int, Tile>  $tiles  every tile in the game
     */
    public function foundingProblem(Game $game, Empire $empire, Tile $tile, Collection $tiles): ?string
    {
        if ($empire->settlers < 1) {
            return 'You have no settlers. Build some in a city first.';
        }
        if (! $tile->canSettle()) {
            return 'A city cannot be founded on '.strtolower(Rules::TERRAIN[$tile->terrain]['name']).'.';
        }
        if ($tile->camp) {
            return 'A barbarian camp occupies this tile. Clear it first.';
        }
        if ($tile->village) {
            return 'A tribal village lives here. Win its trust and annex it instead.';
        }
        if (! Fog::visible($game, $empire, $tile)) {
            return 'That land is unexplored. Send scouts from a nearby city or let your borders grow toward it.';
        }
        if ($tile->empire_id && $tile->empire_id !== $empire->id) {
            return 'That land belongs to another empire.';
        }
        $byId = $this->tileLookup($tiles)[1];
        foreach ($game->cities as $c) {
            $ct = $byId[$c->tile_id] ?? null;
            if (! $ct) {
                continue;
            }
            if ($ct->distanceTo($tile) < Rules::MIN_CITY_DISTANCE) {
                return 'Too close to an existing city (minimum '.Rules::MIN_CITY_DISTANCE.' tiles apart).';
            }
        }

        return null;
    }

    /**
     * Found a city. Claims the surrounding unowned tiles. Returns the city.
     *
     * @param  Collection<int, Tile>  $tiles  every tile in the game (mutated in place)
     */
    public function foundCity(Game $game, Empire $empire, Tile $tile, Collection $tiles, bool $capital = false, bool $annexed = false): City
    {
        if (! $capital && ! $annexed) {
            $problem = $this->foundingProblem($game, $empire, $tile, $tiles);
            if ($problem) {
                throw new InvalidArgumentException($problem);
            }
            $empire->settlers -= 1;
            $empire->save();
        }

        $city = City::create([
            'game_id' => $game->id,
            'empire_id' => $empire->id,
            'tile_id' => $tile->id,
            'name' => $this->nextCityName($empire, $game),
            'population' => 1,
            'buildings' => [],
            'culture' => 0,
            'is_capital' => $capital,
            'current_build' => 'monument',
        ]);

        $tile->empire_id = $empire->id;
        $tile->city_id = $city->id;
        $tile->save();

        $this->expandBorders($city, $tile, $tiles, Rules::borderRadiusSq(0));
        if (Fog::reveal($game, $empire, $tile->x, $tile->y, Rules::FOG_CITY_RADIUS) > 0) {
            $empire->save();
        }

        $game->cities->push($city);
        $empire->setRelation('cities', $empire->cities->push($city));

        return $city;
    }

    /** Claim unowned tiles within radius² of the city centre. */
    public function expandBorders(City $city, Tile $centre, Collection $tiles, int $radiusSq, ?array $grid = null): int
    {
        if ($grid === null) {
            $grid = [];
            foreach ($tiles as $t) {
                $grid[$t->y][$t->x] = $t;
            }
        }
        $r = (int) ceil(sqrt($radiusSq));
        $claimed = 0;
        for ($dy = -$r; $dy <= $r; $dy++) {
            for ($dx = -$r; $dx <= $r; $dx++) {
                if ($dx * $dx + $dy * $dy > $radiusSq) {
                    continue;
                }
                $t = $grid[$centre->y + $dy][$centre->x + $dx] ?? null;
                if (! $t || $t->empire_id !== null || $t->camp || $t->village) {
                    continue;
                }
                $t->empire_id = $city->empire_id;
                $t->city_id = $city->id;
                $t->save();
                $claimed++;
            }
        }

        return $claimed;
    }

    public function setBuild(City $city, Empire $empire, string $key, array $wondersBuilt, bool $append = false): void
    {
        $options = Economy::buildOptions($city, $empire, $wondersBuilt);
        if (! isset($options[$key])) {
            throw new InvalidArgumentException('That cannot be built here right now.');
        }
        if ($append && $city->current_build && $city->current_build !== 'wealth') {
            $queue = $city->queue ?? [];
            if (count($queue) >= 6) {
                throw new InvalidArgumentException('The queue is full (6 items).');
            }
            if ($key !== 'settlers' && ! isset(Rules::UNITS[$key]) && (in_array($key, $queue, true) || $key === $city->current_build)) {
                throw new InvalidArgumentException('That is already planned.');
            }
            $queue[] = $key;
            $city->queue = $queue;
        } else {
            // Stock carried over from another build (bought, hurried or gifted)
            // does not transfer to a build that must be earned with production.
            if (in_array($key, Rules::NO_HURRY, true) && $key !== $city->current_build) {
                $city->production_stored = 0;
            }
            $city->current_build = $key;
        }
        $city->save();
    }

    public function removeFromQueue(City $city, int $position): void
    {
        $queue = $city->queue ?? [];
        if (! array_key_exists($position, $queue)) {
            throw new InvalidArgumentException('Nothing at that position.');
        }
        unset($queue[$position]);
        $city->queue = array_values($queue);
        $city->save();
    }

    /** Gold back for selling a building: a third of what it cost to build. */
    public static function sellPrice(string $key): int
    {
        return intdiv(Rules::BUILDINGS[$key]['cost'], 3);
    }

    /** Sell a (non-wonder) building for gold, e.g. to escape upkeep. */
    public function sellBuilding(City $city, Empire $empire, string $key): int
    {
        $owned = $city->buildings ?? [];
        if (! in_array($key, $owned, true) || ! isset(Rules::BUILDINGS[$key])) {
            throw new InvalidArgumentException('This city has no such building.');
        }
        if (Rules::BUILDINGS[$key]['wonder']) {
            throw new InvalidArgumentException('Wonders cannot be sold.');
        }
        foreach ($owned as $b) {
            if ((Rules::BUILDINGS[$b]['requires'] ?? null) === $key) {
                throw new InvalidArgumentException(Rules::BUILDINGS[$key]['name'].' supports the '.Rules::BUILDINGS[$b]['name'].'. Sell that first.');
            }
        }
        $price = self::sellPrice($key);
        $city->buildings = array_values(array_diff($owned, [$key]));
        $city->save();
        $empire->gold += $price;
        $empire->save();

        return $price;
    }

    /** Pay gold to finish the current build immediately. */
    public function buyBuild(City $city, Empire $empire): int
    {
        $key = $city->current_build;
        $cost = $key ? Economy::buildCost($key) : null;
        if ($cost === null) {
            throw new InvalidArgumentException('Nothing purchasable is being built.');
        }
        if (in_array($key, Rules::NO_HURRY, true)) {
            throw new InvalidArgumentException(Economy::buildName($key).' cannot be bought. It must be built.');
        }
        $remaining = max(0, $cost - $city->production_stored);
        $price = $remaining * Rules::BUY_RATE;
        if ($price === 0) {
            throw new InvalidArgumentException('It will finish this turn anyway.');
        }
        if ($empire->gold < $price) {
            throw new InvalidArgumentException("Not enough gold: that costs {$price}.");
        }
        $empire->gold -= $price;
        $empire->save();
        $city->production_stored = $cost;
        $city->save();

        return $price;
    }

    public function setResearch(Empire $empire, string $tech): void
    {
        if (! isset($empire->availableTechs()[$tech])) {
            throw new InvalidArgumentException('That technology is not available yet.');
        }
        $empire->current_tech = $tech;
        $empire->save();
    }

    /**
     * Why $attacker cannot attack $target, or null if it can. A city can be
     * attacked when its borders touch the attacker's territory.
     *
     * @param  Collection<int, Tile>  $tiles  every tile in the game
     */
    public function attackProblem(Empire $attacker, City $target, Collection $tiles, ?Game $game = null, ?TileIndex $index = null): ?string
    {
        if ($target->empire_id === $attacker->id) {
            return 'That is your own city.';
        }
        if ($game && ! $game->atWar($attacker->id, $target->empire_id)) {
            return 'You are at peace with this empire. Declare war first.';
        }
        if ($attacker->army < 1) {
            return 'You have no army. Build units in a city first.';
        }
        if (! $this->bordersTouch($attacker, $target, $tiles, $index)) {
            return 'Your territory does not border this city.';
        }

        return null;
    }

    public function bordersTouch(Empire $attacker, City $target, Collection $tiles, ?TileIndex $index = null): bool
    {
        return ($index ?? new TileIndex($tiles))->touches($attacker->id, $target->id);
    }

    /** Garrison strength a defender spreads over each of its cities. */
    public function garrison(Empire $defender): int
    {
        return $defender->garrison();
    }

    /**
     * Resolve an attack. Captures the city and its land on success. Returns
     * ['captured' => bool, 'text' => string, 'eliminated' => ?Empire].
     *
     * @param  Collection<int, Tile>  $tiles  every tile in the game (mutated)
     */
    public function attack(Game $game, Empire $attacker, City $target, Collection $tiles): array
    {
        $problem = $this->attackProblem($attacker, $target, $tiles, $game);
        if ($problem) {
            throw new InvalidArgumentException($problem);
        }

        $defender = $game->empires->firstWhere('id', $target->empire_id);
        $garrison = $this->garrison($defender);
        $defense = Rules::cityDefense($target, $garrison, Economy::empireEffects($defender)['defense'] ?? 0);
        $eliminated = null;

        $assault = (int) floor($attacker->strength() * ($attacker->hasPromotion('shock') ? 1.2 : 1));
        $losses = $attacker->hasPromotion('medics') ? 2 / 3 : 1;
        if ($assault > $defense) {
            $attacker->loseStrength((int) ceil($defense * 0.8 * $losses / (1 + Rules::VETERAN_BONUS * $attacker->rank())));
            $defender->loseStrength($garrison);
            $attacker->gainVeterancy(4);

            $target->empire_id = $attacker->id;
            $target->is_capital = false;
            $target->population = max(1, $target->population - 1);
            $target->current_build = 'warriors';
            $target->production_stored = 0;
            $target->save();
            foreach ($tiles->where('city_id', $target->id) as $t) {
                $t->empire_id = $attacker->id;
                $t->save();
            }

            $defender->setRelation('cities', $defender->cities->reject(fn (City $c) => $c->id === $target->id)->values());
            $attacker->setRelation('cities', $attacker->cities->push($target));
            if ($defender->cities->isEmpty()) {
                $defender->eliminated = true;
                $eliminated = $defender;
            }
            $attacker->captures += 1;
            $defender->save();
            $attacker->save();
            $game->adjustAttitude($attacker->id, $defender->id, -30);
            $game->save();

            return ['captured' => true, 'eliminated' => $eliminated,
                'text' => "{$attacker->name} captured {$target->name} from {$defender->name}."];
        }

        $attacker->loseStrength((int) ceil($attacker->army / 2 * $losses));
        $defender->loseStrength(min($garrison, intdiv($attacker->army, 3)));
        $attacker->gainVeterancy(1);
        $defender->gainVeterancy(2);
        $attacker->save();
        $defender->save();

        return ['captured' => false, 'eliminated' => null,
            'text' => "{$attacker->name}'s assault on {$target->name} was repelled (defence {$defense})."];
    }

    public function warProblem(Game $game, Empire $a, Empire $b): ?string
    {
        if ($a->id === $b->id) {
            return 'You cannot declare war on yourself.';
        }
        if ($b->eliminated) {
            return 'That empire no longer exists.';
        }
        $rel = $game->relation($a->id, $b->id);
        if ($rel['state'] === 'war') {
            return 'You are already at war.';
        }
        if ($rel['since'] > 0 && $game->turn - $rel['since'] < Rules::PEACE_MIN_TURNS) {
            $left = Rules::PEACE_MIN_TURNS - ($game->turn - $rel['since']);

            return "The peace treaty holds for another {$left} turns.";
        }

        return null;
    }

    public function declareWar(Game $game, Empire $a, Empire $b): void
    {
        $problem = $this->warProblem($game, $a, $b);
        if ($problem) {
            throw new InvalidArgumentException($problem);
        }
        $betrayal = $game->allied($a->id, $b->id);
        $game->setDiplomacy($a->id, $b->id, 'war');
        $game->adjustAttitude($a->id, $b->id, $betrayal ? -70 : -40);
        // Third parties dislike warmongers a little.
        foreach ($game->empires as $other) {
            if ($other->id !== $a->id && $other->id !== $b->id && ! $other->eliminated) {
                $game->adjustAttitude($a->id, $other->id, $betrayal ? -15 : -5);
            }
        }
        // The defender's allies take up arms against the aggressor.
        $joined = [];
        foreach ($game->empires as $ally) {
            if ($ally->id === $a->id || $ally->id === $b->id || $ally->eliminated || ! $game->allied($ally->id, $b->id) || $game->atWar($ally->id, $a->id)) {
                continue;
            }
            $game->setDiplomacy($ally->id, $a->id, 'war');
            $game->adjustAttitude($ally->id, $a->id, -30);
            $joined[] = $ally;
        }
        $game->save();
        $this->lastAlliesJoined = $joined;
    }

    /** Natural wonders found by the most recent scouting party. */
    public array $lastDiscoveries = [];

    /** Allies of the defender who joined the most recent declaration of war. */
    public array $lastAlliesJoined = [];

    public function allianceProblem(Game $game, Empire $a, Empire $b): ?string
    {
        if ($a->id === $b->id || $b->eliminated) {
            return 'There is no one to ally with.';
        }
        if ($game->allied($a->id, $b->id)) {
            return 'You are already allies.';
        }
        if ($game->atWar($a->id, $b->id)) {
            return 'Make peace first.';
        }
        $others = $game->empires->filter(fn ($o) => ! $o->eliminated && $o->id !== $b->id && $o->id !== $a->id);
        if ($others->isNotEmpty() && $others->every(fn ($o) => $game->allied($b->id, $o->id))) {
            return "{$b->name} is allied with everyone else: joining would complete their Grand Alliance and hand them victory.";
        }
        $att = $game->attitude($a->id, $b->id);
        if ($att < Rules::ALLIANCE_ATTITUDE) {
            return "{$b->name} is not devoted enough (attitude {$att}, needs ".Rules::ALLIANCE_ATTITUDE.'). Gifts, trade and peace build trust.';
        }

        return null;
    }

    public function formAlliance(Game $game, Empire $a, Empire $b): void
    {
        $problem = $this->allianceProblem($game, $a, $b);
        if ($problem) {
            throw new InvalidArgumentException($problem);
        }
        $game->setAllied($a->id, $b->id, true);
        $game->adjustAttitude($a->id, $b->id, 5);
        $game->save();
    }

    public function dissolveAlliance(Game $game, Empire $a, Empire $b): void
    {
        if (! $game->allied($a->id, $b->id)) {
            throw new InvalidArgumentException('You are not allied.');
        }
        $game->setAllied($a->id, $b->id, false);
        $game->adjustAttitude($a->id, $b->id, -10);
        $game->save();
    }

    /** Give gold to improve relations: +1 attitude per 10 gold, up to +30 per gift. */
    public function gift(Game $game, Empire $from, Empire $to, int $gold): int
    {
        if ($to->eliminated || $from->id === $to->id) {
            throw new InvalidArgumentException('There is no one to receive that.');
        }
        if ($gold < 10 || $from->gold < $gold) {
            throw new InvalidArgumentException('A gift needs at least 10 gold, and you must have it.');
        }
        $from->gold -= $gold;
        $from->save();
        $to->gold += $gold;
        $to->save();
        $delta = min(30, intdiv($gold, 10));
        $game->adjustAttitude($from->id, $to->id, $delta);
        $game->save();

        return $delta;
    }

    /**
     * Demand tribute. Works when the target is clearly weaker and not yet
     * hostile; otherwise they refuse and resent it. Returns gold received.
     */
    public function demandTribute(Game $game, Empire $from, Empire $to): array
    {
        if ($to->eliminated || $from->id === $to->id) {
            throw new InvalidArgumentException('There is no one to demand from.');
        }
        if ($game->atWar($from->id, $to->id)) {
            throw new InvalidArgumentException('You are at war; raid or attack instead.');
        }
        $rel = $game->relation($from->id, $to->id);
        if (($rel['tribute_turn'] ?? -99) > $game->turn - 10) {
            throw new InvalidArgumentException('You demanded tribute recently. Wait a few turns.');
        }
        $diplomacy = $game->diplomacy ?? [];
        $key = min($from->id, $to->id).'-'.max($from->id, $to->id);
        $diplomacy[$key] = ($diplomacy[$key] ?? ['state' => 'peace', 'since' => 0]) + ['tribute_turn' => $game->turn];
        $diplomacy[$key]['tribute_turn'] = $game->turn;
        $game->diplomacy = $diplomacy;

        $intimidated = $from->army >= 2 * $to->army + 5 && $game->attitude($from->id, $to->id) > -40;
        if ($intimidated && $to->gold >= 20) {
            $amount = min($to->gold, 20 + 6 * $to->cities->count());
            $to->gold -= $amount;
            $to->save();
            $from->gold += $amount;
            $from->save();
            $game->adjustAttitude($from->id, $to->id, -15);
            $game->save();

            return ['paid' => true, 'gold' => $amount];
        }
        $game->adjustAttitude($from->id, $to->id, -10);
        $game->save();

        return ['paid' => false, 'gold' => 0];
    }

    public function raidProblem(Game $game, Empire $attacker, City $target, Collection $tiles, ?TileIndex $index = null): ?string
    {
        if ($target->empire_id === $attacker->id) {
            return 'That is your own city.';
        }
        if (! $game->atWar($attacker->id, $target->empire_id)) {
            return 'You are at peace with this empire. Declare war first.';
        }
        if ($attacker->army < Rules::RAID_MIN_ARMY) {
            return 'A raid needs an army of at least '.Rules::RAID_MIN_ARMY.'.';
        }
        if (! $this->bordersTouch($attacker, $target, $tiles, $index)) {
            return 'Your territory does not border this city.';
        }

        return null;
    }

    /** Pillage a bordering enemy city: steal gold, burn its food stores. */
    public function raid(Game $game, Empire $attacker, City $target, Collection $tiles): array
    {
        $problem = $this->raidProblem($game, $attacker, $target, $tiles);
        if ($problem) {
            throw new InvalidArgumentException($problem);
        }
        $defender = $game->empires->firstWhere('id', $target->empire_id);
        $gold = min($defender->gold, (int) floor((10 + 3 * $target->population) * ($attacker->hasPromotion('raiders') ? 1.5 : 1)));
        $defender->gold -= $gold;
        $defender->save();
        $attacker->gold += $gold;
        if (! $attacker->hasPromotion('raiders')) {
            $attacker->loseStrength(1);
        }
        $attacker->gainVeterancy(1);
        $attacker->save();
        $target->food_stored = 0;
        $target->production_stored = (int) floor($target->production_stored / 2);
        $target->save();
        $game->adjustAttitude($attacker->id, $defender->id, -10);
        $game->save();

        return ['gold' => $gold, 'text' => "{$attacker->name} raided {$target->name}: {$gold} gold looted, granaries burned."];
    }

    /** Whether the AI empire $b would accept peace from $a right now. */
    public function peaceAcceptable(Game $game, Empire $a, Empire $b): bool
    {
        $rel = $game->relation($a->id, $b->id);
        if ($rel['state'] !== 'war') {
            return false;
        }
        $duration = $game->turn - $rel['since'];
        $attitude = $game->attitude($a->id, $b->id);

        // Tired of a long war, clearly losing it, or never that angry.
        return $duration >= 12 || $b->army < $a->army * 0.6 || ($duration >= 5 && $attitude > -30);
    }

    public function proposePeace(Game $game, Empire $a, Empire $b): bool
    {
        if (! $game->atWar($a->id, $b->id)) {
            throw new InvalidArgumentException('You are not at war with that empire.');
        }
        if (! $this->peaceAcceptable($game, $a, $b)) {
            return false;
        }
        $game->setDiplomacy($a->id, $b->id, 'peace');
        $game->save();

        return true;
    }

    public function campProblem(Empire $empire, Tile $tile, Collection $tiles): ?string
    {
        if (! $tile->camp) {
            return 'There is no camp here.';
        }
        if ($empire->army < Rules::CAMP_CLEAR_ARMY) {
            return 'You need an army of at least '.Rules::CAMP_CLEAR_ARMY.' to clear a camp.';
        }
        $near = $tiles->first(fn (Tile $t) => $t->empire_id === $empire->id && $t->distanceTo($tile) <= 2);
        if (! $near) {
            return 'The camp is too far from your territory (within 2 tiles).';
        }

        return null;
    }

    /** Clear a barbarian camp. Returns the gold looted. */
    public function clearCamp(Empire $empire, Tile $tile, Collection $tiles): int
    {
        $problem = $this->campProblem($empire, $tile, $tiles);
        if ($problem) {
            throw new InvalidArgumentException($problem);
        }
        $hunters = $empire->hasPromotion('hunters');
        if (! $hunters) {
            $empire->loseStrength(Rules::CAMP_CLEAR_LOSS);
        }
        $empire->gainVeterancy(2);
        $loot = (20 + 5 * (($tile->x + $tile->y) % 7)) * ($hunters ? 2 : 1);
        $empire->gold += $loot;
        $empire->save();
        $tile->camp = false;
        $tile->save();
        Villages::campCleared($empire, $tile, $tiles);

        return $loot;
    }

    /** Adopt a government. Costs a short anarchy. */
    public function setGovernment(Game $game, Empire $empire, string $key): void
    {
        if (! isset(Economy::availableGovernments($empire)[$key])) {
            throw new InvalidArgumentException('That government is not available.');
        }
        if ($empire->inAnarchy($game->turn)) {
            throw new InvalidArgumentException('Your empire is already in anarchy. Wait for it to settle.');
        }
        $empire->government = $key;
        // Spiritual peoples change rulers without upheaval.
        $empire->anarchy_until = $empire->trait === 'spiritual' ? $game->turn - 1 : $game->turn + Rules::ANARCHY_TURNS - 1;
        $empire->save();
    }

    /**
     * Spend a great person. Scientists finish the current research, engineers
     * the chosen city's build, merchants bring gold, artists a Golden Age plus
     * a culture burst in the chosen city. Returns a line for the chronicle.
     */
    public function useGreatPerson(Game $game, Empire $empire, string $kind, ?City $city = null): string
    {
        $spec = Rules::GREAT_PEOPLE[$kind] ?? throw new InvalidArgumentException('Unknown great person.');
        if (! in_array($kind, $empire->great_people ?? [], true)) {
            throw new InvalidArgumentException("No {$spec['name']} is waiting at your court.");
        }
        $city ??= $empire->cities->firstWhere('is_capital', true) ?? $empire->cities->first();
        $line = match ($kind) {
            'scientist' => $this->greatScientist($empire),
            'engineer' => $this->greatEngineer($city, $empire),
            'merchant' => $this->greatMerchant($game, $empire),
            'artist' => $this->greatArtist($game, $empire, $city),
        };
        $empire->takeGreatPerson($kind);
        $empire->save();

        return "{$spec['icon']} {$line}";
    }

    private function greatScientist(Empire $empire): string
    {
        $tech = $empire->current_tech;
        if ($tech === null) {
            $avail = $empire->availableTechs();
            if (! $avail) {
                throw new InvalidArgumentException('There is nothing left to discover.');
            }
            uasort($avail, fn ($a, $b) => $a['cost'] <=> $b['cost']);
            $tech = array_key_last($avail); // the dearest available tech
        }
        $empire->technologies = array_values(array_unique(array_merge($empire->technologies ?? [], [$tech])));
        $empire->current_tech = null; // banked progress carries over to the next target

        return 'A Great Scientist reveals '.Rules::TECHS[$tech]['name'].'.';
    }

    private function greatEngineer(?City $city, Empire $empire): string
    {
        if (! $city || $city->empire_id !== $empire->id) {
            throw new InvalidArgumentException('Pick one of your cities.');
        }
        $key = $city->current_build;
        $cost = $key ? Economy::buildCost($key) : null;
        if ($key === null || $key === 'wealth' || $cost === null) {
            throw new InvalidArgumentException("{$city->name} is not building anything to finish.");
        }
        if (in_array($key, Rules::NO_HURRY, true)) {
            throw new InvalidArgumentException(Economy::buildName($key).' cannot be hurried.');
        }
        $city->production_stored = max($city->production_stored, $cost);
        $city->save();

        return 'A Great Engineer hurries '.Economy::buildName($key)." in {$city->name}; it completes this turn.";
    }

    private function greatMerchant(Game $game, Empire $empire): string
    {
        $gold = Rules::GREAT_MERCHANT_GOLD + $game->turn;
        $empire->gold += $gold;

        return "A Great Merchant's trade mission brings {$gold} gold.";
    }

    private function greatArtist(Game $game, Empire $empire, ?City $city): string
    {
        if (! $city || $city->empire_id !== $empire->id) {
            throw new InvalidArgumentException('Pick one of your cities.');
        }
        $city->culture += Rules::GREAT_ARTIST_CULTURE;
        $city->save();
        $empire->golden_age_until = max((int) $empire->golden_age_until, $game->turn) + Rules::GOLDEN_AGE_TURNS;

        return "A Great Artist's masterpiece in {$city->name} begins a Golden Age.";
    }

    /**
     * Tech trades a rival would accept: for each tech they know and we could
     * research, the cheapest tech of ours that satisfies them, plus a gold
     * price. Warmer rivals settle for less; Scholars drive a harder bargain.
     *
     * @return array<int, array{get:string,give:?string,gold:int}>
     */
    public function techTradeOffers(Game $game, Empire $player, Empire $rival): array
    {
        if ($rival->eliminated || $rival->id === $player->id || $game->atWar($player->id, $rival->id)) {
            return [];
        }
        $attitude = $game->attitude($player->id, $rival->id);
        if ($attitude < 0 || ($game->relation($player->id, $rival->id)['trade_turn'] ?? -99) > $game->turn - Rules::TECH_TRADE_COOLDOWN) {
            return [];
        }
        $factor = match (true) {
            $attitude > 45 => 0.6, $attitude > 15 => 0.8, default => 1.0
        };
        if (Rules::personality($rival->name)['trait'] === 'Scholar') {
            $factor += 0.2;
        }
        $theirs = array_intersect_key($player->availableTechs(), array_flip($rival->technologies ?? []));
        $ours = array_intersect_key($rival->availableTechs(), array_flip($player->technologies ?? []));
        uasort($ours, fn ($a, $b) => $a['cost'] <=> $b['cost']);
        $offers = [];
        foreach ($theirs as $get => $spec) {
            $need = $spec['cost'] * $factor;
            $give = null;
            foreach ($ours as $key => $o) {
                if ($o['cost'] >= $need) {
                    $give = $key;
                    break;
                }
            }
            $offers[] = ['get' => $get, 'give' => $give, 'gold' => (int) ceil($spec['cost'] * $factor * Rules::TECH_GOLD_RATE)];
        }
        usort($offers, fn ($a, $b) => Rules::TECHS[$a['get']]['cost'] <=> Rules::TECHS[$b['get']]['cost']);

        return $offers;
    }

    /** Trade for a tech, paying with one of ours or with gold. Returns a line. */
    public function tradeTech(Game $game, Empire $player, Empire $rival, string $get, ?string $give): string
    {
        $offer = collect($this->techTradeOffers($game, $player, $rival))->firstWhere('get', $get);
        if (! $offer) {
            throw new InvalidArgumentException("{$rival->name} will not part with that now.");
        }
        $name = Rules::TECHS[$get]['name'];
        if ($give !== null) {
            if ($offer['give'] !== $give) {
                throw new InvalidArgumentException("{$rival->name} wants more than that.");
            }
            $rival->technologies = array_values(array_unique(array_merge($rival->technologies ?? [], [$give])));
            if ($rival->current_tech === $give) {
                $rival->current_tech = null;
            }
            $line = "{$rival->name} shares {$name} in exchange for ".Rules::TECHS[$give]['name'].'.';
        } else {
            if ($player->gold < $offer['gold']) {
                throw new InvalidArgumentException("You need {$offer['gold']} gold.");
            }
            $player->gold -= $offer['gold'];
            $rival->gold += $offer['gold'];
            $line = "{$rival->name} sells you {$name} for {$offer['gold']} gold.";
        }
        $player->technologies = array_values(array_unique(array_merge($player->technologies ?? [], [$get])));
        if ($player->current_tech === $get) {
            $player->current_tech = null; // banked progress carries over to the next target
        }
        $player->save();
        $rival->save();
        $game->adjustAttitude($player->id, $rival->id, 4);
        $key = min($player->id, $rival->id).'-'.max($player->id, $rival->id);
        $d = $game->diplomacy ?? [];
        $d[$key] = ($d[$key] ?? ['state' => 'peace', 'since' => 0]) + [];
        $d[$key]['trade_turn'] = $game->turn;
        $game->diplomacy = $d;
        $game->save();

        return $line;
    }

    /** Why $friend will not join $player's war on $enemy, or null. Price is in callToArmsPrice(). */
    public function callToArmsProblem(Game $game, Empire $player, Empire $friend, Empire $enemy): ?string
    {
        if (in_array($friend->id, [$player->id, $enemy->id], true) || $friend->eliminated || $enemy->eliminated) {
            return 'That makes no sense.';
        }
        if (! $game->atWar($player->id, $enemy->id)) {
            return "You are not at war with {$enemy->name}.";
        }
        if ($game->atWar($friend->id, $player->id)) {
            return "{$friend->name} is at war with you.";
        }
        if ($game->allied($friend->id, $enemy->id)) {
            return "{$friend->name} is allied with {$enemy->name}.";
        }
        if (! $game->allied($player->id, $friend->id) && $game->attitude($player->id, $friend->id) < Rules::CALL_TO_ARMS_ATTITUDE) {
            return "{$friend->name} does not like you enough to go to war for you.";
        }
        if ($p = $this->warProblem($game, $friend, $enemy)) {
            return $p === 'You are already at war.' ? "{$friend->name} is already fighting {$enemy->name}." : $p;
        }
        if ($player->gold < $this->callToArmsPrice($game, $player, $friend)) {
            return 'They want '.$this->callToArmsPrice($game, $player, $friend).' gold.';
        }

        return null;
    }

    public function callToArmsPrice(Game $game, Empire $player, Empire $friend): int
    {
        return $game->allied($player->id, $friend->id) ? 0 : Rules::CALL_TO_ARMS_GOLD;
    }

    /** Pay a friendly rival to declare war on your enemy. Returns a line. */
    public function callToArms(Game $game, Empire $player, Empire $friend, Empire $enemy): string
    {
        if ($p = $this->callToArmsProblem($game, $player, $friend, $enemy)) {
            throw new InvalidArgumentException($p);
        }
        $price = $this->callToArmsPrice($game, $player, $friend);
        $player->gold -= $price;
        $friend->gold += $price;
        $player->save();
        $friend->save();
        $this->declareWar($game, $friend, $enemy);
        $game->adjustAttitude($player->id, $friend->id, 5);
        $game->save();

        return "📯 {$friend->name} answers your call to arms and declares war on {$enemy->name}".($price ? " for {$price} gold." : ', as allies should.');
    }

    /** Why the player cannot spy on this rival now, or null. */
    public function spyProblem(Game $game, Empire $player, Empire $rival): ?string
    {
        if ($rival->eliminated || $rival->id === $player->id) {
            return 'There is no one to spy on.';
        }
        if (! $player->knows('writing')) {
            return 'Spies need Writing.';
        }
        $last = $game->relation($player->id, $rival->id)['spy_turn'] ?? -99;
        if ($last > $game->turn - Rules::SPY_COOLDOWN) {
            return 'Your spies are lying low for '.($last + Rules::SPY_COOLDOWN - $game->turn).' more turns.';
        }
        if (! array_intersect_key($player->availableTechs(), array_flip($rival->technologies ?? []))) {
            return "{$rival->name} knows nothing you could steal.";
        }
        if ($player->gold < Rules::SPY_COST) {
            return 'A mission costs '.Rules::SPY_COST.' gold.';
        }

        return null;
    }

    /** Send spies to steal a technology you could research next. Returns [success, line]. */
    public function stealTech(Game $game, Empire $player, Empire $rival, bool $byAi = false): array
    {
        if ($problem = $this->spyProblem($game, $player, $rival)) {
            throw new InvalidArgumentException($problem);
        }
        $player->gold -= Rules::SPY_COST;
        $key = min($player->id, $rival->id).'-'.max($player->id, $rival->id);
        $d = $game->diplomacy ?? [];
        $d[$key] = ($d[$key] ?? ['state' => 'peace', 'since' => 0]);
        $d[$key]['spy_turn'] = $game->turn;
        $game->diplomacy = $d;

        mt_srand($game->seed * 31 + $game->turn * 7 + $rival->id);
        $loot = array_keys(array_intersect_key($player->availableTechs(), array_flip($rival->technologies ?? [])));
        $tech = $loot[mt_rand(0, count($loot) - 1)];
        $success = mt_rand(1, 100) <= Rules::SPY_CHANCE;
        if ($success) {
            $player->technologies = array_values(array_unique(array_merge($player->technologies ?? [], [$tech])));
            if ($player->current_tech === $tech) {
                $player->current_tech = null;
            }
            $line = $byAi
                ? "🕵️ Spies from {$player->name} stole the secrets of ".Rules::TECHS[$tech]['name'].' from you.'
                : "🕵️ Your spies stole the secrets of ".Rules::TECHS[$tech]['name']." from {$rival->name}.";
        } elseif ($byAi) {
            $rival->gold += Rules::SPY_COST;
            $rival->save();
            $line = "🕵️ You caught spies from {$player->name} and seized their purse of ".Rules::SPY_COST.' gold.';
        } else {
            $line = "🕵️ Your spies were caught in {$rival->name}. They are furious.";
        }
        if (! $success && ! $byAi) {
            $game->adjustAttitude($player->id, $rival->id, Rules::SPY_CAUGHT_ATTITUDE);
        }
        $player->save();
        $game->save();

        return [$success, $line];
    }

    /** Pay scouts to reveal the land around a city. Returns the number of new tiles. */
    public function sendScouts(Game $game, Empire $empire, City $city, Collection $tiles): int
    {
        if ($city->empire_id !== $empire->id) {
            throw new InvalidArgumentException('Scouts set out from your own cities.');
        }
        $centre = $tiles->firstWhere('id', $city->tile_id);
        if (! $centre || Fog::wouldReveal($game, $empire, $centre->x, $centre->y, Rules::SCOUT_RADIUS) === 0) {
            throw new InvalidArgumentException("The land around {$city->name} is already known.");
        }
        if ($empire->gold < Rules::SCOUT_COST) {
            throw new InvalidArgumentException('Scouts cost '.Rules::SCOUT_COST.' gold.');
        }
        $empire->gold -= Rules::SCOUT_COST;
        $before = $tiles->filter(fn (Tile $t) => $t->feature && Fog::visible($game, $empire, $t))->pluck('id')->all();
        $new = Fog::reveal($game, $empire, $centre->x, $centre->y, Rules::SCOUT_RADIUS);
        $this->lastDiscoveries = [];
        foreach ($tiles as $t) {
            if ($t->feature && ! in_array($t->id, $before, true) && Fog::visible($game, $empire, $t)) {
                $this->lastDiscoveries[] = Rules::NATURAL_WONDERS[$t->feature]['glyph'].' '.Rules::NATURAL_WONDERS[$t->feature]['name'];
                $empire->gold += Rules::WONDER_DISCOVERY_GOLD;
                $city->culture += 5;
            }
        }
        $city->save();
        $empire->save();

        return $new;
    }

    /** Retrain every unit of one type as the best unit known. Returns a line. */
    public function upgradeUnits(Empire $empire, string $from): string
    {
        $up = $empire->upgrades()[$from] ?? throw new InvalidArgumentException('Those units cannot be upgraded now.');
        if ($empire->gold < $up['gold']) {
            throw new InvalidArgumentException("Upgrading costs {$up['gold']} gold.");
        }
        $units = $empire->units;
        unset($units[$from]);
        $units[$up['to']] = ($units[$up['to']] ?? 0) + $up['n'];
        $empire->units = $units;
        $empire->army += $up['n'] * (Rules::UNITS[$up['to']]['strength'] - Rules::UNITS[$from]['strength']);
        $empire->gold -= $up['gold'];
        $empire->save();

        return "{$up['n']} ".Rules::UNITS[$from]['name'].' retrained as '.Rules::UNITS[$up['to']]['name']." for {$up['gold']} gold.";
    }

    /** Why a caravan cannot go from one city to another, or null. */
    public function routeProblem(Game $game, Empire $empire, City $from, City $to, Collection $tiles): ?string
    {
        if (! $empire->knows('currency')) {
            return 'Trade routes need Currency.';
        }
        if ($from->empire_id !== $empire->id || $from->id === $to->id) {
            return 'Pick another city as the destination.';
        }
        [, $byId] = $this->tileLookup($tiles);
        $a = $byId[$from->tile_id] ?? null;
        $b = $byId[$to->tile_id] ?? null;
        if (! $a || ! $b || ! Fog::visible($game, $empire, $b)) {
            return 'Your caravans do not know the way there.';
        }
        if ($a->distanceTo($b) > Rules::TRADE_ROUTE_RANGE) {
            return 'Too far: caravans travel at most '.Rules::TRADE_ROUTE_RANGE.' tiles.';
        }
        if ($to->empire_id !== $empire->id) {
            if ($game->atWar($empire->id, $to->empire_id)) {
                return 'You are at war with them.';
            }
            if ($game->attitude($empire->id, $to->empire_id) <= -40) {
                return 'They are hostile and turn caravans away.';
            }
        }

        return null;
    }

    /**
     * Destinations a city could trade with, best first.
     *
     * @return array<int, array{city: City, yield: array}>
     */
    public function routeOptions(Game $game, Empire $empire, City $from, Collection $tiles, int $limit = 8): array
    {
        [, $byId] = $this->tileLookup($tiles);
        $out = [];
        foreach ($game->empires as $e) {
            if ($e->eliminated) {
                continue;
            }
            foreach ($e->cities as $to) {
                if ($this->routeProblem($game, $empire, $from, $to, $tiles) !== null) {
                    continue;
                }
                $out[] = ['city' => $to, 'owner' => $e, 'yield' => Economy::routeYield($from, $to, $byId[$from->tile_id], $byId[$to->tile_id], Economy::empireEffects($empire)['route_gold'] ?? 0)];
            }
        }
        usort($out, fn ($x, $y) => ($y['yield']['gold'] + 2 * $y['yield']['science'] + $y['yield']['food']) <=> ($x['yield']['gold'] + 2 * $x['yield']['science'] + $x['yield']['food']));

        return array_slice($out, 0, $limit);
    }

    /** Send a caravan: the city's trade route now runs to $to. Returns a line. */
    public function setTradeRoute(Game $game, Empire $empire, City $from, City $to, Collection $tiles): string
    {
        $problem = $this->routeProblem($game, $empire, $from, $to, $tiles);
        if ($problem) {
            throw new InvalidArgumentException($problem);
        }
        if ($from->trade_to === $to->id) {
            throw new InvalidArgumentException("{$from->name} already trades with {$to->name}.");
        }
        if ($empire->gold < Rules::TRADE_ROUTE_COST) {
            throw new InvalidArgumentException('A caravan costs '.Rules::TRADE_ROUTE_COST.' gold.');
        }
        $empire->gold -= Rules::TRADE_ROUTE_COST;
        $empire->save();
        $from->trade_to = $to->id;
        $from->save();

        return "A caravan sets out from {$from->name} for {$to->name}.";
    }

    /** Adopt a pantheon belief: once, after the empire's culture reaches the threshold. */
    public function adoptBelief(Empire $empire, string $belief): void
    {
        if ($empire->belief) {
            throw new InvalidArgumentException('Your people already worship '.Rules::BELIEFS[$empire->belief]['name'].'.');
        }
        if (! isset(Rules::BELIEFS[$belief])) {
            throw new InvalidArgumentException('Unknown belief.');
        }
        if (Economy::culture($empire) < Rules::PANTHEON_CULTURE) {
            throw new InvalidArgumentException('A pantheon forms once your cities gather '.Rules::PANTHEON_CULTURE.' culture.');
        }
        $empire->belief = $belief;
        $empire->save();
    }

    /** Adopt a policy with the culture gathered in the policy meter. */
    public function adoptPolicy(Empire $empire, string $policy): void
    {
        if (! isset(Rules::POLICIES[$policy])) {
            throw new InvalidArgumentException('Unknown policy.');
        }
        if ($empire->hasPolicy($policy)) {
            throw new InvalidArgumentException(Rules::POLICIES[$policy]['name'].' is already adopted.');
        }
        $cost = $empire->nextPolicyCost();
        if ($empire->policy_points < $cost) {
            throw new InvalidArgumentException("The next policy needs {$cost} culture in the policy meter; you have {$empire->policy_points}.");
        }
        $empire->policy_points -= $cost;
        $empire->policies = [...($empire->policies ?? []), $policy];
        $empire->save();
    }

    public function promote(Empire $empire, string $key): void
    {
        if (! isset(Rules::PROMOTIONS[$key])) {
            throw new InvalidArgumentException('Unknown promotion.');
        }
        if ($empire->hasPromotion($key)) {
            throw new InvalidArgumentException('The army already has '.Rules::PROMOTIONS[$key]['name'].'.');
        }
        if ($empire->promotionsPending() < 1) {
            throw new InvalidArgumentException('The army needs to reach a new rank before it can be promoted again.');
        }
        $empire->promotions = [...($empire->promotions ?? []), $key];
        $empire->save();
    }

    public function setFocus(City $city, string $focus): void
    {
        if (! isset(Rules::FOCUS[$focus])) {
            throw new InvalidArgumentException('Unknown focus.');
        }
        $city->focus = $focus;
        $city->save();
    }

    /**
     * Best legal city site within reach (6 tiles) of the empire's cities:
     * most food, production and gold in the surrounding ring, unowned and
     * properly spaced. Shared by the AI and the "found at best site" button.
     *
     * @param  Collection<int, Tile>  $tiles
     */
    public function bestSite(Game $game, Empire $empire, Collection $tiles, int $reach = 6): ?Tile
    {
        [$grid, $byId] = $this->tileLookup($tiles);
        $own = collect($empire->cities->pluck('tile_id')->all())->map(fn ($id) => $byId[$id] ?? null)->filter()->values();
        if ($own->isEmpty()) {
            return null;
        }
        $allCentres = collect($game->cities->pluck('tile_id')->all())->map(fn ($id) => $byId[$id] ?? null)->filter()->values();

        // Only tiles within reach of one of our cities can qualify, so scan
        // those windows instead of the whole map. Keyed by row-major index so
        // ties resolve in the same order as a full scan.
        $candidates = [];
        foreach ($own as $c) {
            for ($y = $c->y - $reach; $y <= $c->y + $reach; $y++) {
                for ($x = $c->x - $reach; $x <= $c->x + $reach; $x++) {
                    if (isset($grid[$y][$x])) {
                        $candidates[$y * $game->width + $x] = $grid[$y][$x];
                    }
                }
            }
        }
        ksort($candidates);

        $best = null;
        $bestScore = -1;
        foreach ($candidates as $t) {
            if (! $t->canSettle() || $t->empire_id || $t->camp || $t->village || ! Fog::visible($game, $empire, $t)) {
                continue;
            }
            $near = PHP_INT_MAX;
            foreach ($own as $c) {
                $near = min($near, $c->distanceTo($t));
            }
            if ($near > $reach || $near < Rules::MIN_CITY_DISTANCE) {
                continue;
            }
            foreach ($allCentres as $c) {
                if ($c->distanceTo($t) < Rules::MIN_CITY_DISTANCE) {
                    continue 2;
                }
            }
            $score = $t->river ? 3 : 0;
            for ($dx = -1; $dx <= 1; $dx++) {
                for ($dy = -1; $dy <= 1; $dy++) {
                    $n = $grid[$t->y + $dy][$t->x + $dx] ?? null;
                    if ($n && ! $n->empire_id) {
                        $y = Rules::tileYield($n, $empire);
                        $score += $y['food'] * 2 + $y['prod'] + $y['gold'];
                    }
                }
            }
            $score -= $near; // prefer nearer sites slightly
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $t;
            }
        }

        return $best;
    }

    /** @var array{0:Collection,1:int,2:array,3:array}|null the last tile collection seen, with its grid and id map */
    private ?array $lookup = null;

    /**
     * A [y][x] grid and an id map for a tile collection, cached while the same
     * collection is passed in (one turn reuses it for every empire). The
     * collection itself is held so it cannot be freed and its id reused.
     *
     * @return array{0: array<int, array<int, Tile>>, 1: array<int, Tile>}
     */
    private function tileLookup(Collection $tiles): array
    {
        if ($this->lookup && $this->lookup[0] === $tiles && $this->lookup[1] === $tiles->count()) {
            return [$this->lookup[2], $this->lookup[3]];
        }
        $grid = [];
        $byId = [];
        foreach ($tiles as $t) {
            $grid[$t->y][$t->x] = $t;
            $byId[$t->id] = $t;
        }
        $this->lookup = [$tiles, $tiles->count(), $grid, $byId];

        return [$grid, $byId];
    }

    /** A name no city in this game has: the empire's own list, then the shared spares, then numbered. */
    private function nextCityName(Empire $empire, Game $game): string
    {
        $used = array_flip(\App\Models\City::where('game_id', $game->id)->pluck('name')->all());
        foreach (Rules::CITY_NAMES[$empire->name] ?? [] as $n) {
            if (! isset($used[$n])) {
                return $n;
            }
        }
        $spares = Rules::SPARE_CITY_NAMES;
        $start = crc32($empire->name.$game->id) % count($spares);
        for ($i = 0; $i < count($spares); $i++) {
            $n = $spares[($start + $i) % count($spares)];
            if (! isset($used[$n])) {
                return $n;
            }
        }
        for ($i = 2; ; $i++) {
            $n = 'New '.$empire->name.' '.$i;
            if (! isset($used[$n])) {
                return $n;
            }
        }
    }
}
