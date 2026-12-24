<?php

namespace App\Game;

use App\Models\City;
use App\Models\Empire;
use App\Models\Game;
use App\Models\Tile;

/**
 * Static game data: terrain, resources, buildings, technologies, and the
 * yield formula that ties them together. No state lives here.
 */
final class Rules
{
    public const MAP_WIDTH = 20;

    public const MAP_HEIGHT = 14;

    public const MAX_TURNS = 120;

    /** Game lengths offered at the start. */
    public const LENGTHS = [
        'quick' => ['name' => 'Quick', 'turns' => 80],
        'standard' => ['name' => 'Standard', 'turns' => 120],
        'epic' => ['name' => 'Epic', 'turns' => 180],
    ];

    /** Map sizes: width, height, rivals allowed. */
    public const MAP_SIZES = [
        'small' => ['name' => 'Small', 'width' => 20, 'height' => 13, 'max_rivals' => 2],
        'normal' => ['name' => 'Normal', 'width' => 30, 'height' => 20, 'max_rivals' => 4],
        'large' => ['name' => 'Large', 'width' => 40, 'height' => 26, 'max_rivals' => 6],
        'huge' => ['name' => 'Huge', 'width' => 52, 'height' => 34, 'max_rivals' => 8],
        'giant' => ['name' => 'Giant world', 'width' => 72, 'height' => 46, 'max_rivals' => 10],
        'colossal' => ['name' => 'Colossal world', 'width' => 90, 'height' => 58, 'max_rivals' => 12],
        'titan' => ['name' => 'Titan world', 'width' => 110, 'height' => 70, 'max_rivals' => 15],
    ];

    /** River bonus on land tiles; deserts by a river become flood plains. */
    public const RIVER_BONUS = ['food' => 1, 'gold' => 1];

    public const FLOOD_PLAIN_FOOD = 2;

    /** Difficulty: multipliers applied to AI production and science. */
    public const DIFFICULTIES = [
        'settler' => ['name' => 'Settler', 'ai' => 0.75, 'player_happy' => 3, 'player_gold' => 1.25, 'blurb' => 'Rivals are slow; you get +3 happiness and +25% gold.'],
        'prince' => ['name' => 'Prince', 'ai' => 1.0, 'player_happy' => 1, 'player_gold' => 1.0, 'blurb' => 'Nearly even footing (+1 happiness).'],
        'king' => ['name' => 'King', 'ai' => 1.25, 'player_happy' => 0, 'player_gold' => 1.0, 'blurb' => 'Rivals build and research faster.'],
        'emperor' => ['name' => 'Emperor', 'ai' => 1.5, 'player_happy' => -1, 'player_gold' => 1.0, 'blurb' => 'Rivals are formidable; you get −1 happiness.'],
        'deity' => ['name' => 'Deity', 'ai' => 1.8, 'player_happy' => -2, 'player_gold' => 0.9, 'blurb' => 'For legends: rivals far ahead, −2 happiness and −10% gold.'],
    ];

    public const DOMINATION_SHARE = 0.55;

    /** Total culture for a cultural victory on a normal map; scales with area. */
    public const CULTURE_VICTORY = 5000;

    public static function cultureGoal(Game $game): int
    {
        $normal = self::MAP_SIZES['normal']['width'] * self::MAP_SIZES['normal']['height'];

        // Larger maps need more; shorter games need less, longer ones more.
        $length = ($game->max_turns ?: self::MAX_TURNS) / self::MAX_TURNS;

        return (int) round(self::CULTURE_VICTORY * max(1, ($game->width * $game->height) / $normal) * $length / 100) * 100;
    }

    /** How many cities a rival aims for, by map area. */
    public static function aiCityCap(Game $game): int
    {
        return max(6, intdiv($game->width * $game->height, 70));
    }

    /** Turns a peace treaty must hold before war can be declared again. */
    public const PEACE_MIN_TURNS = 10;

    /** Happiness lost per empire you are at war with. */
    public const WAR_WEARINESS = 2;

    /** Golden age: earned by sustained happiness, lasts a few turns. */
    public const GOLDEN_POINTS_NEEDED = 60;

    public const GOLDEN_AGE_TURNS = 8;

    public const GOLDEN_AGE_BONUS = 0.25; // production and gold

    /** Eras by number of techs known, for flavour and a score multiplier on wonders. */
    public const ERAS = [
        0 => 'Ancient Era',
        5 => 'Classical Era',
        11 => 'Medieval Era',
        18 => 'Renaissance',
        24 => 'Age of Discovery',
    ];

    /** Cultural pressure: a tile flips when a nearby foreign city has this many times the culture of its current city. */
    public const PRESSURE_RATIO = 2.5;

    public const PRESSURE_RANGE = 2;

    public static function era(int $techs): string
    {
        $era = 'Ancient Era';
        foreach (self::ERAS as $min => $name) {
            if ($techs >= $min) {
                $era = $name;
            }
        }

        return $era;
    }

    /** Gold per turn from each peaceful neighbour you share a border with (needs Currency). */
    public const TRADE_GOLD_PER_PARTNER = 3;

    /** Chance per empire per turn of a random event, in percent. */
    public const EVENT_CHANCE = 7;

    /** Army needed to clear a barbarian camp, and what it costs. */
    public const CAMP_CLEAR_ARMY = 4;

    public const CAMP_CLEAR_LOSS = 2;

    /** Barbarian war bands: earliest turn, chance per camp per turn (%), reach, and strength growth. */
    public const RAID_FROM_TURN = 8;

    public const RAID_CHANCE = 8;

    public const RAID_REACH = 6;

    public static function raidStrength(int $turn): int
    {
        return 6 + intdiv($turn, 5);
    }

    /** City focus options: weights for choosing worked tiles. */
    public const FOCUS = [
        'balanced' => ['name' => 'Balanced', 'food' => 2, 'prod' => 1.5, 'gold' => 1, 'science' => 1],
        'food' => ['name' => 'Growth', 'food' => 4, 'prod' => 1, 'gold' => 0.5, 'science' => 0.5],
        'prod' => ['name' => 'Production', 'food' => 1.2, 'prod' => 4, 'gold' => 0.5, 'science' => 0.5],
        'gold' => ['name' => 'Gold', 'food' => 1.2, 'prod' => 1, 'gold' => 4, 'science' => 1],
        'science' => ['name' => 'Science', 'food' => 1.2, 'prod' => 1, 'gold' => 1, 'science' => 4],
    ];

    public const MIN_CITY_DISTANCE = 3;

    public const SETTLER_COST = 50;

    /** Gold per remaining hammer when rush-buying. */
    public const BUY_RATE = 3;

    public const TERRAIN = [
        'ocean' => ['name' => 'Ocean', 'food' => 1, 'prod' => 0, 'gold' => 1, 'land' => false, 'settle' => false, 'color' => '#1e3a8a'],
        'grassland' => ['name' => 'Grassland', 'food' => 2, 'prod' => 0, 'gold' => 0, 'land' => true, 'settle' => true, 'color' => '#4d7c0f'],
        'plains' => ['name' => 'Plains', 'food' => 1, 'prod' => 1, 'gold' => 0, 'land' => true, 'settle' => true, 'color' => '#a16207'],
        'forest' => ['name' => 'Forest', 'food' => 1, 'prod' => 2, 'gold' => 0, 'land' => true, 'settle' => true, 'color' => '#14532d'],
        'hills' => ['name' => 'Hills', 'food' => 0, 'prod' => 2, 'gold' => 0, 'land' => true, 'settle' => true, 'color' => '#78716c'],
        'desert' => ['name' => 'Desert', 'food' => 0, 'prod' => 0, 'gold' => 1, 'land' => true, 'settle' => true, 'color' => '#d6b370'],
        'mountain' => ['name' => 'Mountain', 'food' => 0, 'prod' => 0, 'gold' => 0, 'land' => true, 'settle' => false, 'color' => '#44403c'],
    ];

    public const RESOURCES = [
        'wheat' => ['name' => 'Wheat', 'icon' => '🌾', 'food' => 2, 'prod' => 0, 'gold' => 0, 'science' => 0],
        'cattle' => ['name' => 'Cattle', 'icon' => '🐄', 'food' => 1, 'prod' => 1, 'gold' => 0, 'science' => 0],
        'horses' => ['name' => 'Horses', 'icon' => '🐎', 'food' => 0, 'prod' => 1, 'gold' => 1, 'science' => 0],
        'iron' => ['name' => 'Iron', 'icon' => '⛏️', 'food' => 0, 'prod' => 2, 'gold' => 0, 'science' => 0],
        'gold' => ['name' => 'Gold', 'icon' => '💰', 'food' => 0, 'prod' => 0, 'gold' => 3, 'science' => 0],
        'gems' => ['name' => 'Gems', 'icon' => '💎', 'food' => 0, 'prod' => 0, 'gold' => 2, 'science' => 1],
        'fish' => ['name' => 'Fish', 'icon' => '🐟', 'food' => 2, 'prod' => 0, 'gold' => 0, 'science' => 0],
    ];

    /**
     * Buildings. `effects` apply to the city that owns them; wonders also
     * carry `empire_effects` applied to every city of the owning empire.
     * Each wonder can be built once per game.
     */
    public const BUILDINGS = [
        'monument' => ['name' => 'Monument', 'icon' => '🗿', 'cost' => 30, 'tech' => null, 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => ['culture' => 2, 'happy' => 1], 'blurb' => 'Expands borders faster, +1 happiness.'],
        'granary' => ['name' => 'Granary', 'icon' => '🌾', 'cost' => 40, 'tech' => 'agriculture', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => ['food' => 2], 'blurb' => 'Faster growth.'],
        'workshop' => ['name' => 'Workshop', 'icon' => '⚒️', 'cost' => 60, 'tech' => 'mining', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => ['prod' => 2], 'blurb' => 'More production.'],
        'library' => ['name' => 'Library', 'icon' => '📚', 'cost' => 60, 'tech' => 'writing', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => ['science' => 3], 'blurb' => 'Research faster.'],
        'market' => ['name' => 'Market', 'icon' => '🏪', 'cost' => 60, 'tech' => 'currency', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => ['gold' => 3], 'blurb' => 'Earn gold.'],
        'aqueduct' => ['name' => 'Aqueduct', 'icon' => '🚰', 'cost' => 80, 'tech' => 'mathematics', 'requires' => null, 'wonder' => false, 'score' => 3,
            'effects' => ['food' => 3], 'blurb' => 'Large cities.'],
        'temple' => ['name' => 'Temple', 'icon' => '⛩️', 'cost' => 70, 'tech' => 'philosophy', 'requires' => 'monument', 'wonder' => false, 'score' => 3,
            'effects' => ['culture' => 3, 'science' => 1, 'happy' => 2], 'blurb' => 'Culture, +2 happiness, a little science.'],
        'university' => ['name' => 'University', 'icon' => '🎓', 'cost' => 120, 'tech' => 'education', 'requires' => 'library', 'wonder' => false, 'score' => 4,
            'effects' => ['science' => 5], 'blurb' => 'Much faster research.'],
        'walls' => ['name' => 'Walls', 'icon' => '🧱', 'cost' => 50, 'tech' => 'masonry', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => [], 'defense' => 6, 'blurb' => '+6 defence against attack.'],
        'farms' => ['name' => 'Farms', 'icon' => '🚜', 'cost' => 45, 'tech' => 'agriculture', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => [], 'terrain_bonus' => ['grassland' => ['food' => 1], 'plains' => ['food' => 1]], 'blurb' => '+1 food on this city\'s grassland and plains.'],
        'lumber_mill' => ['name' => 'Lumber Mill', 'icon' => '🪵', 'cost' => 55, 'tech' => 'bronze_working', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => [], 'terrain_bonus' => ['forest' => ['prod' => 1]], 'blurb' => '+1 production on this city\'s forests.'],
        'mine' => ['name' => 'Mine', 'icon' => '⛏', 'cost' => 55, 'tech' => 'mining', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => [], 'terrain_bonus' => ['hills' => ['prod' => 1, 'gold' => 1], 'mountain' => ['gold' => 1]], 'blurb' => '+1 production and +1 gold on this city\'s hills.'],
        'harbor' => ['name' => 'Harbor', 'icon' => '⚓', 'cost' => 70, 'tech' => 'sailing', 'requires' => null, 'wonder' => false, 'score' => 2,
            'effects' => [], 'terrain_bonus' => ['ocean' => ['food' => 1, 'gold' => 1]], 'blurb' => '+1 food and +1 gold on this city\'s sea tiles.'],
        'colosseum' => ['name' => 'Colosseum', 'icon' => '🏟️', 'cost' => 90, 'tech' => 'construction', 'requires' => null, 'wonder' => false, 'score' => 3,
            'effects' => ['happy' => 3], 'blurb' => '+3 happiness.'],
        'courthouse' => ['name' => 'Courthouse', 'icon' => '⚖️', 'cost' => 90, 'tech' => 'code_of_laws', 'requires' => null, 'wonder' => false, 'score' => 3,
            'effects' => ['happy' => 2, 'gold' => 2], 'blurb' => '+2 happiness, +2 gold.'],
        'castle' => ['name' => 'Castle', 'icon' => '🏰', 'cost' => 110, 'tech' => 'feudalism', 'requires' => 'walls', 'wonder' => false, 'score' => 3,
            'effects' => ['culture' => 2], 'defense' => 6, 'blurb' => '+6 defence, +2 culture.'],
        'cathedral' => ['name' => 'Cathedral', 'icon' => '⛪', 'cost' => 130, 'tech' => 'theology', 'requires' => 'temple', 'wonder' => false, 'score' => 4,
            'effects' => ['culture' => 4, 'happy' => 2], 'blurb' => '+4 culture, +2 happiness.'],
        'lighthouse' => ['name' => 'Lighthouse', 'icon' => '🗼', 'cost' => 80, 'tech' => 'navigation', 'requires' => 'harbor', 'wonder' => false, 'score' => 2,
            'effects' => [], 'terrain_bonus' => ['ocean' => ['prod' => 1]], 'blurb' => '+1 production on this city\'s sea tiles.'],
        'printing_press' => ['name' => 'Printing Press', 'icon' => '📰', 'cost' => 140, 'tech' => 'printing', 'requires' => 'library', 'wonder' => false, 'score' => 4,
            'effects' => ['science' => 4, 'culture' => 2], 'blurb' => '+4 science, +2 culture.'],
        'guild_hall' => ['name' => 'Guild Hall', 'icon' => '🏛️', 'cost' => 160, 'tech' => 'economics', 'requires' => 'market', 'wonder' => false, 'score' => 4,
            'effects' => ['gold' => 6, 'happy' => 1], 'blurb' => '+6 gold, +1 happiness.'],
        'bank' => ['name' => 'Bank', 'icon' => '🏦', 'cost' => 120, 'tech' => 'banking', 'requires' => 'market', 'wonder' => false, 'score' => 4,
            'effects' => ['gold' => 5], 'blurb' => 'A great deal of gold.'],

        'pyramids' => ['name' => 'Pyramids', 'icon' => '🔺', 'cost' => 200, 'tech' => 'masonry', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 3], 'empire_effects' => ['prod' => 2], 'blurb' => 'Wonder: +2 production in every city.'],
        'hanging_gardens' => ['name' => 'Hanging Gardens', 'icon' => '🌿', 'cost' => 220, 'tech' => 'mathematics', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 3], 'empire_effects' => ['food' => 2, 'happy' => 1], 'blurb' => 'Wonder: +2 food and +1 happiness in every city.'],
        'great_library' => ['name' => 'Great Library', 'icon' => '📜', 'cost' => 220, 'tech' => 'philosophy', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 3], 'empire_effects' => ['science' => 3], 'blurb' => 'Wonder: +3 science in every city.'],
        'stonehenge' => ['name' => 'Stonehenge', 'icon' => '🪨', 'cost' => 150, 'tech' => null, 'requires' => null, 'wonder' => true, 'score' => 20,
            'effects' => ['culture' => 6], 'empire_effects' => ['culture' => 1], 'blurb' => 'Wonder: +6 culture here, +1 culture in every city.'],
        'oracle' => ['name' => 'Oracle', 'icon' => '🔮', 'cost' => 180, 'tech' => 'philosophy', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 3, 'science' => 3], 'empire_effects' => ['happy' => 1], 'blurb' => 'Wonder: +1 happiness in every city, +3 science here.'],
        'silk_road' => ['name' => 'Silk Road', 'icon' => '🐫', 'cost' => 190, 'tech' => 'currency', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 2, 'gold' => 2], 'empire_effects' => ['route_gold' => 2], 'blurb' => 'Wonder: +2 gold on every one of your trade routes.'],
        'temple_of_artemis' => ['name' => 'Temple of Artemis', 'icon' => '🏹', 'cost' => 210, 'tech' => 'philosophy', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 3], 'empire_effects' => ['happy' => 1], 'blurb' => 'Wonder: +1 happiness in every city.'],
        'art_of_war' => ['name' => 'Art of War', 'icon' => '📜', 'cost' => 240, 'tech' => 'feudalism', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 2], 'empire_effects' => ['drill' => 1], 'blurb' => 'Wonder: your army gains experience every other turn, even in peace.'],
        'great_wall' => ['name' => 'Great Wall', 'icon' => '🏯', 'cost' => 200, 'tech' => 'construction', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 3], 'empire_effects' => ['defense' => 4], 'blurb' => 'Wonder: +4 defence in every city.'],
        'notre_dame' => ['name' => 'Notre Dame', 'icon' => '🕍', 'cost' => 280, 'tech' => 'theology', 'requires' => null, 'wonder' => true, 'score' => 30,
            'effects' => ['culture' => 5], 'empire_effects' => ['happy' => 2], 'blurb' => 'Wonder: +2 happiness in every city.'],
        'machu_picchu' => ['name' => 'Machu Picchu', 'icon' => '⛰️', 'cost' => 260, 'tech' => 'feudalism', 'requires' => null, 'wonder' => true, 'score' => 30,
            'effects' => ['culture' => 4], 'empire_effects' => ['gold' => 3], 'blurb' => 'Wonder: +3 gold in every city.'],
        'grand_expedition' => ['name' => 'Grand Expedition', 'icon' => '⛵', 'cost' => 1200, 'tech' => 'exploration', 'requires' => 'university', 'wonder' => true, 'score' => 60,
            'effects' => [], 'blurb' => 'Science victory: the first empire to launch it wins. Needs a University in the city. Cannot be bought or hurried.'],
        'angkor_wat' => ['name' => 'Angkor Wat', 'icon' => '🛕', 'cost' => 300, 'tech' => 'printing', 'requires' => null, 'wonder' => true, 'score' => 30,
            'effects' => ['culture' => 6], 'empire_effects' => ['culture' => 1], 'blurb' => 'Wonder: +6 culture here, +1 culture in every city.'],
        'colossus' => ['name' => 'Colossus', 'icon' => '🗽', 'cost' => 180, 'tech' => 'currency', 'requires' => null, 'wonder' => true, 'score' => 25,
            'effects' => ['culture' => 3], 'empire_effects' => ['gold' => 3], 'blurb' => 'Wonder: +3 gold in every city.'],
    ];

    /**
     * Military units. Completed units add `strength` to the empire's army,
     * an abstract pool used to attack and defend cities.
     */
    public const UNITS = [
        'warriors' => ['name' => 'Warriors', 'cost' => 30, 'tech' => null, 'strength' => 2, 'blurb' => '+2 army strength.'],
        'horsemen' => ['name' => 'Horsemen', 'cost' => 45, 'tech' => 'horseback_riding', 'strength' => 3, 'blurb' => '+3 army strength.'],
        'swordsmen' => ['name' => 'Swordsmen', 'cost' => 50, 'tech' => 'bronze_working', 'strength' => 4, 'blurb' => '+4 army strength.'],
        'catapults' => ['name' => 'Catapults', 'cost' => 80, 'tech' => 'engineering', 'strength' => 7, 'blurb' => '+7 army strength.'],
        'knights' => ['name' => 'Knights', 'cost' => 95, 'tech' => 'chivalry', 'strength' => 10, 'blurb' => '+10 army strength.'],
        'musketeers' => ['name' => 'Musketeers', 'cost' => 120, 'tech' => 'gunpowder', 'strength' => 14, 'blurb' => '+14 army strength.'],
    ];

    /** Happiness every empire gets for free, and extra per city. */
    public const BASE_HAPPINESS = 4;

    public const CITY_HAPPINESS = 2;

    /** Citizens per city who are content without any help. */
    public const FREE_CITIZENS = 2;

    /** Non-wonder buildings supported per gold of upkeep. */
    public const BUILDINGS_PER_GOLD = 2;

    /** Army strength supported per gold of upkeep. */
    public const ARMY_PER_GOLD = 4;

    /** Non-building things a city can produce. */
    public const PROJECTS = [
        'settlers' => ['name' => 'Settlers', 'cost' => self::SETTLER_COST, 'blurb' => 'Found a new city. Costs 1 population when complete; city must be size 2+.'],
        'wealth' => ['name' => 'Wealth', 'cost' => null, 'blurb' => 'Convert production into gold each turn.'],
    ];

    /** Technologies. `bonus` is a terrain yield bonus: [terrain => [yield => amount]]. */
    public const TECHS = [
        'agriculture' => ['name' => 'Agriculture', 'cost' => 20, 'requires' => [], 'bonus' => [], 'unlocks' => 'Granary'],
        'mining' => ['name' => 'Mining', 'cost' => 25, 'requires' => [], 'bonus' => [], 'unlocks' => 'Workshop'],
        'irrigation' => ['name' => 'Irrigation', 'cost' => 60, 'requires' => ['agriculture'], 'bonus' => ['grassland' => ['food' => 1]], 'unlocks' => '+1 food on grassland'],
        'writing' => ['name' => 'Writing', 'cost' => 45, 'requires' => ['agriculture'], 'bonus' => [], 'unlocks' => 'Library'],
        'bronze_working' => ['name' => 'Bronze Working', 'cost' => 45, 'requires' => ['mining'], 'bonus' => ['forest' => ['prod' => 1]], 'unlocks' => '+1 production in forests'],
        'masonry' => ['name' => 'Masonry', 'cost' => 50, 'requires' => ['mining'], 'bonus' => [], 'unlocks' => 'Pyramids'],
        'currency' => ['name' => 'Currency', 'cost' => 80, 'requires' => ['writing', 'bronze_working'], 'bonus' => [], 'unlocks' => 'Market, Colossus'],
        'mathematics' => ['name' => 'Mathematics', 'cost' => 90, 'requires' => ['writing', 'masonry'], 'bonus' => [], 'unlocks' => 'Aqueduct, Hanging Gardens'],
        'philosophy' => ['name' => 'Philosophy', 'cost' => 100, 'requires' => ['writing'], 'bonus' => [], 'unlocks' => 'Temple, Great Library'],
        'engineering' => ['name' => 'Engineering', 'cost' => 120, 'requires' => ['mathematics'], 'bonus' => ['hills' => ['prod' => 1]], 'unlocks' => '+1 production on hills'],
        'sailing' => ['name' => 'Sailing', 'cost' => 70, 'requires' => ['agriculture'], 'bonus' => ['ocean' => ['food' => 1]], 'unlocks' => '+1 food at sea'],
        'construction' => ['name' => 'Construction', 'cost' => 95, 'requires' => ['masonry', 'bronze_working'], 'bonus' => [], 'unlocks' => 'Colosseum, Great Wall'],
        'code_of_laws' => ['name' => 'Code of Laws', 'cost' => 85, 'requires' => ['writing'], 'bonus' => [], 'unlocks' => 'Courthouse'],
        'horseback_riding' => ['name' => 'Horseback Riding', 'cost' => 60, 'requires' => ['agriculture'], 'bonus' => ['plains' => ['food' => 1]], 'unlocks' => 'Horsemen, +1 food on plains'],
        'astronomy' => ['name' => 'Astronomy', 'cost' => 130, 'requires' => ['mathematics', 'sailing'], 'bonus' => ['ocean' => ['gold' => 1]], 'unlocks' => '+1 gold at sea'],
        'education' => ['name' => 'Education', 'cost' => 160, 'requires' => ['philosophy', 'mathematics'], 'bonus' => [], 'unlocks' => 'University'],
        'banking' => ['name' => 'Banking', 'cost' => 180, 'requires' => ['currency', 'education'], 'bonus' => [], 'unlocks' => 'Bank'],
        'feudalism' => ['name' => 'Feudalism', 'cost' => 170, 'requires' => ['code_of_laws', 'construction'], 'bonus' => [], 'unlocks' => 'Castle, Machu Picchu'],
        'theology' => ['name' => 'Theology', 'cost' => 180, 'requires' => ['philosophy', 'code_of_laws'], 'bonus' => [], 'unlocks' => 'Cathedral, Notre Dame'],
        'navigation' => ['name' => 'Navigation', 'cost' => 170, 'requires' => ['astronomy'], 'bonus' => ['ocean' => ['prod' => 1]], 'unlocks' => 'Lighthouse, +1 production at sea'],
        'chivalry' => ['name' => 'Chivalry', 'cost' => 210, 'requires' => ['feudalism', 'horseback_riding'], 'bonus' => [], 'unlocks' => 'Knights'],
        'printing' => ['name' => 'Printing', 'cost' => 240, 'requires' => ['education'], 'bonus' => [], 'unlocks' => 'Printing Press, Angkor Wat'],
        'gunpowder' => ['name' => 'Gunpowder', 'cost' => 270, 'requires' => ['chivalry', 'engineering'], 'bonus' => [], 'unlocks' => 'Musketeers'],
        'economics' => ['name' => 'Economics', 'cost' => 280, 'requires' => ['banking', 'printing'], 'bonus' => ['grassland' => ['gold' => 1]], 'unlocks' => 'Guild Hall, +1 gold on grassland'],
        'exploration' => ['name' => 'Exploration', 'cost' => 360, 'requires' => ['navigation', 'economics'], 'bonus' => [], 'unlocks' => 'Grand Expedition (science victory)'],
    ];

    public const EMPIRE_NAMES = ['Rome', 'Egypt', 'Babylon', 'Carthage', 'Persia', 'Athens', 'Maurya', 'Han',
        'Aztecs', 'Inca', 'Maya', 'Mali', 'Norse', 'Mongols', 'Japan', 'Khmer', 'Celts', 'Zulu', 'Byzantium', 'Ottomans'];

    /** Most rivals any map allows. */
    public const MAX_RIVALS = 15;

    /**
     * AI personalities by empire name. aggression scales the superiority a
     * rival wants before attacking (lower = bolder); expansion adds cities;
     * wonder_pop is the city size at which it starts wonders.
     */
    public const PERSONALITIES = [
        'Rome' => ['trait' => 'Conqueror', 'aggression' => 1.4, 'expansion' => 1, 'wonder_pop' => 6, 'army' => 4, 'blurb' => 'Builds a large army and strikes weak neighbours.'],
        'Egypt' => ['trait' => 'Builder', 'aggression' => 2.4, 'expansion' => 0, 'wonder_pop' => 3, 'army' => -1, 'blurb' => 'Races for wonders; slow to anger.'],
        'Babylon' => ['trait' => 'Scholar', 'aggression' => 2.2, 'expansion' => 0, 'wonder_pop' => 4, 'army' => 0, 'blurb' => 'Researches quickly and prefers peace.'],
        'Carthage' => ['trait' => 'Merchant', 'aggression' => 2.6, 'expansion' => 1, 'wonder_pop' => 5, 'army' => 0, 'blurb' => 'Values trade partners; rarely declares war.'],
        'Persia' => ['trait' => 'Expansionist', 'aggression' => 1.7, 'expansion' => 3, 'wonder_pop' => 5, 'army' => 2, 'blurb' => 'Settles everywhere it can.'],
        'Athens' => ['trait' => 'Cultured', 'aggression' => 2.3, 'expansion' => 0, 'wonder_pop' => 4, 'army' => 0, 'blurb' => 'Pursues culture and its border pressure.'],
        'Maurya' => ['trait' => 'Peaceful', 'aggression' => 3.0, 'expansion' => 1, 'wonder_pop' => 4, 'army' => -2, 'blurb' => 'Avoids war unless provoked.'],
        'Han' => ['trait' => 'Balanced', 'aggression' => 1.9, 'expansion' => 1, 'wonder_pop' => 4, 'army' => 1, 'blurb' => 'A little of everything.'],
        'Aztecs' => ['trait' => 'Conqueror', 'aggression' => 1.3, 'expansion' => 1, 'wonder_pop' => 5, 'army' => 3, 'blurb' => 'Fierce and hungry for captives; attacks early.'],
        'Inca' => ['trait' => 'Builder', 'aggression' => 2.3, 'expansion' => 1, 'wonder_pop' => 4, 'army' => 0, 'blurb' => 'Terraces the hills and raises great works.'],
        'Maya' => ['trait' => 'Scholar', 'aggression' => 2.1, 'expansion' => 1, 'wonder_pop' => 4, 'army' => 0, 'blurb' => 'Star-gazers who chase knowledge.'],
        'Mali' => ['trait' => 'Merchant', 'aggression' => 2.7, 'expansion' => 1, 'wonder_pop' => 5, 'army' => -1, 'blurb' => 'Rich in gold and fond of trade.'],
        'Norse' => ['trait' => 'Conqueror', 'aggression' => 1.5, 'expansion' => 2, 'wonder_pop' => 6, 'army' => 3, 'blurb' => 'Raiders who settle wherever they land.'],
        'Mongols' => ['trait' => 'Conqueror', 'aggression' => 1.2, 'expansion' => 2, 'wonder_pop' => 7, 'army' => 4, 'blurb' => 'Riders who sweep over the weak.'],
        'Japan' => ['trait' => 'Balanced', 'aggression' => 1.8, 'expansion' => 0, 'wonder_pop' => 4, 'army' => 2, 'blurb' => 'Disciplined; strong in war and craft.'],
        'Khmer' => ['trait' => 'Builder', 'aggression' => 2.5, 'expansion' => 1, 'wonder_pop' => 3, 'army' => -1, 'blurb' => 'Temple builders of vast cities.'],
        'Celts' => ['trait' => 'Cultured', 'aggression' => 2.0, 'expansion' => 2, 'wonder_pop' => 5, 'army' => 1, 'blurb' => 'Bards and warriors spread across the land.'],
        'Zulu' => ['trait' => 'Conqueror', 'aggression' => 1.4, 'expansion' => 1, 'wonder_pop' => 6, 'army' => 3, 'blurb' => 'Drilled regiments that strike hard.'],
        'Byzantium' => ['trait' => 'Cultured', 'aggression' => 2.2, 'expansion' => 0, 'wonder_pop' => 4, 'army' => 1, 'blurb' => 'A gilded court with long memories.'],
        'Ottomans' => ['trait' => 'Expansionist', 'aggression' => 1.8, 'expansion' => 2, 'wonder_pop' => 5, 'army' => 2, 'blurb' => 'Grows by the sword and the settler.'],
    ];

    public static function personality(string $name): array
    {
        return self::PERSONALITIES[$name] ?? ['trait' => 'Balanced', 'aggression' => 1.9, 'expansion' => 1, 'wonder_pop' => 4, 'army' => 0, 'blurb' => 'A little of everything.'];
    }

    /** Attitude thresholds and labels. */
    public static function attitudeLabel(int $a): string
    {
        return match (true) {
            $a <= -40 => 'Hostile',
            $a < -10 => 'Wary',
            $a <= 15 => 'Neutral',
            $a <= 45 => 'Friendly',
            default => 'Devoted',
        };
    }

    /** Natural wonders: unique tiles with rich yields and culture. */
    public const NATURAL_WONDERS = [
        'great_falls' => ['name' => 'Great Falls', 'glyph' => '💧', 'food' => 2, 'prod' => 0, 'gold' => 2, 'science' => 0, 'culture' => 3, 'on' => ['hills', 'grassland'], 'color' => '#38bdf8'],
        'sacred_grove' => ['name' => 'Sacred Grove', 'glyph' => '🌳', 'food' => 2, 'prod' => 1, 'gold' => 0, 'science' => 1, 'culture' => 3, 'on' => ['forest', 'grassland'], 'color' => '#4ade80'],
        'crystal_caves' => ['name' => 'Crystal Caves', 'glyph' => '✨', 'food' => 0, 'prod' => 2, 'gold' => 3, 'science' => 1, 'culture' => 2, 'on' => ['hills', 'mountain', 'desert'], 'color' => '#c084fc'],
        'great_oasis' => ['name' => 'Great Oasis', 'glyph' => '🏝️', 'food' => 4, 'prod' => 0, 'gold' => 1, 'science' => 0, 'culture' => 2, 'on' => ['desert', 'plains'], 'color' => '#fbbf24'],
    ];

    /**
     * Governments. Effects per city are added to every city's yields;
     * `happy` is per city; `war_weariness` scales the happiness cost of war;
     * `defense` is added to every city. Switching causes anarchy.
     */
    /**
     * Policies: culture also fills a policy meter (it is not spent, so the
     * culture victory is not slowed). Each adoption costs more than the last.
     * `effects` use the same keys as wonders' empire_effects (per city,
     * except defense/drill/route_gold, which apply empire-wide).
     */
    public const POLICIES = [
        'tradition' => ['name' => 'Tradition', 'icon' => '🏺', 'effects' => ['food' => 1], 'blurb' => '+1 food in every city.'],
        'liberty' => ['name' => 'Liberty', 'icon' => '🗽', 'effects' => ['prod' => 1], 'blurb' => '+1 production in every city.'],
        'commerce' => ['name' => 'Commerce', 'icon' => '💰', 'effects' => ['gold' => 2], 'blurb' => '+2 gold in every city.'],
        'rationalism' => ['name' => 'Rationalism', 'icon' => '📐', 'effects' => ['science' => 2], 'blurb' => '+2 science in every city.'],
        'piety' => ['name' => 'Piety', 'icon' => '🙏', 'effects' => ['happy' => 1], 'blurb' => '+1 happiness in every city.'],
        'aesthetics' => ['name' => 'Aesthetics', 'icon' => '🎨', 'effects' => ['culture' => 2], 'blurb' => '+2 culture in every city.'],
        'honor' => ['name' => 'Honor', 'icon' => '🛡️', 'effects' => ['defense' => 3, 'drill' => 1], 'blurb' => '+3 city defence, and the army trains in peacetime.'],
        'mercantilism' => ['name' => 'Mercantilism', 'icon' => '🐪', 'effects' => ['route_gold' => 2, 'gold' => 1], 'blurb' => '+2 gold per trade route, +1 gold in every city.'],
    ];

    /** Policies each AI personality reaches for first (keyed by personality trait). */
    /** Tribal villages: neutral settlements courted with gold; the patron gets the gift each turn. */
    public const VILLAGES = [
        'traders' => ['name' => 'Trading post', 'blurb' => '+3 gold a turn to its patron.'],
        'scholars' => ['name' => 'Sage village', 'blurb' => '+3 science a turn to its patron.'],
        'mystics' => ['name' => 'Shrine village', 'blurb' => '+2 culture a turn toward its patron\'s next policy.'],
        'warriors' => ['name' => 'Warrior clan', 'blurb' => 'Sends its patron a band of Warriors every 8 turns.'],
    ];

    public const VILLAGE_NAMES = ['Ashwater', 'Brightfern', 'Coldspring', 'Duskhollow', 'Emberfall', 'Foxden', 'Greywillow', 'Hearthmoor', 'Ironbrook', 'Juniper Rock', 'Kestrel Ford', 'Larkmead', 'Mossgate', 'Nettlebank', 'Oakhaven', 'Pinecrest'];

    public const VILLAGE_GIFT_GOLD = 30;

    public const VILLAGE_GIFT_FAVOR = 20;

    public const VILLAGE_PATRON_FAVOR = 20;

    public const VILLAGE_MAX_FAVOR = 100;

    public const VILLAGE_ANNEX_RANGE = 4;

    /** Favour for completing a village's request, and how long a request stays open. */
    public const VILLAGE_QUEST_FAVOR = 40;

    public const VILLAGE_QUEST_TURNS = 15;

    /** Army promotions: one is earned at each veterancy rank, kept until the army is destroyed. */
    public const PROMOTIONS = [
        'shock' => ['name' => 'Shock Troops', 'icon' => '⚡', 'blurb' => '+20% strength when assaulting a city.'],
        'bulwark' => ['name' => 'Bulwark', 'icon' => '🛡️', 'blurb' => '+25% garrison strength defending your cities.'],
        'medics' => ['name' => 'Field Medics', 'icon' => '⛑️', 'blurb' => 'Losses in assaults cut by a third.'],
        'logistics' => ['name' => 'Logistics', 'icon' => '📦', 'blurb' => 'Army upkeep cut by a third.'],
        'raiders' => ['name' => 'Raiders', 'icon' => '🔥', 'blurb' => 'Raids loot 50% more gold and cost no strength.'],
        'hunters' => ['name' => 'Camp Hunters', 'icon' => '🏹', 'blurb' => 'Clearing barbarian camps costs no strength and loots double.'],
    ];

    public const PROMOTION_FOR_PERSONALITY = [
        'Conqueror' => ['shock', 'medics', 'raiders'],
        'Expansionist' => ['hunters', 'bulwark', 'shock'],
        'Merchant' => ['logistics', 'raiders', 'bulwark'],
    ];

    public const PROMOTION_DEFAULT = ['bulwark', 'logistics', 'hunters'];

    public const POLICY_FOR_PERSONALITY = [
        'Conqueror' => ['honor', 'liberty', 'commerce'],
        'Builder' => ['liberty', 'aesthetics', 'tradition'],
        'Scholar' => ['rationalism', 'tradition', 'aesthetics'],
        'Merchant' => ['commerce', 'mercantilism', 'rationalism'],
        'Expansionist' => ['tradition', 'liberty', 'piety'],
        'Cultured' => ['aesthetics', 'piety', 'rationalism'],
        'Peaceful' => ['piety', 'aesthetics', 'commerce'],
        'Balanced' => ['tradition', 'liberty', 'rationalism'],
    ];

    /** Culture needed for the next policy when $adopted are already held. */
    public static function policyCost(int $adopted): int
    {
        return 60 + 90 * $adopted + 40 * $adopted * $adopted;
    }

    public const GOVERNMENTS = [
        'despotism' => ['name' => 'Despotism', 'icon' => '👑', 'tech' => null, 'per_city' => ['prod' => 0], 'happy' => 0, 'war_weariness' => 1.0, 'defense' => 0,
            'blurb' => 'The starting government. No bonuses, no penalties.'],
        'monarchy' => ['name' => 'Monarchy', 'icon' => '🏰', 'tech' => 'code_of_laws', 'per_city' => [], 'happy' => 1, 'war_weariness' => 0.5, 'defense' => 2,
            'blurb' => '+1 happiness and +2 defence in every city; half war weariness.'],
        'republic' => ['name' => 'Republic', 'icon' => '🏛️', 'tech' => 'philosophy', 'per_city' => ['gold' => 1, 'science' => 1], 'happy' => 0, 'war_weariness' => 2.0, 'defense' => 0,
            'blurb' => '+1 gold and +1 science in every city; double war weariness.'],
        'theocracy' => ['name' => 'Theocracy', 'icon' => '⛪', 'tech' => 'theology', 'per_city' => ['culture' => 2], 'happy' => 1, 'war_weariness' => 1.0, 'defense' => 0,
            'blurb' => '+2 culture and +1 happiness in every city.'],
        'merchant_republic' => ['name' => 'Merchant Republic', 'icon' => '⚖️', 'tech' => 'economics', 'per_city' => ['gold' => 2, 'science' => 1], 'happy' => 0, 'war_weariness' => 1.5, 'defense' => 0,
            'blurb' => '+2 gold and +1 science in every city; trade partners pay double.'],
    ];

    public const ANARCHY_TURNS = 2;

    /** City size caps: growth halts here until an Aqueduct is built. */
    public const SIZE_CAP = 8;

    public const SIZE_CAP_AQUEDUCT = 16;

    /** Achievements: id => [name, icon, blurb]. Awarded to the player's account. */
    public const ACHIEVEMENTS = [
        'second_city' => ['name' => 'Settler', 'icon' => '🏕️', 'blurb' => 'Found a second city.'],
        'five_cities' => ['name' => 'Empire Builder', 'icon' => '🏙️', 'blurb' => 'Rule five cities at once.'],
        'first_wonder' => ['name' => 'Wonder of the World', 'icon' => '🔺', 'blurb' => 'Complete a wonder.'],
        'cartographer' => ['name' => 'Cartographer', 'icon' => '🧭', 'blurb' => 'Explore the whole map.'],
        'elite' => ['name' => 'Elite Legions', 'icon' => '🎖️', 'blurb' => 'Raise an Elite army.'],
        'great_person' => ['name' => 'Patron', 'icon' => '🔭', 'blurb' => 'A great person arrives at your court.'],
        'golden_age' => ['name' => 'Golden Age', 'icon' => '✦', 'blurb' => 'Enter a Golden Age.'],
        'conqueror' => ['name' => 'Conqueror', 'icon' => '⚔', 'blurb' => 'Capture a city.'],
        'peacemaker' => ['name' => 'Peacemaker', 'icon' => '☮', 'blurb' => 'Sign a peace treaty.'],
        'scholar' => ['name' => 'Enlightened', 'icon' => '📚', 'blurb' => 'Know every technology.'],
        'win_score' => ['name' => 'Greatest Empire', 'icon' => '⭐', 'blurb' => 'Win on score.'],
        'win_domination' => ['name' => 'World Ruler', 'icon' => '🗺️', 'blurb' => 'Win by domination.'],
        'win_science' => ['name' => 'New Horizons', 'icon' => '⛵', 'blurb' => 'Win by launching the Grand Expedition.'],
        'win_diplomacy' => ['name' => 'Grand Alliance', 'icon' => '🤝', 'blurb' => 'Win by allying with every nation.'],
        'win_culture' => ['name' => 'Beacon of Culture', 'icon' => '🎭', 'blurb' => 'Win by culture.'],
        'win_king' => ['name' => 'Kingslayer', 'icon' => '👑', 'blurb' => 'Win at King difficulty or above.'],
        'win_deity' => ['name' => 'Godlike', 'icon' => '⚡', 'blurb' => 'Win at Deity difficulty.'],
        'win_huge' => ['name' => 'Wide World', 'icon' => '🌍', 'blurb' => 'Win on a huge map.'],
    ];

    /**
     * Great people. Buildings and wonders yield points of a kind each turn;
     * when an empire's total reaches the threshold the kind with the most
     * points arrives at court and waits to be used.
     */
    public const GREAT_PEOPLE = [
        'scientist' => ['name' => 'Great Scientist', 'icon' => '🔭', 'blurb' => 'Completes your current research at once.', 'verb' => 'Discover'],
        'engineer' => ['name' => 'Great Engineer', 'icon' => '🏗️', 'blurb' => 'Finishes whatever a city is building, wonders included.', 'verb' => 'Finish build'],
        'merchant' => ['name' => 'Great Merchant', 'icon' => '💰', 'blurb' => 'Brings a fortune in gold to the treasury.', 'verb' => 'Trade mission'],
        'artist' => ['name' => 'Great Artist', 'icon' => '🎨', 'blurb' => 'Starts a Golden Age and inspires culture in a city.', 'verb' => 'Great work'],
    ];

    public const GREAT_POINTS_BASE = 60;

    public const GREAT_POINTS_STEP = 40;

    /** Great Merchant gold: base plus a share of the turn count. */
    public const GREAT_MERCHANT_GOLD = 60;

    /** Great Artist culture burst in the chosen city. */
    public const GREAT_ARTIST_CULTURE = 60;

    /** Great-person points per turn by building. Wonders count double. */
    public const GREAT_SOURCES = [
        'library' => ['scientist' => 1], 'university' => ['scientist' => 2], 'printing_press' => ['scientist' => 1], 'great_library' => ['scientist' => 3], 'grand_expedition' => [], 'silk_road' => ['merchant' => 2], 'temple_of_artemis' => ['artist' => 2], 'art_of_war' => ['engineer' => 1],
        'workshop' => ['engineer' => 1], 'guild_hall' => ['engineer' => 1, 'merchant' => 1], 'pyramids' => ['engineer' => 3],
        'market' => ['merchant' => 1], 'bank' => ['merchant' => 2], 'harbor' => ['merchant' => 1], 'colossus' => ['merchant' => 3],
        'temple' => ['artist' => 1], 'cathedral' => ['artist' => 2], 'colosseum' => ['artist' => 1], 'oracle' => ['artist' => 2], 'notre_dame' => ['artist' => 3], 'hanging_gardens' => ['artist' => 2],
    ];

    /** Tech trading: turns between deals with the same rival, and gold per science point. */
    public const TECH_TRADE_COOLDOWN = 6;

    /** Espionage: gold per mission, success chance (%), turns between missions per rival, attitude costs. */
    public const SPY_COST = 60;

    public const SPY_CHANCE = 55;

    public const SPY_COOLDOWN = 8;

    public const SPY_CAUGHT_ATTITUDE = -20;

    /** Call to arms: gold a friendly (non-allied) rival asks to join your war, and the attitude it needs. Allies come free. */
    public const CALL_TO_ARMS_GOLD = 100;

    public const CALL_TO_ARMS_ATTITUDE = 20;

    public const TECH_GOLD_RATE = 1.5;

    /** Fog of war: what a new city reveals, what borders reveal each turn, and what scouts reveal. */
    public const FOG_CITY_RADIUS = 3;

    public const FOG_BORDER_RADIUS = 2;

    public const SCOUT_RADIUS = 5;

    public const SCOUT_COST = 25;

    /** Gold for being the one to find a natural wonder. */
    public const WONDER_DISCOVERY_GOLD = 15;

    /** Builds that must be earned with production: no gold purchase, no Great Engineer. */
    public const NO_HURRY = ['grand_expedition'];

    /** Army veterancy: experience needed for each rank, and the strength bonus per rank. */
    public const VETERAN_RANKS = [0 => 'Green', 4 => 'Seasoned', 10 => 'Veteran', 18 => 'Elite'];

    public const VETERAN_BONUS = 0.10;

    /** Gold per production point of difference when retraining a unit. */
    public const UPGRADE_RATE = 1;

    /** Trade routes: caravan price and how far a caravan will travel. */
    public const TRADE_ROUTE_COST = 25;

    public const TRADE_ROUTE_RANGE = 9;

    /** National traits: one per empire, chosen at the start (rivals take theirs from their personality). */
    public const TRAITS = [
        'expansive' => ['name' => 'Expansive', 'icon' => '🏕️', 'blurb' => 'A second band of settlers at the start and +1 food in every city.'],
        'industrious' => ['name' => 'Industrious', 'icon' => '⚒️', 'blurb' => '+10% production in every city.'],
        'scientific' => ['name' => 'Scientific', 'icon' => '🔬', 'blurb' => '+10% science in every city.'],
        'mercantile' => ['name' => 'Mercantile', 'icon' => '💰', 'blurb' => '+2 gold in every city.'],
        'militaristic' => ['name' => 'Militaristic', 'icon' => '⚔️', 'blurb' => 'Two Warriors and a Seasoned army at the start; army upkeep halved.'],
        'spiritual' => ['name' => 'Spiritual', 'icon' => '🕊️', 'blurb' => '+1 happiness per city, and changing government causes no anarchy.'],
    ];

    /** Rival personalities map onto traits. */
    public const TRAIT_FOR_PERSONALITY = ['Conqueror' => 'militaristic', 'Builder' => 'industrious', 'Scholar' => 'scientific', 'Merchant' => 'mercantile', 'Expansionist' => 'expansive', 'Cultured' => 'spiritual', 'Peaceful' => 'spiritual', 'Balanced' => 'industrious'];

    /** Alliances: attitude a rival needs to agree, and below which an alliance lapses. */
    public const ALLIANCE_ATTITUDE = 45;

    public const ALLIANCE_LAPSE = 15;

    /** Pantheon beliefs: one per empire, chosen once its culture reaches PANTHEON_CULTURE. */
    public const PANTHEON_CULTURE = 30;

    public const BELIEFS = [
        'harvest' => ['name' => 'Goddess of Harvest', 'icon' => '🌾', 'blurb' => '+1 food in every city.'],
        'forge' => ['name' => 'God of the Forge', 'icon' => '🔨', 'blurb' => '+1 production on hills.'],
        'sea' => ['name' => 'God of the Sea', 'icon' => '🌊', 'blurb' => '+1 gold on sea tiles.'],
        'sacred' => ['name' => 'Sacred Monuments', 'icon' => '🗿', 'blurb' => '+1 culture for every Monument and Temple.'],
        'war' => ['name' => 'God of War', 'icon' => '🔥', 'blurb' => 'The army gains experience twice as fast.'],
        'love' => ['name' => 'Goddess of Love', 'icon' => '💗', 'blurb' => '+1 happiness in every city.'],
    ];

    public const BELIEF_FOR_PERSONALITY = ['Conqueror' => 'war', 'Builder' => 'forge', 'Scholar' => 'sacred', 'Merchant' => 'sea', 'Expansionist' => 'harvest', 'Cultured' => 'sacred', 'Peaceful' => 'love', 'Balanced' => 'harvest'];

    /** Resources that lift spirits: each distinct one inside your borders adds a happiness. */
    public const LUXURIES = ['gold', 'gems'];

    /** Raids: a lighter act of war than a siege. */
    public const RAID_MIN_ARMY = 3;

    /** A crest glyph per empire; unknown names get one from the pool. */
    public const CRESTS = ['Rome' => '🦅', 'Egypt' => '𓂀', 'Babylon' => '🦁', 'Carthage' => '🐘', 'Persia' => '🪶', 'Athens' => '🦉', 'Maurya' => '☸', 'Han' => '🐉',
        'Aztecs' => '🐍', 'Inca' => '☀', 'Maya' => '🌽', 'Mali' => '🪙', 'Norse' => '⛵', 'Mongols' => '🏹', 'Japan' => '🌸', 'Khmer' => '🪷', 'Celts' => '☘', 'Zulu' => '🛡', 'Byzantium' => '☦', 'Ottomans' => '☪'];

    public const CREST_POOL = ['⚜', '🐺', '🐂', '🦌', '🐎', '🌞', '🌙', '⚡'];

    public static function crest(string $name): string
    {
        if (isset(self::CRESTS[$name])) {
            return self::CRESTS[$name];
        }

        return self::CREST_POOL[crc32($name) % count(self::CREST_POOL)];
    }

    /** Event categories for the notification toasts, by keyword. */
    public static function eventKind(string $text): string
    {
        return match (true) {
            str_contains($text, 'declared war') || str_contains($text, 'captured') || str_contains($text, 'repelled') => 'war',
            str_contains($text, 'wiped') || str_contains($text, 'fallen') || str_contains($text, 'Famine') || str_contains($text, 'Plague') || str_contains($text, 'Unrest') || str_contains($text, 'treasury') => 'bad',
            str_contains($text, 'discovered') || str_contains($text, 'completed') || str_contains($text, 'Wonder') => 'great',
            str_contains($text, 'Settlers') || str_contains($text, 'Barbarian') || str_contains($text, 'pillag') => 'attention',
            default => 'info',
        };
    }

    /** City names per empire. Every name in every list is unique across all lists. */
    public const CITY_NAMES = [
        'Rome' => ['Roma', 'Antium', 'Cumae', 'Neapolis', 'Ravenna', 'Arretium', 'Mediolanum', 'Capua', 'Ostia', 'Verona', 'Aquileia', 'Brundisium', 'Pompeii', 'Tarentum', 'Florentia', 'Genua'],
        'Egypt' => ['Thebes', 'Memphis', 'Heliopolis', 'Elephantine', 'Alexandria', 'Pi-Ramesses', 'Abydos', 'Giza', 'Amarna', 'Edfu', 'Kom Ombo', 'Saqqara', 'Avaris', 'Bubastis', 'Tanis', 'Dendera'],
        'Babylon' => ['Babylon', 'Ur', 'Nippur', 'Akkad', 'Eridu', 'Lagash', 'Uruk', 'Kish', 'Isin', 'Larsa', 'Sippar', 'Borsippa', 'Mari', 'Umma', 'Kutha', 'Dilbat'],
        'Carthage' => ['Carthage', 'Utica', 'Hippo', 'Leptis', 'Gades', 'Saguntum', 'Motya', 'Panormus', 'Kerkouane', 'Hadrumetum', 'Thapsus', 'Lixus', 'Tharros', 'Nora', 'Malaca', 'Ibossim'],
        'Persia' => ['Persepolis', 'Pasargadae', 'Susa', 'Ecbatana', 'Tarsus', 'Gordium', 'Bactra', 'Sardis', 'Rhagae', 'Hamadan', 'Nishapur', 'Arbela', 'Marakanda', 'Ctesiphon', 'Gabae', 'Zranka'],
        'Athens' => ['Athens', 'Sparta', 'Corinth', 'Argos', 'Delphi', 'Megara', 'Olympia', 'Rhodes', 'Miletus', 'Ephesus', 'Syracuse', 'Knossos', 'Eretria', 'Thessalonica', 'Mycenae', 'Chalcis'],
        'Maurya' => ['Pataliputra', 'Taxila', 'Ujjain', 'Mathura', 'Kausambi', 'Vidisha', 'Tosali', 'Suvarnagiri', 'Sanchi', 'Varanasi', 'Kalinga', 'Rajagriha', 'Sravasti', 'Vaishali', 'Bharuch', 'Pundra'],
        'Han' => ['Chang\'an', 'Luoyang', 'Chengdu', 'Nanjing', 'Guangzhou', 'Linzi', 'Handan', 'Wancheng', 'Xiangyang', 'Jiangling', 'Kaifeng', 'Dunhuang', 'Wuwei', 'Hefei', 'Changsha', 'Jinyang'],
        'Aztecs' => ['Tenochtitlan', 'Texcoco', 'Tlacopan', 'Tlatelolco', 'Xochimilco', 'Coyoacan', 'Chalco', 'Cholula', 'Tula', 'Azcapotzalco', 'Iztapalapa', 'Culhuacan', 'Malinalco', 'Huexotla', 'Teotihuacan', 'Tepeaca'],
        'Inca' => ['Cusco', 'Machu Llacta', 'Vilcabamba', 'Ollantaytambo', 'Quito', 'Cajamarca', 'Pisac', 'Huanuco', 'Tumbes', 'Vitcos', 'Choquequirao', 'Hatun Xauxa', 'Tomebamba', 'Pachacamac', 'Sacsayhuaman', 'Chinchero'],
        'Maya' => ['Tikal', 'Palenque', 'Copan', 'Calakmul', 'Chichen Itza', 'Uxmal', 'Caracol', 'Mayapan', 'Yaxchilan', 'Bonampak', 'Tulum', 'Coba', 'Piedras Negras', 'Quirigua', 'Dzibilchaltun', 'Altun Ha'],
        'Mali' => ['Niani', 'Timbuktu', 'Djenne', 'Gao', 'Walata', 'Kangaba', 'Taghaza', 'Koumbi Saleh', 'Mopti', 'Segou', 'Tadmekka', 'Kukiya', 'Dia', 'Kirina', 'Takedda', 'Bamako'],
        'Norse' => ['Trondheim', 'Uppsala', 'Hedeby', 'Birka', 'Kaupang', 'Ribe', 'Roskilde', 'Bergen', 'Sigtuna', 'Jorvik', 'Dyflin', 'Reykjavik', 'Stavanger', 'Lund', 'Visby', 'Aarhus'],
        'Mongols' => ['Karakorum', 'Khanbaliq', 'Sarai', 'Avarga', 'Kharkhorin', 'Almaliq', 'Shangdu', 'Kara-Khoto', 'Olon Sume', 'Bulagan', 'Delgerkhaan', 'Erdene Zuu', 'Khovd', 'Uliastai', 'Kherlen', 'Tsetserleg'],
        'Japan' => ['Kyoto', 'Nara', 'Edo', 'Osaka', 'Kamakura', 'Nagoya', 'Sendai', 'Hiroshima', 'Kagoshima', 'Sakai', 'Nagasaki', 'Kanazawa', 'Hakata', 'Himeji', 'Matsue', 'Kumamoto'],
        'Khmer' => ['Yasodharapura', 'Hariharalaya', 'Angkor Thom', 'Koh Ker', 'Banteay Srei', 'Sambor', 'Phimai', 'Preah Khan', 'Lopburi', 'Vyadhapura', 'Banteay Chhmar', 'Beng Mealea', 'Isanapura', 'Mahendraparvata', 'Wat Phu', 'Longvek'],
        'Celts' => ['Bibracte', 'Alesia', 'Gergovia', 'Camulodunum', 'Lutetia', 'Vindobona', 'Manching', 'Avaricum', 'Cenabum', 'Durocortorum', 'Emain Macha', 'Tara', 'Dun Aengus', 'Noviodunum', 'Lugdunum', 'Mediolanon'],
        'Zulu' => ['Ulundi', 'Bulawayo', 'Gibixhegu', 'Nobamba', 'Dukuza', 'Kwahlomo', 'Ondini', 'Mgungundlovu', 'Isandlwana', 'Nodwengu', 'Ekuphumuleni', 'Esikhawini', 'Mahlabatini', 'Nongoma', 'Eshowe', 'Hlobane'],
        'Byzantium' => ['Constantinople', 'Nicaea', 'Trebizond', 'Antioch', 'Smyrna', 'Mystras', 'Thessaly', 'Dyrrachium', 'Nicomedia', 'Chalcedon', 'Edessa', 'Cherson', 'Adrianople', 'Amorium', 'Caesarea', 'Philadelphia'],
        'Ottomans' => ['Bursa', 'Edirne', 'Konya', 'Izmir', 'Ankara', 'Sivas', 'Kayseri', 'Iznik', 'Sogut', 'Manisa', 'Erzurum', 'Trabzon', 'Diyarbakir', 'Gallipoli', 'Bolu', 'Amasya'],
    ];

    /** Names for the cities of empires without a list of their own, or that have used theirs up. */
    public const SPARE_CITY_NAMES = ['Ashford', 'Brightwater', 'Coldharbour', 'Dunmere', 'Eastwatch', 'Fairhaven', 'Glenrock', 'Highmoor', 'Ironvale', 'Juniper Hollow',
        'Kingsbridge', 'Larkspur', 'Millbrook', 'Northmarch', 'Oakenshield', 'Pinecrest', 'Queensport', 'Redcliff', 'Stonefield', 'Thornbury',
        'Upland', 'Valemont', 'Westmere', 'Yarrowdale', 'Amberlea', 'Blackwood', 'Copperhill', 'Deepford', 'Elmstead', 'Foxhollow',
        'Greywater', 'Hawksmoor', 'Ivybridge', 'Kestrel Point', 'Lowmarsh', 'Moonfall', 'Newhaven', 'Oldcastle', 'Puddingstone', 'Ravenscar',
        'Silverdale', 'Tidewater', 'Umberfield', 'Windholm', 'Brackenridge', 'Cindertop', 'Dawnmere', 'Emberly', 'Frostgate', 'Goldcrest'];

    public const COLORS = ['#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899', '#22c55e', '#f97316', '#a3e635',
        '#3b82f6', '#14b8a6', '#e879f9', '#facc15', '#f43f5e', '#84cc16', '#0ea5e9', '#c084fc'];

    /** Border radius (squared Euclidean) unlocked at each culture level. */
    public const BORDER_LEVELS = [0 => 2, 15 => 5, 50 => 10];

    /**
     * Yield of a single tile for a given empire: terrain + resource + tech
     * bonuses. Returns food, prod, gold, science.
     */
    public static function tileYield(Tile $tile, ?Empire $empire = null, ?City $city = null): array
    {
        $t = self::TERRAIN[$tile->terrain];
        $y = ['food' => $t['food'], 'prod' => $t['prod'], 'gold' => $t['gold'], 'science' => 0, 'culture' => 0];

        if ($tile->feature && isset(self::NATURAL_WONDERS[$tile->feature])) {
            foreach (['food', 'prod', 'gold', 'science', 'culture'] as $k) {
                $y[$k] += self::NATURAL_WONDERS[$tile->feature][$k];
            }
        }

        if ($tile->river && $t['land']) {
            foreach (self::RIVER_BONUS as $k => $v) {
                $y[$k] += $v;
            }
            if ($tile->terrain === 'desert') {
                $y['food'] += self::FLOOD_PLAIN_FOOD;
            }
        }

        if ($tile->resource) {
            foreach (self::RESOURCES[$tile->resource] as $k => $v) {
                if (isset($y[$k])) {
                    $y[$k] += $v;
                }
            }
        }

        if ($empire?->belief === 'forge' && $tile->terrain === 'hills') {
            $y['prod'] += 1;
        } elseif ($empire?->belief === 'sea' && $tile->terrain === 'ocean') {
            $y['gold'] += 1;
        }

        if ($empire) {
            foreach ($empire->technologies ?? [] as $tech) {
                foreach (self::TECHS[$tech]['bonus'][$tile->terrain] ?? [] as $k => $v) {
                    $y[$k] += $v;
                }
            }
        }
        if ($city) {
            foreach ($city->buildings ?? [] as $b) {
                foreach (self::BUILDINGS[$b]['terrain_bonus'][$tile->terrain] ?? [] as $k => $v) {
                    $y[$k] += $v;
                }
            }
        }

        return $y;
    }

    public static function borderRadiusSq(int $culture): int
    {
        $r = 2;
        foreach (self::BORDER_LEVELS as $level => $radius) {
            if ($culture >= $level) {
                $r = $radius;
            }
        }

        return $r;
    }

    /** Culture at which a city's borders next grow, or null at the largest radius. */
    public static function nextBorderAt(int $culture): ?int
    {
        foreach (array_keys(self::BORDER_LEVELS) as $level) {
            if ($culture < $level) {
                return $level;
            }
        }

        return null;
    }

    /** How hard a city is to take. */
    public static function cityDefense(City $city, int $garrison, int $extra = 0): int
    {
        $d = 5 + $city->population + $garrison + $extra;
        if ($city->is_capital) {
            $d += 4;
        }
        foreach ($city->buildings ?? [] as $b) {
            $d += self::BUILDINGS[$b]['defense'] ?? 0;
        }

        return $d;
    }

    public static function isWonder(string $key): bool
    {
        return self::BUILDINGS[$key]['wonder'] ?? false;
    }
}
