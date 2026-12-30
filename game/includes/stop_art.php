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
 * gnome or never ruined. Stop jobs (plan-stop-jobs.md 8g): an open (never ruined) haven that is a job place goes by its repair job like a village,
 * read from the Repairs bar the job writes: ruin = stage 1 not done (under STOP_ART_WORK_AT), work = stage 1 or 2 done, fixed = the job done
 * (latched). No home or "knows it well" floor there. With stop_jobs_on 0 such a haven is 'fixed' as before.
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
const STOP_ART_WREN_NOTE = 'None of these is anybody’s fault, and none is anybody’s job. That’s how they got like this. Start wherever you like. I draw them as I find them.';

function stop_art_on(): bool
{
    return stop_marks_on() && setting('stop_art_states_open') === '1';
}

/** The three steps of a stop, by the rules in force. */
function stop_art_steps(): array
{
    return mend_on() ? ['ruin' => ['🏚️', 'Ruined'], 'work' => ['🔨', 'Mending'], 'fixed' => ['🌟', 'Mended']] : STOP_ART_STEPS;
}

/** Per-request cache. */
function &stop_art_cache(): array
{
    static $c = ['state' => [], 'stamps' => [], 'home' => [], 'jobhaven' => []];
    return $c;
}

function stop_art_reset(): void
{
    $c = &stop_art_cache();
    $c = ['state' => [], 'stamps' => [], 'home' => [], 'jobhaven' => []];
}

function stop_art_word(string $state): string
{
    return $state === 'unknown' ? 'Not visited yet' : (stop_art_steps()[$state][1] ?? '');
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
    if ($kind === 'haven') {
        if (!stop_art_job_haven($node)) return $c['state'][$k] = stop_art_haven_state($uid, $lid);
        if (isset(mark_latched($uid, $lid)['repairs'])) return $c['state'][$k] = 'fixed';   // an open haven with a repair job: by the job, like a village
        if (!stop_art_stamped($uid, $lid)) return $c['state'][$k] = 'unknown';
        return $c['state'][$k] = mark_bar_get($uid, $lid, 'repairs') >= STOP_ART_WORK_AT ? 'work' : 'ruin';
    }
    $home = $lid === stop_art_home($uid);
    if (isset(mark_latched($uid, $lid)['repairs'])) return $c['state'][$k] = 'fixed';
    if (!$home && !stop_art_stamped($uid, $lid)) return $c['state'][$k] = 'unknown';
    if (mend_on()) {   // no floor for home or old friends: a village is a ruin until it is cleared; one without steps looks like its region
        if (($code = mend_hamlet($node)) !== '') return $c['state'][$k] = mend_region_look($uid, $code);
        return $c['state'][$k] = mark_bar_get($uid, $lid, 'repairs') >= STOP_ART_WORK_AT ? 'work' : 'ruin';
    }
    if ($home || mark_bar_get($uid, $lid, 'repairs') >= STOP_ART_WORK_AT) return $c['state'][$k] = 'work';
    require_once __DIR__ . '/stop_living.php';
    return $c['state'][$k] = in_array(stop_fam_level($uid, $lid), ['local', 'pillar'], true) ? 'work' : 'ruin';   // owner's decision 3: computed, never stored
}

/**
 * Stop jobs: an open haven whose picture follows its repair job: a haven that is a job place (stop_jobs_on 1, a menu and a job row) and whose
 * landmark is not ruined. A ruined haven keeps its landmark rebuild (stop_art_haven_state). A node without its slug is read again by id.
 */
function stop_art_job_haven(array $node): bool
{
    if (($node['kind'] ?? '') !== 'haven' || setting('stop_jobs_on') !== '1') return false;
    $lid = (int)($node['id'] ?? 0);
    $c = &stop_art_cache();
    if (isset($c['jobhaven'][$lid])) return $c['jobhaven'][$lid];
    if (!isset($node['slug']) || !array_key_exists('stop_type', $node)) $node = q_one('SELECT * FROM locations WHERE id = ?', [$lid]) ?: $node;
    return $c['jobhaven'][$lid] = mark_job_place($node) && !stop_job_ruin($node);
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
    $tier = stop_tier($lid);
    if ($tier >= 1) $out[] = 'lamp';   // shared: every gnome sees the lit post
    if (stop_art_hearth_is($uid, $node, $tier)) {   // 2.9.89: the Hearth layer (2.2): the ridge banner; Wren's handcart once the area's Seal is held
        $out[] = 'hearth';
        $rid = (int)($node['region_id'] ?? 0);
        if ($rid > 0) { require_once __DIR__ . '/seals.php'; if (seal_held($uid, $rid)) $out[] = 'hearthcart'; }
    }
    return $out;
}

// ---------------------------------------------------------------- 2.9.89 the Hearth layer (proposal 2.2)

/** Raised stops (shared Hearth): a stop built to this tier or higher carries the banner for every gnome. */
const STOP_ART_HEARTH_TIER = 2;

/** The gnome's Hearth stop of an area (the "Stops: Hearth" Standing row): their adopted or founded stop there with the highest tier (ties: the first adopted). 0 = none. */
function stop_art_hearth_lid(int $uid, int $rid): int
{
    if ($uid < 1 || $rid < 1) return 0;
    $c = &stop_art_cache();
    $k = 'hearth:' . $uid . ':' . $rid;
    if (!isset($c['home'][$k])) $c['home'][$k] = (int)q_val('SELECT a.location_id FROM stop_adoptions a JOIN locations l ON l.id = a.location_id WHERE l.region_id = ? AND (a.user_id = ? OR a.founder_id = ?) ORDER BY a.tier DESC, a.id LIMIT 1', [$rid, $uid, $uid]);
    return $c['home'][$k];
}

/** Does this stop carry the Hearth layer for this gnome? Their own Hearth stop of the area (personal), or a stop raised to STOP_ART_HEARTH_TIER (shared). */
function stop_art_hearth_is(int $uid, array $node, ?int $tier = null): bool
{
    if (!stop_art_on() || $uid < 1 || !in_array((string)($node['kind'] ?? ''), ['village', 'haven'], true)) return false;
    $lid = (int)($node['id'] ?? 0);
    if (mend_on()) return false;
    if ($tier === null) { require_once __DIR__ . '/stop_adopt.php'; $tier = stop_tier($lid); }
    if ($tier >= STOP_ART_HEARTH_TIER) return true;
    $rid = (int)($node['region_id'] ?? 0);
    return $lid > 0 && $lid === stop_art_hearth_lid($uid, $rid);
}

/**
 * The Hearth layer drawn in markup until its sprites are drawn (claude/perk-art-backlog.md, "Stop-states art"): a banner on the ridge of the stop's
 * main building (the layout's 'do' box) and, with the area's Seal held, Wren's handcart at the box's foot. SVG shapes in the scene's own units,
 * no inline style (the colours are classes in style.css). A drawn here-stop-dress-hearth-<landscape>.png replaces the banner shape (stop_art_dress).
 */
function stop_art_hearth_svg(int $x, int $y, bool $cart, int $cx = 0, int $cy = 0): string
{
    $h = $x === -999 ? '' : '<g class="sart-hearth" transform="translate(' . $x . ' ' . $y . ')"><title>Hearth</title>'
        . '<rect class="sart-hearth-pole" x="-1" y="-30" width="2" height="30"/>'
        . '<path class="sart-hearth-flag" d="M1 -30 H19 L15 -24 L19 -18 H1 Z"/>'
        . '<path class="sart-hearth-mark" d="M6 -22 L10 -26 L14 -22 V-20 H6 Z"/></g>';   // $x -999: the cart alone
    if ($cart) {
        $h .= '<g class="sart-hearthcart" transform="translate(' . $cx . ' ' . $cy . ')"><title>Wren\'s handcart</title>'
            . '<rect class="sart-cart-bed" x="-14" y="-14" width="24" height="8"/>'
            . '<rect class="sart-cart-load" x="-11" y="-19" width="8" height="5"/><rect class="sart-cart-paper" x="-2" y="-18" width="9" height="4"/>'
            . '<path class="sart-cart-pole" d="M10 -12 L20 -16" />'
            . '<circle class="sart-cart-wheel" cx="-7" cy="-4" r="4"/><circle class="sart-cart-wheel" cx="5" cy="-4" r="4"/></g>';
    }
    return $h;
}

/** The Hearth mark as a small picture: the drawn banner of the stop's landscape (stop_art_dress_file), else a CSS flag. $cls: sart-hflag (the header) or sart-hflag-chip (the card). */
function stop_art_hearth_mark(array $node, string $cls): string
{
    $f = stop_art_dress_file('banner', (string)($node['landscape'] ?? ''));
    $f2 = $f !== '' && is_file(APP_ROOT . '/' . substr($f, 0, -4) . '-2x.png') ? substr($f, 0, -4) . '-2x.png' : '';   // 2.9.90: the optional 24 x 26 banner (claude/art-wiring-contract.md 6)
    if ($f !== '') return '<img class="pix ' . $cls . ' sart-hflag-img" src="' . e(url($f)) . '"' . ($f2 !== '' ? ' srcset="' . e(url($f)) . ' 1x, ' . e(url($f2)) . ' 2x"' : '') . ' alt="" width="12" height="13" aria-hidden="true">';
    return '<span class="sart-hflag ' . ($cls === 'sart-hflag' ? '' : $cls) . '" aria-hidden="true"><span class="sart-hflag-cloth"></span></span>';
}

/** The flag on the stop page's header picture when the stop carries the Hearth layer ('' otherwise). */
function stop_art_hearth_header_html(int $uid, array $node): string
{
    if (!stop_art_hearth_is($uid, $node)) return '';
    return stop_art_hearth_mark($node, 'sart-hflag');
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
    return '<span class="sart-tag sart-tag-' . $st . '">' . e(trim(($st === 'unknown' ? '❔' : stop_art_steps()[$st][0]) . ' ' . stop_art_word_at($uid, $loc, $st))) . '</span>';
}

// ---------------------------------------------------------------- the banner and the caption

/** Mending: are all the steps of this place done? (true for a place without steps) */
function stop_art_all_done(int $uid, array $node): bool
{
    $p = mend_place($node);
    return !$p || count(mend_done($uid, $node, $p)) >= $p['steps'];
}

/** The word for how a place stands: like stop_art_word(), but "Mended" only when nothing is left to do. */
function stop_art_word_at(int $uid, array $node, string $st): string
{
    return mend_on() && $st === 'fixed' && !stop_art_all_done($uid, $node) ? stop_art_word('work') : stop_art_word($st);
}

/** The stop's state array for town_state_banner_html: the ladder, what the Larder and Cheer latches add, the next step with the real Repairs numbers. */
function stop_art_info(int $uid, array $node): array
{
    $st = stop_art_state_here($uid, $node);
    $lid = (int)$node['id'];
    $haven = ($node['kind'] ?? '') === 'haven' && !stop_art_job_haven($node);   // an open haven with a repair job reads like a village
    $rep = mark_bar_get($uid, $lid, 'repairs');
    $held = mark_latched($uid, $lid);
    $bit = function (string $bar, string $word, string $adds) use ($uid, $lid, $held): string {
        return isset($held[$bar]) ? $word . ' full: ' . $adds . ' are up for good.' : 'Fill ' . $word . ' for ' . $adds . ' (' . $word . ' ' . mark_bar_get($uid, $lid, $bar) . ' of 100).';
    };
    $means = $bit('larder', 'Larder', 'crates and sacks by the door') . ' ' . $bit('cheer', 'Cheer', 'bunting and lanterns');
    if (mend_on()) [$means, $next] = stop_art_mend_lines($uid, $node);
    elseif ($st === 'fixed') $next = 'Mended for good. Nothing here can fall back.';
    elseif ($haven) $next = $st === 'ruin' ? 'Take on the repair here to start mending it.' : 'Finish the repair stages to make it safe.';
    elseif (mark_job_place($node)) $next = $st === 'work' ? 'Finish the repair job to mend it for good (Repairs ' . $rep . ' of 100).'   // stop jobs: Repairs moves only from the job's three stages
        : 'Finish stage 1 of the repair job to get the scaffolding up (Repairs ' . $rep . ' of ' . STOP_ART_WORK_AT . ').';
    elseif ($st === 'work' && $rep < STOP_ART_WORK_AT) $next = 'Fill Repairs to 100 to mend it for good (Repairs ' . $rep . ' of 100). You know this place well, so the work has started.';
    elseif ($st === 'work') $next = 'Fill Repairs to 100 to mend it for good (Repairs ' . $rep . ' of 100).';
    else $next = 'Raise Repairs to ' . STOP_ART_WORK_AT . ' to get the scaffolding up (Repairs ' . $rep . ' of ' . STOP_ART_WORK_AT . ').';
    $steps = [];
    foreach (stop_art_steps() as $k => [$i, $w]) $steps[$k] = [$i, $w];
    $steps[$st][1] = stop_art_word_at($uid, $node, $st);   // the picture stands from the Build on; the word waits for the last step
    return ['key' => $st, 'steps' => $steps, 'kicker' => 'Stop state', 'means' => $means, 'next' => $next];
}

/** Mending: [what the state means, the next step] in one short line each. */
function stop_art_mend_lines(int $uid, array $node): array
{
    if (mend_hamlet($node) !== '') return ['A small place with no jobs of its own. It gets better as the region does.', ''];
    if (!mend_stop($node)) return ['', ''];
    $m = mend_state($uid, (int)$node['id']);
    $word = ['clear' => 'Clear the way in.', 'build' => 'Build it up again.', 'stock' => 'Fill the shelves.', 'home' => 'Bring somebody home.'];
    $next = implode(' ', array_map(fn(string $k): string => $word[$k], $m['open']));
    return [$m['done'] . ' of ' . $m['of'] . ' steps done. What is mended stays mended.', $m['finished'] ? 'All done here.' : ($next !== '' ? $next : $m['why'])];
}

/** Mending: the state card: the word, the step, one pip for each step, the region's bar and the next step. */
function stop_art_mend_card(int $uid, array $node): string
{
    $st = stop_art_state_here($uid, $node);
    $m = mend_stop($node) ? mend_state($uid, (int)$node['id']) : null;
    [$means, $next] = stop_art_mend_lines($uid, $node);
    $pips = '';
    for ($i = 1; $i <= ($m['of'] ?? 0); $i++) $pips .= '<i class="' . ($i <= $m['done'] ? 'on' : ($i === $m['done'] + 1 ? 'now' : '')) . '"></i>';
    $h = '<div class="sart-cap sartcard sart-cap-' . $st . '" data-sart-lid="' . (int)$node['id'] . '" data-sart-now="' . ($m['done'] ?? 0) . '" data-sart-max="' . ($m['of'] ?? 0) . '" data-sart-state="' . $st . '">'
        . '<p class="sartc-top"><b class="sartc-word">' . stop_art_steps()[$st][0] . ' ' . e(stop_art_word_at($uid, $node, $st)) . '</b>'
        . ($m ? ' <span class="sartc-num">' . ($m['finished'] ? 'all ' . $m['of'] . ' steps done' : 'Step ' . ($m['done'] + 1) . ' of ' . $m['of']) . '</span> <span class="jobp-pips" aria-hidden="true">' . $pips . '</span>' : '') . '</p>';
    $rid = (int)($node['region_id'] ?? 0);
    if (setting('area_rebuild_on') === '1' && rb_fn('area_rebuild', 'area_rb_row_html') && ($rb = area_rb_row_html($uid, $rid)) !== '') $h .= '<div class="sartc-rb">' . $rb . '</div>';
    if (($line = $m ? $next : $means) !== '') $h .= '<p class="sartc-next">' . e($line) . '</p>';
    return $h . '</div>';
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

/** The numbers behind the card: [now, max, label, the 'work' mark] of the Repairs bar (a village, an open haven with a repair job) or the rebuild stages (a ruined haven). max 0 = no bar (a haven that never fell and has no job). */
function stop_art_card_nums(int $uid, array $node, string $st): array
{
    $lid = (int)$node['id'];
    if (($node['kind'] ?? '') !== 'haven' || stop_art_job_haven($node)) return [mark_bar_get($uid, $lid, 'repairs'), 100, 'Repairs', STOP_ART_WORK_AT];   // a village, or an open haven with a repair job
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
    if (mend_on()) return stop_art_mend_card($uid, $node);
    $haven = ($node['kind'] ?? '') === 'haven' && !stop_art_job_haven($node);   // an open haven with a repair job shows the Repairs bar of its job, like a village
    $gates = ($node['kind'] ?? '') === 'village' && rb_fn('repair_needs', 'repair_gate_settle');   // 2.9.90 repair crates (repair_needs.php): a waiting bank is paid in on this read
    if ($gates && repair_gate_settle($uid, $node) > 0) { stop_art_reset(); mark_latched($uid, (int)$node['id'], true); }
    $gate = $gates && repair_gates_on() ? repair_gate_state($uid, $node) : [];
    $st = stop_art_state_here($uid, $node);
    $lid = (int)$node['id'];
    $info = stop_art_info($uid, $node);
    [$now, $max, $lab, $mark] = stop_art_card_nums($uid, $node, $st);
    $num = $max > 0 ? $lab . ' ' . $now . ' of ' . $max : '';
    $h = '<div class="sart-cap sartcard sart-cap-' . $st . '" data-sart-lid="' . $lid . '" data-sart-now="' . $now . '" data-sart-max="' . $max . '" data-sart-state="' . $st . '">'
        . '<p class="sartc-top"><b class="sartc-word">' . stop_art_steps()[$st][0] . ' ' . e(stop_art_word_at($uid, $node, $st)) . '</b>'
        . ($num !== '' ? ' <span class="sartc-num">' . e($num) . '</span>' : '') . '</p>';
    if ($max > 0) {
        $h .= '<div class="sartc-bar" role="progressbar" aria-label="' . e($haven ? 'Repair stages' : 'Repairs') . '" aria-valuemin="0" aria-valuemax="' . $max . '" aria-valuenow="' . $now . '" aria-valuetext="' . e(!empty($gate[2]) ? $now . ' of ' . $max . ', held until the crate is handed in' : $num . ': ' . stop_art_word($st)) . '">'
            . stop_art_fill($lid . ':main', $now, $max, 'sartc-fill')
            . '<span class="sartc-tick' . ($haven ? ' sartc-tick-h' : '') . '" aria-hidden="true"></span></div>'
            . '<p class="sartc-marks" aria-hidden="true"><span class="sartc-mwork' . ($haven ? ' sartc-tick-h' : '') . '">work</span><span class="sartc-mfixed">fixed</span></p>';
        if ($gate && ($crate = (string)repair_gate_row_html($uid, $node)) !== '') $h .= '<div class="sartc-crate" id="crate">' . $crate . '</div>';   // 2.9.90: the crate row under the Repairs bar
    }
    if (mark_job_place($node) && ($ju = q_one('SELECT * FROM users WHERE id = ?', [$uid]))) {   // stop jobs: the repair job in one line, where the crate row was (a village, and a haven with a job)
        require_once __DIR__ . '/local.php';
        if (($jl = local_job_line_html($ju, $node)) !== '') $h .= '<div class="sartc-crate sartc-job" id="crate">' . $jl . '</div>';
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
    if (in_array('hearth', $layers, true)) $chips .= '<span class="sartc-chip sartc-hearth">' . stop_art_hearth_mark($node, 'sart-hflag-chip') . ' '
        . ($lid === stop_art_hearth_lid($uid, (int)($node['region_id'] ?? 0)) ? 'your Hearth' : 'a Hearth') . (in_array('hearthcart', $layers, true) ? ' · Wren\'s handcart' : '') . '</span>';   // 2.9.89 the Hearth layer
    $h .= '<p class="sartc-chips">' . $chips . '</p>';
    $rid = (int)($node['region_id'] ?? 0);   // 2.9.90 Rebuild % of the area (area_rebuild.php): one row under the bars
    if ($rid > 0 && setting('area_rebuild_on') === '1' && rb_fn('area_rebuild', 'area_rb_row_html') && ($rb = (string)area_rb_row_html($uid, $rid)) !== '') $h .= '<div class="sartc-rb">' . $rb . '</div>';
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
    if (($node['kind'] ?? '') === 'village' && rb_fn('repair_needs', 'repair_gate_next_line') && ($held = repair_gate_next_line($uid, $node)) !== '') return $held;   // 2.9.90: why the bar stands still
    $line = $first((string)$info['next']);
    if ($max <= 0 || $line === '') return $line;
    $haven = ($node['kind'] ?? '') === 'haven' && !stop_art_job_haven($node);
    $goal = $haven ? $max : ($st === 'ruin' ? $mark : $max);
    $left = max(0, $goal - $now);
    if ($left > 0 && $left !== $goal && !($haven && $st === 'ruin')) $line = rtrim($line, '.') . ' (' . $left . ' to go).';
    return $line;
}

/** A drawn dress prop (path from the web root): here-stop-dress-<name>-<landscape>.png, else the landscape's look (2.9.89: the props are drawn per look,
 *  here-stop-dress-<name>-<landscape>_<style>.png, e.g. banner-coast_driftwood). '' when none. */
function stop_art_dress_file(string $name, string $landscape): string
{
    static $c = [];
    $name = preg_replace('/[^a-z0-9]/', '', $name); $landscape = preg_replace('/[^a-z0-9_]/', '', $landscape);
    if ($name === '' || $landscape === '') return '';
    return $c[$name . ':' . $landscape] ??= (function () use ($name, $landscape): string {
        $d = APP_ROOT . '/assets/img/scenes/';
        if (is_file($d . 'here-stop-dress-' . $name . '-' . $landscape . '.png')) return 'assets/img/scenes/here-stop-dress-' . $name . '-' . $landscape . '.png';
        $g = array_values(array_filter(glob($d . 'here-stop-dress-' . $name . '-' . $landscape . '_*.png') ?: [], fn($p) => !str_ends_with($p, '-2x.png')));   // 2.9.90: a -2x file is never the 1x picture
        sort($g);
        return $g ? 'assets/img/scenes/' . basename($g[0]) : '';
    })();
}

/** The overlay layers on the Here picture (opts['dress'] of hub_scene): the drawn props (stop_art_dress_file); the Hearth falls back to shapes. */
function stop_art_dress(array $L, array $layers, string $landscape): array
{
    $box = null;
    foreach ($L['spots'] ?? [] as $s) if (($s['k'] ?? '') === 'do' && isset($s['box'])) { $box = $s['box']; break; }
    if (!$box) return [];
    [$bx, $by, $x1, $y1] = array_map('intval', array_values($box) + [0, 0, 0, 0]);   // 2.9.89: a box is x0 y0 x1 y1 (here_hit_box); 2.8.101 read it as x y w h
    $bw = max(0, $x1 - $bx); $bh = max(0, $y1 - $by);
    $out = [];
    $W = (int)($L['w'] ?? 480);
    if (in_array('hearth', $layers, true)) {   // 2.9.89 the Hearth (2.2): the ridge banner on the top edge of the do box, Wren's handcart at its foot, door side (the drawn props, else shapes)
        $cart = in_array('hearthcart', $layers, true);
        $ban = stop_art_dress_file('banner', $landscape);
        $hc = $cart ? stop_art_dress_file('handcart', $landscape) : '';
        if ($ban !== '') {
            [$w, $h] = @getimagesize(APP_ROOT . '/' . $ban) ?: [12, 13];
            $out[] = ['k' => 'sart-hearth', 'src' => url($ban), 'x' => $bx + (int)(($bw - $w) / 2), 'y' => $by - $h + 3, 'w' => $w, 'h' => $h];
        }
        if ($cart && $hc !== '') {
            [$w, $h] = @getimagesize(APP_ROOT . '/' . $hc) ?: [22, 9];
            $cx0 = max(0, min($bx + $bw - $w - 4, $W - $w - 2));
            $out[] = ['k' => 'sart-hearthcart', 'src' => url($hc), 'x' => $cx0, 'y' => $by + $bh - $h, 'w' => $w, 'h' => $h];
            if (($dk = stop_art_dress_file('desk', $landscape)) !== '') {   // 2.9.90: Wren's desk beside her handcart, once drawn (claude/art-wiring-contract.md 6)
                [$dw, $dh] = @getimagesize(APP_ROOT . '/' . $dk) ?: [20, 14];
                $out[] = ['k' => 'sart-hearthdesk', 'src' => url($dk), 'x' => max(0, $cx0 - $dw - 2), 'y' => $by + $bh - $dh, 'w' => $dw, 'h' => $dh];
            }
        }
        if ($ban === '' || ($cart && $hc === '')) $out[] = ['k' => 'sart-hearth-shape', 'svg' => ($ban === '' ? stop_art_hearth_svg($bx + (int)($bw / 2), $by + 2, false) : '')
            . ($cart && $hc === '' ? stop_art_hearth_svg(-999, -999, true, max(16, min($bx + $bw - 14, $W - 24)), $by + $bh) : '')];
    }
    foreach (array_diff($layers, ['hearth', 'hearthcart']) as $layer) {
        $base = rtrim($layer, '1');
        $f = stop_art_dress_file($layer, $landscape);
        if ($f === '') continue;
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

// ---------------------------------------------------------------- 2.9.89 Wren's last page: the whole map of an area (proposal 6, slice 6)

/** Every stop of an area (villages and havens) with its state for this gnome: [['loc' => row, 'state' => fixed|work|ruin|unknown, 'known' => bool], ...], found ones by name first. */
function stop_art_whole_rows(int $uid, int $rid): array
{
    require_once __DIR__ . '/roads.php';   // place_known()
    $out = [];
    foreach (q("SELECT * FROM locations WHERE region_id = ? AND kind IN ('village', 'haven') ORDER BY name", [$rid])->fetchAll() as $l) {
        $st = stop_art_state($uid, $l);
        $out[] = ['loc' => $l, 'state' => $st, 'known' => $st !== 'unknown' || place_known($uid, $l)];
    }
    usort($out, fn($a, $b) => [!$a['known'], $a['known'] ? (string)$a['loc']['name'] : (int)$a['loc']['id']] <=> [!$b['known'], $b['known'] ? (string)$b['loc']['name'] : (int)$b['loc']['id']]);   // found stops by name, then the unfound (no hint of their names)
    return $out;
}

/** Are all the area's stops mended for this gnome? Every village fixed, and no haven still ruined or under repair (an unvisited intact haven does not count against it). */
function stop_art_whole_done(int $uid, int $rid): bool
{
    $any = false;
    foreach (stop_art_whole_rows($uid, $rid) as $r) {
        if ($r['loc']['kind'] === 'village') { $any = true; if ($r['state'] !== 'fixed') return false; }
        elseif (in_array($r['state'], ['ruin', 'work'], true)) return false;
    }
    return $any;
}

/**
 * Wren's last page for an area: the region map (Map v2 sheet or the old map) with every stop of the area wearing its state badge (map/state-*.png),
 * found or not, and the list of every stop in its state. A fold on Wren's area page; open by itself once every stop is mended. '' when off.
 * The proposal's line: "drawn with every stop in its fixed state for this gnome, or its current state where not: an honest map, never a reproach".
 */
function stop_art_whole_map_html(array $u, int $rid): string
{
    if (!stop_art_on() || $rid < 1) return '';
    $uid = (int)$u['id'];
    $rows = stop_art_whole_rows($uid, $rid);
    if (!$rows) return '';
    $area = (string)q_val('SELECT gnomish_name FROM regions WHERE id = ?', [$rid]);
    $done = stop_art_whole_done($uid, $rid);
    require_once __DIR__ . '/maps.php';
    require_once __DIR__ . '/map_v2.php';
    $map = region_map_svg($u, $rid, 0, false, true);
    $list = '';
    $n = ['fixed' => 0, 'work' => 0, 'ruin' => 0, 'unknown' => 0];
    foreach ($rows as $r) {
        $st = $r['state']; $n[$st]++;
        $l = $r['loc'];
        $badge = 'assets/img/map/state-' . $st . '.png';
        $name = $r['known'] ? (string)$l['name'] : ($l['kind'] === 'haven' ? 'A haven' : 'A village');
        $list .= '<li class="sart-wl sart-wl-' . $st . '" data-lid="' . (int)$l['id'] . '" data-state="' . $st . '">'
            . (is_file(APP_ROOT . '/' . $badge) ? '<img class="pix sart-wl-b" src="' . e(url($badge)) . '" alt="" width="12" height="12">' : '')
            . '<span class="sart-wl-n">' . e($name) . '</span> <span class="sart-wl-s">' . e(stop_art_word($st)) . '</span></li>';
    }
    $line = $done ? 'Every stop in ' . $area . ' is mended. Wren has drawn the whole map: her last page for it is done.'
        : 'Wren draws every stop of ' . $area . ' as it stands for you: mended, under repair or still in ruins. The page fills in as you go.';
    $legend = '';
    foreach (array_map(fn($s) => $s[1], array_reverse(stop_art_steps())) + ['unknown' => 'Not visited yet'] as $k => $w) {
        $f = 'assets/img/map/state-' . $k . '.png';
        $legend .= '<li>' . (is_file(APP_ROOT . '/' . $f) ? '<img class="pix" src="' . e(url($f)) . '" alt="" width="12" height="12"> ' : '') . e($w) . ' ' . $n[$k] . '</li>';
    }
    return '<details class="sart-whole' . ($done ? ' is-done' : '') . '" id="sart-whole-' . $rid . '" data-done="' . ($done ? 1 : 0) . '"' . ($done ? ' open' : '') . '>'
        . '<summary>🗺️ Wren\'s last page: the whole map of ' . e($area) . ($done ? ' <span class="sart-tag sart-tag-fixed">🌟 all mended</span>' : '') . '</summary>'
        . '<p class="sart-wren">✉️ ' . e($line) . '</p>'
        . ($map !== '' ? '<div class="sart-whole-map">' . $map . '</div>' : '')
        . '<ul class="maplegend sart-whole-key" aria-label="Map key">' . $legend . '</ul>'
        . '<ul class="sart-whole-list" aria-label="' . e('Every stop of ' . $area) . '">' . $list . '</ul></details>';
}

// ---------------------------------------------------------------- 2.9.89 Wren's letters, by event (proposal 6: "Wren's cover note of an area (arrival letter, by event)")

/** The letters: arrive = the first time the gnome stands in an area; mending / thriving = the area first reaches that state (the town state ladder). */
const STOP_ART_WREN_LETTERS = [
    'arrive' => 'A letter from Wren about {area}: “' . STOP_ART_WREN_NOTE . '”',
    'mending' => 'A letter from Wren: “A cart got through to {town} today. I heard the wheels from my desk and spoiled a perfectly good line. {area} is mending. I shall have to draw it again.”',
    'thriving' => 'A letter from Wren: “I walked across {town} after dark and didn’t need my lantern. I’d lit it anyway. A child asked me what it was for.”',
];

/** The area's state rank for the letters: 0 Run low, 1 Mending, 2 Thriving (town_state when town states are on, else the same rule from the villages and the Seal). */
function stop_art_area_rank(int $uid, int $rid): int
{
    require_once __DIR__ . '/town_states.php';
    if (town_states_on()) return TOWN_STATE_RANK[town_state($uid, $rid)] ?? 0;
    require_once __DIR__ . '/seals.php';
    if (seal_held($uid, $rid)) return 2;
    $r = town_region_repair($uid, $rid);
    return $r >= TOWN_FIXED_AT ? 2 : ($r >= TOWN_WORK_AT ? 1 : 0);
}

/** Mark a letter as sent (stop_prog row on the area's town, k = wren:<event>). True only for the request that wrote it: once per gnome per area per event. */
function stop_art_wren_once(int $uid, int $tid, string $event): bool
{
    if (q_val('SELECT 1 FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $tid, 'wren:' . $event])) return false;
    try { db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'wren:' . $event, 'n' => 1, 'data' => null, 'updated_at' => now()]); return true; }
    catch (PDOException $e) { return false; }   // another request sent it
}

/**
 * Send Wren's letters that are due for the area of $node (into the notices: the 📬 line on the next page and the Welcome back list).
 * Arrival: the first time this runs for the area. Mending / Thriving: when the area's state rises past the rank last seen; the first look only records
 * the rank (a gnome already Mending when this ships gets no back letters). A jump straight to Thriving sends one letter. Off: nothing. Returns the events sent.
 */
function stop_art_wren_check(int $uid, array $node): array
{
    if (!stop_art_on() || $uid < 1) return [];
    $rid = (int)($node['region_id'] ?? 0);
    if ($rid < 1 || ($node['kind'] ?? '') === 'hub') return [];
    require_once __DIR__ . '/town_states.php';
    require_once __DIR__ . '/stops.php';
    $t = town_of_region($rid);
    if (!$t) return [];
    $tid = (int)$t['id'];
    $sent = [];
    $vars = ['{area}' => (string)q_val('SELECT gnomish_name FROM regions WHERE id = ?', [$rid]), '{town}' => (string)$t['name']];
    $rank = mend_on() ? 0 : stop_art_area_rank($uid, $rid);   // mending: the region's beats write the other letters (area_rebuild.php)
    $seen = q_one('SELECT n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $tid, 'wren:rank']);
    if (!$seen) {
        try { db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'wren:rank', 'n' => $rank, 'data' => null, 'updated_at' => now()]); } catch (PDOException $e) {}
    } elseif ($rank > (int)$seen['n'] && q('UPDATE stop_prog SET n = ?, updated_at = ? WHERE user_id = ? AND location_id = ? AND k = ? AND n < ?', [$rank, now(), $uid, $tid, 'wren:rank', $rank])->rowCount() === 1) {
        $ev = $rank >= 2 ? 'thriving' : 'mending';
        if ($rank >= 2) stop_art_wren_once($uid, $tid, 'mending');   // skipped over: never sent later
        if (stop_art_wren_once($uid, $tid, $ev)) $sent[] = $ev;
    }
    if (stop_art_wren_once($uid, $tid, 'arrive')) array_unshift($sent, 'arrive');
    if ($sent) {
        require_once __DIR__ . '/trade.php';   // notify()
        foreach ($sent as $ev) notify($uid, strtr(STOP_ART_WREN_LETTERS[$ev], $vars));
    }
    return $sent;
}
