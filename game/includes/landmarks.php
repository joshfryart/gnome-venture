<?php
declare(strict_types=1);
/**
 * Landmark gameplay (v0.7.26). Landmarks are found off the road (see explore.php) and each kind has its own thing:
 *   🏕️ Havens: safe stops. Rest by the fire (energy, once a day), stay the night (a 2-hour boost) and a little pantry.
 *   ✨ Wonders: once a day, investigate. Three approaches (stat checks); the wonder's own skill is easiest. Good finds.
 *   🕳️ Delves: once a day, a five-room loot run (creatures, traps, treasure) ending in a chest. Leave any time.
 *   🐉 Lairs: once a day, challenge the landscape's legendary boss. First win: a ribbon and a big reward.
 * Delves and lairs use the expeditions table (kind 'delve' / 'lair') so the fight screens and adventure bar just work.
 */

require_once __DIR__ . '/roads.php';
require_once __DIR__ . '/rebuild.php';   // v0.7.88: ruins are per gnome (landmark_rebuilt_by)
require_once __DIR__ . '/delve_map.php';   // v2.0.6: the optional map view of delves and lairs (walk_scene)

const DELVE_ROOMS = 5;

/** Stat words in a wonder's description, so its "own" approach fits it. */
const WONDER_STAT_WORDS = [
    'lore' => ['read', 'ring', 'book', 'riddle', 'scroll', 'rune', 'study', 'lore', 'archive', 'map', 'script', 'temple', 'library', 'oracle', 'wise'],
    'sense' => ['listen', 'watch', 'star', 'aurora', 'light', 'spot', 'echo', 'whisper', 'mirror', 'see', 'sky', 'glow', 'dream'],
    'charm' => ['help', 'trade', 'sing', 'song', 'dance', 'ceremony', 'blessing', 'festival', 'keeper', 'tea', 'cup', 'market', 'spirit'],
    'nimble' => ['climb', 'swim', 'balance', 'bridge', 'cross', 'leap', 'maze', 'rope', 'wave', 'tide', 'surf'],
    'grit' => ['lift', 'push', 'dig', 'break', 'stone', 'boulder', 'mine', 'forge', 'anvil', 'hammer', 'relight'],
    'hardiness' => ['cold', 'heat', 'hot', 'spring', 'steam', 'endure', 'ice', 'storm', 'desert', 'sand'],
];
const WONDER_APPROACHES = [
    'lore' => ['📚', 'Study it closely'], 'sense' => ['👁️', 'Look and listen'], 'charm' => ['🌼', 'Ask the locals about it'],
    'nimble' => ['🤸', 'Clamber all over it'], 'grit' => ['💪', 'Get your hands dirty'], 'hardiness' => ['🛡️', 'Wait it out, whatever it takes'],
];

/** The landmark at a location, with its kind and level. */
function landmark_at(int $locId): ?array
{
    $lm = q_one('SELECT lm.*, l.name AS loc_name, l.landscape, l.slug AS loc_slug, l.region AS region_name FROM landmarks lm JOIN locations l ON l.id = lm.location_id WHERE lm.location_id = ?', [$locId]);
    if (!$lm) return null;
    $r = q_one("SELECT level, min_level, max_level FROM routes WHERE kind = 'side' AND b_id = ? LIMIT 1", [$locId]);
    $lm['level'] = max(1, (int)($r['min_level'] ?? 1));
    if ($lm['kind'] === 'lair' && ($boss = lair_boss($lm))) $lm['level'] = (int)$boss['level'];
    return $lm;
}

function landmark_day(): string
{
    return hollow_date('Y-m-d');
}

/** Use a once-a-day thing at a landmark. False if already done today. */
function landmark_once(int $uid, int $lmId, string $action): bool
{
    try {
        db_insert('landmark_uses', ['user_id' => $uid, 'landmark_id' => $lmId, 'action' => $action, 'day' => landmark_day(), 'at' => now()]);
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

function landmark_done_today(int $uid, int $lmId, string $action): bool
{
    return (bool)q_val('SELECT 1 FROM landmark_uses WHERE user_id = ? AND landmark_id = ? AND action = ? AND day = ?', [$uid, $lmId, $action, landmark_day()]);
}

/** Is the gnome standing at this landmark (and not mid-walk)? */
function at_landmark(array $u, int $lmId): ?array
{
    require_once __DIR__ . '/adventure.php';
    $lm = q_one('SELECT * FROM landmarks WHERE id = ?', [$lmId]);
    if (!$lm || (int)($u['location_id'] ?? 0) !== (int)$lm['location_id']) return null;
    if (active_expedition((int)$u['id'])) return null;
    return landmark_at((int)$lm['location_id']);
}

// ---------------- Havens ----------------

/** The stat a haven's night's stay boosts (from its description), and how long. */
function haven_stat(array $lm): string
{
    $d = strtolower((string)$lm['description']);
    foreach (['luck' => ['luck', 'aurora', 'star', 'wish', 'clover'], 'hardiness' => ['rest', 'warm', 'fire', 'hot', 'soup', 'spring'],
              'charm' => ['song', 'tea', 'music', 'dance', 'feast'], 'lore' => ['library', 'story', 'scroll', 'book'], 'sense' => ['view', 'lookout', 'watch']] as $stat => $words) {
        foreach ($words as $w) if (str_contains($d, $w)) return $stat;
    }
    return ['hardiness', 'luck', 'charm', 'sense'][crc32((string)$lm['name']) % 4];
}

/** Today's pantry: three things for sale, the same for everyone today. [[item, price], …] */
function haven_pantry(array $lm, int $uid): array
{
    $day = landmark_day();
    $pick = function (array $rows, string $salt) use ($lm, $day) {
        return $rows ? $rows[crc32($lm['id'] . '|' . $day . '|' . $salt) % count($rows)] : null;
    };
    $out = [];
    $seed = $pick(q("SELECT i.id, i.name, i.base_price FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id JOIN items i ON i.id = p.seed_item_id
                     WHERE pr.region_id = ? AND pr.tier = 'uncommon' ORDER BY i.id", [$lm['region_id']])->fetchAll(), 'seed');
    $food = $pick(q("SELECT id, name, base_price FROM items WHERE category = 'food' AND base_price > 0 ORDER BY id")->fetchAll(), 'food');
    $find = $pick(q("SELECT i.id, i.name, i.base_price FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.rarity = 'uncommon' AND g.active = 1 ORDER BY i.id")->fetchAll(), 'find');
    // A haven this gnome made safe (v0.7.29; v0.7.88: for that gnome only) also stocks building materials
    $build = landmark_rebuilt_by($lm, $uid) ? $pick(q("SELECT id, name, base_price FROM items WHERE slug IN ('building-stone', 'timber-plank', 'rope') ORDER BY id")->fetchAll(), 'build') : null;
    foreach ([$seed, $food, $find, $build] as $it) {
        if ($it) $out[] = [$it, max(5, (int)round((int)$it['base_price'] * 1.3))];
    }
    return $out;
}

/** v2.0.17: the sheet form for a fixed one-click buy (no quantity): CSRF, hidden fields as given, price line, one button. Used by the haven pantry and village stalls. */
function shop_oneform(string $action, array $fields, string $priceHtml, string $label, bool $off = false): string
{
    $hid = '';
    foreach ($fields as $k => $v) $hid .= '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$v) . '">';
    return '<form method="post" class="sheetone"' . ($action !== '' ? ' action="' . e($action) . '"' : '') . '>' . csrf_field() . $hid
        . '<p class="sline">' . $priceHtml . '</p><button class="btn sgo"' . ($off ? ' disabled' : '') . '>' . e($label) . '</button></form>';
}

/** A night in a haven's bed (paid by the caller): a real sleep, full energy and health, and the haven's own boost for the new day. */
function haven_night(array $u, array $lm, string $stat): array
{
    $uid = (int)$u['id'];
    if (!game_sleep($uid)) {
        q('UPDATE users SET coins = coins + 20 WHERE id = ?', [$uid]);
        return [false, 'Something stirred. Try again.'];
    }
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    prize('🛏️', $lm['name'], 'You sleep soundly and wake up feeling wonderful. A new day: energy full.', array_merge(['−' . money(20)], apply_event_effect($u, 'tbuff:' . $stat . ':3:120')));
    return [true, ''];
}

function haven_act(array $u, int $lmId, string $what, int $itemId = 0): array
{
    $lm = at_landmark($u, $lmId);
    if (!$lm || $lm['kind'] !== 'haven') return [false, 'You need to be at the haven.'];
    $uid = (int)$u['id'];
    require_once __DIR__ . '/events.php';
    if ($what === 'rest') {
        // v0.7.85: a full gnome gets nothing, and the day's rest is not spent (v2.3.5: a hurt one still gets the rest)
        require_once __DIR__ . '/gnome.php';   // max_energy()
        [$hpNow, $hpMax] = hp_get($u);
        if ((int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) >= max_energy($u) && $hpNow >= $hpMax) {
            return [false, 'You’re already full of energy and health. Come back to rest when you’re tired or hurt.'];
        }
        if (rw_on() && $hpNow >= $hpMax) return [false, 'You are not hurt. The fire is for sore feet; a bed upstairs is for tired ones.'];
        if (!landmark_once($uid, $lmId, 'rest')) return [false, 'You’ve already rested here today.'];
        calling_event($uid, 'haven', 'lm:' . $lmId, 1, ['act' => 'rest']);   // v0.9.4 N3: a haven used
        $healed = hp_heal_pct($u, hp_pct('hp_rest_percent', 50));   // v2.3.5
        if (rw_on()) {   // a fire mends a gnome; energy comes from the bed upstairs
            prize('🔥', $lm['name'], 'You doze by the fire while the kettle sings.', $healed > 0 ? ['❤️ +' . $healed . ' health'] : []);
            return [true, ''];
        }
        prize('🔥', $lm['name'], 'You doze by the fire while the kettle sings.', array_merge(apply_event_effect($u, 'energy:' . (landmark_rebuilt_by($lm, $uid) ? 6 : 4)), $healed > 0 ? ['+' . $healed . ' ❤️'] : []));   // v0.7.88: a rested fire for the gnome who made it safe
        return [true, ''];
    }
    if ($what === 'stay') {
        if (!landmark_once($uid, $lmId, 'stay')) return [false, 'You’ve already stayed the night here today.'];
        if (!take_petals((int)$uid, 20)) {
            q('DELETE FROM landmark_uses WHERE user_id = ? AND landmark_id = ? AND action = ? AND day = ?', [$uid, $lmId, 'stay', landmark_day()]);
            return [false, 'A bed for the night costs ' . money(20) . '.'];
        }
        $stat = haven_stat($lm);
        calling_event($uid, 'haven', 'lm:' . $lmId, 1, ['act' => 'stay']);   // v0.9.4 N3
        if (rw_on()) return haven_night($u, $lm, $stat);
        $healed = hp_heal_pct($u, 100);   // v2.3.5: a night's sleep heals fully
        prize('🛏️', $lm['name'], 'You sleep soundly and wake up feeling wonderful.', array_merge(['−' . money(20)], apply_event_effect($u, 'tbuff:' . $stat . ':3:120+energy:2'), $healed > 0 ? ['+' . $healed . ' ❤️'] : []));
        return [true, ''];
    }
    if ($what === 'buy') {
        foreach (haven_pantry($lm, $uid) as [$it, $price]) {
            if ((int)$it['id'] !== $itemId) continue;
            if (!landmark_once($uid, $lmId, 'buy' . $itemId)) return [false, 'One of each a day, the keeper says. There has to be some left for the next traveller.'];
            db()->beginTransaction();
            if (q('UPDATE users SET coins = coins - ? WHERE id = ? AND coins >= ?', [$price, $uid, $price])->rowCount() !== 1) {
                db()->rollBack();
                q('DELETE FROM landmark_uses WHERE user_id = ? AND landmark_id = ? AND action = ? AND day = ?', [$uid, $lmId, 'buy' . $itemId, landmark_day()]);
                return [false, 'You need ' . money($price) . '.'];
            }
            give_item($uid, (int)$it['id'], 1);
            db()->commit();
            return [true, '🧺 You buy ' . $it['name'] . ' for ' . money($price) . '.'];
        }
        return [false, 'That’s not in the pantry today.'];
    }
    return [false, 'Unknown action.'];
}

// ---------------- Wonders ----------------

/** v1.9.4: data/wonder_text.txt as [slugified name => [intro, success, fail]] plus the three daily moods under '*easy', '*plain', '*hard'. */
function wonder_texts(bool $reload = false): array
{
    static $rows = null;
    if ($rows !== null && !$reload) return $rows;
    $rows = [];
    $path = __DIR__ . '/data/wonder_text.txt';
    if (!is_file($path)) return $rows;
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $f = array_map('trim', explode('|', $line));
        if (count($f) < 2 || $f[0] === '') continue;
        if ($f[0][0] === '*') { if ($f[1] !== '') $rows[$f[0]][] = $f[1]; continue; }
        $rows[slugify($f[0])] = [$f[1], $f[2] ?? '', $f[3] ?? ''];
    }
    require_once __DIR__ . '/road_text.php';
    $rows = road_text_wonder_apply($rows);   // v2.0.4: Admin > Road text overrides
    return $rows;
}

/** One of a wonder's own texts ('intro', 'success', 'fail'), or '' (then the generic text is used). */
function wonder_text(array $lm, string $which): string
{
    $row = wonder_texts()[slugify((string)$lm['name'])] ?? null;
    return $row ? (string)$row[['intro' => 0, 'success' => 1, 'fail' => 2][$which] ?? 0] : '';
}

/**
 * v1.9.4: what the wonder is like today. It changes with the Hollow day (the same for everyone): [dc change -1/0/+1, a line about it].
 * The wonder's own approach stays the easiest way in; which two others sit beside it, and how hard they all are, follow the day.
 */
function wonder_mood(array $lm, ?string $day = null): array
{
    $h = crc32((string)$lm['name'] . '|mood|' . ($day ?? landmark_day()));
    $delta = ($h % 3) - 1;
    $lines = wonder_texts()[['-1' => '*easy', '0' => '*plain', '1' => '*hard'][(string)$delta]] ?? [];
    return [$delta, $lines ? $lines[intdiv($h, 3) % count($lines)] : ''];
}

/** The three approaches for a wonder: [stat => [icon, label, dc]]; its own skill is 2 easier. The other two and the difficulty change with the day. */
function wonder_approaches(array $lm, int $uid, ?string $day = null): array
{
    $d = strtolower($lm['description'] . ' ' . $lm['name']);
    $own = null;
    foreach (WONDER_STAT_WORDS as $stat => $words) {
        foreach ($words as $w) if (str_contains($d, $w)) { $own = $stat; break 2; }
    }
    $own ??= array_keys(WONDER_APPROACHES)[crc32((string)$lm['name']) % 6];
    $others = array_values(array_diff(array_keys(WONDER_APPROACHES), [$own]));
    $h = crc32((string)$lm['name'] . '|' . ($day ?? landmark_day()));   // v1.9.4: was the name alone, so it never changed
    $a = $h % 5;
    $b = ($a + 1 + intdiv($h, 5) % 4) % 5;
    $pick = [$own, $others[$a], $others[$b]];
    $base = 10 + intdiv((int)$lm['level'], 2) - (landmark_rebuilt_by($lm, $uid) ? 1 : 0) + wonder_mood($lm, $day)[0];   // a wonder made safe for you is a little easier (v0.7.88)
    $out = [];
    foreach ($pick as $i => $stat) $out[$stat] = [WONDER_APPROACHES[$stat][0], WONDER_APPROACHES[$stat][1], $i === 0 ? $base - 2 : $base + 1];
    return $out;
}

/** 3.0.01 (Josh, 2026-12-10): a lair keeper whose name is not read from the lair's name (its text calls it this). */
/** 3.0.04 (Josh, 2026-12-16): Smokecap's keeper is the Smokecap Salamander (was "Guardian of Smokecap Caldera"; old worlds: lair_drops_3004()). */
const LAIR_KEEPER_NAMES = ['Condor\'s Crag' => 'Grand Condor', 'Smokecap Caldera' => 'Smokecap Salamander'];

/**
 * 3.0.01 (Josh, 2026-12-10): seven wonders give what their page always promised, on top of the usual prize, when the check succeeds.
 * name => ['fx' => event effect, 'guide' => % chance of the region's Gardening Guide, 'calling' => [calling, + on the roll]].
 * The buff uses the outing slot (as a haven's night does); it never replaces a stronger one that is still running.
 */
const WONDER_EXTRAS = [
    'Cedar Sanctuary'        => ['fx' => 'tbuff:sense:2:120'],
    'Tea Garden Slopes'      => ['fx' => 'tbuff:sense:2:120'],
    'Prayer-flag Pass'       => ['fx' => 'tbuff:luck:2:120'],
    'Lantern Festival River' => ['fx' => 'tbuff:luck:2:120'],
    'Coffee Ceremony Hut'    => ['fx' => 'energy:3+tbuff:charm:2:120'],
    'Mud Mosque Library'     => ['guide' => 20],
    'Starpath Canoe'         => ['calling' => ['wayfinder', 2]],
];

/** The extra on the roll a wonder gives one calling (Starpath Canoe: Wayfinders). */
function wonder_extra_roll(array $u, array $lm): int
{
    $x = WONDER_EXTRAS[(string)$lm['name']]['calling'] ?? null;
    return $x && (string)($u['calling'] ?? '') === $x[0] && calling_tier($u) ? (int)$x[1] : 0;
}

/** The wonder's own reward after a success: lines for the prize box. */
function wonder_extra_reward(array $u, array $lm): array
{
    $x = WONDER_EXTRAS[(string)$lm['name']] ?? null;
    if (!$x) return [];
    $uid = (int)$u['id'];
    $lines = [];
    if (!empty($x['fx'])) {
        $now = q_one('SELECT town_amt, town_until FROM users WHERE id = ?', [$uid]);
        $stronger = $now && (int)$now['town_amt'] > 2 && (string)$now['town_until'] > gmdate('Y-m-d H:i:s');
        $fx = $stronger ? implode('+', array_filter(explode('+', $x['fx']), fn($p) => !str_starts_with($p, 'tbuff:'))) : $x['fx'];
        if ($fx !== '') $lines = apply_event_effect($u, $fx);
    }
    if (!empty($x['guide']) && random_int(1, 100) <= (int)$x['guide']) {
        $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$lm['region_id']]);
        require_once __DIR__ . '/catalog.php';
        $g = $code !== '' ? q_one('SELECT id, name FROM items WHERE slug = ?', [guide_item_slug($code)]) : null;
        if ($g) { give_item($uid, (int)$g['id'], 1); $lines[] = '+1 × ' . $g['name']; }
    }
    return $lines;
}

function wonder_try(array $u, int $lmId, string $stat): array
{
    $lm = at_landmark($u, $lmId);
    if (!$lm || $lm['kind'] !== 'wonder') return [false, 'You need to be at the wonder.'];
    $ways = wonder_approaches($lm, (int)$u['id']);
    if (!isset($ways[$stat])) return [false, 'Pick one of the ways to investigate.'];
    $uid = (int)$u['id'];
    if (!landmark_once($uid, $lmId, 'wonder')) return [false, 'You’ve explored this wonder today. Come back tomorrow, it changes with the days.'];
    [$icon, $label, $dc] = $ways[$stat];
    $roll = random_int(1, 20);
    $total = $roll + eff_mod($u, $stat) + calling_perk($u, 'wonder_bonus') + wonder_extra_roll($u, $lm);   // v0.9.1: Seedkeepers read wonders better; 3.0.01: a wonder's own calling
    $lines = [GNOME_STATS[$stat][0] . ' ' . $total . ' vs ' . $dc];
    require_once __DIR__ . '/stop_mark_hooks.php';
    if ($total < $dc && mark_hooks_on() && mark_charge_fire_one($uid, 'failed_check_at_a_wonder', ['kind' => $stat, 'region' => mark_region_code((int)$lm['region_id'])])) {   // A2 lasting marks: rolled again
        $roll = random_int(1, 20);
        $total = $roll + eff_mod($u, $stat) + calling_perk($u, 'wonder_bonus') + wonder_extra_roll($u, $lm);
        $lines[] = '🏅 A lasting mark: rolled again, ' . $total;
    }
    require_once __DIR__ . '/events.php';
    $lvl = (int)$lm['level'];
    if ($total >= $dc) {
        $lines = array_merge($lines, apply_event_effect($u, 'xp:' . (8 + $lvl) . '+coins:' . (10 + 3 * $lvl) . '-' . (20 + 5 * $lvl)));
        $prize = q_one("SELECT i.id, i.name FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1 AND g.rarity = ? ORDER BY " . sql_random() . ' LIMIT 1',
            [$roll >= 18 || random_int(1, 100) <= min(40, 5 + 2 * $lvl) ? 'rare' : 'uncommon']);
        if ($prize) { give_item($uid, (int)$prize['id'], 1); $lines[] = '+1 × ' . $prize['name']; }
        if (random_int(1, 100) <= 25 && ($s = q_one("SELECT i.id, i.name FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id JOIN items i ON i.id = p.seed_item_id
                                          WHERE pr.region_id = ? AND pr.tier IN ('uncommon', 'treasure') ORDER BY " . sql_random() . ' LIMIT 1', [$lm['region_id']]))) {
            give_item($uid, (int)$s['id'], 1);
            $lines[] = '+1 × ' . $s['name'];
        }
        $lines = array_merge($lines, wonder_extra_reward($u, $lm));   // 3.0.01: what its page promises
        prize('✨', $lm['name'] . ': ' . $label, wonder_text($lm, 'success') ?: 'The wonder gives up one of its secrets!', $lines);   // v1.9.4: its own words
        calling_event($uid, 'wonder', 'lm:' . $lmId, 1);   // v0.9.4 N3: a wonder solved
    } else {
        $lines = array_merge($lines, apply_event_effect($u, 'xp:3'));
        prize('✨', $lm['name'] . ': ' . $label, wonder_text($lm, 'fail') ?: 'It keeps its secrets today. You learn a little anyway.', $lines);
    }
    return [true, ''];
}

// ---------------- Delves ----------------

/**
 * v1.9.5: one short line of text for a delve room (data/delve_rooms.txt: kind|cond|lands|text). Picked from the delve and the room
 * number, so a room always reads the same. Returns '' when no line fits (the room then shows only its number).
 */
function delve_room_line(string $kind, string $land, string $seed): string
{
    static $rows = null;
    if ($rows === null) {
        $rows = [];
        $path = __DIR__ . '/data/delve_rooms.txt';
        foreach (is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            $f = array_map('trim', explode('|', $line, 4));
            if (count($f) < 4 || $f[3] === '') continue;
            $lands = $f[2] === '' || strtolower($f[2]) === 'any' ? ['any'] : array_map('strtolower', array_map('trim', explode(',', $f[2])));
            $rows[] = ['kind' => strtolower($f[0]), 'cond' => $f[1] === '' ? '-' : $f[1], 'lands' => $lands, 'text' => $f[3]];
        }
        require_once __DIR__ . '/road_text.php';
        $rows = road_text_delve_apply($rows);   // v2.0.4: Admin > Road text overrides
    }
    $now = function_exists('stop_now') ? stop_now([]) : [];
    $pool = [];
    foreach ($rows as $r) {
        if ($r['kind'] !== $kind) continue;
        if ($r['lands'] !== ['any'] && !in_array($land, $r['lands'], true)) continue;
        if ($r['cond'] !== '-' && $r['cond'] !== '' && !stop_cond_ok(ltrim($r['cond'], '!'), $now)) continue;
        $pool[] = $r['text'];
    }
    return $pool ? $pool[crc32($kind . '|' . $land . '|' . $seed) % count($pool)] : '';
}

function delve_start(array $u, int $lmId): array
{
    $lm = at_landmark($u, $lmId);
    if (!$lm || $lm['kind'] !== 'delve') return [false, 'You need to be at the delve’s entrance.'];
    $uid = (int)$u['id'];
    require_once __DIR__ . '/trek_data.php';
    if (trek_inside($uid)) return [false, 'You’re on a trek. Leave the trek first.'];   // v1.8.0
    if (landmark_done_today($uid, $lmId, 'delve')) return [false, 'You’ve been down there today. The delve needs a day to settle.'];
    if (!landmark_once($uid, $lmId, 'delve')) return [false, 'You’ve been down there today. The delve needs a day to settle.'];   // the claim is the real once-a-day check (two tabs at once)
    $cost = rw_on() ? game_action_energy('delve', game_here_code($uid)) : 1;
    if (!spend_energy($uid, $cost, 'landmark')) {
        q('DELETE FROM landmark_uses WHERE user_id = ? AND landmark_id = ? AND action = ? AND day = ?', [$uid, $lmId, 'delve', landmark_day()]);
        return [false, 'You need ' . $cost . ' energy to go in.'];
    }
    $gc = gnome_combat($u, true);
    $v2 = dv_on();   // v2.3.1: the route menu and tile floors (setting delve_v2); a delve that starts now keeps these rules to its end
    $expId = db_insert('expeditions', [
        'user_id' => $uid, 'from_id' => $lm['location_id'], 'to_id' => $lm['location_id'], 'route_id' => 0, 'kind' => 'delve', 'depth' => 0,
        'steps_total' => $v2 ? dv_stages((int)$lm['level']) : DELVE_ROOMS, 'step' => 0, 'hp' => hp_start($u, (int)$gc['max_hp']), 'max_hp' => $gc['max_hp'], 'level' => (int)$lm['level'], 'scaled' => 0,
        'log' => json_encode(array_values(array_filter(['🕳️ You light a lantern and step into ' . $lm['name'] . '.',
            ($el = delve_room_line('entry', (string)($lm['landscape'] ?? 'forest'), $lmId . '|' . $uid . '|' . now())) !== '' ? '🏮 ' . $el : '']))), 'started_at' => now(), 'arrive_at' => now(),
    ]);
    if ($v2 && !dv2_scene_make($uid, $expId, $lm)) {   // could not make the route: this delve plays the old way
        q('UPDATE expeditions SET steps_total = ? WHERE id = ?', [DELVE_ROOMS, $expId]);
        if (dm_on()) dm_scene_make($uid, $expId, $lm, 'delve');
    } elseif (!$v2 && dm_on()) dm_scene_make($uid, $expId, $lm, 'delve');   // v2.0.6: the map (the simple list works the same without it)
    if ($v2) { require_once __DIR__ . '/trail_sights_3a.php'; sights3a_delve_start($uid, $lm, $expId); }   // 2.7.08 third pass A: a Sight's hint=firstroom is told again inside, from this run's real route
    return [true, '🕳️ Into the delve! (−' . $cost . ' energy)'];
}

/** Next room: a creature, a trap, or treasure; the last room has a guardian before the chest. */
function delve_next(array $u, array &$exp): void
{
    if ($exp['encounter'] || (int)$exp['depth'] >= DELVE_ROOMS) return;
    $lantern = tool_tier((int)$u['id'], 'lantern');   // v0.7.30: a lantern lights the way (rooms free, traps easier)
    if (!$lantern && !rw_on() && !spend_energy((int)$u['id'], 1, 'landmark')) {
        exp_log($exp, '😮‍💨 You’re too tired to go on. Rest, or climb back out.');
        return;
    }
    $exp['depth'] = (int)$exp['depth'] + 1;
    $exp['step'] = (int)$exp['depth'];
    $room = (int)$exp['depth'];
    $lm = landmark_at((int)$exp['from_id']);
    $land = (string)($lm['landscape'] ?? 'forest');
    $lvl = (int)($lm['level'] ?? 5) + $room - 1;
    $exp['level'] = $lvl;
    $roll = random_int(1, 100);
    $kind = ($room === DELVE_ROOMS || $roll <= 45) ? 'creature' : ($roll <= 70 ? 'problem' : 'find');
    $rl = delve_room_line($kind, $land, (int)($exp['id'] ?? 0) . '|' . (int)$exp['from_id'] . '|' . $room);   // v1.9.5: a line of text for the room, the same every time
    exp_log($exp, '🚪 Room ' . $room . ' of ' . DELVE_ROOMS . ' (danger level ' . $lvl . ').' . ($rl !== '' ? ' ' . $rl : ''));
    if ($lantern && ($wear = tool_use((int)$u['id'], 'lantern'))) exp_log($exp, $wear);   // v0.7.86: a lit room wears the lantern (Glowcap: never)
    if ($room === DELVE_ROOMS || $roll <= 45) {
        $c = pick_creature($land, $lvl + ($room === DELVE_ROOMS ? 2 : 0), false, false, 0, scene_region_code(['region_id' => $lm['region_id'] ?? 0]));
        if ($c) {
            $exp['encounter'] = json_encode(['type' => 'creature', 'id' => (int)$c['id'], 'lv' => !empty($c['_scaled']) ? (int)$c['level'] : 0, 'sp' => (int)($c['_pct'] ?? 100), 'hpp' => (int)($c['_hpp'] ?? 100), 'hp' => (int)$c['hp'], 'max' => (int)$c['hp'], 'bark' => 0, 'poison' => 0, 'used' => false]);
            exp_log($exp, ($room === DELVE_ROOMS ? '🛡️ The chest is guarded by ' : '⚔️ ') . (preg_match('/^[AEIOU]/i', $c['name']) ? 'an ' : 'a ') . $c['name'] . '!');
            return;
        }
    }
    if ($roll <= 70 && ($p = pick_problem($land))) {
        $exp['encounter'] = json_encode(['type' => 'problem', 'id' => (int)$p['id'], 'dc_bonus' => 1 + intdiv($room, 2) - [0, 0, 2, 3][min(3, $lantern)]]);
        exp_log($exp, '🪤 ' . $p['text']);
        return;
    }
    exp_log($exp, give_find($u, exp_scene($exp)));
    exp_log($exp, give_find($u, exp_scene($exp)));
}

/** The chest at the bottom (once the last room is clear). */
function delve_chest(array $u, array &$exp): void
{
    if ($exp['encounter'] || (int)$exp['depth'] < ((int)($exp['steps_total'] ?? 0) ?: DELVE_ROOMS) || !empty($exp['_opened'])) return;   // v2.3.1: steps_total = the stages of a v2 delve (DELVE_ROOMS for the old ones)
    $uid = (int)$u['id'];
    $lm = landmark_at((int)$exp['from_id']);
    $lvl = (int)($lm['level'] ?? 5);
    $coins = random_int(20 + 5 * $lvl, 40 + 10 * $lvl);
    if (($cl = delve_room_line('chest', (string)($lm['landscape'] ?? 'forest'), (int)($exp['id'] ?? 0) . '|' . (int)$exp['from_id'])) !== '') exp_log($exp, '🗝️ ' . $cl);
    give_petals((int)$uid, (int)$coins);
    exp_log($exp, '💰 The chest creaks open: ' . money($coins) . '!');
    $extra = (landmark_rebuilt_by($lm, $uid) ? 1 : 0) + (tool_tier($uid, 'lantern') >= 3 ? 1 : 0);   // a delve made safe for you, and a Glowcap Lantern, find more (v0.7.88)
    $loot = [];   // v1.4.6: what the chest gave, for the opening animation (assets/chest.js)
    for ($i = 0; $i < 2 + $extra; $i++) {
        $rare = random_int(1, 100) <= 30 + $lvl;
        $it = q_one("SELECT i.id, i.name FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1 AND g.rarity = ? ORDER BY " . sql_random() . ' LIMIT 1', [$rare ? 'rare' : 'uncommon']);
        if ($it) { give_item($uid, (int)$it['id'], 1); exp_log($exp, '🎁 ' . $it['name']); $loot[(int)$it['id']] = [(int)$it['id'], ($loot[(int)$it['id']][1] ?? 0) + 1, $rare ? 'rare' : 'uncommon']; }
    }
    if (random_int(1, 100) <= 15 && $lm) {
        $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$lm['region_id']]);
        $gid = $code ? item_id_by_slug(guide_item_slug($code)) : 0;
        if ($gid) { give_item($uid, $gid, 1); exp_log($exp, '📗 Tucked under the gold: a Gardening Guide!'); $loot[$gid] = [$gid, ($loot[$gid][1] ?? 0) + 1, 'rare']; }
    }
    if (!empty($exp['_dv2']) && $lm) {   // 2.9.89: the delve-only keepsake of a redo delve: always on the first clear, then a chance (includes/delve_loot.php)
        require_once __DIR__ . '/delve_loot.php';
        $first = !q_one('SELECT id FROM landmark_clears WHERE user_id = ? AND landmark_id = ?', [$uid, (int)$lm['id']]);
        if ($dl = dv_loot_give($uid, dv2_slug($lm), $first ? 100 : dv_loot_pct())) { exp_log($exp, '🏺 Only found here: ' . $dl['name'] . '!'); $loot[(int)$dl['id']] = [(int)$dl['id'], 1, 'rare']; }
    }
    add_xp($uid, 10 + 2 * $lvl);
    exp_log($exp, '⭐ Delve cleared! +' . (10 + 2 * $lvl) . ' XP');
    require_once __DIR__ . '/chest.php';
    chest_note($coins, 10 + 2 * $lvl, array_values($loot));   // v1.4.6
    landmark_record_clear($uid, (int)$lm['id']);
    $exp['status'] = 'done';
    exp_log($exp, '🪜 You climb back out into the daylight.');
}

function delve_leave(array $u, array &$exp): void
{
    if ($exp['encounter']) return;
    $exp['status'] = 'done';
    exp_log($exp, '🪜 You climb back out with what you found.');
}

// ---------------- Lairs ----------------

/** The legendary creature living in a lair: its own boss (made by ensure_lair_bosses), else the landscape's boss. */
function lair_boss(array $lm): ?array
{
    $slug = (string)($lm['loc_slug'] ?? q_val('SELECT slug FROM locations WHERE id = ?', [$lm['location_id']]));
    $own = q_one('SELECT * FROM creatures WHERE slug = ?', ['boss-' . $slug]);
    if ($own) return $own;
    $land = (string)($lm['landscape'] ?? q_val('SELECT landscape FROM locations WHERE id = ?', [$lm['location_id']]));
    $bosses = q("SELECT * FROM creatures WHERE size = 'boss' AND active = 1 ORDER BY level")->fetchAll();
    foreach ($bosses as $b) {
        if (in_array($land, array_map('trim', explode(',', (string)$b['landscapes'])), true)) return $b;
    }
    return $bosses ? $bosses[crc32((string)$lm['name']) % count($bosses)] : null;
}

function lair_start(array $u, int $lmId): array
{
    $lm = at_landmark($u, $lmId);
    if (!$lm || $lm['kind'] !== 'lair') return [false, 'You need to be at the lair.'];
    $boss = lair_boss($lm);
    if (!$boss) return [false, 'The lair is empty. Strange…'];
    $uid = (int)$u['id'];
    require_once __DIR__ . '/trek_data.php';
    if (trek_inside($uid)) return [false, 'You’re on a trek. Leave the trek first.'];   // v1.8.0
    if (landmark_done_today($uid, $lmId, 'lair')) return [false, 'The ' . $boss['name'] . ' won’t come out again today.'];
    if (!landmark_once($uid, $lmId, 'lair')) return [false, 'The ' . $boss['name'] . ' won’t come out again today.'];   // the claim is the real once-a-day check (two tabs at once)
    $cost = rw_on() ? game_action_energy('lair', game_here_code($uid)) : 2;
    if (!spend_energy($uid, $cost, 'lair')) {
        q('DELETE FROM landmark_uses WHERE user_id = ? AND landmark_id = ? AND action = ? AND day = ?', [$uid, $lmId, 'lair', landmark_day()]);
        return [false, 'You need ' . $cost . ' energy to face the ' . $boss['name'] . '.'];
    }
    $gc = gnome_combat($u, true);
    $map = dm_on() && dm_pref() === 'map';   // v2.0.6: with the map the boss waits at the far end of the lair; with the list it rises at once, as it always did
    $expId = db_insert('expeditions', [
        'user_id' => $uid, 'from_id' => $lm['location_id'], 'to_id' => $lm['location_id'], 'route_id' => 0, 'kind' => 'lair', 'depth' => $map ? 0 : 1,
        'steps_total' => 1, 'step' => $map ? 0 : 1, 'hp' => hp_start($u, (int)$gc['max_hp']), 'max_hp' => $gc['max_hp'], 'level' => (int)$boss['level'], 'scaled' => 0,
        'encounter' => $map ? null : json_encode(lair_boss_encounter($boss)),
        'log' => json_encode([$map ? '🐉 You step into ' . $lm['name'] . '. The ' . $boss['name'] . ' waits somewhere deeper in the dark.' : '🐉 You step into ' . $lm['name'] . '. The ' . $boss['name'] . ' rises to meet you!']), 'started_at' => now(), 'arrive_at' => now(),
    ]);
    if ($map) dm_scene_make($uid, $expId, $lm, 'lair');
    return [true, ($map ? '🐉 You step into the lair.' : '🐉 The fight is on!') . ' (−' . $cost . ' energy)'];
}

/** The fight state of a boss at the start of its fight. */
function lair_boss_encounter(array $boss): array
{
    return ['type' => 'creature', 'id' => (int)$boss['id'], 'hp' => (int)$boss['hp'], 'max' => (int)$boss['hp'], 'bark' => 0, 'poison' => 0, 'used' => false];
}

/** v2.0.6: the boss rises (you reached its tile on the map, or chose to face it now). From here it is the old lair fight. */
function lair_engage(array &$exp): void
{
    if ($exp['encounter'] || ($exp['kind'] ?? '') !== 'lair') return;
    $lm = landmark_at((int)$exp['from_id']);
    $boss = $lm ? lair_boss($lm) : null;
    if (!$boss) { $exp['status'] = 'done'; exp_log($exp, '🐉 The lair is empty. Strange…'); return; }
    $exp['encounter'] = json_encode(lair_boss_encounter($boss));
    $exp['depth'] = 1;
    $exp['step'] = 1;
    exp_log($exp, '🐉 The ' . $boss['name'] . ' rises to meet you!');
}

/** v2.0.6: slip out of a lair before the boss has risen (the day’s try is spent, as it is when you run). */
function lair_leave(array &$exp): void
{
    if ($exp['encounter'] || ($exp['kind'] ?? '') !== 'lair') return;
    $exp['status'] = 'done';
    exp_log($exp, '🏃 You slip back out of the lair before anything stirs.');
}

/** After the boss falls: the lair's reward (more the first time). */
function lair_victory(array $u, array &$exp): void
{
    $uid = (int)$u['id'];
    $lm = landmark_at((int)$exp['from_id']);
    if (!$lm) { $exp['status'] = 'done'; return; }
    $first = landmark_record_clear($uid, (int)$lm['id']);
    $lvl = (int)$exp['level'];
    $coins = ($first ? (rw_on() ? 20 : 40) : (rw_on() ? 8 : 15)) * $lvl;
    q('UPDATE users SET coins = coins + ?' . ($first ? ', ribbons = ribbons + 1' : '') . ' WHERE id = ?', [$coins, $uid]);
    exp_log($exp, '💰 The lair’s hoard: ' . money($coins) . '.');
    if ($first) exp_log($exp, '🎗️ First victory here! A ribbon for your hat, and the tale goes in your Almanac.');
    require_once __DIR__ . '/jobs.php';
    if (random_int(1, 100) <= ($first ? 100 : 25)) {
        [$sid] = resolve_job_reward('@treasure-seed:1', 'lair|' . $uid . '|' . $lm['id'] . '|' . landmark_day());
        if ($sid) { give_item($uid, (int)$sid, 1); exp_log($exp, '🌟 Among the bones: ' . q_val('SELECT name FROM items WHERE id = ?', [$sid]) . '!'); }
    }
    $exp['status'] = 'done';
    if (function_exists('trail_sight_quest_event') || is_file(__DIR__ . '/trail_sights.php')) {   // v2.6.68: a Trail Sights quest line may ask for a lair won (@boss)
        require_once __DIR__ . '/trail_sights.php';
        foreach (trail_sight_quest_event($u, 'boss', (string)($lm['slug'] ?? slugify((string)($lm['name'] ?? '')))) as $ql) exp_log($exp, $ql);
    }
}

/**
 * v2.5.71: keep a permanent record of a delve or lair run when it ends (cleared / ko / left). Call BEFORE the walk_scene row is dropped, once per
 * expedition (UNIQUE exp_id makes a second call a no-op). Never throws: a missing table or odd row must not break ending a run.
 */
function landmark_run_record(array $exp): void
{
    try {
        $kind = (string)($exp['kind'] ?? '');
        if (!in_array($kind, ['delve', 'lair'], true) || ($exp['status'] ?? 'active') === 'active') return;
        $lm = landmark_at((int)$exp['from_id']);
        if (!$lm) return;
        $uid = (int)$exp['user_id'];
        $started = (string)($exp['started_at'] ?? now());
        $outcome = (string)$exp['status'] === 'ko' ? 'ko' : (q_val('SELECT 1 FROM landmark_clears WHERE user_id = ? AND landmark_id = ? AND last_at >= ?', [$uid, (int)$lm['id'], $started]) ? 'cleared' : 'left');
        $route = null; $picks = null;
        if (dm_table_ok() && ($row = q_one('SELECT state FROM walk_scene WHERE exp_id = ? AND user_id = ?', [(int)$exp['id'], $uid]))) {
            $st = json_decode((string)$row['state'], true);
            if (is_array($st) && ($st['v'] ?? 0) === 2) { $route = substr((string)($st['rs'] ?? ''), 0, 40); $picks = json_encode($st['pk'] ?? []); }
        }
        if (q_val('SELECT 1 FROM landmark_runs WHERE exp_id = ?', [(int)$exp['id']])) return;
        db_insert('landmark_runs', ['user_id' => $uid, 'landmark_id' => (int)$lm['id'], 'exp_id' => (int)$exp['id'], 'kind' => $kind, 'outcome' => $outcome,
            'level' => (int)$exp['level'], 'depth' => (int)($exp['depth'] ?? 0), 'stages' => (int)$exp['steps_total'], 'route' => $route, 'picks' => $picks,
            'started_at' => $started, 'ended_at' => now()]);
    } catch (Throwable $e) { error_log('landmark_run_record: ' . $e->getMessage()); }
}

/**
 * v2.6.05: your own past runs into a delve or lair (the `landmark_runs` rows), newest first, in a fold: how each ended, how deep and when.
 * Empty string when you have never been in.
 */
function landmark_runs_html(int $uid, int $lmId, int $limit = 6): string
{
    try {
        $n = (int)q_val('SELECT COUNT(*) FROM landmark_runs WHERE user_id = ? AND landmark_id = ?', [$uid, $lmId]);
        if ($n < 1) return '';
        $rows = q('SELECT kind, outcome, level, depth, stages, ended_at FROM landmark_runs WHERE user_id = ? AND landmark_id = ? ORDER BY id DESC LIMIT ' . (int)$limit, [$uid, $lmId])->fetchAll();
    } catch (Throwable $e) { return ''; }
    $how = ['cleared' => ['🏆', 'Cleared'], 'ko' => ['💫', 'Knocked out'], 'left' => ['🚪', 'Left early']];
    $li = '';
    foreach ($rows as $r) {
        [$ico, $word] = $how[(string)$r['outcome']] ?? ['•', ucfirst((string)$r['outcome'])];
        $deep = $r['kind'] === 'delve' && (int)$r['stages'] > 0 ? ' · stage ' . min((int)$r['stages'], (int)$r['depth'] + ((string)$r['outcome'] === 'cleared' ? 0 : 1)) . ' of ' . (int)$r['stages'] : '';
        $li .= '<li>' . $ico . ' <b>' . e($word) . '</b>' . $deep . ' · level ' . (int)$r['level'] . ' <small class="muted">' . e(date('j M', ts((string)$r['ended_at']))) . '</small></li>';
    }
    return '<details class="lmruns"><summary>📖 Your runs (' . $n . ')</summary><ul>' . $li . '</ul></details>';
}

/** Count a delve or lair clear. Returns true the first time. */
function landmark_record_clear(int $uid, int $lmId): bool
{
    $had = q_one('SELECT id FROM landmark_clears WHERE user_id = ? AND landmark_id = ?', [$uid, $lmId]);
    if ($had) {
        q('UPDATE landmark_clears SET clears = clears + 1, last_at = ? WHERE id = ?', [now(), $had['id']]);
        return false;
    }
    db_insert('landmark_clears', ['user_id' => $uid, 'landmark_id' => $lmId, 'clears' => 1, 'first_at' => now(), 'last_at' => now()]);
    return true;
}

/**
 * 3.0.01 (Almanac review): what a lair guardian's creature row and Almanac page say about it. A lair's own keeper line is the 6th column of its row in
 * data/landmarks.txt; a lair without one gets "The legendary keeper of (the) <lair>." and the lair's line. The map label "Boss lair." that starts every
 * lair description stays on the landmark (almanac_pages.php finds lair pages by it) and never goes into the keeper's text.
 */
function lair_keeper_text(string $lair, string $lairDesc): string
{
    static $own = null;
    if ($own === null) {
        $own = [];
        require_once __DIR__ . '/catalog.php';
        foreach (catalog_lines('landmarks.txt') as $r) if (($r[2] ?? '') === 'lair' && ($r[5] ?? '') !== '') $own[$r[3]] = $r[5];
    }
    if (isset($own[$lair])) return $own[$lair];
    $rest = trim((string)preg_replace('/^Boss lair\.\s*/', '', trim($lairDesc)));
    return 'The legendary keeper of ' . (preg_match('/^\S+ of the /i', $lair) ? 'the ' : '') . $lair . '.' . ($rest !== '' ? ' ' . $rest : '');
}

/**
 * 3.0.04 (claude/proposal-lair-drops.md, Josh 2026-12-16): a lair's own keeper drops are the 7th column of its row in data/landmarks.txt
 * (Item name:chance%, the format of data/creatures_v2_lairs.txt). '' = none: the keeper copies its landscape boss's drops, as it always did.
 */
function lair_keeper_drops(string $lair): string
{
    static $own = null;
    if ($own === null) {
        $own = [];
        require_once __DIR__ . '/catalog.php';
        foreach (catalog_lines('landmarks.txt') as $r) if (($r[2] ?? '') === 'lair' && ($r[6] ?? '') !== '') $own[$r[3]] = $r[6];
    }
    return $own[$lair] ?? '';
}

/** Gives a creature the drops of a data string (replacing any it has). Item names that are no item are skipped. */
function lair_set_drops(int $cid, string $drops): void
{
    require_once __DIR__ . '/adventure_data.php';
    q('DELETE FROM creature_drops WHERE creature_id = ?', [$cid]);
    foreach (pfc_parse_drops($drops) as $e) {
        if ($e['special'] !== '') { db_insert('creature_drops', ['creature_id' => $cid, 'special' => $e['special'], 'chance' => $e['chance']]); continue; }
        $iid = pfc_item_for_drop($e['name']);
        if ($iid) db_insert('creature_drops', ['creature_id' => $cid, 'item_id' => $iid, 'chance' => $e['chance']]);
    }
}

/**
 * 3.0.04: a lair's own table can name an item made later in a fresh install (Newt Tail comes with the Treks, after ensure_lair_bosses()). Called after the
 * Treks are imported (seed.php) and by lair_drops_3004(): a keeper whose table has fewer rows than its data string, and only items of that string, gets the
 * table again. A full table, or one with other items, is never touched.
 */
function lair_drops_fill(): void
{
    require_once __DIR__ . '/adventure_data.php';
    foreach (q("SELECT lm.name AS lair, l.slug FROM landmarks lm JOIN locations l ON l.id = lm.location_id WHERE lm.kind = 'lair'")->fetchAll() as $r) {
        $own = lair_keeper_drops((string)$r['lair']);
        $cid = (int)q_val('SELECT id FROM creatures WHERE slug = ?', ['boss-' . $r['slug']]);
        if ($own === '' || !$cid) continue;
        $parsed = pfc_parse_drops($own);
        if ((int)q_val('SELECT COUNT(*) FROM creature_drops WHERE creature_id = ?', [$cid]) >= count($parsed)) continue;
        $names = array_column($parsed, 'name');
        $ok = true;
        foreach (q('SELECT i.name FROM creature_drops d JOIN items i ON i.id = d.item_id WHERE d.creature_id = ?', [$cid])->fetchAll(PDO::FETCH_COLUMN) as $n) if (!in_array($n, $names, true)) $ok = false;
        if ($ok) { lair_set_drops($cid, $own); creature_page_drops('boss-' . $r['slug']); }
    }
}

/** The tables the six keepers of lair_drops_3004() were given by the copy rule (item name => chance), which that boot step replaces where they are still exactly these. */
const LAIR_DROPS_OLD_3004 = [
    'Smokecap Caldera' => ['Snowy Plume' => 60, 'Frost Crystal' => 40, 'Reindeer Lichen' => 25, 'Icicle Chime' => 3],
    "Condor's Crag" => ['Snowy Plume' => 60, 'Frost Crystal' => 40, 'Reindeer Lichen' => 25, 'Icicle Chime' => 3],
    'Forge of the Cinder Wyrm' => ['Snowy Plume' => 60, 'Frost Crystal' => 40, 'Reindeer Lichen' => 25, 'Icicle Chime' => 3],
    'Lair of the Grey Wolf King' => ['Snowy Plume' => 60, 'Frost Crystal' => 40, 'Reindeer Lichen' => 25, 'Icicle Chime' => 3],
    'Lair of the Hurricane Crab' => ['Turtle Scute' => 60, 'Mossy Shell' => 40, 'Golden Carp' => 3],
    'Barrow of the Frost Toad' => ['Regent Plume' => 55, 'Cottongrass' => 40, 'Reindeer Lichen' => 22, 'Frost Crystal' => 14, 'Aurora Ribbon' => 3],
];

/**
 * 3.0.04 boot step (marker lair_drops_3004), for a world whose six keepers were made by the copy rule: a keeper whose drop rows are still exactly the
 * copied table (LAIR_DROPS_OLD_3004: same items and chances, nothing else) gets the lair's own table from data/landmarks.txt, and its Almanac
 * "Can drop" line is rewritten (creature_page_drops -> creature_drops_line). An edited table is left alone. Smokecap's keeper is renamed (creature,
 * its page title, the "Keeper:" line of the lair's page), only where it still has the old name. Safe to repeat.
 */
function lair_drops_3004(): void
{
    require_once __DIR__ . '/adventure_data.php';
    lair_drops_fill();
    $rows = q("SELECT lm.name AS lair, l.slug FROM landmarks lm JOIN locations l ON l.id = lm.location_id WHERE lm.kind = 'lair'")->fetchAll();
    foreach ($rows as $r) {
        $lair = (string)$r['lair']; $slug = 'boss-' . $r['slug'];
        $cid = (int)q_val('SELECT id FROM creatures WHERE slug = ?', [$slug]);
        if (!$cid) continue;
        $new = lair_keeper_drops($lair);
        if ($new !== '' && isset(LAIR_DROPS_OLD_3004[$lair])) {
            $have = [];
            foreach (q('SELECT d.chance, d.special, i.name FROM creature_drops d LEFT JOIN items i ON i.id = d.item_id WHERE d.creature_id = ?', [$cid])->fetchAll() as $d) {
                $have[(string)($d['special'] ?? '') !== '' ? '*' . $d['special'] : (string)$d['name']] = (int)$d['chance'];
            }
            $want = LAIR_DROPS_OLD_3004[$lair];
            ksort($have); ksort($want);
            if ($have === $want) { lair_set_drops($cid, $new); creature_page_drops($slug); }
        }
        $to = LAIR_KEEPER_NAMES[$lair] ?? '';
        $old = 'Guardian of ' . $lair;
        if ($to !== '' && (string)q_val('SELECT name FROM creatures WHERE id = ?', [$cid]) === $old) {
            q('UPDATE creatures SET name = ? WHERE id = ?', [$to, $cid]);
            q('UPDATE encyclopedia_entries SET title = ? WHERE unlock_key = ? AND title = ?', [$to, 'creature:' . $slug, $old]);
            foreach (q('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['landmark:' . $r['slug']])->fetchAll() as $row) {
                $n = str_replace('[b]Keeper:[/b] ' . $old . ',', '[b]Keeper:[/b] ' . $to . ',', (string)$row['body']);
                if ($n !== (string)$row['body']) q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$n, $row['id']]);
            }
        }
    }
}

/**
 * Give every lair its own legendary creature, named after the lair ("Den of the Great White Owl" → Great White Owl),
 * built like the landscape's boss but at the lair's level, with the same drops. Kept out of the wild (active = 0).
 */
function ensure_lair_bosses(): void
{
    $templates = q("SELECT * FROM creatures WHERE size = 'boss' AND active = 1 AND slug NOT LIKE 'boss-%' ORDER BY level")->fetchAll();
    if (!$templates) return;
    foreach (q("SELECT lm.*, l.slug AS loc_slug, l.landscape FROM landmarks lm JOIN locations l ON l.id = lm.location_id WHERE lm.kind = 'lair'")->fetchAll() as $lm) {
        $slug = 'boss-' . $lm['loc_slug'];
        if (q_val('SELECT 1 FROM creatures WHERE slug = ?', [$slug])) continue;
        $tpl = null;
        foreach ($templates as $t) if (in_array($lm['landscape'], array_map('trim', explode(',', (string)$t['landscapes'])), true)) { $tpl = $t; break; }
        $tpl ??= $templates[crc32((string)$lm['name']) % count($templates)];
        $level = max(8, (int)q_val("SELECT level FROM routes WHERE kind = 'side' AND b_id = ? LIMIT 1", [$lm['location_id']]) ?: (int)$tpl['level']);
        $name = LAIR_KEEPER_NAMES[(string)$lm['name']] ?? (preg_match('/\bof the (.+)$/i', (string)$lm['name'], $m) ? ucwords($m[1]) : 'Guardian of ' . $lm['name']);
        $text = lair_keeper_text((string)$lm['name'], (string)$lm['description']);
        $cid = db_insert('creatures', [
            'slug' => $slug, 'name' => mb_substr($name, 0, 80), 'size' => 'boss', 'landscapes' => (string)$lm['landscape'], 'level' => $level,
            'hp' => (int)round((5 + $level * 3) * 2.4), 'attack' => 3 + intdiv($level, 3), 'defense' => 12 + intdiv($level, 3),
            'dmg_die' => 10, 'dmg_bonus' => intdiv($level, 4), 'xp' => (int)round($level * 6 * 2.4),
            'description' => $text, 'active' => 0,
        ]);
        $lairReg = (int)($lm['region_id'] ?? 0) ? (string)q_val('SELECT code FROM regions WHERE id = ?', [(int)$lm['region_id']]) : '';
        $own = lair_keeper_drops((string)$lm['name']);   // 3.0.04: the lair's own table, else the copy below
        if ($own !== '') lair_set_drops((int)$cid, $own);
        else foreach (q('SELECT * FROM creature_drops WHERE creature_id = ?', [$tpl['id']])->fetchAll() as $d) {
            // 2.7.06: a drop gated to other regions stays with the template (it used to be copied and rolled in the wrong region); the guardian is its own level, so the level gate goes too
            if ($lairReg !== '' && (string)($d['reg'] ?? '') !== '' && !in_array($lairReg, explode('/', (string)$d['reg']), true)) continue;
            if ($lairReg === '' && (string)($d['reg'] ?? '') !== '') continue;
            $d['lvmin'] = null; $d['lvmax'] = null;
            unset($d['id']);
            $d['creature_id'] = $cid;
            db_insert('creature_drops', $d);
        }
        if (!q_val('SELECT 1 FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:' . $slug])) {
            require_once __DIR__ . '/adventure_data.php';
            $can = creature_drops_line((int)$cid);   // 3.0.01: the drops copied above (the page used to list none)
            db_insert('encyclopedia_entries', ['chapter' => 'Creatures', 'category' => 'Legendary Creatures', 'title' => $name,
                'body' => $text . "\n\n[b]Found in:[/b] its lair only · [b]Level:[/b] " . $level . ($can !== '' ? "\n" . $can : ''),
                'unlock_key' => 'creature:' . $slug, 'hint' => 'Face it in its lair.', 'sort_order' => $level]);
        }
    }
}

// ---------------- v2.0.86: the scene picture of a unique location ----------------

/** File slug of a landmark's scene art: kind + slugified name, apostrophes dropped, no doubled kind ("lair-of-the-grey-wolf-king" stays "lair-of-the-grey-wolf-king"). */
function landmark_scene_slug(string $kind, string $name): string
{
    $slug = slugify(str_replace(["'", '’'], '', $name));
    return str_starts_with($slug, $kind . '-') ? $slug : $kind . '-' . $slug;
}

/** assets/img/wonders/{kind}-{slug}.png (480x270 pixel scene) for this landmark as <img>, or '' when none is drawn (the panel then looks as it always did). */
function landmark_scene(array $lm, bool $ruined = false, string $state = ''): string
{
    $kind = (string)($lm['kind'] ?? '');
    if (!in_array($kind, ['haven', 'wonder', 'delve', 'lair'], true)) return '';
    $file = landmark_scene_slug($kind, (string)$lm['name']) . '.png';
    if ($state === 'work' && !$ruined) {   // 2.8.101 stop art states: a haven under repair: assets/img/wonders/work/<same name>, else the live picture half greyed
        if (($w = art_path('assets/img/wonders/work/' . $file)) !== '') return '<img class="lmscene pix" src="' . e(url($w)) . '" width="480" height="270" alt="' . e((string)$lm['name']) . '" loading="lazy" decoding="async">';
        if (($w = art_path('assets/img/wonders/' . $file)) !== '') return '<img class="lmscene pix lmscene-work" src="' . e(url($w)) . '" width="480" height="270" alt="' . e((string)$lm['name']) . '" loading="lazy" decoding="async">';
    }
    $drawn = false;   // 2.7.00: a ruined place with its own ruin picture (assets/img/wonders/ruin/<same name>) shows that instead of the greyed live picture
    $rel = $ruined ? art_path('assets/img/wonders/ruin/' . $file) : '';
    if ($rel !== '') $drawn = true; else $rel = art_path('assets/img/wonders/' . $file);
    if ($rel === '') {   // 2.8.73: no scene of its own yet: the felt route card of its kind (assets/img/town/route-<kind>.png, 144x108) stands in
        $card = art_path('assets/img/town/route-' . $kind . '.png');
        return $card === '' ? '' : '<img class="lmscene-card pix" src="' . e(url($card)) . '" width="144" height="108" alt="' . e((string)$lm['name']) . '" loading="lazy" decoding="async">';
    }
    return '<img class="lmscene pix' . ($ruined && !$drawn ? ' lmscene-ruin' : '') . '" src="' . e(url($rel)) . '" width="480" height="270" alt="' . e((string)$lm['name']) . '" loading="lazy" decoding="async">';
}

// ---------------- The panel on the World page ----------------

function landmark_panel(array $u, array $node, string $back = ''): string   // $back = 'here.php' when the Here picture shows it in a popover: its forms come back there
{
    $lm = landmark_at((int)$node['id']);
    if (!$lm) return '';
    $uid = (int)$u['id'];
    require_once __DIR__ . '/journey.php';
    if ($jc = journey_lock($uid, 'place', (string)$node['slug'])) return journey_lock_note($jc, (string)$lm['name']);   // v0.7.66
    $id = (int)$lm['id'];
    require_once __DIR__ . '/jigsaw.php';   // v2.0.87: the first visit puts this place's picture in the gnome's puzzle room
    $newJig = jigsaw_unlock_place($uid, $lm);
    $form = fn(string $do, string $label, string $extra = '', bool $disabled = false, string $cls = 'btn act', string $fcls = 'inline') => '<form method="post" action="' . e(url('landmark.php')) . '" class="' . $fcls . '">'
        . csrf_field() . '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="lm" value="' . $id . '">' . ($back !== '' ? '<input type="hidden" name="back" value="' . e($back) . '">' : '') . $extra
        . '<button class="' . $cls . '"' . ($disabled ? ' disabled' : '') . '>' . $label . '</button></form> ';
    $cleared = (int)q_val('SELECT clears FROM landmark_clears WHERE user_id = ? AND landmark_id = ?', [$uid, $id]);
    $h = '<div class="box lmpanel lm-' . e($lm['kind']) . '">'
        . (function () use ($lm, $uid): string {   // v2.0.86; 2.8.101 stop art states: a haven with a repair stage done shows its under-repair picture
            $ruinedNow = in_array($lm['kind'], ['haven', 'wonder', 'delve'], true) && !landmark_rebuilt_by($lm, $uid) && !empty($lm['ruined']);
            if ($ruinedNow && $lm['kind'] === 'haven' && setting('stop_art_states_open') === '1') { require_once __DIR__ . '/stop_art.php'; if (stop_art_on() && stop_art_haven_state($uid, (int)$lm['location_id']) === 'work') return landmark_scene($lm, false, 'work'); }
            return landmark_scene($lm, $ruinedNow);
        })()
        . ($newJig !== null && jigsaw_open() ? '<p class="lmjig">🧩 New jigsaw! <b>' . e($newJig) . '</b> is in your <a href="' . e(url('jigsaw.php')) . '">puzzle room</a>.</p>' : '');
    if (in_array($lm['kind'], ['haven', 'wonder', 'delve'], true)) {
        require_once __DIR__ . '/rebuild.php';
        if (landmark_rebuilt_by($lm, $uid)) {   // v0.7.88: you made it safe: the plaque and your own extras
            if (!rw_on()) $h .= '<p class="restored">' . e(restored_line($lm)) . ' ' . ['haven' => 'Its fire is warmer and its pantry fuller.', 'wonder' => 'It gives up its secrets a little more easily.', 'delve' => 'Its chest holds more.'][$lm['kind']] . '</p>';
        } elseif (!empty($lm['ruined'])) {   // v0.7.88: ruins are per gnome: closed for you until you make it safe
            if ($note = landmark_safe_note($lm)) $h .= '<p class="help">' . e($note) . '</p>';
            if ($mine = q_one('SELECT id, stage, plan, prog, prog_day FROM landmark_repairs WHERE user_id = ? AND landmark_id = ? AND done_at IS NULL AND dropped_at IS NULL', [$uid, $id])) {   // v0.7.77 your own repair here
                $h .= '<p class="ruin">🏚️ This place has fallen into ruin. You’re making it safe for yourself:</p>'
                    . repair_box($u, $mine + ['landmark_id' => $id, 'name' => $lm['name'], 'region_id' => $lm['region_id']], 'world.php');
            } else {   // v0.7.77 repairs replace the monthly rebuild job
                $h .= '<p class="ruin">🏚️ This place has fallen into ruin. Clear your path in and shore it up to use it: four stages' . (build_plan_of($lm) ? ' of hauling, gathering, cooking and hard work.' : ' of building materials, meals and fine finds.') . '</p>';
                if (($why = repair_can_start($u, $lm)) === null) {
                    $h .= $form('repair_start', '🔨 Take on the repair') . '<p class="help">Each stage pays ' . repair_pay_text($lm) . '.</p>';
                } else {
                    $h .= '<p class="help">' . e($why) . '</p>';
                }
            }
        }
        if (landmark_in_ruins($lm, $uid)) {   // v0.7.87 / v0.7.88: closed for this gnome until they make it safe
            return $h . '<p class="help">🚧 You can’t rest, explore or search here until you’ve made it safe.</p></div>';
        }
    }
    $eUp = fn(string $what, int $old): int => rw_on() ? game_energy_cost($u, game_action_energy($what, game_here_code($uid))) : $old;
    switch ($lm['kind']) {
        case 'haven':
            $h .= '<h3>🏕️ A haven: safe and warm</h3><p class="help">Paths next to a haven are always gentle.</p>'
                . $form('rest', '🔥 Rest by the fire <span class="cost">+' . (rw_on() ? hp_pct('hp_rest_percent', 50) . '% ❤️' : (landmark_rebuilt_by($lm, $uid) ? 6 : 4) . '⚡') . '</span>', '', landmark_done_today($uid, $id, 'rest'))
                . $form('stay', '🛏️ Stay the night <span class="cost">' . money(20) . '</span>', '', landmark_done_today($uid, $id, 'stay'))
                . '<p class="help">Staying the night: +3 ' . e(GNOME_STATS[haven_stat($lm)][0]) . ' ' . (rw_on() ? 'until you sleep again. It is a full night, so a full bar and a new morning' : 'for 2 hours and a little energy. Each once a day') . '.</p>'
                . '<h4>🧺 Today’s pantry</h4>';
            require_once __DIR__ . '/shop_tiles.php';   // v2.0.17: the same picture tiles + sheet as the shops
            $h .= '<div class="shopwrap"><div class="itmwrap"><div class="itms">';
            require_once __DIR__ . '/items_ever.php';
            $leafOn = known_stalls_on($uid);   // 2.9.89 Known at the Stalls: a haven's pantry is a stall too
            foreach (haven_pantry($lm, $uid) as [$it, $price]) {
                $row = q_one('SELECT * FROM items WHERE id = ?', [(int)$it['id']]) ?: $it;
                $done = landmark_done_today($uid, $id, 'buy' . (int)$it['id']);
                $h .= shop_tile(['id' => (int)$it['id'], 'item' => $row, 'price' => $price, 'max' => 1, 'dim' => $done, 'offNote' => $done ? 'Back tomorrow' : '', 'badge' => $done ? '✔' : '', 'badgeTitle' => 'Bought today',
                    'newLeaf' => $leafOn && known_stalls_leaf($uid, (int)$it['id'], true),
                    'info' => $done ? '<p class="help">Bought today. Back tomorrow.</p>'
                        : shop_oneform(url('landmark.php'), ['do' => 'buy', 'lm' => $id, 'item_id' => (int)$it['id']] + ($back !== '' ? ['back' => $back] : []), money($price), 'Buy')]);
            }
            $h .= '</div></div></div><p class="help">One of each a day. Changes daily.</p>';
            break;
        case 'wonder':
            $done = landmark_done_today($uid, $id, 'wonder');
            [, $mood] = wonder_mood($lm);   // v1.9.4: its own intro and today's mood
            if (rw_on()) $h .= '<p class="wonderintro">' . (landmark_rebuilt_by($lm, $uid) ? 'It stands again, and it still has a secret or two.' : e(wonder_text($lm, 'intro'))) . ($mood !== '' ? ' ' . e($mood) : '') . '</p>';
            else $h .= '<h3>✨ ' . e($lm['name']) . '</h3>' . (($wi = wonder_text($lm, 'intro')) !== '' ? '<p class="wonderintro">' . e($wi) . '</p>' : '')
                . ($mood !== '' ? '<p class="help wondermood">' . e($mood) . '</p>' : '')
                . '<p>How will you investigate? <small class="muted">d20 + the stat must reach the number.</small></p>';
            foreach (wonder_approaches($lm, $uid) as $stat => [$icon, $label, $dc]) {
                $mod = eff_mod($u, $stat);
                $chance = max(5, min(100, (21 - ($dc - $mod)) * 5));
                // v1.4.8: one compact row per approach, like the problems on the road (label + stat line, chance badge)
                $h .= $form('wonder', '<span class="optl">' . $icon . ' ' . e($label) . '<small>' . e(GNOME_STATS[$stat][0]) . ' ' . ($mod >= 0 ? '+' : '') . $mod . (rw_on() ? '' : ' vs ' . $dc) . '</small></span>'
                    . '<b class="optpct' . ($chance >= 60 ? ' good' : ($chance < 35 ? ' poor' : '')) . '">' . $chance . '%</b>',
                    '<input type="hidden" name="stat" value="' . e($stat) . '">', $done, 'btn alt optbtn', 'option');
            }
            $h .= '<p class="help">' . ($done ? '✔️ You’ve explored it today. ' : '') . 'Once a day. Its own skill (the first) is the easiest way in.</p>';
            break;
        case 'delve':
            $done = landmark_done_today($uid, $id, 'delve');
            $dvSt = dv_on() ? dv_stages((int)$lm['level']) : 0;   // 2.9.89: the redo is on by default: its own words (stages by torchlight, no energy per room)
            $h .= '<h3>🕳️ A delve <small class="muted">danger level ' . (int)$lm['level'] . '–' . ((int)$lm['level'] + ($dvSt ?: DELVE_ROOMS) + 1) . '</small></h3>'
                . ($dvSt ? '<p>' . $dvSt . ' stages down: pick your way on the route, walk each floor by torchlight (creatures, traps, finds and chests), and face the guardian and its chest at the bottom. Climb out whenever you like with what you’ve found.</p>'
                    : '<p>' . DELVE_ROOMS . ' rooms of creatures, traps and treasure, and a guarded chest at the bottom. Climb out whenever you like with what you’ve found.</p>')
                . $form('delve', '🕳️ Go in <span class="cost">⚡' . $eUp('delve', 1) . e(gclock_cost_tag(null, null, 'landmark')) . ($dvSt ? (tool_tier($uid, 'lantern') ? ', more torch (🏮)' : '') : (tool_tier($uid, 'lantern') || rw_on() ? ', rooms free' . (rw_on() ? '' : ' (🏮)') : ', then ⚡1 and ' . (gclock_on() ? gclock_time_cost('landmark') . ' min ' : '') . 'a room')) . '</span>', '', $done)
                . '<p class="help">' . ($done ? '✔️ Explored today. ' : '') . 'Once a day.' . ($cleared ? ' Cleared ' . $cleared . ' time' . ($cleared === 1 ? '' : 's') . '.' : '')
                . ((int)$lm['level'] > (int)$u['level'] + 4 ? ' ⚠️ Well above your gnome level.' : '') . '</p>';
            $h .= landmark_runs_html($uid, $id);
            break;
        case 'lair':
            $boss = lair_boss($lm);
            $done = landmark_done_today($uid, $id, 'lair');
            $h .= '<h3>🐉 A lair</h3>';
            if ($boss) {
                $h .= '<p><span class="bigfoe">' . creature_pic($boss, 'sm') . '</span> <b>' . e($boss['name']) . '</b> lives here. <small class="muted">Level ' . (int)$boss['level'] . ' · ❤️ ' . (function_exists('creature_hp_percent') ? max(1, (int)round((int)$boss['hp'] * creature_hp_percent($boss + ['size' => 'boss']) / 100)) : (int)$boss['hp']) . '</small></p>'
                    . '<p class="help">' . e((string)$boss['description']) . '</p>'
                    . $form('lair', '⚔️ Challenge the ' . e($boss['name']) . ' <span class="cost">⚡' . $eUp('lair', 2) . e(gclock_cost_tag(null, null, 'lair')) . '</span>', '', $done)
                    . '<p class="help">' . ($done ? '✔️ It won’t come out again today. ' : '') . 'Once a day. Win for a big hoard; the first win also earns a ribbon and a treasure seed.'
                    . ($cleared ? ' You’ve beaten it ' . $cleared . ' time' . ($cleared === 1 ? '' : 's') . '.' : '')
                    . ((int)$boss['level'] > (int)$u['level'] + 4 ? ' ⚠️ This is a legendary creature, far above your level. Losing costs nothing but pride.' : '') . '</p>';
            }
            $h .= landmark_runs_html($uid, $id);
            break;
    }
    return $h . '</div>';
}
