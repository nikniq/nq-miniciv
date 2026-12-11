<?php

namespace App\Game;

use App\Models\City;
use App\Models\Empire;

/**
 * A detailed scene for each city: the sky at its own hour, the land it stands
 * on (hills, mountains, sea, forest, desert, taken from its tiles), houses
 * that grow taller and richer with size, a palace for a capital, fields,
 * trees, smoke, townsfolk, a silhouette per building and wonders at the back.
 * Pure SVG, seeded by the city, so every city looks different but stable.
 */
final class CitySvg
{
    private const W = 300;

    private const H = 150;

    private const GROUND = 122;

    private const SKIES = [
        'dawn' => ['#3b2f5c', '#f59e7a', '#fcd9a8'],
        'day' => ['#3b82c4', '#8ec5ea', '#d6ecf7'],
        'dusk' => ['#1e1b4b', '#9d4e8f', '#f59e0b'],
        'night' => ['#0b1026', '#1c2541', '#3a3f5c'],
    ];

    public static function render(City $city, Empire $empire): string
    {
        $w = self::W;
        $h = self::H;
        $g = self::GROUND;
        $id = (int) $city->id;
        $color = e($empire->color);
        $rnd = fn (int $i, int $mod) => (int) (abs(crc32($id.':'.$i)) % max(1, $mod));

        $terrain = array_count_values($city->tiles()->pluck('terrain')->all());
        $home = $city->tile?->terrain ?? 'grassland';
        $coastal = ($terrain['ocean'] ?? 0) > 0 || $city->has('harbor');
        $hilly = ($terrain['hills'] ?? 0) + ($terrain['mountain'] ?? 0) * 2;
        $wooded = $terrain['forest'] ?? 0;
        $dry = $home === 'desert' || ($terrain['desert'] ?? 0) > 2;
        $hour = array_keys(self::SKIES)[$id % 4];
        $sky = self::SKIES[$hour];
        $night = $hour === 'night';
        $buildings = $city->buildings ?? [];
        $level = count($buildings);

        $out = [];
        $out[] = '<svg viewBox="0 0 '.$w.' '.$h.'" class="block h-auto w-full rounded border border-stone-800" role="img" aria-label="'.e($city->name).': a city of size '.$city->population.'">';
        $out[] = sprintf('<defs><linearGradient id="sky%1$d" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="%2$s"/><stop offset="0.6" stop-color="%3$s"/><stop offset="1" stop-color="%4$s"/></linearGradient>'
            .'<linearGradient id="sea%1$d" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2563eb"/><stop offset="1" stop-color="#1e3a8a"/></linearGradient>'
            .'<radialGradient id="glow%1$d"><stop offset="0" stop-color="#fde68a" stop-opacity="0.9"/><stop offset="1" stop-color="#fde68a" stop-opacity="0"/></radialGradient></defs>', $id, $sky[0], $sky[1], $sky[2]);
        $out[] = '<rect width="'.$w.'" height="'.$h.'" fill="url(#sky'.$id.')"/>';

        // Sun, moon and stars.
        if ($night) {
            for ($i = 0; $i < 28; $i++) {
                $out[] = sprintf('<circle cx="%d" cy="%d" r="%.1f" fill="#fff" opacity="%.1f"/>', $rnd($i, $w), $rnd($i + 99, 60) + 3, 0.4 + $rnd($i + 7, 3) * 0.3, 0.4 + $rnd($i + 3, 5) * 0.1);
            }
            $mx = 40 + $rnd(1, 220);
            $out[] = sprintf('<circle cx="%d" cy="22" r="16" fill="url(#glow%d)"/><circle cx="%d" cy="22" r="8" fill="#fef3c7"/><circle cx="%d" cy="20" r="7" fill="%s"/>', $mx, $id, $mx, $mx + 4, $sky[0]);
        } else {
            $sx = $hour === 'dawn' ? 40 : ($hour === 'dusk' ? 255 : 150 + $rnd(2, 100) - 50);
            $sy = $hour === 'day' ? 22 : 70;
            $out[] = sprintf('<circle cx="%d" cy="%d" r="26" fill="url(#glow%d)"/><circle cx="%d" cy="%d" r="10" fill="%s"/>', $sx, $sy, $id, $sx, $sy, $hour === 'day' ? '#fef9c3' : '#fdba74');
            // Clouds.
            for ($i = 0; $i < 3; $i++) {
                $cx = $rnd($i + 20, $w);
                $cy = 14 + $rnd($i + 30, 30);
                $out[] = sprintf('<g fill="#fff" opacity="%.2f"><ellipse cx="%d" cy="%d" rx="16" ry="5"/><ellipse cx="%d" cy="%d" rx="9" ry="6"/><ellipse cx="%d" cy="%d" rx="7" ry="4"/></g>', $hour === 'day' ? 0.8 : 0.45, $cx, $cy, $cx - 5, $cy - 3, $cx + 8, $cy - 2);
            }
            // Birds.
            for ($i = 0; $i < 2 + $rnd(5, 3); $i++) {
                $bx = $rnd($i + 40, $w - 20) + 10;
                $by = 30 + $rnd($i + 50, 25);
                $out[] = sprintf('<path d="M%d %d q3 -3 6 0 q3 -3 6 0" fill="none" stroke="#1c1917" stroke-width="0.8" opacity="0.7"/>', $bx, $by);
            }
        }

        // Far mountains or hills, from the land around the city.
        $far = $night ? '#1e293b' : ($dry ? '#b08d57' : '#64748b');
        $near = $night ? '#273449' : ($dry ? '#c9a46a' : '#4b6b4a');
        if ($hilly > 0) {
            $pts = ['0,'.($g - 20)];
            $peaks = 3 + min(4, $hilly);
            for ($i = 0; $i <= $peaks; $i++) {
                $px = (int) ($i * $w / $peaks);
                $pts[] = $px.','.($g - 30 - $rnd($i + 60, 22 + 6 * min(4, $hilly)));
                $pts[] = ($px + (int) ($w / $peaks / 2)).','.($g - 22 - $rnd($i + 70, 10));
            }
            $pts[] = $w.','.($g - 20);
            $pts[] = $w.','.$g;
            $pts[] = '0,'.$g;
            $out[] = '<polygon points="'.implode(' ', $pts).'" fill="'.$far.'" opacity="0.85"/>';
            if (($terrain['mountain'] ?? 0) > 0) {
                for ($i = 0; $i <= $peaks; $i++) {
                    $px = (int) ($i * $w / $peaks);
                    $py = $g - 30 - $rnd($i + 60, 22 + 6 * min(4, $hilly));
                    $out[] = sprintf('<polygon points="%d,%d %d,%d %d,%d" fill="#f8fafc" opacity="0.8"/>', $px - 6, $py + 7, $px, $py, $px + 6, $py + 7);
                }
            }
        }
        $out[] = sprintf('<path d="M0 %d Q75 %d 150 %d T300 %d V%d H0 Z" fill="%s"/>', $g - 12, $g - 24 - $rnd(80, 8), $g - 12, $g - 14, $g, $near);

        // Sea on one side for a coastal city.
        $seaLeft = $rnd(90, 2) === 0;
        if ($coastal) {
            $sx0 = $seaLeft ? 0 : 200;
            $out[] = sprintf('<rect x="%d" y="%d" width="100" height="%d" fill="url(#sea%d)"/>', $sx0, $g - 10, $h - $g + 10, $id);
            for ($i = 0; $i < 6; $i++) {
                $out[] = sprintf('<path d="M%d %d q3 -2 6 0" fill="none" stroke="#bfdbfe" stroke-width="0.8" opacity="0.7"/>', $sx0 + 8 + $rnd($i + 100, 84), $g - 6 + $rnd($i + 110, 26));
            }
            $bx = $seaLeft ? 22 : 262;
            $out[] = sprintf('<path d="M%d %d h18 l-3 4 h-12 z" fill="#78350f"/><rect x="%d" y="%d" width="1" height="12" fill="#44403c"/><polygon points="%d,%d %d,%d %d,%d" fill="#f5f5f4"/>', $bx, $g + 4, $bx + 9, $g - 8, $bx + 10, $g - 8, $bx + 10, $g + 2, $bx + 17, $g + 1);
        }

        // Ground.
        $soil = $dry ? '#a8844e' : ($night ? '#1f2a16' : '#3f5a24');
        $gx0 = $coastal && $seaLeft ? 100 : 0;
        $gw = $coastal ? 200 : $w;
        $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="%d" fill="%s"/><rect x="%d" y="%d" width="%d" height="2" fill="%s" opacity="0.6"/>', $gx0, $g, $gw, $h - $g, $soil, $gx0, $g, $gw, $dry ? '#d6b370' : '#65a30d');
        // Fields in the foreground.
        if (! $dry) {
            for ($i = 0; $i < min(5, 1 + intdiv($city->population, 2)); $i++) {
                $fx = $gx0 + 6 + $i * 38;
                $out[] = sprintf('<g><rect x="%d" y="%d" width="32" height="10" fill="%s"/><path d="M%d %d h32 M%d %d h32 M%d %d h32" stroke="#3f6212" stroke-width="0.6"/></g>', $fx, $g + 14, ['#84cc16', '#ca8a04', '#65a30d', '#a3e635'][$i % 4], $fx, $g + 16.5, $fx, $g + 19, $fx, $g + 21.5);
            }
        }
        // Road.
        $out[] = sprintf('<path d="M%d %d C%d %d %d %d %d %d" fill="none" stroke="#a8a29e" stroke-width="3" opacity="0.7"/>', $gx0 + 40, $h, $gx0 + 60, $g + 14, $gx0 + 120, $g + 10, $gx0 + 150, $g + 2);

        // Trees, many when wooded.
        $trees = 3 + min(10, 2 * $wooded);
        for ($i = 0; $i < $trees; $i++) {
            $tx = $gx0 + $rnd($i + 200, $gw - 10) + 5;
            $ty = $g - 2 + $rnd($i + 210, 6);
            if ($dry) {
                $out[] = sprintf('<path d="M%1$d %2$d v-12 M%1$d %3$d q-6 -4 -9 0 M%1$d %3$d q6 -4 9 0 M%1$d %3$d q-4 -6 -6 -3 M%1$d %3$d q4 -6 6 -3" stroke="#3f6212" stroke-width="1.6" fill="none"/>', $tx, $ty, $ty - 12);
            } else {
                $out[] = sprintf('<rect x="%d" y="%d" width="2" height="6" fill="#57381e"/><polygon points="%d,%d %d,%d %d,%d" fill="%s"/>', $tx - 1, $ty - 6, $tx - 5, $ty - 5, $tx, $ty - 17, $tx + 5, $ty - 5, $night ? '#14532d' : ['#166534', '#15803d', '#3f6212'][$i % 3]);
            }
        }

        $wonders = array_values(array_filter($buildings, fn ($b) => Rules::isWonder($b)));
        $ordinary = array_values(array_filter($buildings, fn ($b) => ! Rules::isWonder($b) && $b !== 'walls'));

        // Back row: wonders, centred.
        $wx = $w / 2 - (count($wonders) * 46) / 2 + 23;
        foreach ($wonders as $key) {
            $out[] = self::wonder($key, $wx, $g - 8);
            $wx += 46;
        }

        // Palace for a capital, centre back.
        if ($city->is_capital) {
            $px = 150;
            $out[] = sprintf('<g><rect x="%1$d" y="%2$d" width="44" height="22" fill="#e7e5e4"/><rect x="%3$d" y="%4$d" width="12" height="34" fill="#d6d3d1"/><rect x="%5$d" y="%4$d" width="12" height="34" fill="#d6d3d1"/>'
                .'<path d="M%6$d %2$d a10 10 0 0 1 20 0 z" fill="%7$s"/><path d="M%3$d %4$d l6 -8 l6 8 z M%5$d %4$d l6 -8 l6 8 z" fill="%7$s"/>'
                .'<line x1="%8$d" y1="%9$d" x2="%8$d" y2="%10$d" stroke="#44403c" stroke-width="1"/><polygon points="%8$d,%10$d %11$d,%12$d %8$d,%13$d" fill="%7$s"/>'
                .'<path d="M%14$d %15$d a4 5 0 0 1 8 0 v6 h-8 z" fill="#292524"/></g>',
                $px - 22, $g - 30, $px - 28, $g - 42, $px + 16, $px - 10, $color, $px, $g - 40, $g - 54, $px + 10, $g - 51, $g - 48, $px - 4, $g - 14);
        }

        // Houses: two rows, taller and richer as the city grows.
        $houses = min(22, max(1, $city->population + 1));
        $storeys = 1 + min(2, intdiv($city->population, 5));
        $roofs = $level >= 6 ? ['#7f1d1d', '#9a3412', $color] : ['#78350f', '#92400e', $color];
        $span = $gw - 20;
        for ($i = 0; $i < $houses; $i++) {
            $row = $i % 2;
            $hx = $gx0 + 10 + ($i * $span / $houses) + $rnd($i + 300, 6);
            $base = $g - 4 + $row * 6;
            $fl = 1 + ($rnd($i + 310, $storeys + 1) % $storeys);
            $hw = 10 + $rnd($i + 320, 5);
            $hh = 8 * $fl + $rnd($i + 330, 3);
            $wall = ['#d6c7a1', '#c8b48a', '#e7dcc0', '#b9a68a'][$rnd($i + 340, 4)];
            $out[] = sprintf('<rect x="%.1f" y="%d" width="%d" height="%d" fill="%s" stroke="#57534e" stroke-width="0.4"/>', $hx, $base - $hh, $hw, $hh, $wall);
            $out[] = sprintf('<polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="%s"/>', $hx - 1.5, $base - $hh, $hx + $hw / 2, $base - $hh - 6, $hx + $hw + 1.5, $base - $hh, $roofs[$rnd($i + 350, 3)]);
            $out[] = sprintf('<rect x="%.1f" y="%d" width="3" height="5" fill="#57381e"/>', $hx + $hw / 2 - 1.5, $base - 5);
            for ($f = 0; $f < $fl; $f++) {
                $lit = $night ? ($rnd($i * 7 + $f, 3) > 0 ? '#fde047' : '#1c1917') : '#475569';
                $out[] = sprintf('<rect x="%.1f" y="%d" width="2.2" height="2.2" fill="%s"/><rect x="%.1f" y="%d" width="2.2" height="2.2" fill="%s"/>', $hx + 1.5, $base - 7 - 8 * $f, $lit, $hx + $hw - 3.7, $base - 7 - 8 * $f, $lit);
            }
            if ($rnd($i + 360, 3) === 0) {
                $cx = $hx + $hw - 3;
                $out[] = sprintf('<rect x="%.1f" y="%d" width="2" height="4" fill="#57534e"/><circle cx="%.1f" cy="%d" r="2" fill="#d6d3d1" opacity="0.5"/><circle cx="%.1f" cy="%d" r="2.6" fill="#d6d3d1" opacity="0.35"/>', $cx, $base - $hh - 5, $cx + 1, $base - $hh - 8, $cx + 3, $base - $hh - 12);
            }
        }

        // Front row: ordinary buildings, each a distinct glyph.
        $bx = $gx0 + 14;
        $gap = min(34, ($gw - 28) / max(1, count($ordinary)));
        foreach ($ordinary as $key) {
            $out[] = self::building($key, $bx, $g + 8, $color);
            $bx += $gap;
        }

        // Townsfolk on the road.
        for ($i = 0; $i < min(8, 1 + intdiv($city->population, 2)); $i++) {
            $mx = $gx0 + 20 + $rnd($i + 400, $gw - 40);
            $my = $g + 10 + $rnd($i + 410, 4);
            $out[] = sprintf('<circle cx="%d" cy="%d" r="1.3" fill="#fcd9a8"/><rect x="%.1f" y="%d" width="2" height="4" fill="%s"/>', $mx, $my - 5, $mx - 1, $my - 4, ['#b91c1c', '#1d4ed8', '#a16207', $color][$i % 4]);
        }

        // Walls across the very front, with a gatehouse.
        if (in_array('walls', $buildings, true)) {
            $wy = $g + 12;
            $out[] = sprintf('<rect x="%d" y="%d" width="%d" height="8" fill="#a8a29e" stroke="#78716c" stroke-width="0.5"/>', $gx0, $wy - 4, $gw);
            for ($x = $gx0; $x < $gx0 + $gw; $x += 10) {
                $out[] = sprintf('<rect x="%d" y="%d" width="5" height="3" fill="#a8a29e"/>', $x, $wy - 7);
            }
            $out[] = sprintf('<rect x="%d" y="%d" width="14" height="16" fill="#78716c"/><path d="M%d %d a4 4 0 0 1 8 0 v6 h-8 z" fill="#292524"/>', $gx0 + 140, $wy - 12, $gx0 + 143, $wy - 2);
        }

        // Banner with the city's name.
        $label = e($city->name).' · size '.$city->population;
        $lw = 12 + (int) (mb_strlen($city->name.' · size '.$city->population) * 4.6);
        $out[] = sprintf('<rect x="4" y="4" width="%d" height="14" rx="3" fill="#1c1917" opacity="0.7"/><rect x="4" y="4" width="3" height="14" rx="1" fill="%s"/><text x="11" y="14" font-size="8.5" font-weight="600" fill="#f5f5f4">%s</text>', $lw, $color, $label);
        $out[] = '</svg>';

        return implode('', $out);
    }

    private static function building(string $key, float $x, int $g, string $color): string
    {
        return match ($key) {
            'monument' => sprintf('<rect x="%.1f" y="%d" width="4" height="22" fill="#d6d3d1"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#fafaf9"/><rect x="%.1f" y="%d" width="8" height="3" fill="#a8a29e"/>', $x + 2, $g - 22, $x + 2, $g - 22, $x + 4, $g - 27, $x + 6, $g - 22, $x, $g - 3),
            'granary' => sprintf('<rect x="%.1f" y="%d" width="12" height="16" rx="2" fill="#b45309"/><ellipse cx="%.1f" cy="%d" rx="6" ry="3" fill="#d97706"/>', $x, $g - 16, $x + 6, $g - 16),
            'workshop' => sprintf('<rect x="%.1f" y="%d" width="16" height="12" fill="#57534e"/><rect x="%.1f" y="%d" width="3" height="10" fill="#44403c"/><circle cx="%.1f" cy="%d" r="2" fill="#9ca3af" opacity="0.7"/><circle cx="%.1f" cy="%d" r="1.5" fill="#9ca3af" opacity="0.5"/>', $x, $g - 12, $x + 11, $g - 20, $x + 12.5, $g - 23, $x + 14, $g - 26),
            'library' => sprintf('<rect x="%.1f" y="%d" width="16" height="12" fill="#e7e5e4"/><rect x="%.1f" y="%d" width="2" height="12" fill="#a8a29e"/><rect x="%.1f" y="%d" width="2" height="12" fill="#a8a29e"/><rect x="%.1f" y="%d" width="2" height="12" fill="#a8a29e"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#f5f5f4"/>', $x, $g - 12, $x + 2, $g - 12, $x + 7, $g - 12, $x + 12, $g - 12, $x - 1, $g - 12, $x + 8, $g - 18, $x + 17, $g - 12),
            'market' => sprintf('<rect x="%.1f" y="%d" width="14" height="8" fill="#a16207"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="%s"/><rect x="%.1f" y="%d" width="2" height="4" fill="#fde68a"/><rect x="%.1f" y="%d" width="2" height="4" fill="#fde68a"/>', $x, $g - 8, $x - 2, $g - 8, $x + 7, $g - 14, $x + 16, $g - 8, $color, $x + 3, $g - 6, $x + 9, $g - 6),
            'aqueduct' => sprintf('<rect x="%.1f" y="%d" width="22" height="4" fill="#d6d3d1"/><path d="M%.1f %d v-10 a4 4 0 0 1 8 0 v10 M%.1f %d v-10 a4 4 0 0 1 8 0 v10" fill="none" stroke="#d6d3d1" stroke-width="3"/>', $x, $g - 16, $x + 1, $g, $x + 12, $g),
            'temple' => sprintf('<rect x="%.1f" y="%d" width="14" height="10" fill="#f5f5f4"/><rect x="%.1f" y="%d" width="2" height="10" fill="#a8a29e"/><rect x="%.1f" y="%d" width="2" height="10" fill="#a8a29e"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="%s"/>', $x, $g - 10, $x + 3, $g - 10, $x + 9, $g - 10, $x - 1, $g - 10, $x + 7, $g - 18, $x + 15, $g - 10, $color),
            'university' => sprintf('<rect x="%.1f" y="%d" width="18" height="12" fill="#e7e5e4"/><path d="M%.1f %d a9 7 0 0 1 18 0 z" fill="#0ea5e9"/><rect x="%.1f" y="%d" width="2" height="12" fill="#a8a29e"/><rect x="%.1f" y="%d" width="2" height="12" fill="#a8a29e"/>', $x, $g - 12, $x, $g - 12, $x + 4, $g - 12, $x + 12, $g - 12),
            'bank' => sprintf('<rect x="%.1f" y="%d" width="16" height="12" fill="#fef3c7"/><rect x="%.1f" y="%d" width="16" height="3" fill="#ca8a04"/><text x="%.1f" y="%d" font-size="8" font-weight="700" fill="#ca8a04">$</text>', $x, $g - 12, $x, $g - 15, $x + 5, $g - 3),
            'harbor' => sprintf('<rect x="%.1f" y="%d" width="18" height="3" fill="#7c2d12"/><path d="M%.1f %d l10 0 l-3 4 l-5 0 z" fill="#78350f"/><rect x="%.1f" y="%d" width="1.5" height="10" fill="#f5f5f4"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#f5f5f4"/>', $x, $g - 3, $x + 2, $g - 3, $x + 7, $g - 13, $x + 8.5, $g - 13, $x + 8.5, $g - 6, $x + 14, $g - 8),
            'colosseum' => sprintf('<ellipse cx="%.1f" cy="%d" rx="12" ry="5" fill="#d6d3d1"/><rect x="%.1f" y="%d" width="24" height="10" fill="#d6d3d1"/><ellipse cx="%.1f" cy="%d" rx="12" ry="5" fill="#a8a29e"/><ellipse cx="%.1f" cy="%d" rx="7" ry="2.5" fill="#57534e"/>', $x + 12, $g - 10, $x, $g - 10, $x + 12, $g, $x + 12, $g - 10),
            'courthouse' => sprintf('<rect x="%.1f" y="%d" width="16" height="11" fill="#f5f5f4"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#e7e5e4"/><rect x="%.1f" y="%d" width="2" height="11" fill="#a8a29e"/><rect x="%.1f" y="%d" width="2" height="11" fill="#a8a29e"/><rect x="%.1f" y="%d" width="2" height="11" fill="#a8a29e"/>', $x, $g - 11, $x - 1, $g - 11, $x + 8, $g - 17, $x + 17, $g - 11, $x + 2, $g - 11, $x + 7, $g - 11, $x + 12, $g - 11),
            'farms' => sprintf('<rect x="%.1f" y="%d" width="18" height="6" fill="#65a30d"/><path d="M%.1f %d h18 M%.1f %d h18 M%.1f %d h18" stroke="#3f6212" stroke-width="0.8"/><rect x="%.1f" y="%d" width="5" height="7" fill="#b45309"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#7c2d12"/>', $x, $g - 6, $x, $g - 4.5, $x, $g - 3, $x, $g - 1.5, $x + 13, $g - 13, $x + 12, $g - 13, $x + 15.5, $g - 17, $x + 19, $g - 13),
            'lumber_mill' => sprintf('<rect x="%.1f" y="%d" width="14" height="9" fill="#7c2d12"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#9a3412"/><circle cx="%.1f" cy="%d" r="5" fill="none" stroke="#d6d3d1" stroke-width="1.5"/><path d="M%.1f %d v10 M%.1f %d h10" stroke="#d6d3d1" stroke-width="1"/>', $x, $g - 9, $x - 1, $g - 9, $x + 7, $g - 14, $x + 15, $g - 9, $x + 17, $g - 12, $x + 17, $g - 17, $x + 12, $g - 12),
            'mine' => sprintf('<path d="M%.1f %d l9 -12 l9 12 z" fill="#57534e"/><path d="M%.1f %d a4 4 0 0 1 8 0 v4 h-8 z" fill="#1c1917"/><rect x="%.1f" y="%d" width="2" height="8" fill="#78716c" transform="rotate(35 %.1f %d)"/>', $x, $g, $x + 5, $g - 4, $x + 15, $g - 14, $x + 15, $g - 14),
            'castle' => sprintf('<rect x="%.1f" y="%d" width="18" height="14" fill="#78716c"/><rect x="%.1f" y="%d" width="4" height="18" fill="#57534e"/><rect x="%.1f" y="%d" width="4" height="18" fill="#57534e"/><path d="M%.1f %d h4 v-3 h-4 z M%.1f %d h4 v-3 h-4 z" fill="#57534e"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="%s"/>', $x, $g - 14, $x - 1, $g - 18, $x + 15, $g - 18, $x - 1, $g - 18, $x + 15, $g - 18, $x + 1, $g - 21, $x + 1, $g - 25, $x + 5, $g - 23, $color),
            'cathedral' => sprintf('<rect x="%.1f" y="%d" width="16" height="12" fill="#e7e5e4"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#a8a29e"/><rect x="%.1f" y="%d" width="4" height="22" fill="#d6d3d1"/><path d="M%.1f %d v-5 M%.1f %d h4" stroke="#fbbf24" stroke-width="1.2"/><path d="M%.1f %d a2 3 0 0 1 4 0 v4 h-4 z" fill="#60a5fa"/>', $x, $g - 12, $x - 1, $g - 12, $x + 8, $g - 18, $x + 17, $g - 12, $x + 1, $g - 22, $x + 3, $g - 22, $x + 1, $g - 25, $x + 9, $g - 8),
            'lighthouse' => sprintf('<polygon points="%.1f,%d %.1f,%d %.1f,%d %.1f,%d" fill="#f5f5f4"/><rect x="%.1f" y="%d" width="8" height="3" fill="#ef4444"/><rect x="%.1f" y="%d" width="8" height="3" fill="#ef4444"/><circle cx="%.1f" cy="%d" r="2.5" fill="#fde047"/>', $x + 2, $g, $x + 4, $g - 22, $x + 8, $g - 22, $x + 10, $g, $x + 2, $g - 8, $x + 3, $g - 16, $x + 6, $g - 24),
            'printing_press' => sprintf('<rect x="%.1f" y="%d" width="16" height="11" fill="#44403c"/><rect x="%.1f" y="%d" width="10" height="4" fill="#f5f5f4"/><rect x="%.1f" y="%d" width="4" height="6" fill="#78716c"/><path d="M%.1f %d h6 M%.1f %d h6" stroke="#1c1917" stroke-width="0.8"/>', $x, $g - 11, $x + 3, $g - 7, $x + 6, $g - 17, $x + 5, $g - 5.5, $x + 5, $g - 4),
            'guild_hall' => sprintf('<rect x="%.1f" y="%d" width="18" height="13" fill="#fef3c7"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#b45309"/><rect x="%.1f" y="%d" width="3" height="13" fill="#d6d3d1"/><rect x="%.1f" y="%d" width="3" height="13" fill="#d6d3d1"/><rect x="%.1f" y="%d" width="3" height="13" fill="#d6d3d1"/><circle cx="%.1f" cy="%d" r="2" fill="#ca8a04"/>', $x, $g - 13, $x - 1, $g - 13, $x + 9, $g - 19, $x + 19, $g - 13, $x + 2, $g - 13, $x + 7.5, $g - 13, $x + 13, $g - 13, $x + 9, $g - 15),
            default => sprintf('<rect x="%.1f" y="%d" width="12" height="10" fill="#78716c"/>', $x, $g - 10),
        };
    }

    private static function wonder(string $key, float $cx, int $g): string
    {
        return match ($key) {
            'pyramids' => sprintf('<polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#d4a657"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#b8893f"/>', $cx - 22, $g, $cx, $g - 40, $cx + 22, $g, $cx, $g - 40, $cx + 22, $g, $cx + 4, $g),
            'hanging_gardens' => sprintf('<rect x="%.1f" y="%d" width="40" height="12" fill="#a8a29e"/><rect x="%.1f" y="%d" width="28" height="12" fill="#a8a29e"/><rect x="%.1f" y="%d" width="16" height="12" fill="#a8a29e"/><rect x="%.1f" y="%d" width="40" height="3" fill="#16a34a"/><rect x="%.1f" y="%d" width="28" height="3" fill="#16a34a"/><rect x="%.1f" y="%d" width="16" height="3" fill="#16a34a"/>', $cx - 20, $g - 12, $cx - 14, $g - 24, $cx - 8, $g - 36, $cx - 20, $g - 14, $cx - 14, $g - 26, $cx - 8, $g - 38),
            'great_library' => sprintf('<rect x="%.1f" y="%d" width="40" height="26" fill="#f5f5f4"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#e7e5e4"/>%s', $cx - 20, $g - 26, $cx - 23, $g - 26, $cx, $g - 38, $cx + 23, $g - 26, implode('', array_map(fn ($i) => sprintf('<rect x="%.1f" y="%d" width="3" height="26" fill="#a8a29e"/>', $cx - 18 + $i * 8, $g - 26), range(0, 4)))),
            'colossus' => sprintf('<rect x="%.1f" y="%d" width="14" height="6" fill="#78716c"/><rect x="%.1f" y="%d" width="6" height="26" fill="#ca8a04"/><circle cx="%.1f" cy="%d" r="4" fill="#ca8a04"/><rect x="%.1f" y="%d" width="3" height="14" fill="#ca8a04" transform="rotate(-30 %.1f %d)"/><circle cx="%.1f" cy="%d" r="2.5" fill="#fde68a"/>', $cx - 7, $g - 6, $cx - 3, $g - 32, $cx, $g - 36, $cx + 2, $g - 44, $cx + 2, $g - 30, $cx + 8, $g - 46),
            'stonehenge' => implode('', array_map(fn ($i) => sprintf('<rect x="%.1f" y="%d" width="5" height="18" fill="#9ca3af"/><rect x="%.1f" y="%d" width="5" height="18" fill="#9ca3af"/><rect x="%.1f" y="%d" width="14" height="4" fill="#9ca3af"/>', $cx - 20 + $i * 16, $g - 18, $cx - 11 + $i * 16, $g - 18, $cx - 21 + $i * 16, $g - 22), range(0, 2))),
            'oracle' => sprintf('<rect x="%.1f" y="%d" width="30" height="16" fill="#f5f5f4"/><path d="M%.1f %d a15 12 0 0 1 30 0 z" fill="#fbbf24"/>%s', $cx - 15, $g - 16, $cx - 15, $g - 16, implode('', array_map(fn ($i) => sprintf('<rect x="%.1f" y="%d" width="2.5" height="16" fill="#a8a29e"/>', $cx - 13 + $i * 7, $g - 16), range(0, 3)))),
            'great_wall' => sprintf('<path d="M%.1f %d q10 -14 20 -4 t20 -4 t20 6" fill="none" stroke="#a8a29e" stroke-width="7"/><path d="M%.1f %d q10 -14 20 -4 t20 -4 t20 6" fill="none" stroke="#d6d3d1" stroke-width="2" stroke-dasharray="3 3"/>', $cx - 30, $g - 10, $cx - 30, $g - 14),
            'notre_dame' => sprintf('<rect x="%.1f" y="%d" width="36" height="24" fill="#e7e5e4"/><rect x="%.1f" y="%d" width="9" height="38" fill="#d6d3d1"/><rect x="%.1f" y="%d" width="9" height="38" fill="#d6d3d1"/><circle cx="%.1f" cy="%d" r="5" fill="#60a5fa" stroke="#1e3a8a" stroke-width="1"/><path d="M%.1f %d a4 6 0 0 1 8 0 v8 h-8 z" fill="#1e293b"/>', $cx - 18, $g - 24, $cx - 18, $g - 38, $cx + 9, $g - 38, $cx, $g - 16, $cx - 4, $g - 8),
            'machu_picchu' => sprintf('<polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#4d7c0f"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#65a30d"/>%s', $cx - 26, $g, $cx - 6, $g - 40, $cx + 14, $g, $cx - 2, $g, $cx + 14, $g - 30, $cx + 28, $g, implode('', array_map(fn ($i) => sprintf('<rect x="%.1f" y="%d" width="%d" height="3" fill="#a8a29e"/>', $cx - 12 + $i * 2, $g - 8 - $i * 6, 14 - $i * 2), range(0, 4)))),
            'angkor_wat' => sprintf('<rect x="%.1f" y="%d" width="44" height="12" fill="#78716c"/>%s', $cx - 22, $g - 12, implode('', array_map(fn ($i) => sprintf('<polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#a8a29e" stroke="#44403c" stroke-width="0.8"/>', $cx - 18 + $i * 12, $g - 12, $cx - 12 + $i * 12, $g - 12 - ($i === 1 ? 30 : 20), $cx - 6 + $i * 12, $g - 12), range(0, 2)))),
            // Caravanserai: a domed gate with a camel waiting outside.
            'silk_road' => sprintf('<rect x="%.1f" y="%d" width="34" height="20" fill="#d6b370"/><path d="M%.1f %d a7 8 0 0 1 14 0 v12 h-14 z" fill="#78350f"/><path d="M%.1f %d a9 7 0 0 1 18 0 z" fill="#b45309"/><path d="M%.1f %d h10 m-8 0 v-6 q3 -5 6 0 v6 m2 -6 q2 -3 4 -1" fill="none" stroke="#a16207" stroke-width="2" stroke-linecap="round"/>',
                $cx - 17, $g - 20, $cx - 7, $g - 12, $cx - 9, $g - 20, $cx + 14, $g, ),
            // Temple of Artemis: a long colonnade under a low pediment.
            'temple_of_artemis' => sprintf('<rect x="%.1f" y="%d" width="42" height="4" fill="#e7e5e4"/>%s<polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#f5f5f4" stroke="#a8a29e" stroke-width="0.8"/>',
                $cx - 21, $g - 4, implode('', array_map(fn ($i) => sprintf('<rect x="%.1f" y="%d" width="3" height="20" fill="#f5f5f4"/>', $cx - 19 + $i * 6.3, $g - 24), range(0, 6))), $cx - 23, $g - 24, $cx, $g - 34, $cx + 23, $g - 24),
            // Art of War: a tiered pagoda flying a red banner.
            'art_of_war' => sprintf('<rect x="%.1f" y="%d" width="16" height="10" fill="#7f1d1d"/><polygon points="%.1f,%d %.1f,%d %.1f,%d %.1f,%d" fill="#292524"/><rect x="%.1f" y="%d" width="12" height="9" fill="#991b1b"/><polygon points="%.1f,%d %.1f,%d %.1f,%d %.1f,%d" fill="#292524"/><line x1="%.1f" y1="%d" x2="%.1f" y2="%d" stroke="#d6d3d1" stroke-width="1.2"/><polygon points="%.1f,%d %.1f,%d %.1f,%d" fill="#ef4444"/>',
                $cx - 8, $g - 10, $cx - 13, $g - 10, $cx + 13, $g - 10, $cx + 8, $g - 15, $cx - 8, $g - 15, $cx - 6, $g - 24, $cx - 10, $g - 24, $cx + 10, $g - 24, $cx + 6, $g - 29, $cx - 6, $g - 29, $cx, $g - 29, $cx, $g - 44, $cx, $g - 44, $cx + 10, $g - 41, $cx, $g - 38),
            // Grand Expedition: a carrack under full sail.
            'grand_expedition' => sprintf('<path d="M%1$.1f %2$d h40 l-7 9 h-26 z" fill="#78350f"/><rect x="%3$.1f" y="%4$d" width="1.6" height="36" fill="#44403c"/>'
                .'<path d="M%5$.1f %6$d h22 q3 6 0 12 h-22 q2 -6 0 -12 z" fill="#f5f5f4" stroke="#a8a29e" stroke-width="0.6"/>'
                .'<path d="M%7$.1f %8$d h16 q2 5 0 10 h-16 q2 -5 0 -10 z" fill="#e7e5e4" stroke="#a8a29e" stroke-width="0.6"/>'
                .'<polygon points="%9$.1f,%10$d %11$.1f,%12$d %9$.1f,%13$d" fill="#ef4444"/>',
                $cx - 20, $g - 9, $cx - 0.8, $g - 45, $cx - 11, $g - 24, $cx - 8, $g - 38, $cx, $g - 45, $cx + 9, $g - 42, $g - 39),
            default => sprintf('<rect x="%.1f" y="%d" width="30" height="30" fill="#fbbf24"/>', $cx - 15, $g - 30),
        };
    }
}
