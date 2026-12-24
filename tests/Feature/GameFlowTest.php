<?php

namespace Tests\Feature;

use App\Game\Actions;
use App\Game\Economy;
use App\Game\Fog;
use App\Game\Quests;
use App\Game\Rules;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function startGame(User $user): Game
    {
        $this->actingAs($user)
            ->post(route('games.store'), ['empire' => 'Rome', 'rivals' => 2, 'size' => 'normal', 'difficulty' => 'prince', 'trait' => 'none'])
            ->assertRedirect();

        return Game::with(['empires.cities', 'cities', 'tiles'])->firstOrFail();
    }

    public function test_a_new_game_has_a_map_and_a_capital_for_every_empire(): void
    {
        $game = $this->startGame(User::factory()->create());

        $this->assertCount(Rules::MAP_SIZES['normal']['width'] * Rules::MAP_SIZES['normal']['height'], $game->tiles);
        $this->assertTrue($game->tiles->contains(fn ($t) => $t->river), 'maps have rivers');
        $this->assertCount(3, $game->empires);
        $this->assertCount(3, $game->cities);
        $this->assertTrue($game->playerEmpire()->cities->first()->is_capital);
        $this->assertGreaterThan(0, $game->tiles->where('empire_id', $game->playerEmpire()->id)->count());
    }

    public function test_the_game_screen_renders_and_the_turn_advances(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);

        $this->actingAs($user)->get(route('games.show', $game))
            ->assertOk()
            ->assertSee('End turn')
            ->assertSee('Rome');

        $this->actingAs($user)->post(route('games.end-turn', $game))->assertRedirect();
        $this->assertSame(2, $game->fresh()->turn);
    }

    public function test_only_the_players_own_cities_are_marked_for_city_cycling(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $capital = $game->playerEmpire()->cities()->first();

        $html = $this->actingAs($user)->get(route('games.show', $game))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-my-city="1"'));
        $this->assertMatchesRegularExpression('/data-tile="'.$capital->tile_id.'" data-x="\\d+" data-y="\\d+" data-my-city="1"/', $html);
    }

    public function test_player_can_set_research_and_a_build_and_found_a_city(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();

        $this->actingAs($user)->post(route('games.research', $game), ['tech' => 'agriculture'])->assertRedirect();
        $this->assertSame('agriculture', $player->fresh()->current_tech);

        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'settlers'])->assertRedirect();
        $this->assertSame('settlers', $capital->fresh()->current_build);

        // A granary needs Agriculture, which is not known yet.
        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'granary'])
            ->assertSessionHas('error');

        // The player starts with one band of settlers: found a city on a legal tile.
        $actions = app(Actions::class);
        $site = $game->tiles->first(fn ($t) => $actions->foundingProblem($game, $player, $t, $game->tiles) === null);
        $this->assertNotNull($site, 'expected at least one legal city site');

        $this->actingAs($user)->post(route('games.found', $game), ['tile' => $site->id])->assertSessionHas('status');
        $this->assertCount(2, $player->fresh()->cities);
        $this->assertSame(0, $player->fresh()->settlers);

        // No settlers left: founding again is refused.
        $this->actingAs($user)->post(route('games.found', $game), ['tile' => $site->id])->assertSessionHas('error');
    }

    public function test_research_completes_and_unlocks_buildings_over_turns(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $this->actingAs($user)->post(route('games.research', $game), ['tech' => 'agriculture']);

        for ($i = 0; $i < 25 && ! $player->fresh()->knows('agriculture'); $i++) {
            $this->actingAs($user)->post(route('games.end-turn', $game));
        }

        $this->assertTrue($player->fresh()->knows('agriculture'));
        $capital = $player->cities()->first();
        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'granary'])->assertSessionMissing('error');
    }

    public function test_other_users_cannot_see_or_act_on_a_game(): void
    {
        $game = $this->startGame(User::factory()->create());
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('games.show', $game))->assertForbidden();
        $this->actingAs($stranger)->post(route('games.end-turn', $game))->assertForbidden();
    }

    public function test_guest_can_play_without_an_account_and_register_later(): void
    {
        $this->post(route('play'))->assertRedirect();
        $this->assertAuthenticated();
        $guest = auth()->user();
        $this->assertTrue($guest->isGuest());
        $this->assertSame(1, Game::where('user_id', $guest->id)->count());

        $this->post(route('register'), [
            'name' => 'Ada',
            'email' => 'ada@example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertRedirect(route('games.index'));

        $guest->refresh();
        $this->assertFalse($guest->isGuest());
        $this->assertSame('ada@example.com', $guest->email);
        $this->assertSame(1, Game::where('user_id', $guest->id)->count());
    }

    public function test_army_can_capture_a_bordering_enemy_city(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $actions = app(Actions::class);

        $enemyCity = $game->cities->first(fn ($c) => $c->empire_id !== $player->id);
        $enemy = $game->empires->firstWhere('id', $enemyCity->empire_id);

        // Make the enemy city border the player's land by handing the player
        // a tile next to it, then arm the player heavily.
        $centre = $game->tiles->firstWhere('id', $enemyCity->tile_id);
        $neighbour = $game->tiles->first(fn ($t) => $t->distanceTo($centre) === 2 && $t->empire_id === null);
        $neighbour->update(['empire_id' => $player->id]);
        $game->load('tiles');

        $this->assertSame('You have no army. Build units in a city first.', $actions->attackProblem($player, $enemyCity, $game->tiles));

        $player->update(['army' => 50]);

        // Peace forbids it; declare war, then take the city.
        $this->actingAs($user)->post(route('games.attack', [$game, $enemyCity]))->assertSessionHas('error');
        $this->actingAs($user)->post(route('games.war', [$game, $enemy]))->assertSessionHas('status');
        $this->assertTrue($game->fresh()->atWar($player->id, $enemy->id));
        $this->actingAs($user)->post(route('games.attack', [$game, $enemyCity]))->assertSessionHas('status');

        $enemyCity->refresh();
        $this->assertSame($player->id, $enemyCity->empire_id);
        $this->assertFalse($enemyCity->is_capital);
        $this->assertTrue($game->tiles()->where('city_id', $enemyCity->id)->get()->every(fn ($t) => $t->empire_id === $player->id));
        $this->assertTrue($enemy->fresh()->eliminated);
        $this->assertLessThan(50, $player->fresh()->army);
    }

    public function test_tile_panel_endpoint_returns_just_the_panel(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $capital = $game->playerEmpire()->cities->first();

        $this->actingAs($user)->get(route('games.panel', ['game' => $game, 'tile' => $capital->tile_id]))
            ->assertOk()
            ->assertSee('id="tile-panel"', false)
            ->assertSee($capital->name)
            ->assertDontSee('End turn');
    }

    public function test_city_focus_changes_which_tiles_are_worked(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $capital = $game->playerEmpire()->cities->first();

        $this->actingAs($user)->post(route('games.focus', [$game, $capital]), ['focus' => 'gold'])->assertRedirect();
        $this->assertSame('gold', $capital->fresh()->focus);

        $this->actingAs($user)->post(route('games.focus', [$game, $capital]), ['focus' => 'nonsense'])->assertSessionHas('error');
    }

    public function test_barbarian_camps_exist_and_can_be_cleared_with_an_army(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $camp = $game->tiles->firstWhere('camp', true);
        $this->assertNotNull($camp, 'a new game should have barbarian camps');

        // Put the camp in reach by giving the player a tile next to it.
        $near = $game->tiles->first(fn ($t) => $t->distanceTo($camp) === 1 && ! $t->camp);
        $near->update(['empire_id' => $player->id]);

        $this->actingAs($user)->post(route('games.clear-camp', $game), ['tile' => $camp->id])->assertSessionHas('error');

        $player->update(['army' => 10, 'gold' => 0]);
        $this->actingAs($user)->post(route('games.clear-camp', $game), ['tile' => $camp->id])->assertSessionHas('status');
        $this->assertFalse($camp->fresh()->camp);
        $this->assertSame(8, $player->fresh()->army);
        $this->assertGreaterThan(0, $player->fresh()->gold);
    }

    public function test_map_size_and_difficulty_options_apply(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->post(route('games.store'), ['empire' => 'Egypt', 'rivals' => 5, 'size' => 'small', 'difficulty' => 'king'])
            ->assertRedirect();

        $game = Game::firstOrFail();
        $this->assertSame(Rules::MAP_SIZES['small']['width'], $game->width);
        $this->assertSame('king', $game->difficulty);
        $this->assertCount(3, $game->empires, 'a small map trims rivals to 2');

        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertCount(1, $game->fresh()->history);
    }

    public function test_guide_and_hall_of_fame_are_public(): void
    {
        $this->get(route('guide'))->assertOk()->assertSee('Ways to win');
        $this->get(route('hall'))->assertOk()->assertSee('Hall of Fame');

        $user = User::factory()->create();
        $game = $this->startGame($user);
        $game->update(['status' => 'won', 'winner_empire_id' => $game->playerEmpire()->id]);
        $game->playerEmpire()->update(['score' => 321]);

        $this->get(route('hall'))->assertSee('321')->assertSee($user->name);
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Victory')->assertSee('Rematch');
    }

    public function test_wonder_race_alert_shows_rival_progress(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $mine = $game->playerEmpire()->cities->first();
        $mine->update(['current_build' => 'stonehenge', 'production_stored' => 30]);
        $rival = $game->empires->firstWhere('is_ai', true);
        $rival->cities->first()->update(['current_build' => 'stonehenge', 'production_stored' => 90]);

        $this->actingAs($user)->get(route('games.show', $game))
            ->assertSee('Wonder race')->assertSee('20% through the Stonehenge', false)->assertSee('at 60%')->assertSee('You are behind');
    }

    public function test_spies_steal_a_tech_or_get_caught_then_lie_low(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $player->update(['gold' => 500, 'technologies' => ['agriculture', 'writing']]);
        $rival = $game->empires->firstWhere('is_ai', true);
        $rival->update(['technologies' => ['agriculture', 'writing', 'mining']]);

        $this->actingAs($user)->post(route('games.spy', [$game, $rival]))->assertRedirect();
        $player->refresh();
        $this->assertSame(500 - \App\Game\Rules::SPY_COST, $player->gold);
        $stole = in_array('mining', $player->technologies, true);
        $this->assertSame($stole, session()->has('status'));

        // A second mission right away is refused and costs nothing.
        $this->actingAs($user)->post(route('games.spy', [$game, $rival]))->assertSessionHas('error');
        $this->assertSame(500 - \App\Game\Rules::SPY_COST, $player->fresh()->gold);
    }

    public function test_rival_spies_steal_from_the_player_or_pay_when_caught(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $player->update(['gold' => 0, 'technologies' => ['agriculture', 'writing', 'mining']]);
        $rival = $game->empires->firstWhere('is_ai', true);
        $rival->update(['gold' => 200, 'technologies' => ['agriculture', 'writing']]);

        [$ok, $line] = app(\App\Game\Actions::class)->stealTech($game, $rival, $player, true);
        $this->assertStringContainsString($rival->name, $line);
        $this->assertSame($ok, in_array('mining', $rival->fresh()->technologies, true));
        $this->assertSame($ok ? 0 : \App\Game\Rules::SPY_COST, $player->fresh()->gold);
    }

    public function test_call_to_arms_brings_a_friend_into_your_war(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        [$friend, $enemy] = $game->empires->where('is_ai', true)->values()->all();
        $player->update(['gold' => 300]);
        $game->setDiplomacy($player->id, $enemy->id, 'war');
        $game->save();

        $this->actingAs($user)->post(route('games.call', [$game, $friend, $enemy]))->assertSessionHas('error');

        $game->refresh();
        $game->adjustAttitude($player->id, $friend->id, 40);
        $game->save();
        $this->actingAs($user)->post(route('games.call', [$game, $friend, $enemy]))->assertSessionHas('status');
        $this->assertTrue($game->fresh()->atWar($friend->id, $enemy->id));
        $this->assertSame(200, $player->fresh()->gold);
    }

    public function test_auto_manage_fills_open_choices_and_can_be_switched_off(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $game->update(['auto_manage' => true]);
        $player->update(['current_tech' => null, 'settlers' => 1]);

        // Research is picked on sight; settlers are used when the turn ends.
        $this->actingAs($user)->get(route('games.show', $game))->assertOk()->assertSee('Auto on');
        $this->assertNotNull($player->fresh()->current_tech);
        $cities = $player->cities()->count();
        $this->actingAs($user)->post(route('games.end-turn', $game))->assertSessionHas('status');
        $this->assertSame(0, $player->fresh()->settlers);
        $this->assertSame($cities + 1, $player->cities()->count());

        // A city left on Wealth is given a building.
        $capital = $player->cities()->oldest('id')->first();
        $capital->update(['current_build' => 'wealth', 'queue' => []]);
        $this->actingAs($user)->post(route('games.end-turn', $game->fresh()));
        $this->assertNotSame('wealth', $capital->fresh()->current_build);

        // Off: nothing is chosen for you.
        $this->actingAs($user)->post(route('games.auto', $game));
        $this->assertFalse($game->fresh()->auto_manage);
        $player->fresh()->update(['current_tech' => null]);
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Auto off');
        $this->assertNull($player->fresh()->current_tech);
    }

    public function test_rival_call_to_arms_dilemma(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        [$friend, $foe] = $game->empires->where('is_ai', true)->values()->all();
        $game->setDiplomacy($friend->id, $foe->id, 'war');
        $game->choice = ['kind' => 'callarms', 'turn' => $game->turn, 'city' => $player->cities->first()->id, 'rival' => $friend->id, 'enemy' => $foe->id];
        $game->save();

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('calls you to arms');
        $gold = $player->fresh()->gold;
        $this->actingAs($user)->post(route('games.choose', $game), ['option' => 'a'])->assertSessionHas('status');
        $this->assertTrue($game->fresh()->atWar($player->id, $foe->id));
        $this->assertGreaterThan($gold, $player->fresh()->gold);
    }

    public function test_colossal_map_with_many_races_and_unique_city_names(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)
            ->post(route('games.store'), ['empire' => 'Atlantis', 'rivals' => 12, 'size' => 'colossal', 'difficulty' => 'prince', 'trait' => 'none'])
            ->assertRedirect();
        $game = Game::with(['empires', 'cities'])->firstOrFail();
        $this->assertSame(13, $game->empires->count());
        $this->assertSame(13, $game->empires->pluck('color')->unique()->count());
        $names = $game->cities->pluck('name');
        $this->assertSame($names->count(), $names->unique()->count());
        $this->assertNotContains('Atlantis I', $names->all());
        $this->actingAs($user)->get(route('games.show', ['game' => $game, 'tile' => $game->cities->first()->tile_id]))->assertOk()->assertSee('size');
    }

    public function test_fire_dilemma_paid_or_ignored(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $player->update(['gold' => 100]);
        $city = $player->cities->first();
        $city->update(['production_stored' => 30]);
        $game->choice = ['kind' => 'fire', 'turn' => $game->turn, 'city' => $city->id, 'rival' => null];
        $game->save();

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Fire in');
        $this->actingAs($user)->post(route('games.choose', $game), ['option' => 'a'])->assertSessionHas('status');
        $this->assertSame(30, $city->fresh()->production_stored);
        $this->assertLessThan(100, $player->fresh()->gold);

        $game = $game->fresh();
        $game->choice = ['kind' => 'fire', 'turn' => $game->turn, 'city' => $city->id, 'rival' => null];
        $game->save();
        $this->actingAs($user)->post(route('games.choose', $game), ['option' => 'b'])->assertSessionHas('status');
        $this->assertSame(15, $city->fresh()->production_stored);
    }

    public function test_ruins_dilemma_sells_relics(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $gold = $player->gold;
        $game->choice = ['kind' => 'ruins', 'turn' => $game->turn, 'city' => $player->cities->first()->id, 'rival' => null];
        $game->save();

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Ruins unearthed');
        $this->actingAs($user)->post(route('games.choose', $game), ['option' => 'b'])->assertSessionHas('status');
        $this->assertGreaterThan($gold, $player->fresh()->gold);
    }

    public function test_a_strong_rival_demands_tribute(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $player->update(['gold' => 100]);
        $bully = $game->empires->firstWhere('is_ai', true);
        $game->choice = ['kind' => 'tribute', 'turn' => $game->turn, 'city' => $player->cities->first()->id, 'rival' => $bully->id, 'gold' => 40];
        $game->save();

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('demands tribute');
        $this->actingAs($user)->post(route('games.choose', $game), ['option' => 'a'])->assertSessionHas('status');
        $this->assertSame(60, $player->fresh()->gold);
        $this->assertFalse($game->fresh()->atWar($player->id, $bully->id));
    }

    public function test_auto_manage_pays_an_ignored_tribute_demand(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $player->update(['gold' => 100]);
        $bully = $game->empires->firstWhere('is_ai', true);
        $game->update(['auto_manage' => true, 'choice' => ['kind' => 'tribute', 'turn' => $game->turn - 1, 'city' => $player->cities->first()->id, 'rival' => $bully->id, 'gold' => 40]]);

        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertTrue(collect($game->fresh()->events)->contains(fn ($e) => str_contains($e, 'auto-managed')));
        $this->assertFalse($game->fresh()->atWar($player->id, $bully->id));
    }

    public function test_rival_close_to_victory_raises_an_alert(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $rival = $game->empires->firstWhere('is_ai', true);
        $game->empires->where('id', '!=', $rival->id)->each(fn ($o) => $game->setAllied($rival->id, $o->id, true));
        $game->save();

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('diplomacy victory');
    }

    public function test_selling_a_building_refunds_gold(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $capital = $game->playerEmpire()->cities->first();
        $capital->update(['buildings' => ['monument', 'temple', 'granary', 'pyramids']]);
        $gold = $game->playerEmpire()->gold;

        $this->actingAs($user)->post(route('games.sell', [$game, $capital]), ['building' => 'monument'])->assertSessionHas('error');
        $this->actingAs($user)->post(route('games.sell', [$game, $capital]), ['building' => 'pyramids'])->assertSessionHas('error');
        $this->actingAs($user)->post(route('games.sell', [$game, $capital]), ['building' => 'granary'])->assertSessionHas('status');

        $this->assertSame(['monument', 'temple', 'pyramids'], $capital->fresh()->buildings);
        $this->assertSame($gold + 13, $game->playerEmpire()->fresh()->gold);
    }

    public function test_production_queue_feeds_the_next_build(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $capital = $game->playerEmpire()->cities->first();

        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'warriors'])->assertRedirect();
        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'monument', 'queue' => 1])->assertSessionMissing('error');
        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'monument', 'queue' => 1])->assertSessionHas('error');
        $this->assertSame(['monument'], $capital->fresh()->queue);

        // Pay for the warriors so they finish this turn; the queue should take over.
        $game->playerEmpire()->update(['gold' => 999]);
        $this->actingAs($user)->post(route('games.buy', [$game, $capital]))->assertSessionHas('status');
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $capital->refresh();
        $this->assertSame('monument', $capital->current_build);
        $this->assertSame([], $capital->queue);

        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'warriors', 'queue' => 1]);
        $this->actingAs($user)->post(route('games.dequeue', [$game, $capital]), ['position' => 0])->assertRedirect();
        $this->assertSame([], $capital->fresh()->queue);
    }

    public function test_sustained_happiness_triggers_a_golden_age(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $player->update(['golden_points' => Rules::GOLDEN_POINTS_NEEDED - 1]);

        $this->actingAs($user)->post(route('games.end-turn', $game));
        $player->refresh();
        $this->assertTrue($player->inGoldenAge($game->fresh()->turn));
        $this->assertStringContainsString('Golden Age', implode(' ', $game->fresh()->events));
    }

    public function test_farms_improve_grassland_yield_for_that_city_only(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();
        $grass = $game->tiles->first(fn ($t) => $t->terrain === 'grassland');

        $before = Rules::tileYield($grass, $player, $capital)['food'];
        $capital->update(['buildings' => ['farms']]);
        $this->assertSame($before + 1, Rules::tileYield($grass, $player, $capital->fresh())['food']);
        $this->assertSame($before, Rules::tileYield($grass, $player)['food']);
    }

    public function test_cultural_pressure_flips_a_weak_neighbouring_tile(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();
        $centre = $game->tiles->firstWhere('id', $capital->tile_id);

        // Give a rival a lonely low-culture tile two steps from our very cultured capital.
        $rival = $game->empires->firstWhere('is_ai', true);
        $rivalCity = $rival->cities->first();
        $target = $game->tiles->first(fn ($t) => $t->distanceTo($centre) === 2 && $t->isLand() && $t->empire_id === null);
        $this->assertNotNull($target);
        $target->update(['empire_id' => $rival->id, 'city_id' => $rivalCity->id]);
        $capital->update(['culture' => 500]);
        $rivalCity->update(['culture' => 10]);

        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertSame($player->id, $target->fresh()->empire_id);
        $this->assertStringContainsString('culture', strtolower(implode(' ', $game->fresh()->events)));
    }

    public function test_gifts_tribute_and_raids(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $rival = $game->empires->firstWhere('is_ai', true);

        $player->update(['gold' => 200, 'army' => 40]);
        $this->actingAs($user)->post(route('games.gift', [$game, $rival]), ['gold' => 100])->assertSessionHas('status');
        $this->assertSame(10, $game->fresh()->attitude($player->id, $rival->id));
        $this->assertSame(100, $player->fresh()->gold);

        $rival->update(['gold' => 80, 'army' => 2]);
        $this->actingAs($user)->post(route('games.tribute', [$game, $rival]))->assertSessionHas('status');
        $this->assertLessThan(80, $rival->fresh()->gold);
        $this->assertLessThan(10, $game->fresh()->attitude($player->id, $rival->id));

        // Raid needs war and a shared border.
        $city = $rival->cities->first();
        $centre = $game->tiles->firstWhere('id', $city->tile_id);
        $near = $game->tiles->first(fn ($t) => $t->distanceTo($centre) === 2 && $t->empire_id === null);
        $near->update(['empire_id' => $player->id]);
        $this->actingAs($user)->post(route('games.raid', [$game, $city]))->assertSessionHas('error');
        $this->actingAs($user)->post(route('games.war', [$game, $rival]));
        $goldBefore = $player->fresh()->gold;
        $this->actingAs($user)->post(route('games.raid', [$game, $city]))->assertSessionHas('status');
        $this->assertGreaterThan($goldBefore, $player->fresh()->gold);
        $this->assertSame(39, $player->fresh()->army);
    }

    public function test_natural_wonders_exist_and_cannot_be_settled(): void
    {
        $game = $this->startGame(User::factory()->create());
        $wonder = $game->tiles->first(fn ($t) => $t->feature !== null);
        $this->assertNotNull($wonder);
        $this->assertFalse($wonder->canSettle());
        $this->assertGreaterThan(0, Rules::tileYield($wonder)['culture']);
    }

    public function test_governments_require_tech_and_cause_anarchy(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();

        $this->actingAs($user)->post(route('games.government', $game), ['government' => 'monarchy'])->assertSessionHas('error');
        $player->update(['technologies' => ['agriculture', 'writing', 'code_of_laws']]);
        $this->actingAs($user)->post(route('games.government', $game), ['government' => 'monarchy'])->assertSessionHas('status');
        $player->refresh();
        $this->assertSame('monarchy', $player->government);
        $this->assertTrue($player->inAnarchy($game->turn));
        $this->actingAs($user)->post(route('games.government', $game), ['government' => 'despotism'])->assertSessionHas('error');
    }

    public function test_units_are_tracked_and_lost_weakest_first(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();

        $player->addUnit('warriors');
        $player->addUnit('swordsmen');
        $player->save();
        $this->assertSame(6, $player->army);
        $player->loseStrength(1);
        $this->assertSame(['swordsmen' => 1], $player->units);
        $this->assertSame(4, $player->army);

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Swordsmen × 1');
    }

    public function test_cities_stop_growing_at_the_size_cap_without_an_aqueduct(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $capital = $game->playerEmpire()->cities->first();
        $capital->update(['population' => Rules::SIZE_CAP, 'food_stored' => 999, 'focus' => 'food']);

        $this->actingAs($user)->post(route('games.end-turn', $game));
        // 999 stored food would grow any uncapped city; a random plague may
        // also take one citizen the same turn, so only the ceiling is exact.
        $this->assertLessThanOrEqual(Rules::SIZE_CAP, $capital->fresh()->population);
        $this->assertGreaterThanOrEqual(Rules::SIZE_CAP - 1, $capital->fresh()->population);
        $this->assertStringContainsString('Aqueduct', implode(' ', $game->fresh()->events));
    }

    public function test_profile_shows_achievements_once_earned(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->actingAs($user)->get(route('profile'))->assertOk()->assertSee('Achievements');

        // Founding the second city earns Settler.
        $player = $game->playerEmpire();
        $actions = app(Actions::class);
        $site = $game->tiles->first(fn ($t) => $actions->foundingProblem($game, $player, $t, $game->tiles) === null);
        $this->actingAs($user)->post(route('games.found', $game), ['tile' => $site->id]);
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertArrayHasKey('second_city', $user->fresh()->achievements ?? []);
        $this->assertStringContainsString('Achievement unlocked', implode(' ', $game->fresh()->events));
    }

    public function test_great_people_arrive_from_buildings_and_can_be_spent(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();
        $capital->buildings = ['library', 'university'];
        $capital->current_build = 'monument';
        $capital->production_stored = 0;
        $capital->save();
        $player->great_progress = ['scientist' => Rules::GREAT_POINTS_BASE - 1];
        $player->current_tech = 'writing';
        $player->technologies = [];
        $player->save();

        $this->actingAs($user)->post(route('games.end-turn', $game))->assertRedirect();
        $player->refresh();
        $this->assertSame(['scientist'], $player->great_people);
        $this->assertSame(1, (int) $player->great_count);
        $this->assertSame([], $player->great_progress ?? [], 'points reset after an arrival');

        $this->actingAs($user)->post(route('games.great-person', $game), ['kind' => 'scientist'])->assertSessionHas('status');
        $player->refresh();
        $this->assertContains('writing', $player->technologies);
        $this->assertSame([], $player->great_people);

        $this->actingAs($user)->post(route('games.great-person', $game), ['kind' => 'merchant'])->assertSessionHas('error');
        $this->assertArrayHasKey('great_person', $user->fresh()->achievements ?? []);
    }

    public function test_friendly_rivals_trade_techs_for_techs_or_gold(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $rival = $game->empires->firstWhere('is_ai', true);
        $player->update(['technologies' => ['agriculture'], 'gold' => 500]);
        $rival->update(['technologies' => ['mining']]);

        // Neutral but below zero: no offers.
        $game->adjustAttitude($player->id, $rival->id, -5);
        $game->save();
        $this->actingAs($user)->get(route('games.show', $game))->assertOk()->assertDontSee('🔁 techs');

        // Devoted, so even a Scholar (who asks more) accepts a cheap tech.
        $game->adjustAttitude($player->id, $rival->id, 65);
        $game->save();
        $this->actingAs($user)->get(route('games.show', $game))->assertOk()->assertSee('🔁 techs');

        $this->actingAs($user)->post(route('games.trade', [$game, $rival]), ['get' => 'mining', 'give' => 'agriculture'])->assertSessionHas('status');
        $this->assertContains('mining', $player->fresh()->technologies);
        $this->assertContains('agriculture', $rival->fresh()->technologies);

        // Cooldown: a second deal straight away is refused.
        $rival->update(['technologies' => ['mining', 'agriculture', 'pottery']]);
        $this->actingAs($user)->post(route('games.trade', [$game, $rival]), ['get' => 'pottery'])->assertSessionHas('error');
    }

    public function test_dilemmas_can_be_answered_and_default_when_ignored(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $city = $player->cities->first();
        $game->update(['choice' => ['kind' => 'prophet', 'turn' => $game->turn, 'city' => $city->id, 'rival' => null]]);

        $this->actingAs($user)->get(route('games.show', $game))->assertOk()->assertSee('A prophet preaches');
        $culture = $city->culture;
        $this->actingAs($user)->post(route('games.choose', $game), ['option' => 'a'])->assertSessionHas('status');
        $this->assertGreaterThan($culture, $city->fresh()->culture);
        $this->assertNull($game->fresh()->choice);

        // Ignored for a turn: option b (gold) is taken at the next end turn.
        $game->update(['choice' => ['kind' => 'prophet', 'turn' => $game->turn - 1, 'city' => $city->id, 'rival' => null]]);
        $gold = $player->fresh()->gold;
        $this->actingAs($user)->post(route('games.end-turn', $game))->assertRedirect();
        $this->assertGreaterThan($gold - 10, $player->fresh()->gold);
        $this->assertNotSame($game->fresh()->choice['kind'] ?? null, 'prophet');
    }

    public function test_fog_of_war_hides_the_map_until_explored(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();
        $centre = $game->tiles->firstWhere('id', $capital->tile_id);

        $pct = Fog::percent($game, $player);
        $this->assertGreaterThan(0, $pct);
        $this->assertLessThan(60, $pct, 'most of the map starts hidden');
        $this->assertTrue(Fog::visible($game, $player, $centre));
        $this->assertNull($game->empires->firstWhere('is_ai', true)->explored, 'rivals see everything');

        $page = $this->actingAs($user)->get(route('games.show', $game));
        $page->assertOk()->assertSee('url(#fogp)', false)->assertSee('Unexplored');

        // A hidden tile cannot be settled, even with settlers in hand.
        $hidden = $game->tiles->first(fn ($t) => $t->canSettle() && ! $t->empire_id && ! Fog::visible($game, $player, $t) && $centre->distanceTo($t) > 8);
        $this->assertNotNull($hidden);
        $this->actingAs($user)->post(route('games.found', $game), ['tile' => $hidden->id])->assertSessionHas('error');

        // Scouts reveal, cost gold, and refuse when nothing is left to see.
        $player->update(['gold' => 100]);
        $this->actingAs($user)->post(route('games.scout', [$game, $capital]))->assertSessionHas('status');
        $player->refresh();
        // Scouts cost gold; any natural wonder they stumble on pays a reward on top.
        $extra = $player->gold - (100 - Rules::SCOUT_COST);
        $this->assertTrue($extra >= 0 && $extra % Rules::WONDER_DISCOVERY_GOLD === 0, "unexpected gold {$player->gold}");
        $this->assertGreaterThan($pct, Fog::percent($game, $player));
        $this->actingAs($user)->post(route('games.scout', [$game, $capital]))->assertSessionHas('error');

        // Borders push the fog back each turn.
        $before = Fog::percent($game, $player);
        $player->update(['explored' => str_repeat('0', $game->width * $game->height)]);
        $this->actingAs($user)->post(route('games.end-turn', $game))->assertRedirect();
        $this->assertGreaterThan(0, Fog::percent($game, $player->fresh()));
    }

    public function test_launching_the_grand_expedition_wins_a_science_victory(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();
        $player->update(['technologies' => array_keys(Rules::TECHS), 'gold' => 99999]);
        $capital->update(['current_build' => 'grand_expedition', 'production_stored' => 0, 'buildings' => ['library', 'university']]);

        // Gold cannot buy it.
        $this->actingAs($user)->post(route('games.buy', [$game, $capital]))->assertSessionHas('error');
        $this->assertSame(0, $capital->fresh()->production_stored);

        $capital->update(['production_stored' => Rules::BUILDINGS['grand_expedition']['cost']]);
        $this->actingAs($user)->post(route('games.end-turn', $game))->assertRedirect();

        $game->refresh();
        $this->assertSame('won', $game->status);
        $this->assertStringContainsString('Science victory', $game->events[0]);
        $this->assertArrayHasKey('win_science', $user->fresh()->achievements ?? []);
    }

    public function test_veterancy_lifts_strength_and_old_units_can_be_retrained(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $player->addUnit('warriors');
        $player->addUnit('warriors');
        $player->update(['technologies' => ['mining', 'bronze_working'], 'gold' => 200, 'veterancy' => 10]);
        $player->refresh();

        $this->assertSame('Veteran', $player->rankName());
        $this->assertSame((int) floor(4 * 1.2), $player->strength());

        $page = $this->actingAs($user)->get(route('games.show', $game));
        $page->assertSee('Veteran')->assertSee('Retrain 2 Warriors as Swordsmen');

        $this->actingAs($user)->post(route('games.upgrade', $game), ['from' => 'warriors'])->assertSessionHas('status');
        $player->refresh();
        $this->assertSame(['swordsmen' => 2], $player->units);
        $this->assertSame(8, $player->army);
        $this->assertSame(200 - 2 * (Rules::UNITS['swordsmen']['cost'] - Rules::UNITS['warriors']['cost']), $player->gold);

        $this->actingAs($user)->post(route('games.upgrade', $game), ['from' => 'warriors'])->assertSessionHas('error');
    }

    public function test_turns_record_replay_frames_shown_when_the_game_ends(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->actingAs($user)->post(route('games.end-turn', $game));

        $game->refresh();
        $this->assertCount(2, $game->replay);
        [$turn, $row] = $game->replay[1];
        $this->assertSame(2, $turn);
        $this->assertSame($game->width * $game->height, strlen($row));
        $this->assertSame($game->cities()->count(), preg_match_all('/[A-Z]/', $row), 'every city marked');

        $this->actingAs($user)->get(route('games.show', $game))->assertDontSee('replay-canvas', false);
        $game->update(['status' => 'won']);
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('replay-canvas', false);
    }

    public function test_barbarian_war_bands_sack_weak_cities_and_break_on_strong_ones(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $city = $player->cities->first();
        $camp = $game->tiles->first(fn ($t) => $t->canSettle() && ! $t->empire_id);
        $camp->update(['camp' => true]);
        $city->update(['population' => 4, 'food_stored' => 30]);
        $player->update(['gold' => 100]);

        // Arriving this turn with overwhelming strength: the city is sacked.
        $game->update(['raids' => [['camp' => $camp->id, 'city' => $city->id, 'strength' => 99, 'arrives' => $game->turn]]]);
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $city->refresh();
        $this->assertSame(3, $city->population);
        $this->assertStringContainsString('sacked', implode(' ', $game->fresh()->events ?? []).' '.collect($game->fresh()->log ?? [])->flatten()->implode(' '));

        // Announced for next turn: the banner shows, then a weak band breaks.
        $game->refresh();
        $game->update(['raids' => [['camp' => $camp->id, 'city' => $city->id, 'strength' => 1, 'arrives' => $game->turn]]]);
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Barbarians march on')->assertSee('the city should hold');
        $pop = $city->fresh()->population;
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertGreaterThanOrEqual($pop - 1, $city->fresh()->population);
        $this->assertStringContainsString('broke against', collect($game->fresh()->log ?? [])->flatten()->implode(' '));

        // Clearing the camp calls a raid off.
        $game->refresh();
        $game->update(['raids' => [['camp' => $camp->id, 'city' => $city->id, 'strength' => 99, 'arrives' => $game->turn]]]);
        $camp->update(['camp' => false]);
        $before = $city->fresh()->population;
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertStringNotContainsString('sacked', collect(($game->fresh()->log ?? [])[count($game->fresh()->log) - 1] ?? [])->flatten()->implode(' '));
    }

    public function test_trade_routes_pay_each_turn_and_war_cuts_them(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $from = $player->cities->first();
        $rival = $game->empires->firstWhere('is_ai', true);
        $to = $rival->cities->first();
        // Capitals can start far apart: move the rival city within caravan range.
        $centre = $game->tiles->firstWhere('id', $from->tile_id);
        $near = $game->tiles->first(fn ($t) => $t->distanceTo($centre) === 4 && $t->isLand());
        $to->update(['tile_id' => $near->id]);
        $player->update(['technologies' => ['agriculture', 'writing', 'mining', 'bronze_working', 'currency'], 'gold' => 100, 'explored' => null]);
        $game->adjustAttitude($player->id, $rival->id, 30);
        $game->save();

        $game->load(['empires.cities', 'tiles']);
        $actions = app(Actions::class);
        $p = $game->playerEmpire();
        $plain = $actions->routeOptions($game, $p, $p->cities->first(), $game->tiles)[0]['yield']['gold'];
        $p->cities->first()->buildings = ['silk_road'];
        $this->assertSame($plain + 2, $actions->routeOptions($game, $p, $p->cities->first(), $game->tiles)[0]['yield']['gold'], 'the Silk Road adds 2 gold per route');
        $p->cities->first()->buildings = [];

        $this->actingAs($user)->post(route('games.route', [$game, $from]), ['to' => $to->id])->assertSessionHas('status');
        $this->assertSame($to->id, $from->fresh()->trade_to);
        $this->assertSame(100 - Rules::TRADE_ROUTE_COST, $player->fresh()->gold);
        $this->actingAs($user)->get(route('games.show', ['game' => $game, 'tile' => $from->tile_id]))->assertSee('Trade route')->assertSee('trade-routes', false);

        $rivalGold = $rival->fresh()->gold;
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertSame($to->id, $from->fresh()->trade_to);

        $game->refresh();
        $game->setDiplomacy($player->id, $rival->id, 'war');
        $game->save();
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertNull($from->fresh()->trade_to, 'war cuts the route');
    }

    public function test_first_steps_checklist_ticks_from_game_state(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('First steps')->assertSee('0/8');
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Demographics')->assertSee('Technologies');

        $player->update(['current_tech' => 'agriculture']);
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('1/8');

        $game->update(['turn' => 41]);
        $this->actingAs($user)->get(route('games.show', $game))->assertDontSee('First steps');
    }

    public function test_national_traits_shape_the_start_and_the_economy(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('games.store'), ['empire' => 'Rome', 'rivals' => 2, 'size' => 'normal', 'difficulty' => 'prince', 'trait' => 'militaristic'])->assertRedirect();
        $game = Game::with(['empires.cities', 'tiles'])->latest('id')->firstOrFail();
        $player = $game->playerEmpire();
        $this->assertSame('militaristic', $player->trait);
        $this->assertSame(['warriors' => 2], $player->units);
        $this->assertSame('Seasoned', $player->rankName());
        foreach ($game->empires->where('is_ai', true) as $ai) {
            $this->assertNotNull($ai->trait, 'rivals take a trait from their personality');
        }

        // Spiritual: no anarchy when changing government.
        $player->update(['trait' => 'spiritual', 'technologies' => ['agriculture', 'writing', 'code_of_laws']]);
        $gov = array_key_first(Economy::availableGovernments($player->fresh()));
        $this->actingAs($user)->post(route('games.government', $game), ['government' => $gov]);
        $this->assertFalse($player->fresh()->inAnarchy($game->turn));

        $this->actingAs($user)->get(route('games.show', $game))->assertSee(Rules::TRAITS['spiritual']['blurb']);
    }

    public function test_alliances_need_devotion_and_allies_join_defensive_wars(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        [$friend, $foe] = $game->empires->where('is_ai', true)->values()->all();

        $this->actingAs($user)->post(route('games.alliance', [$game, $friend]))->assertSessionHas('error');

        $game->adjustAttitude($player->id, $friend->id, 60);
        $game->save();
        $this->actingAs($user)->post(route('games.alliance', [$game, $friend]))->assertSessionHas('status');
        $game->refresh();
        $this->assertTrue($game->allied($player->id, $friend->id));
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('🤝 ally');

        // The foe attacks the player: the ally joins in.
        $game->load('empires');
        app(Actions::class)->declareWar($game, $game->empires->firstWhere('id', $foe->id), $game->playerEmpire());
        $game->refresh();
        $this->assertTrue($game->atWar($friend->id, $foe->id), 'the ally declares war on the aggressor');

        // Trust fading below the threshold ends it at the turn.
        $game->adjustAttitude($player->id, $friend->id, -200);
        $game->save();
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertFalse($game->fresh()->allied($player->id, $friend->id));
    }

    public function test_rival_favours_reward_the_player_and_lapse_when_ignored(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $rival = $game->empires->firstWhere('is_ai', true);
        $player->update(['gold' => 200]);
        $game->update(['quests' => [['empire' => $rival->id, 'kind' => 'gold', 'target' => null, 'amount' => 50, 'progress' => 0, 'until' => $game->turn + 5]]]);

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Asks you to send a gift of 50 gold');
        $before = $game->fresh()->attitude($player->id, $rival->id);
        $this->actingAs($user)->post(route('games.gift', [$game, $rival]), ['gold' => 50])->assertSessionHas('status');
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $game->refresh();
        $this->assertSame([], $game->quests);
        $this->assertGreaterThanOrEqual($before + 5 + Quests::REWARD_ATTITUDE - 2, $game->attitude($player->id, $rival->id));

        // An ignored request lapses at its deadline and cools relations.
        $game->update(['quests' => [['empire' => $rival->id, 'kind' => 'gold', 'target' => null, 'amount' => 50, 'progress' => 0, 'until' => $game->turn]]]);
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertSame([], $game->fresh()->quests);
        $this->assertStringContainsString('let', collect($game->fresh()->log)->flatten()->implode(' '));
    }

    public function test_close_rivals_ally_and_their_allies_defend_them(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        [$a, $b] = $game->empires->where('is_ai', true)->values()->all();
        $game->adjustAttitude($a->id, $b->id, 80);
        $game->update(['turn' => 5]);
        $game->save();

        $this->actingAs($user)->post(route('games.end-turn', $game));
        $game->refresh();
        $this->assertTrue($game->allied($a->id, $b->id));
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Their allies will join them: '.$b->name, false);

        $this->actingAs($user)->post(route('games.war', [$game, $a]))->assertSessionHas('status');
        $this->assertTrue($game->fresh()->atWar($player->id, $b->id), "the defender's ally joins");
    }

    public function test_allying_with_every_nation_wins_a_diplomatic_victory(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('0/2 allies');
        foreach ($game->empires->where('is_ai', true) as $ai) {
            $game->adjustAttitude($player->id, $ai->id, 90);
            $game->setAllied($player->id, $ai->id, true);
        }
        $game->save();

        // Too early: allied with everyone, but before the halfway point.
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertSame('active', $game->fresh()->status);
        $game->refresh();
        $game->update(['turn' => intdiv($game->max_turns, 2) + 1]);

        $this->actingAs($user)->post(route('games.end-turn', $game));
        $game->refresh();
        $this->assertSame('won', $game->status);
        $this->assertStringContainsString('Diplomatic victory', $game->events[0]);
        $this->assertSame(['🤝', 'Diplomacy'], $game->victoryKind());
        $this->get(route('hall'))->assertSee('🤝 Diplomacy');
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('I won Mini Civilisation by diplomacy', false);
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Rematch');
        $count = Game::count();
        $this->actingAs($user)->post(route('games.store'), ['empire' => 'Rome', 'size' => 'normal', 'rivals' => 2, 'difficulty' => 'prince', 'length' => 'standard', 'trait' => 'random'])->assertRedirect();
        $this->assertSame($count + 1, Game::count());
        $this->actingAs($user)->get(route('profile'))->assertSee('🤝 Diplomacy × 1');
        $this->assertArrayHasKey('win_diplomacy', $user->fresh()->achievements ?? []);
    }

    public function test_a_pantheon_is_chosen_once_culture_allows(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();

        $this->actingAs($user)->post(route('games.belief', $game), ['belief' => 'love'])->assertSessionHas('error');
        $this->actingAs($user)->get(route('games.show', $game))->assertDontSee('Choose a pantheon.');

        $capital->update(['culture' => Rules::PANTHEON_CULTURE]);
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('Choose a pantheon.');
        $before = Economy::happiness($player->fresh()->load('cities'))['supply'];
        $this->actingAs($user)->post(route('games.belief', $game), ['belief' => 'love'])->assertSessionHas('status');
        $player = $player->fresh()->load('cities');
        $this->assertSame('love', $player->belief);
        $this->assertSame($before + $player->cities->count(), Economy::happiness($player)['supply']);

        $this->actingAs($user)->post(route('games.belief', $game), ['belief' => 'war'])->assertSessionHas('error');
        $this->actingAs($user)->get(route('games.show', $game))->assertDontSee('Choose a pantheon.');
    }

    public function test_game_length_sets_the_turn_limit_and_scales_the_culture_goal(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('games.store'), ['empire' => 'Rome', 'rivals' => 2, 'size' => 'normal', 'difficulty' => 'prince', 'trait' => 'none', 'length' => 'quick'])->assertRedirect();
        $quick = Game::latest('id')->firstOrFail();
        $this->assertSame(80, $quick->max_turns);

        $this->actingAs($user)->post(route('games.store'), ['empire' => 'Rome', 'rivals' => 2, 'size' => 'normal', 'difficulty' => 'prince', 'trait' => 'none', 'length' => 'epic'])->assertRedirect();
        $epic = Game::latest('id')->firstOrFail();
        $this->assertSame(180, $epic->max_turns);
        $this->assertGreaterThan(Rules::cultureGoal($quick), Rules::cultureGoal($epic));
        $this->actingAs($user)->get(route('games.show', $epic))->assertSee('/180');
    }

    public function test_the_briefing_lists_what_the_next_turn_brings(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();
        $capital->update(['current_build' => 'monument', 'production_stored' => Rules::BUILDINGS['monument']['cost'] - 1]);
        $player->update(['current_tech' => 'agriculture', 'research_progress' => Rules::TECHS['agriculture']['cost'] - 1]);

        $this->actingAs($user)->get(route('games.show', $game))
            ->assertSee('When you end the turn')
            ->assertSee($capital->name.' completes Monument')
            ->assertSee('You discover Agriculture');
    }

    public function test_a_devoted_rival_can_propose_an_alliance(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $rival = $game->empires->firstWhere('is_ai', true);
        $game->update(['choice' => ['kind' => 'alliance', 'turn' => $game->turn, 'city' => $player->cities->first()->id, 'rival' => $rival->id]]);

        $this->actingAs($user)->get(route('games.show', $game))->assertSee($rival->name.' proposes an alliance');
        $this->actingAs($user)->post(route('games.choose', $game), ['option' => 'a'])->assertSessionHas('status');
        $this->assertTrue($game->fresh()->allied($player->id, $rival->id));
    }

    public function test_players_can_rename_their_own_cities_only(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $mine = $game->playerEmpire()->cities->first();
        $theirs = $game->empires->firstWhere('is_ai', true)->cities->first();

        $this->actingAs($user)->post(route('games.rename', [$game, $mine]), ['name' => 'Nova Roma'])->assertSessionHas('status');
        $this->assertSame('Nova Roma', $mine->fresh()->name);
        $this->actingAs($user)->post(route('games.rename', [$game, $mine]), ['name' => str_repeat('x', 30)])->assertSessionHas('error');
        $this->actingAs($user)->post(route('games.rename', [$game, $theirs]), ['name' => 'Mine now'])->assertForbidden();
    }

    public function test_the_advisor_warns_when_a_rival_leads_a_wonder_race(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $mine = $game->playerEmpire()->cities->first();
        $rivalCity = $game->empires->firstWhere('is_ai', true)->cities->first();
        $cost = Rules::BUILDINGS['pyramids']['cost'];
        $mine->update(['current_build' => 'pyramids', 'production_stored' => 10]);
        $rivalCity->update(['current_build' => 'pyramids', 'production_stored' => (int) ceil($cost * 0.8)]);

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('through the Pyramids that '.$mine->name.' is building', false);
    }

    public function test_luxuries_and_natural_wonders_inside_borders_add_happiness(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $mine = $game->tiles->where('empire_id', $player->id)->values();
        $mine[0]->update(['resource' => 'gems', 'feature' => null]);
        $mine[1]->update(['resource' => 'gems', 'feature' => null]); // a second of the same kind adds nothing
        $mine[2]->update(['resource' => 'gold', 'feature' => null]);
        foreach ($mine->slice(3) as $t) {
            $t->update(['resource' => null, 'feature' => null]);
        }
        $this->assertSame(2, Economy::luxuries($player, $game->fresh()->tiles));

        $before = Economy::happiness($player)['supply'];
        $player->luxuries = 2;
        $this->assertSame($before + 2, Economy::happiness($player)['supply']);
    }

    public function test_a_rival_tech_swap_offer_can_be_accepted(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $rival = $game->empires->firstWhere('is_ai', true);
        $player->update(['technologies' => ['agriculture']]);
        $rival->update(['technologies' => ['mining']]);
        $game->adjustAttitude($player->id, $rival->id, 70);
        $game->choice = ['kind' => 'techdeal', 'turn' => $game->turn, 'city' => $player->cities->first()->id, 'rival' => $rival->id, 'get' => 'mining', 'give' => 'agriculture'];
        $game->save();

        $this->actingAs($user)->get(route('games.show', $game))->assertSee('offers a trade of knowledge')->assertSee('share Mining in return for Agriculture');
        $this->actingAs($user)->post(route('games.choose', $game), ['option' => 'a'])->assertSessionHas('status');
        $this->assertContains('mining', $player->fresh()->technologies);
        $this->assertContains('agriculture', $rival->fresh()->technologies);
    }

    public function test_a_repeated_end_turn_submit_does_not_play_two_turns(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $turn = $game->turn;
        $this->actingAs($user)->post(route('games.end-turn', $game), ['turn' => $turn]);
        $this->actingAs($user)->post(route('games.end-turn', $game), ['turn' => $turn]);
        $this->assertSame($turn + 1, $game->fresh()->turn);
    }

    public function test_bought_production_does_not_move_onto_the_grand_expedition(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $player->cities->first();
        $player->update(['technologies' => array_keys(Rules::TECHS)]);
        $capital->update(['buildings' => ['library', 'university'], 'current_build' => 'pyramids', 'production_stored' => 300]);

        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'grand_expedition']);
        $capital->refresh();
        $this->assertSame('grand_expedition', $capital->current_build);
        $this->assertSame(0, $capital->production_stored);
    }

    public function test_city_list_build_menu_sets_the_build_and_stays_on_the_list(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $capital = $game->playerEmpire()->cities->first();

        $this->actingAs($user)->get(route('games.show', $game))->assertOk()->assertSee('What '.$capital->name.' builds', false);
        $this->actingAs($user)->post(route('games.build', [$game, $capital]), ['build' => 'warriors', 'from' => 'list'])
            ->assertRedirect(route('games.show', $game))
            ->assertSessionHas('status');
        $this->assertSame('warriors', $capital->fresh()->current_build);
    }

    public function test_policies_fill_with_culture_and_can_be_adopted(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $this->assertFalse($player->canAdoptPolicy());

        // The meter fills from culture each turn.
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertGreaterThan(0, $player->fresh()->policy_points);

        // Not enough culture yet: refused.
        $this->actingAs($user)->post(route('games.policy', $game), ['policy' => 'commerce'])->assertSessionHas('error');
        $this->assertSame([], $player->fresh()->policies ?? []);

        $player->forceFill(['policy_points' => Rules::policyCost(0) + 5])->save();
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('A new policy is ready.');
        $before = Economy::empireEffects($player->fresh())['gold'] ?? 0;
        $this->actingAs($user)->post(route('games.policy', $game), ['policy' => 'commerce'])->assertSessionHas('status');
        $player = $player->fresh();
        $this->assertSame(['commerce'], $player->policies);
        $this->assertSame(5, $player->policy_points);
        $this->assertSame($before + 2, Economy::empireEffects($player)['gold']);
        $this->assertSame(Rules::policyCost(1), $player->nextPolicyCost());

        // No second copy, no unknown keys.
        $player->forceFill(['policy_points' => 10_000])->save();
        $this->actingAs($user)->post(route('games.policy', $game), ['policy' => 'commerce'])->assertSessionHas('error');
        $this->actingAs($user)->post(route('games.policy', $game), ['policy' => 'nonsense'])->assertSessionHas('error');
    }

    public function test_ai_rivals_adopt_policies_that_suit_them(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $rival = $game->empires->firstWhere('is_ai', true);
        $rival->forceFill(['policy_points' => Rules::policyCost(0) - 1])->save();
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $rival = $rival->fresh();
        $this->assertCount(1, $rival->policies ?? []);
        $trait = Rules::personality($rival->name)['trait'];
        $this->assertSame(Rules::POLICY_FOR_PERSONALITY[$trait][0], $rival->policies[0]);
    }

    public function test_army_ranks_earn_promotions_that_change_the_rules(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $game->forceFill(['auto_manage' => false])->save();

        // Green armies have nothing to choose.
        $this->actingAs($user)->post(route('games.promote', $game), ['promotion' => 'bulwark'])->assertSessionHas('error');

        $player->forceFill(['army' => 12, 'units' => ['warriors' => 6], 'veterancy' => 10])->save(); // Veteran: two picks
        $this->assertSame(2, $player->fresh()->promotionsPending());
        $this->actingAs($user)->get(route('games.show', $game))->assertSee('The army earned a promotion.');

        $plainGarrison = $player->fresh()->garrison();
        $plainUpkeep = Economy::upkeep($player->fresh())['army'];
        $this->actingAs($user)->post(route('games.promote', $game), ['promotion' => 'bulwark'])->assertSessionHas('status');
        $this->actingAs($user)->post(route('games.promote', $game), ['promotion' => 'bulwark'])->assertSessionHas('error'); // no duplicates
        $this->actingAs($user)->post(route('games.promote', $game), ['promotion' => 'logistics'])->assertSessionHas('status');
        $this->actingAs($user)->post(route('games.promote', $game), ['promotion' => 'shock'])->assertSessionHas('error'); // none left

        $player = $player->fresh();
        $this->assertSame(['bulwark', 'logistics'], $player->promotions);
        $this->assertGreaterThan($plainGarrison, $player->garrison());
        $this->assertLessThanOrEqual($plainUpkeep, Economy::upkeep($player)['army']);

        // A destroyed army loses its promotions with its experience.
        $player->loseStrength(999);
        $this->assertSame([], $player->promotions);
        $this->assertSame(0, $player->promotionsPending());

        // Rivals choose their own.
        $rival = $game->empires->firstWhere('is_ai', true);
        $rival->forceFill(['veterancy' => 4])->save();
        $this->assertCount(1, app(\App\Game\AiPlayer::class)->choosePromotions($rival));
        $this->assertSame(0, $rival->promotionsPending());
    }

    public function test_villages_can_be_courted_become_patrons_and_be_annexed(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->assertGreaterThanOrEqual(1, $game->tiles->filter(fn ($t) => $t->village)->count());

        $player = $game->playerEmpire();
        $capital = $game->tiles->firstWhere('id', $player->cities->first()->tile_id);
        // A village two tiles from the capital, visible to the player.
        $t = $game->tiles->first(fn ($t) => $t->distanceTo($capital) === 2 && $t->canSettle() && ! $t->city_id);
        $t->forceFill(['village' => ['kind' => 'traders', 'name' => 'Testvale', 'favor' => []], 'empire_id' => null, 'city_id' => null])->save();
        $player->forceFill(['gold' => 500, 'explored' => null])->save();

        $this->actingAs($user)->get(route('games.show', [$game, 'tile' => $t->id]))->assertOk();
        $this->actingAs($user)->post(route('games.village.annex', $game), ['tile' => $t->id])->assertSessionHas('error');
        $this->actingAs($user)->post(route('games.village.gift', $game), ['tile' => $t->id])->assertSessionHas('status');
        $t->refresh();
        $this->assertSame(Rules::VILLAGE_GIFT_FAVOR, \App\Game\Villages::favor($t, $player));
        $this->assertSame($player->id, \App\Game\Villages::patronId($t));
        $this->assertSame(500 - Rules::VILLAGE_GIFT_GOLD, $player->fresh()->gold);

        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($user)->post(route('games.village.gift', $game), ['tile' => $t->id]);
        }
        $r = $this->actingAs($user)->post(route('games.village.annex', $game), ['tile' => $t->id]); $r->assertSessionHas('status');
        $t->refresh();
        $this->assertNull($t->village);
        $this->assertSame('Testvale', \App\Models\City::where('tile_id', $t->id)->value('name'));
        $this->assertSame($player->id, $t->empire_id);
    }

    public function test_village_requests_reward_the_first_to_deliver(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $player = $game->playerEmpire();
        $capital = $game->tiles->firstWhere('id', $player->cities->first()->tile_id);
        $t = $game->tiles->first(fn ($t) => $t->distanceTo($capital) === 3 && $t->canSettle() && ! $t->city_id && ! $t->camp);
        $camp = $game->tiles->first(fn ($c) => $c->distanceTo($capital) === 2 && $c->canSettle() && ! $c->city_id && $c->id !== $t->id);
        $camp->forceFill(['camp' => true, 'empire_id' => null])->save();
        $t->forceFill(['village' => ['kind' => 'scholars', 'name' => 'Questford', 'favor' => [], 'quest' => ['kind' => 'camp', 'target' => $camp->id, 'until' => 99]]])->save();
        $player->forceFill(['army' => 10, 'units' => ['warriors' => 5], 'explored' => null])->save();

        $this->actingAs($user)->get(route('games.show', [$game, 'tile' => $t->id]))->assertSee('Request:');
        $this->actingAs($user)->post(route('games.clear-camp', $game), ['tile' => $camp->id])->assertSessionHas('status');
        $t->refresh();
        $this->assertSame(Rules::VILLAGE_QUEST_FAVOR, \App\Game\Villages::favor($t, $player));
        $this->assertArrayNotHasKey('quest', $t->village);

        // An army request is met at the end of the turn by whoever qualifies.
        $t->forceFill(['village' => ['quest' => ['kind' => 'army', 'target' => 1, 'until' => 99]] + $t->village])->save();
        $this->actingAs($user)->post(route('games.end-turn', $game));
        $this->assertArrayNotHasKey('quest', $t->fresh()->village ?? []);
    }

    public function test_home_offers_to_continue_and_games_are_grouped(): void
    {
        $user = User::factory()->create();
        $game = $this->startGame($user);
        $this->actingAs($user)->get(route('home'))->assertSee('Continue '.$game->name)->assertSee(route('games.show', $game));
        $this->actingAs($user)->get(route('games.index'))->assertSee('In progress')->assertDontSee('Finished');

        $game->forceFill(['status' => 'won'])->save();
        $this->actingAs($user)->get(route('home'))->assertDontSee('Continue ')->assertSee('Go to my games');
        $this->actingAs($user)->get(route('games.index'))->assertSee('Finished')->assertDontSee('In progress');
    }
}
