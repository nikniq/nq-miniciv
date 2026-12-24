<?php

namespace App\Game;

use App\Models\City;
use App\Models\Empire;
use App\Models\Game;
use App\Models\Tile;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Tribal villages: neutral settlements that empires court with gold. The
 * empire with the most favour (at least PATRON_FAVOR, and strictly ahead) is
 * the patron and receives the village's gift each turn. A patron with full
 * favour and a city nearby may annex the village as a new city.
 */
class Villages
{
    public function __construct(private Actions $actions) {}

    /** Place 2 + rivals villages away from capitals and camps. */
    public static function place(Collection $tiles, Collection $starts, int $rivals, int $seed): void
    {
        mt_srand($seed + 313);
        $kinds = array_keys(Rules::VILLAGES);
        $names = Rules::VILLAGE_NAMES;
        shuffle($names);
        $placed = [];
        foreach ($tiles->shuffle() as $t) {
            if (count($placed) >= 2 + $rivals) {
                break;
            }
            if (! $t->canSettle() || $t->empire_id || $t->camp || $t->feature) {
                continue;
            }
            foreach ([...$starts, ...$placed] as $o) {
                if ($o->distanceTo($t) < 5) {
                    continue 2;
                }
            }
            $t->village = ['kind' => $kinds[count($placed) % count($kinds)], 'name' => $names[count($placed) % count($names)], 'favor' => []];
            $t->save();
            $placed[] = $t;
        }
    }

    public static function favor(Tile $t, Empire $e): int
    {
        return (int) ($t->village['favor'][$e->id] ?? 0);
    }

    /** The patron empire id, or null. */
    public static function patronId(Tile $t): ?int
    {
        $favor = $t->village['favor'] ?? [];
        arsort($favor);
        $ids = array_keys($favor);
        if (! $ids || $favor[$ids[0]] < Rules::VILLAGE_PATRON_FAVOR || (isset($ids[1]) && $favor[$ids[1]] === $favor[$ids[0]])) {
            return null;
        }

        return (int) $ids[0];
    }

    public function giftProblem(Game $game, Empire $e, Tile $t): ?string
    {
        if (! $t->village) {
            return 'There is no village here.';
        }
        if (! Fog::visible($game, $e, $t)) {
            return 'You have not found this village yet.';
        }
        if (self::favor($t, $e) >= Rules::VILLAGE_MAX_FAVOR) {
            return "{$t->village['name']} already trusts you completely.";
        }
        if ($e->gold < Rules::VILLAGE_GIFT_GOLD) {
            return 'A gift costs '.Rules::VILLAGE_GIFT_GOLD." gold; you have {$e->gold}.";
        }

        return null;
    }

    public function gift(Game $game, Empire $e, Tile $t): string
    {
        if ($p = $this->giftProblem($game, $e, $t)) {
            throw new InvalidArgumentException($p);
        }
        $e->gold -= Rules::VILLAGE_GIFT_GOLD;
        $e->save();
        $v = $t->village;
        $v['favor'][$e->id] = min(Rules::VILLAGE_MAX_FAVOR, ($v['favor'][$e->id] ?? 0) + Rules::VILLAGE_GIFT_FAVOR);
        $t->village = $v;
        $t->save();

        return "🎁 {$v['name']} welcomes your gift (favour {$v['favor'][$e->id]}/".Rules::VILLAGE_MAX_FAVOR.').';
    }

    public function annexProblem(Game $game, Empire $e, Tile $t, Collection $tiles): ?string
    {
        if (! $t->village) {
            return 'There is no village here.';
        }
        if (self::patronId($t) !== $e->id || self::favor($t, $e) < Rules::VILLAGE_MAX_FAVOR) {
            return "{$t->village['name']} will join only a patron it trusts completely (favour ".Rules::VILLAGE_MAX_FAVOR.').';
        }
        if ($t->empire_id && $t->empire_id !== $e->id) {
            return 'The village now lies inside another empire\'s borders.';
        }
        $byId = $tiles->keyBy('id');
        foreach ($e->cities as $c) {
            if (($ct = $byId->get($c->tile_id)) && $ct->distanceTo($t) <= Rules::VILLAGE_ANNEX_RANGE) {
                return null;
            }
        }

        return 'One of your cities must be within '.Rules::VILLAGE_ANNEX_RANGE.' tiles to annex it.';
    }

    public function annex(Game $game, Empire $e, Tile $t, Collection $tiles): City
    {
        if ($p = $this->annexProblem($game, $e, $t, $tiles)) {
            throw new InvalidArgumentException($p);
        }
        $v = $t->village;
        foreach ($v['favor'] as $id => $f) {
            if ((int) $id !== $e->id && $f >= Rules::VILLAGE_PATRON_FAVOR) {
                $game->adjustAttitude($e->id, (int) $id, -10); // rivals who courted it resent the loss
            }
        }
        $t->village = null;
        $t->empire_id = null;
        $city = $this->actions->foundCity($game, $e, $t, $tiles, annexed: true);
        if (! City::where('game_id', $game->id)->where('name', $v['name'])->exists()) {
            $city->name = $v['name'];
        }
        $city->population = 2;
        $city->save();
        $game->save();

        return $city;
    }

    /** Rivals court and annex villages, patrons collect gifts, and favour fades. Returns the player's news. */
    public function endTurn(Game $game, Collection $tiles): array
    {
        $news = [];
        $villages = $tiles->filter(fn (Tile $t) => $t->village)->values();
        if ($villages->isEmpty()) {
            return $news;
        }
        $empires = $game->empires->reject(fn ($e) => $e->eliminated)->keyBy('id');
        $player = $game->playerEmpire();

        foreach ($villages as $t) {
            $before = self::patronId($t);

            // Rivals: annex when they can, otherwise sometimes send a gift to a village near their land.
            foreach ($empires->filter(fn ($e) => $e->is_ai) as $ai) {
                if (! $t->village) {
                    break;
                }
                if ($this->annexProblem($game, $ai, $t, $tiles) === null) {
                    $name = $t->village['name'];
                    $city = $this->annex($game, $ai, $t, $tiles);
                    if ($player && Fog::visible($game, $player, $t)) {
                        $news[] = "🛖 {$ai->name} annexed the village of {$name}; it is now the city of {$city->name}.";
                    }
                    break;
                }
                mt_srand($game->seed * 17 + $game->turn * 5 + $ai->id * 3 + $t->id);
                if ($ai->gold >= Rules::VILLAGE_GIFT_GOLD + 80 && $this->nearOwnCity($ai, $t, $tiles, 8) && mt_rand(1, 100) <= 20 && $this->giftProblem($game, $ai, $t) === null) {
                    $this->gift($game, $ai, $t);
                }
            }
            if (! $t->village) {
                continue;
            }

            // The patron's gift.
            $patron = ($id = self::patronId($t)) ? $empires->get($id) : null;
            if ($patron) {
                $kind = $t->village['kind'];
                match ($kind) {
                    'traders' => $patron->gold += 3,
                    'scholars' => $patron->research_progress += 3,
                    'mystics' => $patron->policy_points += 2,
                    'warriors' => $game->turn % 8 === 0 ? $patron->addUnit('warriors') : null,
                };
                $patron->save();
            }

            // Favour fades by one a turn.
            $v = $t->village;
            foreach ($v['favor'] as $id => $f) {
                $v['favor'][$id] = max(0, $f - 1);
            }
            $t->village = $v;
            $t->save();

            $after = self::patronId($t);
            if ($player && $before !== $after) {
                if ($after === $player->id) {
                    $news[] = "🛖 {$v['name']} now calls you its patron: ".Rules::VILLAGES[$v['kind']]['blurb'];
                } elseif ($before === $player->id) {
                    $news[] = "🛖 {$v['name']} no longer counts you as its patron".($after ? '; '.($empires->get($after)?->name ?? 'a rival').' has won it over.' : '. Send a gift to win it back.');
                }
            }
        }

        return $news;
    }

    private function nearOwnCity(Empire $e, Tile $t, Collection $tiles, int $range): bool
    {
        $byId = $tiles->keyBy('id');
        foreach ($e->cities as $c) {
            if (($ct = $byId->get($c->tile_id)) && $ct->distanceTo($t) <= $range) {
                return true;
            }
        }

        return false;
    }
}
