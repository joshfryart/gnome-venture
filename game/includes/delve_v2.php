<?php
declare(strict_types=1);

/**
 * v2.3.1 Delve redo, the engine (claude/plan-delves.md). Behind the setting delve_v2 (dv_on()). A delve is still ONE expeditions row (kind 'delve');
 * expeditions.depth counts stages cleared and steps_total = the stages, so the chest, the clear count and the fight screens work as before.
 * The walk_scene row has map_key 'v2' and its state JSON holds everything: {v:2, rs: route seed, st: stages, at: last picked node or null,
 * pk: [picked node ids], u: [floor keys used], q: pending quick card ('shrine'|'mole') or null,
 * f: null (the route menu) or {k: floor key | 'g', gs: seed (generated), ti: tier, kd: kind, n: node, t: torch, got: ["x,y"], key: 0|1}}.
 * The row's x, y, seen belong to the floor you are on. A floor is a tile map (includes/delve_floors.php characters): finds, foe F, trap T, chest C,
 * key K and door D, shrine M, way down E, guardian B. The torch is the timer: each step costs 1 (hazard W costs 2); at 0 the light shrinks to 1 tile and
 * nothing fails. Everything is checked again on the server; the page is only buttons (name="go" value="x,y").
 */

require_once __DIR__ . '/delve_route.php';
require_once __DIR__ . '/stop_mark_flags.php';   // lasting marks s6b: the info flags
require_once __DIR__ . '/delve_stamp.php';
require_once __DIR__ . '/delve_loot.php';   // 2.9.89: delve-only loot

/** Floor objects by node kind for a generated floor (the last spot is the farthest room: the way down E, or the guardian B). */
const DV2_GEN = [
    'fight' => ['F', '1', 'F', 'E'], 'treasure' => ['1', 'C', 'E'], 'mystery' => ['1', 'T', 'E'], 'puzzle' => ['1', 'T', '1', 'E'], 'boss' => ['C', 'B'],
];
const DV2_BAR = '12345678';   // spot codes handed to tm_gen
const DV2_TORCH_LANTERN = 10;   // extra torch steps per lantern tier

/** The delve's slug for its floor pool: its name, lower case with dashes ("Sea-cave Smugglers' Run" = sea-cave-smugglers-run, like the art file names). */
function dv2_slug(array $lm): string
{
    return trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)($lm['name'] ?? 'delve'))), '-');
}

function dv2_seed(int $uid, int $lmId): string
{
    return substr(md5('dv2|' . $uid . '|' . $lmId . '|' . landmark_day()), 0, 12);   // one route per gnome, delve and day
}

/** Torch fuel for a floor of a tier, in the delve $lm (a landmarks row: its torch marks). */
function dv2_fuel(int $uid, string $tier, array $lm = []): int
{
    require_once __DIR__ . '/stop_mark_hooks.php';
    $mk = $lm && mark_hooks_on() ? mark_fx($uid, 'torch', ['delve' => [dv2_slug($lm), str_replace('-', '_', dv2_slug($lm))], 'region' => mark_region_code((int)($lm['region_id'] ?? 0))]) : 0;   // F21 lasting marks
    return DV_TORCH[$tier] + DV2_TORCH_LANTERN * tool_tier($uid, 'lantern') + $mk;
}

/** 2.9.89 (plan step 5, pal skills on the floor): is this Puzzle Pal taken along? 'dw-lantern-lark' = +1 light, 'cs-grotto-glim' = spots traps. */
const DV2_PAL_LARK = 'dw-lantern-lark';
const DV2_PAL_GLIM = 'cs-grotto-glim';
function dv2_pal(int $uid, string $key): bool
{
    try {   // ppal_equipped() keeps its own per-request cache
        require_once __DIR__ . '/puzzle_pals.php';
        if (ppal_party_on()) foreach (ppal_equipped($uid) as $e) if ((string)($e['pal']['key'] ?? '') === $key) return true;
    } catch (Throwable $e) { error_log('dv2_pal: ' . $e->getMessage()); }
    return false;
}

/** Light radius: the usual, or 1 tile once the torch is out; a Lantern Lark taken along adds 1 either way. */
function dv2_light(int $uid, int $torch): int
{
    return ($torch > 0 ? dm_reveal_radius($uid) : 1) + (dv2_pal($uid, DV2_PAL_LARK) ? 1 : 0);
}

/** A Grotto Glim taken along spots the traps (T) within 3 tiles of the gnome, even in the dark: they are marked seen. */
function dv2_glim(array &$sc, int $uid): void
{
    if (empty($sc['map']) || !dv2_pal($uid, DV2_PAL_GLIM)) return;
    foreach (dv_find_all($sc['map'], 'T') as [$x, $y]) {
        if (max(abs($x - (int)$sc['x']), abs($y - (int)$sc['y'])) <= 3 && dv2_live($sc, $x, $y)) tm_reveal($sc['seen'], $sc['map']['w'], $sc['map']['h'], $x, $y, 0);
    }
}

/** 2.9.89 delve moods (glowcaps, rails, the prowler) on? Setting dv_moods (default on); off = G, = and the beat are plain ground. */
function dv2_moods_on(): bool
{
    $v = setting('dv_moods');
    return $v === '' || $v === '1';
}

/**
 * A generated floor gets its delve's mood too (authored floors draw it by hand): grotto = a few glowcaps on plain ground, mine = rails along the
 * longest straight run, roamer = a prowler's beat on a straight run away from the way in (not on the guardian's floor). Same seed = same dressing.
 */
function dv2_mood_dress(array $map, string $seed, string $slug, string $tier, string $kind): array
{
    $mood = dv_mood($slug);
    if (!in_array($mood, ['grotto', 'mine', 'roamer'], true) || !$map['entry'] || ($mood === 'roamer' && $kind === 'boss')) return $map;
    $rows = $map['t'];
    [$sx, $sy] = $map['entry'];
    $rng = tm_rng('dvmood|' . $seed . '|' . $slug);
    if ($mood === 'grotto') {
        $cand = [];
        foreach ($rows as $y => $r) for ($x = 0, $n = strlen($r); $x < $n; $x++) if ($r[$x] === '.' && max(abs($x - $sx), abs($y - $sy)) > 1) $cand[] = [$x, $y];
        for ($i = 0, $want = ['small' => 3, 'standard' => 4, 'large' => 5][$tier] ?? 3; $i < $want && $cand; $i++) {
            $j = $rng(0, count($cand) - 1);
            [$x, $y] = $cand[$j];
            $rows[$y][$x] = 'G';
            array_splice($cand, $j, 1);
        }
        return tm_parse($rows);
    }
    $ok = $mood === 'mine' ? '.,' : '.';
    $runs = [];   // straight runs: [[x, y], ...]
    foreach ([[1, 0], [0, 1]] as [$dx, $dy]) {
        for ($y = 0; $y < $map['h']; $y++) {
            for ($x = 0; $x < $map['w']; $x++) {
                $px = $x - $dx; $py = $y - $dy;
                if (strpos($ok, tm_tile($map, $x, $y)) === false || strpos($ok, tm_tile($map, $px, $py)) !== false) continue;   // the start of a run
                $run = [];
                for ($cx = $x, $cy = $y; strpos($ok, tm_tile($map, $cx, $cy)) !== false; $cx += $dx, $cy += $dy) {
                    if ($mood === 'roamer' && abs($cx - $sx) + abs($cy - $sy) <= 2) break;
                    $run[] = [$cx, $cy];
                }
                if (count($run) >= ($mood === 'mine' ? 4 : 3)) $runs[] = $run;
            }
        }
    }
    if (!$runs) return $map;
    usort($runs, fn($a, $b) => count($b) <=> count($a) ?: $a[0][1] <=> $b[0][1] ?: $a[0][0] <=> $b[0][0]);
    $run = array_slice($runs[$rng(0, min(1, count($runs) - 1))], 0, $mood === 'mine' ? 9 : 6);
    foreach ($run as $i => [$x, $y]) $rows[$y][$x] = $mood === 'mine' ? '=' : ($i === 0 ? 'R' : 'r');
    return tm_parse($rows);
}

/** Glowcaps light their patch: every glowcap already seen shows the 8 tiles around it. */
function dv2_glow_reveal(array &$sc): void
{
    if (empty($sc['map']) || !dv2_moods_on()) return;
    $m = $sc['map'];
    for ($pass = 0; $pass < 3; $pass++) {
        $before = $sc['seen'];
        foreach (dv_find_all($m, 'G') as [$x, $y]) if (tm_seen_get($sc['seen'], $m['w'], $m['h'], $x, $y)) tm_reveal($sc['seen'], $m['w'], $m['h'], $x, $y, 1);
        if ($sc['seen'] === $before) break;
    }
}

/** The prowler of this floor (moods on, a valid beat, not met yet): its beat, else null. */
function dv2_roamer(array $sc): ?array
{
    if (empty($sc['map']) || empty($sc['st']['f']) || !empty($sc['st']['f']['rg']) || !dv2_moods_on()) return null;
    $c = dv_roamer_chain($sc['map']);
    return $c && !isset($c['bad']) ? $c : null;
}

/** Where the prowler stands now: [x, y], or null. */
function dv2_roamer_pos(array $sc): ?array
{
    $c = dv2_roamer($sc);
    return $c ? dv_roamer_at($c, (int)($sc['st']['f']['rk'] ?? 0)) : null;
}

/** Is the gnome at (x,y) caught by the prowler at $p (on it or right next to it)? */
function dv2_roamer_near(?array $p, int $x, int $y): bool
{
    return $p !== null && abs($p[0] - $x) + abs($p[1] - $y) <= 1;
}

/** Make the scene of a new v2 delve: the route (from a seed), standing at the route menu. False if it could not be made (the caller falls back to the old delve). */
function dv2_scene_make(int $uid, int $expId, array $lm): bool
{
    try {
        dm_scene_purge($uid);
        $st = ['v' => 2, 'rs' => dv2_seed($uid, (int)$lm['id']), 'st' => dv_stages((int)$lm['level']), 'at' => null, 'pk' => [], 'u' => [], 'q' => null, 'f' => null];
        db_insert('walk_scene', ['user_id' => $uid, 'exp_id' => $expId, 'map_key' => 'v2', 'x' => 0, 'y' => 0, 'seen' => '0', 'state' => json_encode($st), 'updated_at' => now()]);
        return true;
    } catch (Throwable $e) {
        error_log('dv2_scene_make: ' . $e->getMessage());
        return false;
    }
}

/** The v2 scene of an active delve: row, state, route, and (on a floor) the map. Null = not a v2 delve. */
function dv2_scene(array $exp): ?array
{
    if (($exp['kind'] ?? '') !== 'delve' || !dm_table_ok()) return null;
    $row = q_one('SELECT * FROM walk_scene WHERE exp_id = ? AND user_id = ?', [(int)$exp['id'], (int)$exp['user_id']]);
    if (!$row || (string)$row['map_key'] !== 'v2') return null;
    $st = json_decode((string)$row['state'], true);
    if (!is_array($st) || ($st['v'] ?? 0) !== 2) return null;
    $lm = landmark_at((int)$exp['from_id']);
    $route = dv_route((string)$st['rs'], dv2_slug((array)$lm), (int)$st['st']);
    $sc = ['row' => $row, 'st' => $st, 'route' => $route, 'map' => null, 'x' => (int)$row['x'], 'y' => (int)$row['y'], 'seen' => (string)$row['seen'], 'kind' => 'delve', 'lm' => $lm];
    if (!empty($st['f'])) {
        $sc['map'] = dv2_floor_map($st['f']);
        if (!$sc['map'] || !$sc['map']['entry']) return null;
    }
    return $sc;
}

function dv2_save(array $sc): void
{
    q('UPDATE walk_scene SET x = ?, y = ?, seen = ?, state = ?, updated_at = ? WHERE id = ?', [$sc['x'], $sc['y'], $sc['seen'], json_encode($sc['st']), now(), $sc['row']['id']]);
}

/** A floor made from a seed (no authored floor for it): stamped from the delve's chambers when it has them, else a cave from tm_gen. The objects of the node kind are put on it. */
function dv2_gen_floor(string $seed, string $tier, string $kind, string $slug = ''): array
{
    $objs = DV2_GEN[$kind] ?? DV2_GEN['fight'];
    if ($slug !== '' && ($st = ds_floor($seed, $slug, $tier, $objs))) return $st;
    $codes = array_map('strval', range(1, count($objs)));
    $m = tm_gen($seed, DV_TIERS[$tier], $codes, 1);
    $rows = [];
    foreach ($m['t'] as $r) {
        $o = '';
        for ($i = 0, $n = strlen($r); $i < $n; $i++) $o .= ctype_digit($r[$i]) ? ($objs[(int)$r[$i] - 1] ?? '.') : $r[$i];
        $rows[] = $o;
    }
    return tm_parse($rows);
}

/** The map of a floor state: an authored floor from the pool, or a generated one. */
function dv2_floor_map(array $f): ?array
{
    if (($f['k'] ?? '') === 'g') {
        $m = dv2_gen_floor((string)$f['gs'], (string)$f['ti'], (string)$f['kd'], (string)($f['sl'] ?? ''));
        return ($f['sl'] ?? '') !== '' && dv2_moods_on() ? dv2_mood_dress($m, (string)$f['gs'], (string)$f['sl'], (string)$f['ti'], (string)$f['kd']) : $m;   // 2.9.89: the delve's mood
    }
    $all = dv_floors();
    return isset($all[$f['k']]) ? $all[$f['k']]['map'] : null;
}

/** Stage level: the delve's level, plus the stages cleared; the guardian two more. */
function dv2_level(array $sc, array $exp, bool $boss = false): int
{
    return (int)($sc['lm']['level'] ?? 5) + (int)$exp['depth'] + ($boss ? 2 : 0);
}

/** Is a tile an object (something that happens when you stand on it) that has not happened yet? */
function dv2_live(array $sc, int $x, int $y): bool
{
    $t = tm_tile($sc['map'], $x, $y);
    if (!(ctype_digit($t) || strpos('FTCKMEB', $t) !== false)) return false;
    return !in_array($x . ',' . $y, $sc['st']['f']['got'] ?? [], true);
}

/** Walking gate: a live object closes the way (you only stop ON it as the goal), a locked door is shut, a boss floor's chest waits for the guardian. */
function dv2_gate(array $sc, ?int $gx = null, ?int $gy = null): callable
{
    $key = !empty($sc['st']['f']['key']);
    return function (int $x, int $y, string $t) use ($sc, $key, $gx, $gy): bool {
        if ($t === 'D') return $key;
        if (!dv2_live($sc, $x, $y)) return true;
        if ($t === 'C' && dv2_boss_floor($sc) && !dv2_boss_down($sc)) return false;
        return $x === $gx && $y === $gy;
    };
}

function dv2_boss_floor(array $sc): bool
{
    return ($sc['st']['f']['kd'] ?? '') === 'boss';
}

function dv2_boss_down(array $sc): bool
{
    foreach (dv_find_all($sc['map'], 'B') as [$x, $y]) if (in_array($x . ',' . $y, $sc['st']['f']['got'] ?? [], true)) return true;
    return false;
}

/** Step onto a route node: start its floor (or its card). $nodeId must be one of the current choices. */
function dv2_pick(array $u, array &$exp, array &$sc, string $nodeId): array
{
    if ($exp['status'] !== 'active' || $exp['encounter']) return [false, 'Deal with what is in front of you first.'];
    if (!empty($sc['st']['f']) || !empty($sc['st']['q'])) return [false, 'Finish where you are first.'];
    if (!in_array($nodeId, dv_route_choices($sc['route'], $sc['st']['at']), true)) return [false, 'You can’t go that way from here.'];
    $node = dv_route_node($sc['route'], $nodeId);
    $uid = (int)$u['id'];
    $sc['st']['pk'][] = $nodeId;
    if (!dv_node_has_floor($node)) {
        $sc['st']['q'] = $node['kind'];
        $sc['st']['at'] = $nodeId;
        exp_log($exp, $node['kind'] === 'shrine' ? '🕯️ A small shrine glows in a side chamber.' : '⛏️ A mole in a miner’s cap waves from a side tunnel.');
        dv2_save($sc);
        return [true, ''];
    }
    $first = !q_one('SELECT id FROM landmark_clears WHERE user_id = ? AND landmark_id = ?', [$uid, (int)$sc['lm']['id']]);
    $pickFloor = dv_floor_pick($sc['route'], $nodeId, $sc['st']['u'], $first);
    $tier = (string)($node['tier'] ?? 'standard');
    if ($pickFloor['src'] === 'pool') {
        $f = ['k' => $pickFloor['key'], 'ti' => dv_floors()[$pickFloor['key']]['tier'], 'kd' => $node['kind']];
        $sc['st']['u'][] = $pickFloor['key'];
    } else {
        $f = ['k' => 'g', 'gs' => $sc['st']['rs'] . '|' . $nodeId, 'ti' => $tier, 'kd' => $node['kind'], 'sl' => dv2_slug((array)$sc['lm'])];
    }
    $f += ['n' => $nodeId, 't' => dv2_fuel($uid, $f['ti'], (array)$sc['lm']), 'got' => [], 'key' => 0];
    $sc['st']['f'] = $f;
    $sc['st']['at'] = $nodeId;
    $sc['map'] = dv2_floor_map($f);
    if (!$sc['map'] || !$sc['map']['entry']) { $sc['st']['f'] = null; return [false, 'That way is blocked. Try another.']; }
    [$sc['x'], $sc['y']] = $sc['map']['entry'];
    $sc['seen'] = tm_seen_new($sc['map']['w'], $sc['map']['h']);
    tm_reveal($sc['seen'], $sc['map']['w'], $sc['map']['h'], $sc['x'], $sc['y'], dv2_light($uid, $f['t']) + 1);
    dv2_glim($sc, $uid);
    dv2_glow_reveal($sc);
    $exp['level'] = dv2_level($sc, $exp, $node['kind'] === 'boss');
    exp_log($exp, ($node['kind'] === 'boss' ? '🛡️ The guardian’s hall. ' : '🔦 You step into the next chamber. ') . 'Danger level ' . (int)$exp['level'] . '.');
    if ($f['k'] !== 'g' && ($af = dv_floors()[$f['k']] ?? null) && $af['title'] !== '') exp_log($exp, '📜 ' . $af['title'] . '. ' . $af['rule']);
    if (($ml = dv2_mood_note($sc)) !== '') exp_log($exp, $ml);   // 2.9.89: the floor has its delve's mood on it
    dv2_save($sc);
    return [true, ''];
}

/** The mood line of a floor that shows its delve's mood (glowcaps, rails or a prowler on it), else ''. */
function dv2_mood_note(array $sc): string
{
    if (empty($sc['map']) || !dv2_moods_on()) return '';
    $mood = dv_mood(dv2_slug((array)$sc['lm']));
    $ch = DV_MOOD_CHARS[$mood] ?? '';
    if ($ch === '' || strpbrk(implode('', $sc['map']['t']), $ch) === false || ($mood === 'roamer' && !dv2_roamer($sc))) return '';
    return DV_MOOD_INFO[$mood][0] . ' ' . (DV_MOOD_LINE[dv2_slug((array)$sc['lm'])] ?? '') . ' ' . DV_MOOD_INFO[$mood][2];
}

/** Resolve a quick card (shrine: heal; mole: a small find). Counts as a cleared stage. */
function dv2_quick(array $u, array &$exp, array &$sc): array
{
    $q = $sc['st']['q'] ?? null;
    if (!$q || $exp['encounter'] || $exp['status'] !== 'active') return [false, 'Nothing to do here.'];
    if ($q === 'shrine') {
        $exp['hp'] = (int)$exp['max_hp'];
        exp_log($exp, '🕯️ You rest by the shrine. Your hurts mend.');
    } else {
        dv2_found($u, $exp, fn() => ['⛏️ Mo digs and hands you something: ' . give_find($u, exp_scene($exp))], 'Mo dug something up!', 'Mo gave you…', true);
    }
    $sc['st']['q'] = null;
    $exp['depth'] = (int)$exp['depth'] + 1;
    $exp['step'] = (int)$exp['depth'];
    dv2_save($sc);
    return [true, ''];
}

/**
 * Run something that hands out finds ($fn returns log lines) and show what arrived with the delve chest animation (assets/chest.js, chest_note):
 * the pickup is on the floor, the notice used to be under the map. Coins and items are measured before and after, so any find (seed, gathered thing, Petals) shows.
 * $quick = the short version (small finds); a floor chest gets the full one.
 */
function dv2_found(array $u, array &$exp, callable $fn, string $title, string $done, bool $quick): void
{
    $uid = (int)$u['id'];
    $c0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
    $i0 = array_column(q('SELECT item_id, qty FROM user_items WHERE user_id = ?', [$uid])->fetchAll(), 'qty', 'item_id');
    foreach ($fn() as $line) exp_log($exp, $line);
    $coins = max(0, (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) - $c0);
    $items = [];
    foreach (q('SELECT item_id, qty FROM user_items WHERE user_id = ?', [$uid])->fetchAll() as $r) {
        $d = (int)$r['qty'] - (int)($i0[$r['item_id']] ?? 0);
        if ($d > 0) $items[] = [(int)$r['item_id'], $d, ((string)q_val('SELECT rarity FROM gatherables WHERE item_id = ? AND active = 1 LIMIT 1', [(int)$r['item_id']])) ?: 'common'];
    }
    if ($coins > 0 || $items) {
        require_once __DIR__ . '/chest.php';
        chest_note($coins, 0, $items, ['title' => $title, 'done' => $done, 'quick' => $quick]);
    }
}

/** What stepping onto an object does. Returns nothing; logs, may start a fight or a trap card, may end the floor. */
function dv2_touch(array $u, array &$exp, array &$sc, string $t, int $x, int $y): void
{
    $uid = (int)$u['id'];
    $land = (string)(exp_scene($exp)['land'] ?? 'forest');
    $sc['st']['f']['got'][] = $x . ',' . $y;
    $boss = dv2_boss_floor($sc);
    if (ctype_digit($t)) {
        dv2_found($u, $exp, fn() => ['✨ ' . give_find($u, exp_scene($exp))], 'You found something!', 'You found…', true);
    } elseif ($t === 'F' || $t === 'B') {
        if (!dv2_fight($u, $exp, dv2_level($sc, $exp, $t === 'B'), $t === 'B' ? '🛡️ The chest is guarded by ' : '⚔️ ')) exp_log($exp, '✨ ' . give_find($u, exp_scene($exp)));
        if ($t === 'B') { $exp['depth'] = (int)$exp['depth'] + 1; $exp['step'] = (int)$exp['depth']; }   // the guardian stage is cleared once you face it, like room 5
    } elseif ($t === 'T') {
        if ($p = pick_problem($land)) {
            $lantern = tool_tier($uid, 'lantern');
            $exp['encounter'] = json_encode(['type' => 'problem', 'id' => (int)$p['id'], 'dc_bonus' => 1 + intdiv((int)$exp['depth'] + 1, 2) - [0, 0, 2, 3][min(3, $lantern)]]);
            exp_log($exp, '🪤 ' . $p['text']);
        }
    } elseif ($t === 'C') {
        if ($boss) { $exp['_dv2'] = 1; delve_chest($u, $exp); unset($exp['_dv2']); return; }   // 2.9.89: _dv2 = the guardian's chest of a redo delve (its delve-only keepsake)
        $sig = ($sc['st']['f']['k'] ?? 'g') !== 'g' && !empty(dv_floors()[$sc['st']['f']['k']]['sig']);
        $slug = dv2_slug((array)$sc['lm']);
        dv2_found($u, $exp, function () use ($u, $exp, $sig, $slug, $uid) {
            $l = ['🎁 A chest! ' . give_find($u, exp_scene($exp)) . ' ' . give_find($u, exp_scene($exp))];
            if ($sig && ($dl = dv_loot_give($uid, $slug, dv_loot_pct()))) $l[] = '🏺 Only found here: ' . $dl['name'] . '!';   // 2.9.89: a signature floor's chest may hold the delve's keepsake
            return $l;
        }, 'The chest creaks open!', 'The chest holds…', false);
    } elseif ($t === 'K') {
        $sc['st']['f']['key'] = 1;
        exp_log($exp, '🗝️ A rusty key. It might open a door nearby.');
    } elseif ($t === 'M') {
        $exp['hp'] = (int)$exp['max_hp'];
        $sc['st']['f']['t'] = dv2_fuel($uid, (string)$sc['st']['f']['ti'], (array)$sc['lm']);
        exp_log($exp, '🕯️ A moss shrine. Your hurts mend and your torch burns bright again.');
    } elseif ($t === 'E') {
        if (dv2_roamer($sc)) {   // 2.9.89: slipped past the prowler without being caught
            $slug = dv2_slug((array)$sc['lm']);
            dv2_found($u, $exp, function () use ($u, $exp, $slug, $uid) {
                $l = ['🐾 You slipped past the prowler unseen. Something it dropped: ' . give_find($u, exp_scene($exp))];
                if ($dl = dv_loot_give($uid, $slug, dv_loot_pct())) $l[] = '🏺 Only found here: ' . $dl['name'] . '!';
                return $l;
            }, 'Slipped past!', 'It dropped…', true);
        }
        $exp['depth'] = (int)$exp['depth'] + 1;
        $exp['step'] = (int)$exp['depth'];
        $sc['st']['f'] = null;
        exp_log($exp, '🕳️ You find the way down. Stage ' . (int)$exp['depth'] . ' of ' . (int)$exp['steps_total'] . ' is done.');
    }
}

/** Start a fight with a creature of the delve's landscape at a level (the floor's F and B tiles, and wandering creatures). */
function dv2_fight(array $u, array &$exp, int $lvl, string $intro): bool
{
    $exp['level'] = $lvl;
    $c = pick_creature((string)(exp_scene($exp)['land'] ?? 'forest'), $lvl, false, false, 0, scene_region_code(exp_scene($exp)));
    if (!$c) return false;
    $exp['encounter'] = json_encode(['type' => 'creature', 'id' => (int)$c['id'], 'lv' => !empty($c['_scaled']) ? (int)$c['level'] : 0, 'sp' => (int)($c['_pct'] ?? 100), 'hpp' => (int)($c['_hpp'] ?? 100), 'hp' => (int)$c['hp'], 'max' => (int)$c['hp'], 'bark' => 0, 'poison' => 0, 'used' => false]);
    exp_log($exp, $intro . (preg_match('/^[AEIOU]/i', $c['name']) ? 'an ' : 'a ') . $c['name'] . '!');
    return true;
}

/** Wandering creature settings: [steps between rolls, percent chance, most per floor]. */
function dv2_enc_cfg(): array
{
    $g = fn(string $k, int $d, int $lo, int $hi) => ($v = setting($k)) === '' ? $d : max($lo, min($hi, (int)$v));
    return [$g('dv_enc_steps', 6, 1, 100), $g('dv_enc_chance', 25, 0, 100), $g('dv_enc_cap', 2, 0, 10)];
}

/** Level of a wandering creature: between the stage's danger and the gnome's own level (never more than 3 over the stage, never under it by more than 2). */
function dv2_enc_level(array $u, array $sc, array $exp): int
{
    $stage = dv2_level($sc, $exp);
    return max(1, max($stage - 2, min($stage + 3, intdiv($stage + (int)($u['level'] ?? $stage), 2))));
}

/** Is this a tile where a wandering creature may jump out? Plain ground or hazard, not next to the way in, the way down or a shrine; never on the guardian's floor. */
function dv2_enc_spot(array $sc, int $x, int $y): bool
{
    if (dv2_boss_floor($sc) || strpos('.,W', tm_tile($sc['map'], $x, $y)) === false) return false;
    for ($dy = -1; $dy <= 1; $dy++) for ($dx = -1; $dx <= 1; $dx++) if (strpos('SEM', tm_tile($sc['map'], $x + $dx, $y + $dy)) !== false) return false;
    return true;
}

/**
 * One step counted towards a wandering creature. Floor state keeps: es = steps since the last roll, ec = creatures met on this floor, cd = 1 right after one
 * (the next roll is skipped, so two never come back to back). Returns true when a creature jumps out here.
 */
function dv2_enc_step(array &$sc, int $x, int $y): bool
{
    [$every, $chance, $cap] = dv2_enc_cfg();
    $f = &$sc['st']['f'];
    $f['es'] = (int)($f['es'] ?? 0) + 1;
    if ($f['es'] < $every || $chance <= 0 || (int)($f['ec'] ?? 0) >= $cap || !dv2_enc_spot($sc, $x, $y)) return false;
    $f['es'] = 0;
    if (!empty($f['cd'])) { $f['cd'] = 0; return false; }
    if (random_int(1, 100) > $chance) return false;
    $f['ec'] = (int)($f['ec'] ?? 0) + 1;
    $f['cd'] = 1;
    return true;
}

/** A2 lasting marks: 1 when this walk's first step in the delve is free (a charge for it, taken now); 0 when the torch is out or none fits. */
function dv2_mark_free_step(int $uid, array $lm, int $torch): int
{
    require_once __DIR__ . '/stop_mark_hooks.php';
    if ($torch < 1 || !$lm || !mark_hooks_on()) return 0;
    $s = dv2_slug($lm);
    return mark_charge_fire_one($uid, 'torch_step_in_a_named_delve', ['delve' => [$s, str_replace('-', '_', $s)], 'region' => mark_region_code((int)($lm['region_id'] ?? 0))]) ? 1 : 0;
}

/** Walk to a tile on the floor. Server side checks: seen, a way there, not busy. Torch burns per step. Returns [ok, message]. */
function dv2_walk(array $u, array &$exp, array &$sc, int $tx, int $ty): array
{
    if ($exp['status'] !== 'active') return [false, 'This is over.'];
    if ($exp['encounter']) return [false, 'Deal with what is in front of you first.'];
    if (empty($sc['st']['f']) || !$sc['map']) return [false, 'Pick a way on first.'];
    $map = $sc['map'];
    if (!tm_seen_get($sc['seen'], $map['w'], $map['h'], $tx, $ty)) return [false, 'You can’t see that far yet.'];
    $t = tm_tile($map, $tx, $ty);
    if ($t === '#' || $t === ' ') return [false, 'That is solid rock.'];
    if ($t === 'D' && empty($sc['st']['f']['key'])) return [false, 'The door is locked. A key lies somewhere on this floor.'];
    if ($t === 'C' && dv2_boss_floor($sc) && dv2_live($sc, $tx, $ty) && !dv2_boss_down($sc)) return [false, 'The guardian stands between you and the chest.'];
    $here = $sc['x'] === $tx && $sc['y'] === $ty;
    $live = dv2_live($sc, $tx, $ty);
    $path = $here ? [] : tm_path($map, $sc['x'], $sc['y'], $tx, $ty, dv2_gate($sc, $tx, $ty));
    if (!$here && !$path) return [false, 'There’s no way there from here.'];
    if ($here && !$live) return [false, 'You are already here.'];
    $uid = (int)$u['id'];
    $torch = (int)$sc['st']['f']['t'];
    $walked = [[$sc['x'], $sc['y']]];
    $wet = 0;
    $met = false;
    $n = count($path);
    $free = $n > 0 ? dv2_mark_free_step($uid, (array)$sc['lm'], $torch) : 0;   // A2 lasting marks: the first step of the day in this delve burns no torch
    $moods = dv2_moods_on();
    $roam = dv2_roamer($sc);   // 2.9.89: the prowler moves one tile for each of your steps
    $caught = false;
    $rails = 0;
    [$fx, $fy] = [$sc['x'], $sc['y']];
    foreach ($path as $i => [$px, $py]) {
        $walked[] = [$px, $py];
        $pt = tm_tile($map, $px, $py);
        $cost = dv_step_cost_at($map, $fx, $fy, $px, $py, $moods);   // 2.9.89: glowcap light and rail rides cost nothing
        $ride = $moods && $pt === '=' && tm_tile($map, $fx, $fy) === '=';
        if ($ride) $rails++;
        [$fx, $fy] = [$px, $py];
        $torch = max(0, $torch - max(0, $cost - ($i === 0 ? $free : 0)));
        tm_reveal($sc['seen'], $map['w'], $map['h'], $px, $py, dv2_light($uid, $torch));
        if (dv2_pal($uid, DV2_PAL_GLIM)) { $gx = $sc['x']; $gy = $sc['y']; [$sc['x'], $sc['y']] = [$px, $py]; dv2_glim($sc, $uid); [$sc['x'], $sc['y']] = [$gx, $gy]; }
        if ($pt === 'W') $wet++;
        if ($roam) {
            $hit = dv2_roamer_near(dv_roamer_at($roam, (int)($sc['st']['f']['rk'] ?? 0)), $px, $py);   // you walked into it
            if (!$hit) { $sc['st']['f']['rk'] = (int)($sc['st']['f']['rk'] ?? 0) + 1; $hit = dv2_roamer_near(dv_roamer_at($roam, (int)$sc['st']['f']['rk']), $px, $py); }   // it walked into you
            if ($hit) { $caught = true; [$tx, $ty] = [$px, $py]; $live = false; break; }
        }
        if ($i === $n - 1 && $live) break;   // the object at the end has its own say
        if (!$ride && dv2_enc_step($sc, $px, $py)) { $met = true; [$tx, $ty] = [$px, $py]; $live = false; break; }   // a wandering creature stops the walk here (not while riding the rails)
    }
    dv2_glow_reveal($sc);
    $msg = [];
    if ($free) $msg[] = '🏅 A lasting mark: your first step did not burn the torch.';
    if ($rails > 1) $msg[] = '🛤️ You ride the cart along the rails.';
    if ($wet > 0) {   // hazard ground: the delve's own effect, a tile at a time
        $fx = dv_hazard_fx(dv2_slug((array)$sc['lm']), dv2_level($sc, $exp));
        $lost = $fx['n'] * $wet;
        if ($fx['kind'] === 'hp') {
            $lost = min($lost, max(0, (int)$exp['hp'] - 1));
            $exp['hp'] = (int)$exp['hp'] - $lost;
            $line = $fx['line'] . ' -' . $lost . ' ❤️';
        } else {
            $lost = min($lost, $torch);
            $torch -= $lost;
            $line = $fx['line'] . ' -' . $lost . ' 🔦';
        }
        if ($lost > 0) { exp_log($exp, $line); $msg[] = $line; }
    }
    $sc['st']['f']['t'] = $torch;
    $sc['x'] = $tx;
    $sc['y'] = $ty;
    if ($met && dv2_fight($u, $exp, dv2_enc_level($u, $sc, $exp), '👣 Something was waiting in the dark: ')) $msg[] = '👣 A creature jumps out of the dark!';
    if ($caught) {   // 2.9.89: the prowler caught you: a fight a level above the stage, and it is gone from this floor
        $sc['st']['f']['rg'] = 1;
        if (dv2_fight($u, $exp, dv2_level($sc, $exp) + 1, '🐾 The prowler catches you: ')) $msg[] = '🐾 The prowler catches you!';
        else exp_log($exp, '🐾 The prowler sniffs at you and wanders off.');
    }
    if ($live) dv2_touch($u, $exp, $sc, $t, $tx, $ty);
    dv2_save($sc);
    if (count($walked) > 1) $_SESSION['dm_walk'] = ['e' => (int)$exp['id'], 't' => time(), 'p' => $walked];
    return [true, implode(' ', $msg)];
}

// ------------------------------------------------------------------ view

/** 2.9.90 the drawn rail tile for the = at (x,y) (claude/art-wiring-contract.md 4): rail-h / rail-v / a corner rail-ne|nw|se|sw (named by the two sides the
 *  rail leaves; a missing corner uses rail-h), as an SVG href; '' when that picture is not drawn (the emoji mark stays). */
function dv2_rail_art(array $map, int $x, int $y): string
{
    $r = fn(int $dx, int $dy): bool => tm_tile($map, $x + $dx, $y + $dy) === '=';
    [$n, $s, $e, $wv] = [$r(0, -1), $r(0, 1), $r(1, 0), $r(-1, 0)];
    $k = 'h';
    if (($n || $s) && !$e && !$wv) $k = 'v';
    elseif (($n xor $s) && ($e xor $wv)) $k = ($n ? 'n' : 's') . ($e ? 'e' : 'w');
    $f = art_drop_href('assets/img/delve/rail-' . $k . '.png');
    return $f !== '' || $k === 'h' || $k === 'v' ? $f : art_drop_href('assets/img/delve/rail-h.png');
}

const DV2_TOKEN = ['F' => ['⚔️', 'ember'], 'B' => ['🛡️', 'ember'], 'T' => ['🪤', 'ember'], 'C' => ['🎁', 'gold'], 'K' => ['🗝️', 'gold'], 'D' => ['🚪', 'gold'], 'M' => ['🕯️', 'gold'], 'E' => ['🕳️', 'gold']];
const DV2_KIND = ['fight' => ['⚔️', 'Creature'], 'treasure' => ['💰', 'Treasure'], 'mystery' => ['❓', 'Mystery'], 'puzzle' => ['🧩', 'Puzzle'], 'shrine' => ['🕯️', 'Shrine'], 'mole' => ['⛏️', 'Mo the mole'], 'boss' => ['🛡️', 'The guardian']];
const DV2_SIZE = ['small' => 'short', 'standard' => 'medium', 'large' => 'long'];

/** The strip under the map: the torch and your party (the gnome and the pals taken along, read only). */
function dv2_party_html(array $u, array $exp, ?array $sc): string
{
    $o = '<div class="dv2strip"><div class="dv2top"><span class="dv2chip">Stage <b>' . min((int)$exp['steps_total'], (int)$exp['depth'] + 1) . '</b>/' . (int)$exp['steps_total'] . ' · danger ' . (int)$exp['level'] . '</span>';
    if ($sc && !empty($sc['st']['f'])) {
        $f = $sc['st']['f'];
        $max = dv2_fuel((int)$u['id'], (string)$f['ti'], (array)($sc['lm'] ?? []));
        $pct = $max > 0 ? max(0, min(100, (int)round(100 * (int)$f['t'] / $max))) : 0;
        $o .= '<span class="dv2torch" title="Each step burns the torch. At 0 the light shrinks, nothing else happens.">🔦<svg class="dv2bar" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect width="' . $pct . '" height="10"/></svg><b>' . (int)$f['t'] . '</b></span>';
    }
    if ($sc && dv2_moods_on() && ($mood = dv_mood(dv2_slug((array)($sc['lm'] ?? [])))) !== 'plain') {   // 2.9.89: the delve's mood, its rule in the title
        [$mi, $mn, $mr] = DV_MOOD_INFO[$mood];
        require_once __DIR__ . '/items.php';   // 2.9.90: the drawn chip icon (claude/art-wiring-contract.md 4), else the emoji
        $o .= '<span class="dv2chip dv2mood" title="' . e((DV_MOOD_LINE[dv2_slug((array)$sc['lm'])] ?? '') . ' ' . $mr) . '">' . (art_drop_img('assets/img/delve/mood-' . $mood . '.png', 16, 16, 'dv2moodi') ?: $mi) . ' ' . e($mn) . '</span>';
    }
    if ($exp['status'] === 'active' && !$exp['encounter']) {
        $o .= '<form method="post" class="inline dv2leave" data-confirm="Climb back out? You keep what you found, but this delve is done for today.">' . csrf_field() . '<input type="hidden" name="do" value="leave"><button class="btn ghost" aria-label="Climb back out">🪜 Leave</button></form>';
    }
    $o .= '</div><div class="dv2party"><span class="dv2m">🧙 <b>You</b> ' . (int)$exp['hp'] . '/' . (int)$exp['max_hp'] . ' ❤️</span>';
    try {
        require_once __DIR__ . '/puzzle_pals.php';
        if (ppal_party_on() && function_exists('ppal_equipped')) {
            $by = [];
            if (function_exists('pj_pals')) foreach (pj_pals((int)$u['id']) as $p) $by[$p['key']] = $p;
            foreach (ppal_equipped($u) as $e) {
                $p = $by[$e['pal']['key']] ?? null;
                $sk = ['dw-lantern-lark' => ' · 🔦 +1 light', 'cs-grotto-glim' => ' · 🪤 spots traps'][(string)$e['pal']['key']] ?? '';   // 2.9.89: the pal skills that work on a floor
                $o .= '<span class="dv2m">' . ppal_sticker_html((string)$e['pal']['key'], 28, true) . ' <b>' . e((string)$e['pal']['name']) . '</b>' . ($p ? ' Lv ' . (int)$p['a'] . ' · ' . (int)$p['hp'] . '/' . (int)$p['max'] . ' ❤️' : '') . e($sk) . '</span>';
            }
        }
    } catch (Throwable $e) { error_log('dv2_party_html: ' . $e->getMessage()); }
    return $o . '</div></div>';
}

/** The route menu: the rows of the route, the nodes you can go to now are buttons (kind shown), the rest are "?" (or what you chose). */
function dv2_menu_html(array $u, array $exp, array $sc, bool $busy): string
{
    require_once __DIR__ . '/items.php';   // 2.9.90 art_drop_img: the songline dot once drawn
    $route = $sc['route'];
    $at = $sc['st']['at'];
    $choices = $busy || !empty($sc['st']['q']) ? [] : dv_route_choices($route, $at);
    $picked = $sc['st']['pk'];
    $o = '<div class="dv2route"><p class="dv2lead">' . ($at === null ? 'Which way down?' : 'Which way next?') . '</p>';
    $o .= '<form method="post" class="dv2routeform">' . csrf_field() . '<input type="hidden" name="do" value="route">';
    $atRow = $at === null ? -1 : (int)dv_route_node($route, $at)['row'];
    $last = count($route['rows']) - 1;
    $mkKinds = [];   // lasting marks s6b: Songline Hummed Back (the kinds of room walked into on earlier runs of the Red Rock Songlines)
    if (dv2_slug((array)$sc['lm']) === 'the-red-rock-songlines' && ($mkT = mark_flag_fx((int)$u['id'], 'delve_menu', ['u' => $u, 'lm' => $sc['lm']])['text'])) $mkKinds = explode(',', $mkT[0]);
    foreach ($route['rows'] as $r => $row) {   // v2.6.38: the whole route stays on show: the path you took lit, the other rooms of rows behind you greyed out
        $past = $r <= $atRow;
        $o .= '<div class="dv2row' . ($past ? ' past' : ($r === $atRow + 1 ? ' next' : '')) . '" data-row="' . $r . '"><span class="dv2stage" aria-hidden="true">' . ($r === $last ? '★' : $r + 1) . '</span>';
        foreach ($row as $n) {
            $isChoice = in_array($n['id'], $choices, true);
            $was = in_array($n['id'], $picked, true);
            $known = $isChoice || $was || $n['kind'] === 'boss';
            [$ico, $label] = $known ? DV2_KIND[$n['kind']] : ['❔', 'Unknown'];
            $size = $known && isset($n['tier']) && $n['kind'] !== 'boss' ? ' <small>' . DV2_SIZE[$n['tier']] . '</small>' : '';
            $off = $past && !$was;   // a room you passed by: can't be picked any more
            $cls = 'dv2node' . ($isChoice ? ' go' : '') . ($was ? ' was' : '') . ($was && $n['id'] === $at ? ' here' : '') . ($off ? ' off' : '') . (!$known ? ' unk' : '') . ($n['kind'] === 'boss' ? ' boss' : '');
            $mkDot = $isChoice && in_array($n['kind'], $mkKinds, true) ? '<span class="dv2tick mkf" data-mkf="songline_hummed_back" aria-hidden="true">' . (art_drop_img('assets/img/ico/ico-songline-dot.png', 8, 8, 'mkf-ico') ?: '•') . '</span><span class="vh">walked before</span>' : '';   // ART BACKLOG A5: a songline dot
            if ($isChoice) $o .= '<button type="submit" class="' . $cls . '" name="pick" value="' . e($n['id']) . '"><span class="dv2ico" aria-hidden="true">' . $ico . '</span>' . e($label) . $size . $mkDot . '</button>';
            else $o .= '<span class="' . $cls . '"' . ($known && !$off ? '' : ' role="img" aria-label="' . ($off ? 'Not taken' : 'Not yet seen') . '"') . '><span class="dv2ico" aria-hidden="true">' . $ico . '</span>' . ($known ? e($label) : '') . $size . ($was ? '<span class="dv2tick" aria-hidden="true">✓</span>' : '') . '</span>';
        }
        $o .= '</div>';
    }
    return $o . '</form></div>';
}

/** The quick card (shrine / mole). */
function dv2_quick_html(array $sc): string
{
    $q = (string)$sc['st']['q'];
    return '<form method="post" class="dv2quick">' . csrf_field() . '<input type="hidden" name="do" value="quick">'
        . '<h3>' . ($q === 'shrine' ? '🕯️ A small shrine' : '⛏️ Mo the mole') . '</h3><p>' . ($q === 'shrine' ? 'Rest a moment. Your hurts mend.' : 'Mo has dug something up for you.') . '</p>'
        . '<button class="btn primary">' . ($q === 'shrine' ? 'Rest' : 'Take it') . '</button></form>';
}

/** The floor: like dm_view_html, with the objects of the floor as tokens, fog by the torch. */
function dv2_floor_html(array $u, array $exp, array $sc, bool $busy, bool $fightOver = false): string
{
    require_once __DIR__ . '/trek_art.php';
    $map = $sc['map'];
    $w = $map['w'];
    $h = $map['h'];
    $win = tm_window_clamped($sc['x'], $sc['y'], DM_VIEW, DM_VIEW, (int)$w, (int)$h);   // 2.9.89: kept inside the floor (as on the Trail), so a small floor fills the view instead of dark rows past its edge
    $land = (string)(exp_scene($exp)['land'] ?? 'forest');
    $uid = (int)$u['id'];
    $torch = (int)$sc['st']['f']['t'];
    $haz = dv_hazard(dv2_slug((array)$sc['lm']));
    $hfx = dv_hazard_fx(dv2_slug((array)$sc['lm']), dv2_level($sc, $exp));
    $got = $sc['st']['f']['got'];
    $tokens = [];
    foreach ($map['t'] as $y => $row) {
        for ($x = 0; $x < $w; $x++) {
            $t = $row[$x];
            if (!tm_seen_get($sc['seen'], $w, $h, $x, $y) || ($x === $sc['x'] && $y === $sc['y'])) continue;
            $done = in_array($x . ',' . $y, $got, true);
            if (ctype_digit($t)) { if (!$done) $tokens[] = [$x, $y, '✨', 'gold', false]; continue; }
            if (!isset(DV2_TOKEN[$t])) continue;
            if ($t === 'D') { $tokens[] = [$x, $y, '🚪', 'gold', !empty($sc['st']['f']['key']), empty($sc['st']['f']['key'])]; continue; }
            if ($t === 'C' && dv2_boss_floor($sc)) { $tokens[] = [$x, $y, '💰', 'ember', $done, !$done && !dv2_boss_down($sc)]; continue; }
            [$ico, $ring] = DV2_TOKEN[$t];
            $tokens[] = [$x, $y, $ico, $ring, $done];
        }
    }
    $marks = [];   // 2.9.89 delve moods on the ground: glowcaps, rails, the prowler's beat
    $rpos = dv2_roamer_pos($sc);
    require_once __DIR__ . '/items.php';   // 2.9.90 art_drop_href: the drawn tiles and token (claude/art-wiring-contract.md 4), else the emoji marks
    if (dv2_moods_on()) {
        $roamOn = $rpos !== null;
        $glow = art_drop_href('assets/img/delve/glowcap.png');
        $track = art_drop_href('assets/img/delve/prowler-track.png');
        foreach ($map['t'] as $y => $row) {
            for ($x = 0; $x < $w; $x++) {
                $t = $row[$x];
                if ($t === 'G') $marks[] = $glow !== '' ? [$x, $y, '🍄', '#7fe0a8', '1', $glow] : [$x, $y, '🍄', '#7fe0a8'];
                elseif ($t === '=') $marks[] = ($ra = dv2_rail_art($map, $x, $y)) !== '' ? [$x, $y, '🛤️', '#b08a5a', '1', $ra] : [$x, $y, '🛤️', '#b08a5a'];
                elseif (($t === 'r' || $t === 'R') && $roamOn) $marks[] = $track !== '' ? [$x, $y, '🐾', '#8a3b3b', '.8', $track] : [$x, $y, '🐾', '#8a3b3b', '.45'];   // the drawn track is faint by itself
            }
        }
    }
    if ($rpos && tm_seen_get($sc['seen'], $w, $h, $rpos[0], $rpos[1]) && !($rpos[0] === $sc['x'] && $rpos[1] === $sc['y']))
        $tokens[] = [$rpos[0], $rpos[1], '🐾', 'ember', false, false, '', art_drop_href('assets/img/delve/prowler-' . preg_replace('/[^a-z0-9-]/', '', dv2_slug((array)($sc['lm'] ?? []))) . '.png')];
    $gate = dv2_gate($sc);
    $reach = tm_reach($map, $sc['x'], $sc['y'], $gate);
    $open = str_repeat('0', $w * $h);
    $lit = [];
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            if (!tm_seen_get($sc['seen'], $w, $h, $x, $y)) continue;
            $t = tm_tile($map, $x, $y);
            if ($t === '#' || $t === ' ') continue;
            $ok = isset($reach[$y * $w + $x]);
            $live = dv2_live($sc, $x, $y);
            if (!$ok && $live && !($t === 'C' && dv2_boss_floor($sc) && !dv2_boss_down($sc))) {
                foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) if (isset($reach[($y + $dy) * $w + $x + $dx]) && $x + $dx >= 0 && $x + $dx < $w) $ok = true;
            }
            if ($ok) { $lit[$y * $w + $x] = true; $open[$y * $w + $x] = $live ? '2' : '1'; }
        }
    }
    $walk = dm_walk_take($exp, $sc);
    $light = dv2_light($uid, $torch) + 1;
    require_once __DIR__ . '/fight_scene.php';
    [$fightOver_html, $fightDock, $fightOver] = fight_map_over($u, $exp, $sc, $win, $fightOver);   // a fight (or its end scene) plays over the floor; the gnome is the stage's then
    require_once __DIR__ . '/stop_mark_looks.php';
    $mkl = mark_looks_delve($u, $exp, $torch, dv2_slug((array)$sc['lm']), $win, (int)$sc['x'], (int)$sc['y']);   // A6 looks (lasting marks): glow moss, Coralscatter blue-green, fireflies
    $svg = tm_render_svg($map, $land, ['px' => $sc['x'], 'py' => $sc['y'], 'seen' => $sc['seen'], 'x0' => $win['x0'], 'y0' => $win['y0'], 'cols' => DM_VIEW, 'rows' => DM_VIEW,
        'light' => $light, 'haz' => [$haz[0], $haz[2]], 'tokens' => $tokens, 'marks' => $marks, 'walk' => $walk, 'me' => $fightOver ? '' : trek_art_me($u)] + ($mkl['glow'] !== '' ? ['glow' => $mkl['glow']] : []));
    $btn = '';
    for ($j = 0; $j < DM_VIEW; $j++) {
        for ($i = 0; $i < DM_VIEW; $i++) {
            $x = $win['x0'] + $i;
            $y = $win['y0'] + $j;
            $t = tm_tile($map, $x, $y);
            $seenIt = tm_seen_get($sc['seen'], $w, $h, $x, $y);
            $cls = 'tmt' . (($i === 0 || $j === 0 || $i === DM_VIEW - 1 || $j === DM_VIEW - 1) ? ' ring' : '');
            $label = '';
            $me = $x === $sc['x'] && $y === $sc['y'];
            $tap = isset($lit[$y * $w + $x]) && !$busy;
            $live = $seenIt && $t !== ' ' && $t !== '#' && dv2_live($sc, $x, $y);
            if (!$seenIt || $t === ' ') $cls .= ' fog';
            elseif ($t === '#') $cls .= ' wall';
            else {
                $cls .= $tap ? ' reach' : '';
                if ($live || $t === 'D') { $cls .= ' spot'; $label = ctype_digit($t) ? 'Something shiny' : (['F' => 'A creature', 'B' => 'The guardian', 'T' => 'A trap', 'C' => 'A chest', 'K' => 'A key', 'D' => 'A locked door', 'M' => 'A shrine', 'E' => 'The way down'][$t] ?? 'Something'); }
                if ($me && $live) $tap = !$busy;
                if ($t === 'S') $label = 'The way in';
                if ($t === 'W') $label = $haz[1] . ': ' . ($hfx['kind'] === 'hp' ? 'hurts ' . $hfx['n'] . ' health' : 'costs ' . ($hfx['n'] + DV_HAZARD_COST) . ' torch') . ' a step';
                if ($marks && $label === '') $label = ['G' => 'Glowcaps: no torch needed next to them', '=' => 'Rails: ride from rail to rail for free', 'r' => 'The prowler’s beat', 'R' => 'The prowler’s beat'][$t] ?? '';   // 2.9.89 moods
                if ($rpos && $rpos[0] === $x && $rpos[1] === $y) $label = 'The prowler: keep away from it';
            }
            if ($me) { $cls .= ' here'; $label = 'You are here'; }
            $dis = !$tap || ($me && !$live);
            $btn .= '<button type="submit" class="' . $cls . '" name="go" value="' . $x . ',' . $y . '"' . ($dis ? ' disabled' : '') . ($label !== '' ? ' aria-label="' . e($label) . '"' : ($tap ? ' aria-label="Walk here"' : ' tabindex="-1"')) . '></button>';
        }
    }
    $data = ' data-tile="' . TM_UNIT . '" data-cols="' . DM_VIEW . '" data-rows="' . DM_VIEW . '" data-x0="' . $win['x0'] . '" data-y0="' . $win['y0'] . '" data-px="' . $sc['x'] . '" data-py="' . $sc['y'] . '" data-mw="' . $w . '" data-mh="' . $h . '" data-open="' . $open . '"';
    if ($walk) $data .= ' data-walk="' . e(implode(';', array_map(fn($p) => $p[0] . ',' . $p[1], $walk['p']))) . '"';
    $legend = '<span>✨ Find</span><span>⚔️ Creature</span><span>🪤 Trap</span><span>🎁 Chest</span><span>🕳️ Way down</span>'
        . (strpos(implode('', $map['t']), 'W') !== false ? '<span>' . $haz[0] . ' ' . e($haz[1]) . ' (' . ($hfx['kind'] === 'hp' ? '-' . $hfx['n'] . ' ❤️' : '-' . ($hfx['n'] + DV_HAZARD_COST) . ' 🔦') . ')</span>' : '')
        . (dv2_moods_on() && strpos(implode('', $map['t']), 'G') !== false ? '<span>🍄 Glowcaps (no torch next to them)</span>' : '')
        . (dv2_moods_on() && strpos(implode('', $map['t']), '=') !== false ? '<span>🛤️ Rails (free rail to rail)</span>' : '')
        . ($rpos ? '<span>🐾 Prowler (don’t get next to it)</span>' : '');
    return $mkl['css'] . '<div class="tmwrap dv2wrap tm-' . e($land) . ($busy ? ' busy' : '') . '"><form method="post" class="tmform">' . csrf_field() . '<input type="hidden" name="do" value="go">'
        . '<div class="tilemap tm-cave' . ($fightOver ? ' tm-fight' : '') . '" role="group" aria-label="Delve floor"' . $data . '><div class="tmview"><div class="tmstage">' . $svg . $mkl['svg']
        . '<svg class="tmpv" viewBox="0 0 ' . (DM_VIEW * TM_UNIT) . ' ' . (DM_VIEW * TM_UNIT) . '" preserveAspectRatio="none" aria-hidden="true" focusable="false"></svg><span class="tmchip" hidden></span>'
        . '<div class="tmgrid">' . $btn . '</div>' . $fightOver_html . '</div></div></div></form>' . $fightDock . '<p class="tmlegend" aria-hidden="true">' . $legend . '</p></div>';
}
