<?php

namespace App\Game;

use App\Models\Empire;
use App\Models\Game;
use InvalidArgumentException;

/**
 * Auto-manage: makes the choices the player has left open, so a game can be
 * played by just pressing End turn. It never overrides a choice the player
 * made. Research is picked straight away (and can be changed at any time);
 * a pantheon, policies, waiting settlers and cities idling on Wealth are decided only at the end of
 * the turn, so the player has the whole turn to choose for themselves.
 */
final class Autopilot
{
    /** The pantheon that suits each national trait. */
    private const BELIEF_FOR_TRAIT = ['militaristic' => 'war', 'industrious' => 'forge', 'scientific' => 'sacred', 'mercantile' => 'sea', 'expansive' => 'harvest', 'spiritual' => 'love'];

    public function __construct(private AiPlayer $ai, private Actions $actions) {}

    /** Fill in what the player sees on screen right away: research. */
    public function now(Game $game): void
    {
        if (! $game->auto_manage || ! $game->isActive()) {
            return;
        }
        $player = $game->playerEmpire();
        if ($player && ! $player->current_tech && ($tech = $this->ai->chooseTech($player))) {
            $this->actions->setResearch($player, $tech);
        }
    }

    /** Decide what is still open as the turn ends. Returns lines for the player. */
    public function endOfTurn(Game $game): array
    {
        if (! $game->auto_manage || ! $game->isActive()) {
            return [];
        }
        $game->load(['empires.cities', 'cities', 'tiles']);
        $player = $game->playerEmpire();
        if (! $player) {
            return [];
        }
        $lines = [];

        if (! $player->current_tech && ($tech = $this->ai->chooseTech($player))) {
            $this->actions->setResearch($player, $tech);
            $lines[] = 'Research: '.Rules::TECHS[$tech]['name'].'.';
        }

        if (! $player->belief && Economy::culture($player) >= Rules::PANTHEON_CULTURE) {
            $belief = self::BELIEF_FOR_TRAIT[$player->trait] ?? 'harvest';
            try {
                $this->actions->adoptBelief($player, $belief);
                $lines[] = 'Pantheon: '.Rules::BELIEFS[$belief]['name'].'.';
            } catch (InvalidArgumentException) {
            }
        }

        while ($player->canAdoptPolicy()) {
            $before = $player->policies ?? [];
            $this->ai->choosePolicy($player);
            $added = array_diff($player->policies ?? [], $before);
            if (! $added) {
                break;
            }
            $lines[] = 'Policy: '.Rules::POLICIES[reset($added)]['name'].'.';
        }

        foreach ($this->ai->choosePromotions($player) as $key) {
            $lines[] = 'Promotion: '.Rules::PROMOTIONS[$key]['name'].'.';
        }

        // Cities left on Wealth while a building is available: start the cheapest one.
        $wondersBuilt = $game->cities->flatMap(fn ($c) => array_filter($c->buildings ?? [], fn ($b) => Rules::isWonder($b)))->values()->all();
        foreach ($player->cities as $city) {
            if ($city->current_build !== null && $city->current_build !== 'wealth') {
                continue;
            }
            $options = array_filter(Economy::buildOptions($city, $player, $wondersBuilt), fn ($o) => $o['kind'] === 'building');
            if (! $options) {
                continue;
            }
            uasort($options, fn ($a, $b) => $a['cost'] <=> $b['cost']);
            $key = array_key_first($options);
            $this->actions->setBuild($city, $player, $key, $wondersBuilt);
            $lines[] = "{$city->name} builds a ".Economy::buildName($key).'.';
        }

        while ($player->settlers > 0) {
            $site = $this->actions->bestSite($game, $player, $game->tiles);
            if (! $site) {
                break;
            }
            try {
                $city = $this->actions->foundCity($game, $player, $site, $game->tiles);
                $game->load(['cities', 'tiles']);
                $lines[] = "Settlers founded {$city->name}.";
            } catch (InvalidArgumentException) {
                break;
            }
        }

        $player->save();

        return $lines;
    }

    /** Whether auto-manage will take care of this end-turn warning. */
    public static function handles(string $warning): bool
    {
        return true;
    }
}
