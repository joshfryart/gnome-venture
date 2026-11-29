<?php
declare(strict_types=1);
/**
 * 2.8.101 Stop art states (claude/proposal-stop-states.md, slices 1, 4, 5 and 6). Behind `stop_art_states_open` (default 1) and lasting marks
 * (`stop_marks_open`): with either off every stop picture is as before and nothing here changes a page.
 *
 * Per gnome and stop, computed on each view, never stored (section 2):
 *   fixed    the Repairs bar is latched (for good); a market town, the hub, a wonder / delve / lair (not stops here)
 *   work     Repairs >= STOP_ART_WORK_AT, or the gnome's home village, or a stop the gnome knows well (stop_fam_level local / pillar): floors
 *   ruin     everything else the gnome has stood at
 *   unknown  no stamp yet (maps, the trail strip; the Here page stamps on arrival, so the first picture is the ruin)
 * Havens keep their own ruin (landmarks.ruined): ruin = ruined and no repair started, work = a repair with a stage done, fixed = rebuilt by this
 * gnome or never ruined.
 * Layers (2.2): stocked / merry (Larder / Cheer latched), stocked1 / merry1 (50 or more, not latched), lamp (stop tier >= 1, shared).
 * Pictures: the state twin when it is drawn (here-<key>-<state>.png, here-stop-<kind>-<state>.png, stop-<kind>-<state>.png,
 * stops/<kind>-<state>.png, map/state-<state>.png, wonders/work/...), else the fixed picture under a CSS filter (.sart-filter) plus a badge.
 * Owner's decisions: the catalogue type draws the picture (stop_art_types_sync, once); off-road villages use the kind + landscape scenes too
 * (here_kind); local / pillar and the home village floor at work; one under-repair picture. Towns: town_states.php.
 */

require_once __DIR__ . '/stop_marks.php';

const STOP_ART_WORK_AT = 34;
const STOP_ART_HALF_AT = 50;
const STOP_ART_STEPS = ['ruin' => ['🏚️', 'Ruined'], 'work' => ['🔨', 'Being worked on'], 'fixed' => ['🌟', 'Fixed']];
const STOP_ART_WREN_NOTE = 'Every roof you see sagging is somebody\'s job nobody took. Mend what you like, in any order. I draw them as I find them.';

function stop_art_on(): bool
{
    return stop_marks_on() && setting('stop_art_states_open') === '1';
}

/** Per-request cache. */
function &stop_art_cache(): array
{
    static $c = ['state' => [], 'stamps' => [], 'home' => []];
    return $c;
}

function stop_art_reset(): void
{
    $c = &stop_art_cache();
    $c = ['state' => [], 'stamps' => [], 'home' => []];
}

function stop_art_word(string $state): string
{
    return $state === 'unknown' ? 'Not visited yet' : (STOP_ART_STEPS[$state][1] ?? '');
}

/** Has the gnome stood at this stop (a passport stamp)? One query per gnome per request. */
function stop_art_stamped(int $uid, int $lid): bool
{
    $c = &stop_art_cache();
    if (!isset($c['stamps'][$uid])) $c['stamps'][$uid] = array_fill_keys(array_map('intval', q('SELECT location_id FROM stop_stamps WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN)), true);
    return isset($c['stamps'][$uid][$lid]);
}

function stop_art_home(int $uid): int
{
    $c = &stop_art_cache();
    return $c['home'][$uid] ??= (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
}

/** 'fixed', 'work', 'ruin' or 'unknown' (section 2). Off, no gnome, or not a village / haven: 'fixed'. */
function stop_art_state(int $uid, array $node): string
{
    if (!stop_art_on() || $uid < 1) return 'fixed';
    $kind = (string)($node['kind'] ?? '');
    if (!in_array($kind, ['village', 'haven'], true)) return 'fixed';   // towns: town_states.php; wonders, delves, lairs: their own ruin
    $lid = (int)($node['id'] ?? 0);
    $c = &stop_art_cache();
    $k = $uid . ':' . $lid;
    if (isset($c['state'][$k])) return $c['state'][$k];
    if ($kind === 'haven') return $c['state'][$k] = stop_art_haven_state($uid, $lid);
    $home = $lid === stop_art_home($uid);
    if (isset(mark_latched($uid, $lid)['repairs'])) return $c['state'][$k] = 'fixed';
    if (!$home && !stop_art_stamped($uid, $lid)) return $c['state'][$k] = 'unknown';
    if ($home || mark_bar_get($uid, $lid, 'repairs') >= STOP_ART_WORK_AT) return $c['state'][$k] = 'work';
    require_once __DIR__ . '/stop_living.php';
    return $c['state'][$k] = in_array(stop_fam_level($uid, $lid), ['local', 'pillar'], true) ? 'work' : 'ruin';   // owner's decision 3: computed, never stored
}

/** A haven: its landmark ruin, per gnome. */
function stop_art_haven_state(int $uid, int $lid): string
{
    $lm = q_one("SELECT * FROM landmarks WHERE location_id = ? AND kind = 'haven' LIMIT 1", [$lid]);
    if (!$lm || empty($lm['ruined'])) return stop_art_stamped($uid, $lid) ? 'fixed' : 'unknown';
    require_once __DIR__ . '/rebuild.php';
    if (landmark_rebuilt_by($lm, $uid)) return 'fixed';
    $stage = (int)q_val('SELECT stage FROM landmark_repairs WHERE user_id = ? AND landmark_id = ? AND dropped_at IS NULL', [$uid, (int)$lm['id']]);
    if ($stage >= 1) return 'work';
    return stop_art_stamped($uid, $lid) ? 'ruin' : 'unknown';
}

/** The state where the gnome stands: arriving stamps the passport, so 'unknown' reads as the ruin it is. */
function stop_art_state_here(int $uid, array $node): string
{
    $s = stop_art_state($uid, $node);
    return $s === 'unknown' ? 'ruin' : $s;
}

/** The life layers of 2.2 (stocked, merry, stocked1, merry1, lamp). [] when off or not a stop. */
function stop_art_layers(int $uid, array $node): array
{
    if (!stop_art_on() || $uid < 1 || !in_array((string)($node['kind'] ?? ''), ['village', 'haven'], true)) return [];
    $lid = (int)$node['id'];
    $out = [];
    $held = mark_latched($uid, $lid);
    foreach (['larder' => 'stocked', 'cheer' => 'merry'] as $bar => $layer) {
        if (isset($held[$bar])) $out[] = $layer;
        elseif (mark_bar_get($uid, $lid, $bar) >= STOP_ART_HALF_AT) $out[] = $layer . '1';
    }
    require_once __DIR__ . '/stop_adopt.php';
    if (stop_tier($lid) >= 1) $out[] = 'lamp';   // shared: every gnome sees the lit post
    return $out;
}

// ---------------------------------------------------------------- pictures

/** The scene file (under assets/img/scenes) for a layout key in a state: here-<key>-<state>.png, then here-stop-<kind>-<state>.png, else the fixed file. */
function stop_art_scene(string $key, string $state): string
{
    require_once __DIR__ . '/here_layout.php';
    $fixed = here_layout_file($key);
    if (!in_array($state, ['ruin', 'work'], true)) return $fixed;
    $dir = APP_ROOT . '/assets/img/scenes/';
    $tries = [substr($fixed, 0, -4) . '-' . $state . '.png'];
    if (preg_match('/^stop-([a-z0-9_]+)-/', $key, $m)) $tries[] = 'here-stop-' . $m[1] . '-' . $state . '.png';
    foreach ($tries as $f) if (is_file($dir . $f)) return $f;
    return $fixed;
}

/** The small picture (path from the web root): stops/<type>-<state>.png when drawn, else the fixed stops/<type>.png. */
function stop_art_small(string $type, string $state): string
{
    $type = preg_replace('/[^a-z0-9_-]/', '', $type) ?: 'camp';
    if (in_array($state, ['ruin', 'work'], true) && is_file(APP_ROOT . '/assets/img/stops/' . $type . '-' . $state . '.png')) return 'assets/img/stops/' . $type . '-' . $state . '.png';
    return 'assets/img/stops/' . $type . '.png';
}

/** Is the picture a drawn twin (else the fixed one under the filter)? */
function stop_art_is_twin(string $file, string $state): bool
{
    return in_array($state, ['ruin', 'work'], true) && str_contains($file, '-' . $state . '.png');
}

/** CSS classes for a picture in a state: sart-<state>, plus sart-filter when the fixed picture stands in. */
function stop_art_cls(string $file, string $state): string
{
    return 'sart-' . $state . (in_array($state, ['ruin', 'work'], true) && !stop_art_is_twin($file, $state) ? ' sart-filter' : '');
}

/** The trail strip / route menu picture of a place: the real stop type in its state; unknown = the "?" ghost. '' when off or not a stop. */
function stop_art_route_img(array $loc, string $class, int $uid): string
{
    if (!stop_art_on() || $uid < 1 || !in_array((string)($loc['kind'] ?? ''), ['village', 'haven'], true)) return '';
    $full = isset($loc['stop_type']) ? $loc : (q_one('SELECT * FROM locations WHERE id = ?', [(int)$loc['id']]) ?: $loc);
    $st = stop_art_state($uid, $full);
    if ($st === 'unknown') return '<span class="' . e($class) . ' sart-q sart-unknown" aria-hidden="true">?</span>';
    $src = stop_art_small(stop_type_of($full), $st);
    return '<img class="' . e($class . ' ' . stop_art_cls($src, $st)) . '" src="' . e(url($src)) . '" alt="" aria-hidden="true" title="' . e(stop_art_word($st)) . '">';
}

/** A state badge for a region map marker (SVG, at the marker's lower left). '' when off or not a village / haven stop. */
function stop_art_badge_svg(int $uid, array $loc, int $r): string
{
    if (!stop_art_on() || !in_array((string)($loc['kind'] ?? ''), ['village', 'haven'], true)) return '';
    $st = stop_art_state($uid, $loc);
    $x = -$r + 1; $y = $r - 1;
    $img = 'assets/img/map/state-' . $st . '.png';
    if (is_file(APP_ROOT . '/' . $img)) return '<image class="sart-b sart-b-' . $st . '" href="' . e(url($img)) . '" x="' . ($x - 6) . '" y="' . ($y - 6) . '" width="12" height="12" image-rendering="pixelated"><title>' . e(stop_art_word($st)) . '</title></image>';
    $col = ['unknown' => ['#a39f8f', '#5b574b'], 'ruin' => ['#8b8680', '#3b2f2a'], 'work' => ['#e8a317', '#6b4a00'], 'fixed' => ['#f5cf6a', '#3f8f3f']][$st];
    $glyph = ['unknown' => '?', 'ruin' => '×', 'work' => '⚒', 'fixed' => '✓'][$st];
    return '<g class="sart-b sart-b-' . $st . '" transform="translate(' . $x . ' ' . $y . ')"><title>' . e(stop_art_word($st)) . '</title><circle r="5" fill="' . $col[0] . '" stroke="' . $col[1] . '" stroke-width="1.4"/>'
        . '<text y="2.6" text-anchor="middle" font-size="7" font-weight="700" fill="' . $col[1] . '">' . $glyph . '</text></g>';
}

/** A small state tag in HTML (lists, the Almanac). '' when off. */
function stop_art_tag_html(int $uid, array $loc): string
{
    if (!stop_art_on() || !in_array((string)($loc['kind'] ?? ''), ['village', 'haven'], true)) return '';
    $st = stop_art_state($uid, $loc);
    return '<span class="sart-tag sart-tag-' . $st . '">' . e(trim(($st === 'unknown' ? '❔' : STOP_ART_STEPS[$st][0]) . ' ' . stop_art_word($st))) . '</span>';
}

// ---------------------------------------------------------------- the banner and the caption

/** The stop's state array for town_state_banner_html: the ladder, what the Larder and Cheer latches add, the next step with the real Repairs numbers. */
function stop_art_info(int $uid, array $node): array
{
    $st = stop_art_state_here($uid, $node);
    $lid = (int)$node['id'];
    $haven = ($node['kind'] ?? '') === 'haven';
    $rep = mark_bar_get($uid, $lid, 'repairs');
    $held = mark_latched($uid, $lid);
    $bit = function (string $bar, string $word, string $adds) use ($uid, $lid, $held): string {
        return isset($held[$bar]) ? $word . ' full: ' . $adds . ' are up for good.' : 'Fill ' . $word . ' for ' . $adds . ' (' . $word . ' ' . mark_bar_get($uid, $lid, $bar) . ' of 100).';
    };
    $means = $bit('larder', 'Larder', 'crates and sacks by the door') . ' ' . $bit('cheer', 'Cheer', 'bunting and lanterns');
    if ($st === 'fixed') $next = 'Mended for good. Nothing here can fall back.';
    elseif ($haven) $next = $st === 'ruin' ? 'Take on the repair here to start mending it.' : 'Finish the repair stages to make it safe.';
    elseif ($st === 'work' && $rep < STOP_ART_WORK_AT) $next = 'Fill Repairs to 100 to mend it for good (Repairs ' . $rep . ' of 100). You know this place well, so the work has started.';
    elseif ($st === 'work') $next = 'Fill Repairs to 100 to mend it for good (Repairs ' . $rep . ' of 100).';
    else $next = 'Raise Repairs to ' . STOP_ART_WORK_AT . ' to get the scaffolding up (Repairs ' . $rep . ' of ' . STOP_ART_WORK_AT . ').';
    $steps = [];
    foreach (STOP_ART_STEPS as $k => [$i, $w]) $steps[$k] = [$i, $w];
    return ['key' => $st, 'steps' => $steps, 'kicker' => 'Stop state', 'means' => $means, 'next' => $next];
}

/** The banner for a village or haven stop ('' when off or not one). */
function stop_art_banner_html(int $uid, array $node): string
{
    if (!stop_art_on() || !in_array((string)($node['kind'] ?? ''), ['village', 'haven'], true)) return '';
    require_once __DIR__ . '/town_states.php';
    return town_state_banner_html(stop_art_info($uid, $node), (string)$node['name']);
}

/** The state tag for the stop page's header chips (where the gnome stands). */
function stop_art_here_tag_html(int $uid, array $node): string
{
    if (!stop_art_on()) return '';
    require_once __DIR__ . '/town_states.php';
    return town_state_tag_html(stop_art_info($uid, $node));
}

/** Under the Here picture: the stop-state card (stop_art_card_html; 2.9.81). '' when off or not a stop. */
function stop_art_caption_html(int $uid, array $node, array $layers = []): string
{
    return stop_art_card_html($uid, $node, $layers);
}

/** The card for where the gnome stands now (for background replies: town.php's Do here / Rest stop JSON, dockstate.php). '' when off or not at a stop. */
function stop_art_card_here(array $u): string
{
    if (!stop_art_on()) return '';
    if (!function_exists('player_node')) require_once __DIR__ . '/adventure.php';
    $u = q_one('SELECT * FROM users WHERE id = ?', [(int)$u['id']]) ?: $u;
    $node = player_node($u);
    if (!in_array((string)($node['kind'] ?? ''), ['village', 'haven'], true)) return '';
    stop_art_reset(); mark_latched((int)$u['id'], (int)$node['id'], true);
    return stop_art_card_html((int)$u['id'], $node, stop_art_layers((int)$u['id'], $node));
}

/** The numbers behind the card: [now, max, label, the 'work' mark] of the Repairs bar (a village) or the repair stages (a haven). max 0 = no bar (a haven that never fell). */
function stop_art_card_nums(int $uid, array $node, string $st): array
{
    $lid = (int)$node['id'];
    if (($node['kind'] ?? '') !== 'haven') return [mark_bar_get($uid, $lid, 'repairs'), 100, 'Repairs', STOP_ART_WORK_AT];
    require_once __DIR__ . '/rebuild.php';
    $all = count(REBUILD_STAGES);
    $lm = q_one("SELECT * FROM landmarks WHERE location_id = ? AND kind = 'haven' LIMIT 1", [$lid]);
    if (!$lm || empty($lm['ruined'])) return [0, 0, 'Stage', 1];
    if ($st === 'fixed') return [$all, $all, 'Stage', 1];
    $n = (int)q_val('SELECT stage FROM landmark_repairs WHERE user_id = ? AND landmark_id = ? AND dropped_at IS NULL', [$uid, (int)$lm['id']]);
    return [max(0, min($all, $n)), $all, 'Stage', 1];
}

/** A fill that the page script (assets/hubscene.js, gvSartBars) sets to data-v of data-m and animates from the value it last saw; the class is the no-script width (steps of 5). */
function stop_art_fill(string $key, int $v, int $max, string $cls): string
{
    $pct = $max > 0 ? (int)round(100 * $v / $max) : 0;
    return '<span class="' . $cls . ' sartw' . (int)(round($pct / 5) * 5) . '" data-sfill="' . e($key) . '" data-v="' . $v . '" data-m="' . $max . '"></span>';
}

/**
 * 2.9.81 (owner: "a bar that loads as you work, auto update, slightly more info"): the stop-state card under the villagers (landscape) or the picture.
 * Row 1: the state word and "Repairs 46 of 100" (a haven: "Stage 1 of 4"). Row 2: the bar (role=progressbar), a tick at the 'work' mark, the end 'fixed'.
 * Row 3: Larder and Cheer as mini bars (n/100, or "full"), and a lamp chip. Row 4: one line of what the next step does (stop_art_info's next, trimmed).
 * data-sart-lid / -now / -max / -state: the page script animates the fill from the last value it saw at this stop; tests read them. '' when off or not a stop.
 */
function stop_art_card_html(int $uid, array $node, array $layers = []): string
{
    if (!stop_art_on() || $uid < 1 || !in_array((string)($node['kind'] ?? ''), ['village', 'haven'], true)) return '';
    $st = stop_art_state_here($uid, $node);
    $lid = (int)$node['id'];
    $haven = ($node['kind'] ?? '') === 'haven';
    $info = stop_art_info($uid, $node);
    [$now, $max, $lab, $mark] = stop_art_card_nums($uid, $node, $st);
    $num = $max > 0 ? $lab . ' ' . $now . ' of ' . $max : '';
    $h = '<div class="sart-cap sartcard sart-cap-' . $st . '" data-sart-lid="' . $lid . '" data-sart-now="' . $now . '" data-sart-max="' . $max . '" data-sart-state="' . $st . '">'
        . '<p class="sartc-top"><b class="sartc-word">' . STOP_ART_STEPS[$st][0] . ' ' . e(stop_art_word($st)) . '</b>'
        . ($num !== '' ? ' <span class="sartc-num">' . e($num) . '</span>' : '') . '</p>';
    if ($max > 0) {
        $h .= '<div class="sartc-bar" role="progressbar" aria-label="' . e($haven ? 'Repair stages' : 'Repairs') . '" aria-valuemin="0" aria-valuemax="' . $max . '" aria-valuenow="' . $now . '" aria-valuetext="' . e($num . ': ' . stop_art_word($st)) . '">'
            . stop_art_fill($lid . ':main', $now, $max, 'sartc-fill')
            . '<span class="sartc-tick' . ($haven ? ' sartc-tick-h' : '') . '" aria-hidden="true"></span></div>'
            . '<p class="sartc-marks" aria-hidden="true"><span class="sartc-mwork' . ($haven ? ' sartc-tick-h' : '') . '">work</span><span class="sartc-mfixed">fixed</span></p>';
    }
    $held = mark_latched($uid, $lid);
    $chips = '';
    foreach (['larder' => 'stocked', 'cheer' => 'merry'] as $bar => $word) {
        [$ico, $name] = [['larder' => '🧺', 'cheer' => '🎈'][$bar], ucfirst($bar)];
        $v = mark_bar_get($uid, $lid, $bar);
        $full = isset($held[$bar]);
        $chips .= '<span class="sartc-chip' . ($full ? ' is-full' : '') . '"><span class="sartc-cn">' . $ico . ' ' . $name . '</span>'
            . '<span class="sartc-mini" role="progressbar" aria-label="' . $name . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $v . '" aria-valuetext="' . e($name . ' ' . ($full ? 'full: ' . $word : $v . ' of 100')) . '">' . stop_art_fill($lid . ':' . $bar, $v, 100, 'sartc-mfill') . '</span>'
            . '<span class="sartc-cv">' . e($full ? 'full · ' . $word : $v . '/100') . '</span></span>';
    }
    if (in_array('lamp', $layers, true)) $chips .= '<span class="sartc-chip sartc-lamp">🏮 lamp lit</span>';
    $h .= '<p class="sartc-chips">' . $chips . '</p>';
    $next = stop_art_next_line($uid, $node, $st, $info, $now, $max, $mark);
    if ($next !== '') $h .= '<p class="sartc-next">' . e($next) . '</p>';
    return $h . '</div>';
}

/** The card's one line of what the next step does: stop_art_info's next step without its numbers (the bar shows them) and what is left to go; fixed: the Larder or Cheer step. */
function stop_art_next_line(int $uid, array $node, string $st, array $info, int $now, int $max, int $mark): string
{
    $lid = (int)$node['id'];
    $first = fn(string $s) => trim((string)preg_replace('/\s*\([^)]*\)/', '', (string)preg_split('/(?<=\.)\s/', $s)[0]));
    if ($st === 'fixed') {
        $held = mark_latched($uid, $lid);
        if (!isset($held['larder'])) return 'Fill Larder for crates and sacks by the door (' . (100 - mark_bar_get($uid, $lid, 'larder')) . ' to go).';
        if (!isset($held['cheer'])) return 'Larder full: the shelves are stocked. Fill Cheer for bunting and lanterns (' . (100 - mark_bar_get($uid, $lid, 'cheer')) . ' to go).';
        return 'Mended, stocked and merry for good.';
    }
    $line = $first((string)$info['next']);
    if ($max <= 0 || $line === '') return $line;
    $goal = ($node['kind'] ?? '') === 'haven' ? $max : ($st === 'ruin' ? $mark : $max);
    $left = max(0, $goal - $now);
    if ($left > 0 && $left !== $goal && !(($node['kind'] ?? '') === 'haven' && $st === 'ruin')) $line = rtrim($line, '.') . ' (' . $left . ' to go).';
    return $line;
}

/** The overlay layers on the Here picture (opts['dress'] of hub_scene), only where a dress picture is drawn: here-stop-dress-<layer>-<landscape>.png. */
function stop_art_dress(array $L, array $layers, string $landscape): array
{
    $box = null;
    foreach ($L['spots'] ?? [] as $s) if (($s['k'] ?? '') === 'do' && isset($s['box'])) { $box = $s['box']; break; }
    if (!$box) return [];
    [$bx, $by, $bw, $bh] = array_map('intval', array_values($box) + [0, 0, 0, 0]);
    $out = [];
    foreach ($layers as $layer) {
        $base = rtrim($layer, '1');
        $f = 'assets/img/scenes/here-stop-dress-' . $layer . '-' . $landscape . '.png';
        if (!is_file(APP_ROOT . '/' . $f)) continue;
        [$w, $h] = @getimagesize(APP_ROOT . '/' . $f) ?: [0, 0];
        if ($w < 1) continue;
        $y = $base === 'merry' ? $by - (int)($h / 2) : $by + $bh - $h;   // merry on the top edge, stocked at the foot
        $out[] = ['k' => 'sart-' . $layer, 'src' => url($f), 'x' => $bx + ($base === 'merry' ? (int)(($bw - $w) / 2) : 0), 'y' => $y, 'w' => $w, 'h' => $h];
    }
    return $out;
}

// ---------------------------------------------------------------- decision 1: the catalogue type

/** Write the catalogue type (data/stop_perks.txt) into locations.stop_type for every village that has one. Returns rows changed (0 on a second run). */
function stop_art_types_sync(): int
{
    require_once __DIR__ . '/stops.php';   // stops_file_rows() / stop_types(): the boot step runs before any page has loaded stops.php
    $cat = [];
    foreach (mark_catalogue() as $p) if ($p['loc_id'] > 0 && isset(stop_types()[$p['type']])) $cat[$p['loc_id']] = $p['type'];
    $n = 0;
    foreach (q("SELECT id, stop_type FROM locations WHERE kind = 'village'")->fetchAll() as $l) {
        $t = $cat[(int)$l['id']] ?? '';
        if ($t === '' || (string)$l['stop_type'] === $t) continue;
        q('UPDATE locations SET stop_type = ? WHERE id = ?', [$t, (int)$l['id']]);
        $n++;
    }
    set_setting('stop_art_types_done', '1');
    return $n;
}

// ---------------------------------------------------------------- Wren (slice 6)

/** The flash line when a Repairs add crosses STOP_ART_WORK_AT or latches ('' otherwise). */
function stop_art_change_line(int $before, int $after, bool $latched, string $stop): string
{
    if ($latched) return '🌟 ' . $stop . ' is mended. Wren pastes the old drawing beside the new one.';
    if ($before < STOP_ART_WORK_AT && $after >= STOP_ART_WORK_AT) return '🔨 The scaffolding is up at ' . $stop . '. Wren has started a fresh drawing.';
    return '';
}

/** ['fixed' => n, 'work' => n, 'ruin' => n, 'n' => villages] of a region for a gnome (unknown counts as ruin). */
function stop_art_region_counts(int $uid, int $rid): array
{
    $out = ['fixed' => 0, 'work' => 0, 'ruin' => 0, 'n' => 0];
    foreach (q("SELECT * FROM locations WHERE region_id = ? AND kind = 'village'", [$rid])->fetchAll() as $l) {
        $s = stop_art_state($uid, $l);
        $out[$s === 'unknown' ? 'ruin' : $s]++;
        $out['n']++;
    }
    return $out;
}

/** Wren's area page: "Mended 4 of 12 · under repair 3 · still in ruins 5" and her cover note. For looks only; behind seals_open. */
function stop_art_count_html(int $uid, int $rid): string
{
    if (!stop_art_on() || setting('seals_open') !== '1' || $rid < 1) return '';
    $c = stop_art_region_counts($uid, $rid);
    if ($c['n'] < 1) return '';
    return '<div class="sart-count"><p class="help">🏡 Mended ' . $c['fixed'] . ' of ' . $c['n'] . ' · under repair ' . $c['work'] . ' · still in ruins ' . $c['ruin'] . '</p>'
        . '<p class="sart-wren">✉️ <b>Wren:</b> “' . e(STOP_ART_WREN_NOTE) . '”</p></div>';
}

/** The Almanac stop page: "as you found it" (the ruin picture) beside "as it stands", with the gnome's game day of the latch. '' until fixed by the latch. */
function stop_art_almanac_pair_html(int $uid, array $loc): string
{
    if (!stop_art_on() || ($loc['kind'] ?? '') !== 'village') return '';
    $st = stop_art_state($uid, $loc);
    $type = stop_type_of($loc);
    $now = stop_art_file($type, $st === 'unknown' ? 'ruin' : $st);
    if ($st !== 'fixed') return '<p class="sart-alm">' . stop_art_tag_html($uid, $loc) . '</p>';
    $row = mark_latched($uid, (int)$loc['id'])['repairs'] ?? null;
    $was = stop_art_file($type, 'ruin');
    $fig = fn(string $f, string $cap, string $state) => $f === '' ? '' : '<figure class="sart-fig"><img class="pix ' . e(stop_art_cls($f, $state)) . '" src="' . e(url('assets/img/scenes/' . $f)) . '" alt="' . e($cap) . '" loading="lazy" decoding="async"><figcaption>' . e($cap) . '</figcaption></figure>';
    return '<div class="sart-pair">' . $fig($was, 'As you found it', 'ruin') . $fig($now, 'As it stands', 'fixed')
        . ($row ? '<p class="help">Mended on ' . e((string)$row['filled_on']) . '.</p>' : '') . '</div>';
}
