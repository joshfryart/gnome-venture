<?php
declare(strict_types=1);
/**
 * v2.3.0: Pal jobs. A found Puzzle Pal can be sent to tend a garden, on a gathering trip, or to re-run a delve the gnome has already cleared.
 * Names start pj_ (ppal_ is the pal collection itself). Everything is behind ppal_open() + the setting pj_open + gnome level pj_min_level (default 10).
 *
 *  - Every found pal has its own hash (ppal_found.pal_uid, 16 hex): jobs and forms use it, never the row id.
 *  - Two levels per pal: Gardening (g_xp) and Adventuring (a_xp), 1 to 10, from pj_level().
 *  - Garden duty: lazy, like hired help (load_plot replays the visits). Does not use a Tool Shed slot.
 *  - Trips and delve re-runs are rolled once, at the start, from a stored seed; the job row holds the result and when it is ready. Collect grants it once.
 *  - A pal at 0 HP goes home at once (the job ends early with what it had). Healing Potions packed for the job are drunk when HP is low; the rest come back.
 *  - A duplicate find gives the pal XP (ppal_claim). A pal that is taken along (equipped) earns a little XP of both kinds each hour.
 */
require_once __DIR__ . '/puzzle_pals.php';
require_once __DIR__ . '/gathering.php';   // gather_candidates, GATHER_RARITY, tool_tier, LANDSCAPES
require_once __DIR__ . '/landmarks.php';   // landmark_day, DELVE_ROOMS
require_once __DIR__ . '/alchemy.php';     // the other potions: healing tiers, Lucky Draught

const PJ_MAX_LEVEL = 10;
const PJ_XP = [0, 30, 80, 150, 250, 380, 540, 730, 950, 1200];   // XP needed for level 1..10
const PJ_PASSIVE_TICK = 600;   // seconds between a tending pal's checks of its pot (real time, caught up lazily on page load)
const PJ_PASSIVE_MAX = 60;     // checks caught up in one load (an 8 h shift is 48)
const PJ_POTION = 'healing-potion';
const PJ_POTION_HEAL = 12;
const PJ_TRIP_HOURS = [1, 3, 8];
const PJ_GARDEN_DAYS = [1, 3, 7];
const PJ_TOOLS = ['forage', 'pick', 'net', 'bucket', 'axe', 'rod'];
const PJ_FULL_SECS = 315360000;   // 2.7.06: a "full time" shift (hours = 0) ends 10 years out: it runs until you call the pal home
const PJ_EQUIP_XP_MAX = 24; // hours of equipped XP that can pile up before it is settled

// ---------------- gates + settings ----------------

function pj_min_level(): int
{
    if (rw_on()) return level_of_key('pals', 17);
    $v = setting('pj_min_level');
    return $v === '' ? 10 : max(1, min(100, (int)$v));
}

/** Can this gnome use pal jobs? Pals open, setting on, level reached, not a guest. Admins always. */
function pj_open(?array $u = null): bool
{
    if (!ppal_open()) return false;
    if (is_admin()) return true;
    $u ??= current_user();
    if (!$u || is_guest($u) || setting('pj_open') === '0') return false;
    return rw_on() ? level_has_key($u, 'pals') : (int)($u['level'] ?? 0) >= pj_min_level();
}

function pj_max_away(): int
{
    $v = setting('pj_max_away');
    $n = $v === '' ? 3 : max(1, min(10, (int)$v));
    return $n + (rw_on() && ($me = current_user()) && rw_fn('level_count') ? level_count($me, GAME_LEVEL_KEYS['pal_slot']) : 0);   // rework: levels bring a 4th and a 5th
}
function pj_stations_per_day(): int { $v = setting('pj_stations_per_day'); return $v === '' ? 4 : max(1, min(30, (int)$v)); }   // v2.4.61: station shifts have their own daily cap
/** 3.0.06 shop shifts: the numbers are settings (Petals an hour at the lowest mending, Petals an hour per 100 points of mending, % more per pal level above 1, XP an hour, shifts a day). */
function pj_shop_base(): int { $v = setting('pj_shop_base'); return $v === '' ? 6 : max(0, min(1000, (int)$v)); }
function pj_shop_mend(): int { $v = setting('pj_shop_mend'); return $v === '' ? 3 : max(0, min(1000, (int)$v)); }
function pj_shop_level_pct(): int { $v = setting('pj_shop_level_pct'); return $v === '' ? 3 : max(0, min(100, (int)$v)); }
function pj_shop_xp_hour(): int { $v = setting('pj_shop_xp_hour'); return $v === '' ? 4 : max(0, min(100, (int)$v)); }
function pj_shop_per_day(): int { $v = setting('pj_shop_per_day'); return $v === '' ? 2 : max(1, min(30, (int)$v)); }   // shop shifts also count toward pj_stations_per_day
function pj_runs_per_day(): int { $v = setting('pj_runs_per_day'); return $v === '' ? 6 : max(1, min(50, (int)$v)); }

// ---------------- levels, hp, ids ----------------

function pj_level(int $xp): int
{
    $l = 1;
    foreach (PJ_XP as $i => $need) if ($xp >= $need) $l = $i + 1;
    return min(PJ_MAX_LEVEL, $l);
}

/** XP still needed for the next level, or 0 at the top. */
function pj_xp_to_next(int $xp): int
{
    $l = pj_level($xp);
    return $l >= PJ_MAX_LEVEL ? 0 : PJ_XP[$l] - $xp;
}

function pj_max_hp(array $pal, int $aLevel): int
{
    return 12 + 4 * (int)$pal['hardiness'] + 3 * ($aLevel - 1);
}

/** v2.3.3: how a pal's level scales its rare finds (trips and delve chests): 0.36 at level 1, 1.0 at 5 (the old gate), 1.4 at 10. */
function pj_rare_mult(int $lvl): float
{
    return min(1.4, 0.2 + 0.16 * max(1, $lvl));
}

/** v2.3.3: below this Adventuring level a delve re-run is marked risky on the send form (not blocked). */
const PJ_DELVE_SAFE = 5;

/** A fresh 16-hex id for a pal. */
function pj_new_uid(): string { return bin2hex(random_bytes(8)); }

/** Give every found pal of this gnome its hash (older rows have none). Cheap when all have one. */
function pj_backfill(int $uid): void
{
    foreach (q("SELECT id FROM ppal_found WHERE user_id = ? AND (pal_uid IS NULL OR pal_uid = '')", [$uid])->fetchAll(PDO::FETCH_COLUMN) as $id) {
        q("UPDATE ppal_found SET pal_uid = ? WHERE id = ? AND (pal_uid IS NULL OR pal_uid = '')", [pj_new_uid(), $id]);
    }
}

/** XP for one pal (by key), added to both levels or one. */
function pj_add_xp(int $uid, string $key, int $g, int $a): void
{
    if ($g <= 0 && $a <= 0) return;
    q('UPDATE ppal_found SET g_xp = g_xp + ?, a_xp = a_xp + ? WHERE user_id = ? AND pal_key = ?', [max(0, $g), max(0, $a), $uid, $key]);
}

/** v2.4.61: Crafting XP for one pal (station shifts). */
function pj_add_c_xp(int $uid, string $key, int $c): void
{
    if ($c <= 0) return;
    q('UPDATE ppal_found SET c_xp = c_xp + ? WHERE user_id = ? AND pal_key = ?', [$c, $uid, $key]);
}

/** Equipped pals earn 1 XP of each kind per hour at home. Settled when the jobs page loads or a pal is sent. */
function pj_settle_equip(int $uid): void
{
    $tick = gclock_on() ? gclock_user_tick($uid) : null;
    foreach (q("SELECT id, eq_since, eq_tick FROM ppal_found WHERE user_id = ? AND active = 1 AND status = 'home'", [$uid])->fetchAll() as $r) {
        if (!$r['eq_since']) { q('UPDATE ppal_found SET eq_since = ?, eq_tick = ? WHERE id = ?', [now(), $tick, $r['id']]); continue; }
        if ($tick !== null && ($r['eq_tick'] ?? null) !== null && $r['eq_tick'] !== '') {   // sleep-days: 1 XP per game hour, up to 24 game hours piled up (decision 51)
            $h = min(PJ_EQUIP_XP_MAX, intdiv(max(0, $tick - (int)$r['eq_tick']), 60));
            if ($h < 1) continue;
            q('UPDATE ppal_found SET g_xp = g_xp + ?, a_xp = a_xp + ?, eq_tick = ? WHERE id = ? AND eq_tick = ?', [$h, $h, (int)$r['eq_tick'] + $h * 60, $r['id'], $r['eq_tick']]);
            continue;
        }
        if ($tick !== null && ($r['eq_tick'] ?? null) === null) { q('UPDATE ppal_found SET eq_tick = ? WHERE id = ?', [$tick, $r['id']]); continue; }   // flag just turned on: start counting game time
        $h = min(PJ_EQUIP_XP_MAX, intdiv(time() - ts($r['eq_since']), 3600));
        if ($h < 1) continue;
        q('UPDATE ppal_found SET g_xp = g_xp + ?, a_xp = a_xp + ?, eq_since = ? WHERE id = ? AND eq_since = ?',
            [$h, $h, gmdate('Y-m-d H:i:s', ts($r['eq_since']) + $h * 3600), $r['id'], $r['eq_since']]);
    }
}

/**
 * This gnome's found pals with their job state: list of rows keyed by pal_uid, each ['uid','key','pal','pic','name','g','a','gxp','axp','hp','max','status','active'].
 * HP regrows at home: 1 per 6 minutes. A pal whose roster row is gone is left out.
 */
function pj_pals(int $uid): array
{
    if (!ppal_ensure()) return [];
    pj_backfill($uid);
    $out = [];
    foreach (q('SELECT * FROM ppal_found WHERE user_id = ? ORDER BY found_at, id', [$uid])->fetchAll() as $r) {
        $pic = ppal_pic((int)$r['pic_id']);
        $pal = $pic ? ppal_find_pal($pic, (string)$r['pal_key']) : null;
        if (!$pal) continue;
        $a = pj_level((int)$r['a_xp']);
        $max = pj_max_hp($pal, $a);
        $hp = (int)$r['hp'] < 0 ? $max : (int)$r['hp'];
        if ($r['status'] === 'home' && $hp < $max && $r['hp_at']) {
            $gt = gclock_on() && ($r['hp_tick'] ?? null) !== null && $r['hp_tick'] !== '' ? gclock_user_tick($uid) : null;
            $hp = min($max, $hp + ($gt !== null ? intdiv(max(0, $gt - (int)$r['hp_tick']), 6) : intdiv(time() - ts($r['hp_at']), 360)));   // sleep-days: 1 per 6 GAME minutes
        }
        $out[(string)$r['pal_uid']] = ['uid' => (string)$r['pal_uid'], 'key' => (string)$r['pal_key'], 'pal' => $pal, 'pic' => $pic, 'name' => $pal['name'],
            'g' => pj_level((int)$r['g_xp']), 'a' => $a, 'gxp' => (int)$r['g_xp'], 'axp' => (int)$r['a_xp'], 'c' => pj_level((int)($r['c_xp'] ?? 0)), 'cxp' => (int)($r['c_xp'] ?? 0), 'hp' => max(0, $hp), 'max' => $max,
            'status' => (string)$r['status'], 'active' => (int)$r['active'] === 1];
    }
    return $out;
}

/** One pal by its hash for this gnome, or null. */
function pj_pal(int $uid, string $palUid): ?array
{
    if (!preg_match('/^[0-9a-f]{16}$/', $palUid)) return null;
    return pj_pals($uid)[$palUid] ?? null;
}

// ---------------- potions ----------------

function pj_potion_id(): int
{
    static $id = null;
    return $id ??= item_id_by_slug(PJ_POTION);
}

function pj_potion_count(int $uid): int
{
    $id = pj_potion_id();
    return $id ? (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id]) : 0;
}

/** Make the Healing Potion item, its recipe (data/crafts.txt) and a shelf in Twigg's shop. Adds only; safe to repeat. */
function pj_ensure_content(): void
{
    $id = item_id_by_slug(PJ_POTION);
    if (!$id) {
        $id = db_insert('items', ['name' => 'Healing Potion', 'slug' => PJ_POTION, 'category' => 'supply', 'rarity' => 10, 'base_price' => 40,
            'description' => 'A sweet green tonic. Pack some for a pal going out; it drinks one when it is hurt (+' . PJ_POTION_HEAL . ' HP). Or give it to a pal at home.',
            'edible' => 0, 'effects' => null, 'tradable' => 1]);
    }
    $shop = (int)q_val("SELECT id FROM shops WHERE slug = 'twigg-s-seed-emporium'");
    if ($shop && !q_val('SELECT 1 FROM shop_stock WHERE shop_id = ? AND item_id = ?', [$shop, $id])) {
        db_insert('shop_stock', ['shop_id' => $shop, 'item_id' => $id, 'price_min' => 45, 'price_max' => 60,
            'max_stock' => 12, 'restock_chance' => 60, 'current_stock' => 0, 'current_price' => 50]);
    }
    alchemy_ensure_items();   // the Alchemy Table's other potions (their recipes are in data/crafts.txt)
    // v2.5.49: shelves for the newer potions too, dearer than crafting them (price_min..max around 1.2 to 1.5 x the base price), small stock; Grand is scarce. Adds only.
    if ($shop) {
        foreach (['strong-healing-potion' => [150, 190, 6, 40], 'grand-healing-elixir' => [480, 600, 2, 15], 'lucky-draught' => [85, 105, 5, 40], 'sages-draught' => [85, 105, 5, 40],
                  'stoneskin-brew' => [80, 100, 5, 40], 'swiftfoot-elixir' => [85, 105, 5, 40], 'garden-tonic' => [38, 48, 10, 50]] as $slug => [$lo, $hi, $max, $chance]) {
            $pid = item_id_by_slug($slug);
            if (!$pid || q_val('SELECT 1 FROM shop_stock WHERE shop_id = ? AND item_id = ?', [$shop, $pid])) continue;
            db_insert('shop_stock', ['shop_id' => $shop, 'item_id' => $pid, 'price_min' => $lo, 'price_max' => $hi, 'max_stock' => $max, 'restock_chance' => $chance,
                'current_stock' => 0, 'current_price' => intdiv($lo + $hi, 2)]);
        }
    }
}

// ---------------- the random roll (seeded, so a job's result is fixed when it starts) ----------------

/** A tiny seeded generator: pj_rng('seed')(10) is 0..9. */
function pj_rng(string $seed): Closure
{
    $s = crc32($seed) ?: 1;
    return function (int $max) use (&$s): int {
        $s = ($s * 1103515245 + 12345) & 0x7fffffff;
        return $max <= 1 ? 0 : (int)(($s >> 8) % $max);
    };
}

// ---------------- jobs: shared ----------------

/** Jobs still out (active or ready to collect). */
function pj_jobs(int $uid, bool $openOnly = true): array
{
    if (!ppal_ensure()) return [];
    return q('SELECT * FROM ppal_jobs WHERE user_id = ?' . ($openOnly ? " AND state IN ('active','ready')" : '') . ' ORDER BY id DESC LIMIT 60', [$uid])->fetchAll();
}

function pj_runs_today(int $uid): int
{
    return (int)q_val('SELECT COUNT(*) FROM ppal_jobs WHERE user_id = ? AND kind IN (\'trip\',\'delve\') AND day = ?', [$uid, landmark_day()]);
}

/**
 * Turn finished jobs into ready ones, send their pals home, and end garden stays whose time is up (the garden itself closes them when it loads, this covers a gnome who
 * never opens that garden). Call at the top of the jobs page and before sending anything.
 */
function pj_settle(int $uid): void
{
    if (!ppal_ensure()) return;
    gclock_freeze_pals($uid);   // sleep-days: pal work waits for sleeps, real time does not move it
    pj_settle_equip($uid);
    foreach (q("SELECT * FROM ppal_jobs WHERE user_id = ? AND state = 'active' AND kind = 'station' AND tool = 'passive'", [$uid])->fetchAll() as $j) pj_passive_tick($uid, $j);
    foreach (q("SELECT * FROM ppal_jobs WHERE user_id = ? AND state = 'active' AND kind = 'station' AND tool = 'jars'", [$uid])->fetchAll() as $j) pj_pantry_tick($uid, $j);   // 2.7.06: collects ready jars, fills free ones
    foreach (q("SELECT * FROM ppal_jobs WHERE user_id = ? AND state = 'active' AND ends_at <= ?", [$uid, now()])->fetchAll() as $j) {
        if ($j['kind'] === 'garden') { pj_garden_close($j); continue; }
        if ($j['kind'] === 'station' && $j['tool'] === 'jars') pj_pantry_tick($uid, $j);   // the last look before the pal goes home
        if (q("UPDATE ppal_jobs SET state = 'ready' WHERE id = ? AND state = 'active'", [$j['id']])->rowCount() !== 1) continue;
        if ($j['kind'] === 'station' && $j['tool'] === 'passive') pj_passive_finish($uid, (int)$j['id']);
        $r = json_decode((string)$j['result'], true) ?: [];
        q("UPDATE ppal_found SET status = 'home', hp = ?, hp_at = ?, hp_tick = ? WHERE user_id = ? AND pal_uid = ?", [max(0, (int)($r['hp'] ?? 0)), now(), gclock_tick_or_null($uid), $uid, $j['pal_uid']]);
    }
}

/** Send a pal out: claim it (home to away) in one conditional UPDATE, so two tabs cannot send it twice. */
function pj_claim_pal(int $uid, string $palUid, string $status): bool
{
    return q("UPDATE ppal_found SET status = ?, active = 0, eq_since = NULL, eq_tick = NULL WHERE user_id = ? AND pal_uid = ? AND status = 'home'", [$status, $uid, $palUid])->rowCount() === 1;
}

/** Common checks for sending. Returns [pal row or null, error text]. */
function pj_can_send(array $u, string $palUid, bool $unequip = false): array
{
    $uid = (int)$u['id'];
    if (!pj_open($u)) return [null, 'Pal jobs open at gnome level ' . pj_min_level() . '.'];
    pj_settle($uid);
    $p = pj_pal($uid, $palUid);
    if (!$p) return [null, 'You have not met that pal.'];
    if ($p['status'] !== 'home') return [null, $p['name'] . ' is already out.'];
    if ($p['hp'] < 1) return [null, $p['name'] . ' needs to rest first.'];
    if ($p['active'] && !$unequip) return [null, $p['name'] . ' is on your party. Tick "Take off my party" to send them out instead.'];
    $away = (int)q_val("SELECT COUNT(*) FROM ppal_jobs WHERE user_id = ? AND state IN ('active','ready')", [$uid]);
    if ($away >= pj_max_away()) return [null, 'That is as many jobs at once as your pals can manage (' . pj_max_away() . '). Collect or wait.'];
    return [$p, ''];
}

/**
 * v2.5.49: what a pal packs for a trip or delve: [slug => n] in drink order (weakest tier first), at most 5 in all. $potions = Healing Potions, $more = [slug => n] for the stronger
 * tiers (ALCHEMY_HEAL: strong-healing-potion, grand-healing-elixir). Unknown slugs and counts under 1 are dropped.
 */
function pj_pack(int $potions, array $more = []): array
{
    $want = [PJ_POTION => max(0, $potions)];
    foreach ($more as $slug => $n) if (isset(ALCHEMY_HEAL[$slug]) && $slug !== PJ_POTION) $want[$slug] = max(0, (int)$n);
    $left = 5; $out = [];
    foreach (ALCHEMY_HEAL as $slug => $_) {
        $n = min($left, (int)($want[$slug] ?? 0));
        if ($n > 0) { $out[$slug] = $n; $left -= $n; }
    }
    return $out;
}

/** A sim's potion argument as a pack: an int is that many Healing Potions (older callers and tests), an array is already a pack. */
function pj_pack_of(int|array $potions): array
{
    return is_array($potions) ? array_filter(array_map('intval', $potions), fn($n) => $n > 0) : pj_pack($potions);
}

/** Drink the weakest packed potion: removes it from $pack and returns the HP it gives a pal with $max HP (0 = nothing left). */
function pj_pack_drink(array &$pack, int $max): int
{
    foreach (ALCHEMY_HEAL as $slug => $_) {
        if (($pack[$slug] ?? 0) > 0) { $pack[$slug]--; return $slug === PJ_POTION ? PJ_POTION_HEAL : alchemy_pal_heal($slug, $max); }
    }
    return 0;
}

/** What a sim reports for its pack: total used, and the per-tier numbers the Collect step needs to hand the rest back. */
function pj_pack_report(array $packed, array $left): array
{
    $used = [];
    foreach ($packed as $slug => $n) if (($d = $n - (int)($left[$slug] ?? 0)) > 0) $used[$slug] = $d;
    return ['potions_used' => array_sum($used), 'pack' => $packed, 'pack_used' => $used];
}

/** What is left of a sim result's pack: pack minus pack_used, per tier. */
function pj_pack_left(array $res): array
{
    $o = [];
    foreach ((array)($res['pack'] ?? []) as $slug => $n) if (($d = (int)$n - (int)($res['pack_used'][$slug] ?? 0)) > 0) $o[$slug] = $d;
    return $o;
}

/** Take a pack out of the satchel. All or nothing; false = not enough of some tier. */
function pj_take_pack(int $uid, array $pack): bool
{
    $took = [];
    foreach ($pack as $slug => $n) {
        $id = alchemy_item_id($slug);
        if ($id > 0 && give_item($uid, $id, -$n)) { $took[$slug] = $n; continue; }
        foreach ($took as $s2 => $n2) give_item($uid, alchemy_item_id($s2), $n2);
        return false;
    }
    return true;
}

function pj_give_pack(int $uid, array $pack): void
{
    foreach ($pack as $slug => $n) if ($n > 0 && ($id = alchemy_item_id($slug))) give_item($uid, $id, $n);
}

/** "2 Healing Potions, 1 Grand Healing Elixir" for messages. */
function pj_pack_words(array $pack): string
{
    $o = [];
    foreach ($pack as $slug => $n) { $nm = (string)q_val('SELECT name FROM items WHERE slug = ?', [$slug]); $o[] = $n . ' ' . ($nm !== '' ? $nm : $slug); }
    return implode(', ', $o);
}

// ---------------- garden duty ----------------

/** v2.3.3: every pal waters, weeds and harvests from Gardening 1. Level shows in pj_garden_step (more visits) and pj_garden_extra_pct (extra crops). */
function pj_garden_skills(int $g = 1): array
{
    return ['water', 'weed', 'harvest'];
}

/**
 * v2.3.3: a pal and hired help (garden_hires, the Tool Shed helpers) work TOGETHER. A pal can always be sent; it keeps all three tasks.
 * load_plot runs the hired helpers first, then the pal on whatever is still undone at its own visit times (a square still dry, weeds still there,
 * a crop still ripe). Each action happens once: helper_water_tile only waters a dry square, a bed is weeded once a load, a harvested square is skipped.
 * The pal earns XP only for what it did itself. Other helpers (a friend watering, a player job, a watering event) also act only where a square needs it.
 */
function pj_garden_has_help(int $plotId): bool
{
    require_once __DIR__ . '/hired_help.php';
    return (bool)current_hires($plotId);
}

/** "Waters, weeds and harvests" + " after your hired help" when the garden has some. */
function pj_garden_task_text(int $plotId): string
{
    return 'Waters, weeds and harvests' . (pj_garden_has_help($plotId) ? ', working after your hired help' : '');
}

/** v2.3.3: chance (%) that a pal's harvest of a square brings one extra crop: 0 at Gardening 1, +4 a level, 36 at 10. */
function pj_garden_extra_pct(int $g): int
{
    return 4 * (max(1, min(PJ_MAX_LEVEL, $g)) - 1);
}

/** load_plot calls this after a pal's harvest of one square: maybe one extra crop for the owner. Returns how many were added (0 or 1). */
function pj_garden_extra(int $ownerId, array $plant, array $hire): int
{
    if (empty($hire['pj_job']) || empty($plant['produce_item_id']) || random_int(1, 100) > (int)($hire['pj_extra'] ?? 0)) return 0;
    give_item($ownerId, (int)$plant['produce_item_id'], 1);
    return 1;
}

/** Hours between a pal's visits: the hired-help setting, 1 less at Gardening 4 and again at 8. */
function pj_garden_step(int $g): int
{
    return max(1, (int)setting('helper_visit_hours') - intdiv($g, 4));
}

/** Pal jobs page, garden post while sleep-days is on: puts the pal on a crew slot (role + 1/3/7 sleeps or full time from the form). */
function pj_crew_send_post(array $u, string $palUid, int $plotId, bool $unequip): array
{
    require_once __DIR__ . '/pal_crew.php';
    $m = (string)($_POST['days'] ?? '');
    return pcrew_assign($u, $plotId, (string)($_POST['role'] ?? ''), $palUid, $m === 'full' ? 'full' : 'timed', (int)$m, $unequip);
}

function pj_garden_send(array $u, string $palUid, int $plotId, int $days, bool $unequip = false): array
{
    $uid = (int)$u['id'];
    if (!in_array($days, PJ_GARDEN_DAYS, true)) return [false, 'Pick 1, 3 or 7 days.'];
    if (!q_val('SELECT 1 FROM plots WHERE id = ? AND user_id = ?', [$plotId, $uid])) return [false, 'That is not your garden.'];
    [$p, $err] = pj_can_send($u, $palUid, $unequip);
    if (!$p) return [false, $err];
    if (q_val("SELECT 1 FROM ppal_jobs WHERE plot_id = ? AND kind = 'garden' AND state = 'active'", [$plotId])) return [false, 'A pal is already tending that garden.'];
    if (!pj_claim_pal($uid, $palUid, 'garden')) return [false, $p['name'] . ' is already out.'];
    db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $palUid, 'kind' => 'garden', 'target' => (string)$plotId, 'plot_id' => $plotId, 'day' => landmark_day(),
        'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + $days * 86400), 'last_tick' => now(), 'potions' => 0, 'state' => 'active', 'result' => null]);
    return [true, $p['name'] . ' heads to the garden for ' . $days . ' day' . ($days > 1 ? 's' : '') . '. ' . pj_garden_task_text($plotId) . '.'];
}

/** Pseudo hire rows for load_plot (same fields hire_visits and helper_finish read), one per pal tending this garden. */
function pj_garden_hires(int $plotId): array
{
    if (!ppal_ensure() || !ppal_open()) return [];
    $out = [];
    try {
        foreach (q("SELECT * FROM ppal_jobs WHERE plot_id = ? AND kind = 'garden' AND state = 'active'", [$plotId])->fetchAll() as $j) {
            gclock_freeze_pals((int)$j['user_id']);
            $j = q_one('SELECT * FROM ppal_jobs WHERE id = ?', [$j['id']]) ?: $j;
            $p = pj_pal((int)$j['user_id'], (string)$j['pal_uid']);
            if (!$p) continue;
            $out[] = ['id' => 0, 'pj_job' => (int)$j['id'], 'user_id' => (int)$j['user_id'], 'last_visit' => $j['last_tick'], 'ends_at' => $j['ends_at'],
                'name' => $p['name'], 'icon' => '🧩', 'skills' => implode(',', pj_garden_skills($p['g'])), 'step_hours' => pj_garden_step($p['g']), 'pj_extra' => pj_garden_extra_pct($p['g']),
                'pj_key' => $p['key'], 'wage' => 0, 'paid' => 0];
        }
    } catch (Throwable $e) { error_log('pj_garden_hires: ' . $e->getMessage()); }
    return $out;
}

/** load_plot calls this in place of helper_finish for a pal: record the visits, give the pal XP, close the stay when it is over. Returns the "while you were out" line. */
function pj_garden_finish(array $hire, array $visits, array $stats): ?string
{
    $job = q_one('SELECT * FROM ppal_jobs WHERE id = ?', [$hire['pj_job']]);
    if (!$job || $job['state'] !== 'active') return null;
    $last = $visits ? gmdate('Y-m-d H:i:s', end($visits)) : $job['last_tick'];
    $ended = ts($hire['ends_at']) <= time();
    $n = (int)$stats['water'] + (int)$stats['weed'] + 2 * (int)$stats['harvest'];
    q('UPDATE ppal_jobs SET last_tick = ?, tasks = tasks + ? WHERE id = ?', [$last, $n, $job['id']]);
    if ($n > 0) pj_add_xp((int)$job['user_id'], (string)$hire['pj_key'], $n, 0);
    if ($ended) pj_garden_close($job);
    $did = [];
    if ($stats['water']) $did[] = 'watered ' . $stats['water'] . ' time' . ($stats['water'] > 1 ? 's' : '');
    if ($stats['weed']) $did[] = 'weeded ' . $stats['weed'] . ' bed' . ($stats['weed'] > 1 ? 's' : '');
    if ($stats['harvest']) $did[] = 'harvested ' . $stats['harvest'] . ' crop' . ($stats['harvest'] > 1 ? 's' : '') . (!empty($stats['extra']) ? ' (+' . (int)$stats['extra'] . ' extra)' : '');
    if (!$did && !$ended) return null;
    return '🧩 ' . $hire['name'] . ($did ? ' ' . implode(', ', $did) . ' while you were out.' : '') . ($ended ? ' Their stay is over and they have gone home.' : '');
}

/** End a garden stay: the job is done and the pal goes home. */
function pj_garden_close(array $job): void
{
    if (q("UPDATE ppal_jobs SET state = 'done' WHERE id = ? AND state = 'active'", [$job['id']])->rowCount() === 1) {
        q("UPDATE ppal_found SET status = 'home' WHERE user_id = ? AND pal_uid = ?", [$job['user_id'], $job['pal_uid']]);
    }
}

/** Fraction of its time a job has run (0..1). */
function pj_job_frac(array $j): float
{
    $t0 = pj_ts((string)$j['started_at']); $t1 = pj_ts((string)$j['ends_at']);
    return max(0.0, min(1.0, ((!empty($j['user_id']) ? gclock_pal_now((int)$j['user_id']) : time()) - $t0) / max(1, $t1 - $t0)));
}

/** Below this share of its time a trip, delve or old shift cannot be called home (the scaled haul would be nothing). */
const PJ_RECALL_MIN = 0.10;

/**
 * What a recall keeps of a loot job's result: coins, items, makes and XP scale by (time done) x 50%. Rounds scale by time done. Potions drunk scale
 * by time done (the rest come back). Items that round to 0 drop out.
 */
function pj_recall_scale(array $r, float $frac, int $potions): array
{
    $keep = $frac * 0.5;
    if (!empty($r['coins'])) $r['coins'] = (int)floor((int)$r['coins'] * $keep);
    $items = [];
    foreach ($r['items'] ?? [] as [$iid, $qty, $name]) if (($q = (int)floor((int)$qty * $keep)) > 0) $items[] = [$iid, $q, $name];
    $r['items'] = $items;
    foreach (['makes', 'xp_base'] as $k) if (isset($r[$k])) $r[$k] = (int)floor((int)$r[$k] * $keep);
    if (!empty($r['recipes'])) foreach ($r['recipes'] as $rid => $n) { $r['recipes'][$rid] = (int)floor((int)$n * $keep); }   // mastery counts follow the makes that came home
    $r['rounds'] = (int)floor((int)($r['rounds'] ?? 0) * $frac);
    if (!empty($r['pack'])) {   // v2.5.49: a pack with stronger tiers: scale each tier's drinks, the rest come back per tier
        $pu = []; $pb = [];
        foreach ((array)$r['pack'] as $slug => $n) { $d = min((int)$n, (int)ceil((int)($r['pack_used'][$slug] ?? 0) * $frac)); if ($d > 0) $pu[$slug] = $d; if ((int)$n - $d > 0) $pb[$slug] = (int)$n - $d; }
        $r['pack_used'] = $pu; $r['pack_back'] = $pb; $r['potions_used'] = array_sum($pu); $r['potions_back'] = array_sum($pb);
    } else {
        $used = (int)ceil((int)($r['potions_used'] ?? 0) * $frac);
        $r['potions_used'] = $used; $r['potions_back'] = max(0, $potions - $used);
    }
    $r['recalled'] = true;
    return $r;
}

/** Words for the confirm box: what calling this job home early costs. [can, text]. */
function pj_recall_preview(array $j): array
{
    if ($j['state'] !== 'active') return [false, ''];
    $r = json_decode((string)$j['result'], true) ?: [];
    if ($j['kind'] === 'garden') return [true, 'Your pal comes home now. Nothing is lost.'];
    if (($j['tool'] ?? '') === 'jars') return [true, 'Your pal comes home now. Jars already started stay yours; nothing is lost.'];
    if (($j['tool'] ?? '') === 'shop') {
        $f = pj_job_frac($j);
        if ($f < PJ_RECALL_MIN) return [false, 'Too early: wait until about ' . (int)(PJ_RECALL_MIN * 100) . '% of the shift has passed.'];
        return [true, 'Done ' . (int)round($f * 100) . '% of the shift; you keep half of that pay: ' . money((int)floor((int)($r['coins'] ?? 0) * $f * 0.5)) . ' of ' . money((int)($r['coins'] ?? 0)) . '.'];
    }
    if (($j['tool'] ?? '') === 'passive') {
        $served = (int)($r['served'] ?? 0);
        return [true, 'Dishes already served (' . $served . ') stay in your satchel. A dish still cooking loses half its dishes (rounded down) and the pot is yours again.'];
    }
    $f = pj_job_frac($j);
    if ($f < PJ_RECALL_MIN) return [false, 'Too early: wait until about ' . (int)(PJ_RECALL_MIN * 100) . '% of the time has passed.'];
    $s = pj_recall_scale($r, $f, (int)$j['potions']);
    $n0 = array_sum(array_map(fn($i) => (int)$i[1], $r['items'] ?? [])); $n1 = array_sum(array_map(fn($i) => (int)$i[1], $s['items']));
    $txt = 'Done ' . (int)round($f * 100) . '% so far; you keep half of that: ' . $n1 . ' of ' . $n0 . ' items' . (!empty($r['coins']) ? ', ' . money((int)$s['coins']) . ' of ' . money((int)$r['coins']) : '') . '.';
    return [true, $txt];
}

/** Call a pal home early. Garden: no loss. Pot: the cook in the pot loses half. Others: half of what the time so far earned. Returns [ok, message]. */
function pj_recall(array $u, int $jobId): array
{
    $uid = (int)$u['id'];
    pj_settle($uid);
    $j = q_one("SELECT * FROM ppal_jobs WHERE id = ? AND user_id = ? AND state = 'active'", [$jobId, $uid]);
    if (!$j) return [false, 'No pal to call home.'];
    $p = pj_pal($uid, (string)$j['pal_uid']); $name = $p['name'] ?? 'Your pal';
    if ($j['kind'] === 'garden') { pj_garden_close($j); return [true, $name . ' comes home from the garden.']; }
    $r = json_decode((string)$j['result'], true) ?: [];
    $passive = $j['kind'] === 'station' && ($j['tool'] ?? '') === 'passive';
    $jars = $j['kind'] === 'station' && ($j['tool'] ?? '') === 'jars';
    if (!$passive && !$jars) {
        [$can, $why] = pj_recall_preview($j);
        if (!$can) return [false, $why];
        $r = pj_recall_scale($r, pj_job_frac($j), (int)$j['potions']);
    }
    if (q("UPDATE ppal_jobs SET state = 'ready', ends_at = ?, result = ? WHERE id = ? AND state = 'active'", [now(), json_encode($r), $jobId])->rowCount() !== 1) return [false, 'Already home.'];
    q("UPDATE ppal_found SET status = 'home', hp = ?, hp_at = ?, hp_tick = ? WHERE user_id = ? AND pal_uid = ?", [max(0, (int)($r['hp'] ?? 0)), now(), gclock_tick_or_null($uid), $uid, $j['pal_uid']]);
    if ($passive) pj_passive_finish($uid, $jobId, true);
    return [true, $name . ' comes home early. Collect to get what they brought.'];
}

// ---------------- gathering trips ----------------

/** The gather tool types this gnome owns, with their tier. */
function pj_tools(int $uid): array
{
    $o = [];
    foreach (PJ_TOOLS as $t) if (($tier = tool_tier($uid, $t)) > 0) $o[$t] = $tier;
    return $o;
}

/**
 * Roll a whole trip now. Returns ['rounds' => done, 'items' => [[item_id, qty, name]...], 'hp' => left, 'potions_used' => n, 'fainted' => bool, 'log' => [lines]].
 * Each round (30 minutes of the trip): a danger roll, then a find roll. Rare find odds grow with Adventuring. A hurt pal drinks a potion at 40% HP; 0 HP ends the trip.
 */
function pj_roll_trip(array $p, string $land, string $tool, int $tier, int $hours, int|array $potions, string $seed, int $luckBonus = 0): array
{
    $pack = pj_pack_of($potions); $packed = $pack;
    $rng = pj_rng($seed);
    $pal = $p['pal'];
    $pal['luck'] = (int)($pal['luck'] ?? 0) + max(0, $luckBonus);   // a Lucky Draught packed for the trip
    $a = $p['a'];
    $rounds = $hours * 2;
    $hp = $p['hp'];
    $used = 0;
    $items = [];
    $log = [];
    $cands = array_values(array_filter(gather_candidates($land, $tool), fn($g) => (GATHER_RARITY[$g['rarity']][0] ?? 9) <= $tier));   // v2.3.3: no level gate on rares
    $wt = fn(array $g): int => $g['rarity'] === 'rare' ? max(1, (int)round(GATHER_RARITY['rare'][1] * pj_rare_mult($a))) : GATHER_RARITY[$g['rarity']][1];
    $done = 0;
    $fainted = false;
    for ($r = 1; $r <= $rounds; $r++) {
        $danger = max(8, 34 - 3 * $a - 2 * (int)$pal['nimble'] - (int)$pal['grit'] + 4 * ($tier === 1 ? 1 : 0));
        if ($rng(100) < $danger) {
            $dmg = 2 + $rng(4) + intdiv($rounds, 6);
            $hp -= $dmg;
            $log[] = 'Round ' . $r . ': a scare, -' . $dmg . ' HP.';
            if ($hp <= intdiv($p['max'] * 4, 10) && $hp > 0 && array_sum($pack) > 0) {
                $used++;
                $hp = min($p['max'], $hp + pj_pack_drink($pack, (int)$p['max']));
                $log[] = 'Drank a potion.';
            }
            if ($hp <= 0) { $hp = 0; $fainted = true; $done = $r - 1; $log[] = 'Out of HP: heading home.'; break; }
        }
        $done = $r;
        if ($cands && $rng(100) < 50 + 3 * $a + 2 * (int)$pal['luck']) {
            $tot = 0; foreach ($cands as $g) $tot += $wt($g);
            $pick = $rng($tot);
            foreach ($cands as $g) {
                $pick -= $wt($g);
                if ($pick < 0) { $key = (int)$g['item_id']; $items[$key] = [$key, ($items[$key][1] ?? 0) + 1 + ($rng(100) < 5 * (int)$pal['luck'] ? 1 : 0), (string)$g['name']]; break; }
            }
        }
    }
    return ['rounds' => $done, 'items' => array_values($items), 'hp' => $hp, 'fainted' => $fainted, ...pj_pack_report($packed, $pack), 'log' => array_slice($log, 0, 12)];
}

function pj_trip_send(array $u, string $palUid, string $land, string $tool, int $hours, int $potions, bool $unequip = false, bool $luck = false, array $more = []): array
{
    $uid = (int)$u['id'];
    if (!isset(LANDSCAPES[$land])) return [false, 'Pick a place to go.'];
    if (!in_array($hours, PJ_TRIP_HOURS, true)) return [false, 'Pick 1, 3 or 8 hours.'];
    $tier = tool_tier($uid, $tool);
    if (!in_array($tool, PJ_TOOLS, true) || $tier < 1) return [false, 'Equip a gathering tool you own.'];
    $pack = pj_pack($potions, $more); $potions = array_sum($pack);   // v2.5.49: Healing Potions plus the stronger tiers, 5 in all
    [$p, $err] = pj_can_send($u, $palUid, $unequip);
    if (!$p) return [false, $err];
    if (pj_runs_today($uid) >= pj_runs_per_day()) return [false, 'Your pals have done enough trips and delves for today (' . pj_runs_per_day() . ').'];
    if (!gather_candidates($land, $tool)) return [false, 'Nothing for that tool grows there.'];
    $seed = bin2hex(random_bytes(6));
    $luckId = $luck ? alchemy_item_id(ALCHEMY_LUCK) : 0;
    if ($luck && (!$luckId || !give_item($uid, $luckId, -1))) return [false, 'You do not have a Lucky Draught.'];
    if (!pj_take_pack($uid, $pack)) { if ($luck) give_item($uid, $luckId, 1); return [false, 'You do not have ' . pj_pack_words($pack) . '.']; }
    if (!pj_claim_pal($uid, $palUid, 'trip')) { pj_give_pack($uid, $pack); if ($luck) give_item($uid, $luckId, 1); return [false, $p['name'] . ' is already out.']; }
    $res = pj_roll_trip($p, $land, $tool, $tier, $hours, $pack, $seed, $luck ? ALCHEMY_LUCK_PAL : 0);
    $res['potions_back'] = $potions - $res['potions_used'];
    $res['pack_back'] = pj_pack_left($res);
    if ($luck) $res['luck'] = ALCHEMY_LUCK_PAL;
    $secs = $res['fainted'] ? max(600, (int)($hours * 3600 * ($res['rounds'] / ($hours * 2)))) : $hours * 3600;
    db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $palUid, 'kind' => 'trip', 'target' => $land, 'plot_id' => null, 'day' => landmark_day(), 'tool' => $tool,
        'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + $secs), 'last_tick' => now(), 'potions' => $potions, 'state' => 'active', 'result' => json_encode($res)]);
    return [true, $p['name'] . ' heads out to the ' . strtolower(LANDSCAPES[$land][1]) . ' with a ' . (TOOL_TYPES[$tool][0] ?? $tool) . ' tool' . ($potions ? ' and ' . $potions . ' potion' . ($potions > 1 ? 's' : '') : '') . ($luck ? ', sipping a Lucky Draught' : '') . '. Back in ' . pj_ago($secs) . '.'];
}

// ---------------- station shifts (v2.4.61): a pal mans one object of a crafting area ----------------

/** Minutes a pal needs for one make: 60 at Crafting level 1, 24 at level 10 (a gnome makes it at once, so pals are slower). */
function pj_station_minutes(int $c): int { return max(20, 60 - 4 * (max(1, $c) - 1)); }

/** Chance in percent of one extra output per make: 4 per Crafting level above 1 (cap 36). */
function pj_station_extra_pct(int $c): int { return min(36, 4 * (max(1, $c) - 1)); }

/** The owner's craft mastery for a pal's make: ingredient quantities after the recipe tier (never below 1 or half the base). slug => qty. */
function pj_mastered_need(int $uid, array $r, ?int $tier = null): array
{
    require_once __DIR__ . '/craft_mastery.php';
    $tier ??= craft_mastery_recipe_tier($uid, (int)($r['id'] ?? 0));
    $need = [];
    foreach (json_decode((string)$r['ingredients'], true) ?: [] as $slug => $q) $need[(string)$slug] = craft_mastery_qty(max(1, (int)$q), $tier);
    return $need;
}

/** Units one pal make gives: the output, plus the owner's category mastery bonus, plus the pal's own extra chance; never more than double the output. */
function pj_make_units(int $uid, string $cat, int $outputQty, int $palC, ?callable $rng = null): int
{
    require_once __DIR__ . '/craft_mastery.php';
    $base = max(1, $outputQty);
    $n = craft_mastery_yield($uid, $cat, $base);
    $roll = $rng ? $rng(100) : random_int(0, 99);
    if ($roll < pj_station_extra_pct($palC)) $n++;
    return min($base * 2, $n);
}

/** The scene object [id, label, globs] of an area, or null (only objects with a tag list count). */
function pj_station_object(string $area, string $obj): ?array
{
    require_once __DIR__ . '/craft_map.php';
    foreach (craft_scenes()[$area]['hot'] ?? [] as [$id, $label, , , , , $to]) if ($id === $obj && is_array($to)) return ['id' => $id, 'label' => $label, 'globs' => $to];
    return null;
}

/** Every station (area + object) with its label, for the board: [ 'cooking:stove' => ['Cooking', 'Stove'], ... ]. Potions have no building so are included. */
function pj_station_list(): array
{
    require_once __DIR__ . '/craft_map.php';
    $out = [];
    foreach (CRAFT_CATEGORIES as $area => [$label]) {
        if ($area === 'pantry') { $out['pantry:all'] = [$label, 'Whole station']; continue; }   // 2.7.06: the Pantry has jars, not objects: one pal for the whole room
        $first = true;
        foreach (craft_scenes()[$area]['hot'] ?? [] as [$id, $ol, , , , , $to]) if (is_array($to)) {
            if ($first) { $out[$area . ':all'] = [$label, 'Whole station']; $first = false; }   // 2.7.06: one pal for the whole station (every recipe category), listed first
            $out[$area . ':' . $id] = [$label, $ol];
        }
    }
    return $out;
}

// ---------------- the Pantry (2.7.06): a pal tends the jars ----------------

/** Send a pal to tend the whole Pantry: while the shift lasts it collects every ready jar and fills every free jar it has ingredients for (never-made preserves first). No energy. */
function pj_pantry_send(array $u, string $palUid, int $hours, bool $unequip): array
{
    $full = $hours === 0;   // 2.7.06 (Josh): full time = until you call the pal home
    $uid = (int)$u['id'];
    require_once __DIR__ . '/pantry.php';
    if (pantry_jar_limit($uid) < 1) return [false, 'You need a 🫙 Pantry on a Kitchen first.'];
    [$p, $err] = pj_can_send($u, $palUid, $unequip);
    if (!$p) return [false, $err];
    if (q_val("SELECT 1 FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND target LIKE 'pantry:%' AND state IN ('active','ready')", [$uid])) return [false, 'A pal is already working at the Pantry.'];
    if (!pj_station_all_recipes($uid, 'pantry')) return [false, 'You know no Pantry recipes yet.'];
    db()->beginTransaction();
    if (!pj_claim_pal($uid, $palUid, 'station')) { db()->rollBack(); return [false, $p['name'] . ' is already out.']; }
    db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $palUid, 'kind' => 'station', 'target' => 'pantry:all', 'plot_id' => null, 'day' => landmark_day(), 'tool' => 'jars',
        'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + ($full ? PJ_FULL_SECS : $hours * 3600)), 'last_tick' => now(), 'potions' => 0, 'state' => 'active',
        'result' => json_encode(['full' => $full, 'jars' => true, 'hp' => (int)$p['hp'], 'rounds' => 0, 'area' => 'pantry', 'obj' => 'Pantry', 'started' => 0, 'collected' => 0])]);
    db()->commit();
    $j = q_one("SELECT * FROM ppal_jobs WHERE user_id = ? AND pal_uid = ? AND state = 'active' ORDER BY id DESC LIMIT 1", [$uid, $palUid]);
    if ($j) pj_pantry_tick($uid, $j);
    return [true, $p['name'] . ' takes over the Pantry ' . ($full ? 'full time' : 'for ' . $hours . ' h') . ': it fills free jars from your satchel (new preserves first) and collects the ready ones, every game morning at 6am (whether or not you sleep).'];
}

/** A pal tending the Pantry checks the jars whenever you look at them (the Pantry page, the craft map, the Kitchen card), not only on the Jobs page: collect what is ready, refill what is free. */
function pj_settle_pantry(int $uid): void
{
    static $done = [];
    if (isset($done[$uid])) return;   // once a request
    $done[$uid] = true;
    try {
        if (!ppal_ensure()) return;
        if (!q_val("SELECT 1 FROM ppal_jobs WHERE user_id = ? AND state = 'active' AND kind = 'station' AND tool = 'jars'", [$uid])) return;
        pj_settle($uid);
    } catch (Throwable $e) {}
}

const PJ_PANTRY_MAX_MORNINGS = 40;   // most mornings one look catches up (the satchel runs dry long before)

/** The game day of the latest 06:00 this gnome's clock has reached: a sleep lands on 06:00 of the next day, and staying up past 06:00 reaches it by itself. */
function pj_morning_day(int $uid): int
{
    return gclock_morning_day($uid);
}

/**
 * One look at the Pantry for a tending pal. With the sleep-days clock on, the pal works at 06:00 game time, once for EVERY morning since its last pass
 * (whether or not the gnome slept: the morning is counted from the game clock, so a sleep at 05:59 and a sleep at noon each pass exactly one 06:00).
 * Each pass collects the jars ready that day and refills the free ones (never-made preserves first). With the clock off it is the old single pass per look.
 */
function pj_pantry_tick(int $uid, array $j): void
{
    require_once __DIR__ . '/pantry.php';
    require_once __DIR__ . '/crafting.php';
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$u) return;
    if (!gclock_on() || empty($j['id'])) { pj_pantry_pass($uid, $u, (int)($j['id'] ?? 0), null); return; }
    $raw = (string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$j['id']]);
    $cur = json_decode($raw, true) ?: [];
    $L = pj_morning_day($uid);
    $last = isset($cur['morning']) ? (int)$cur['morning'] : null;
    $days = $last === null ? [null] : ($L > $last ? range($last + 1, min($L, $last + PJ_PANTRY_MAX_MORNINGS)) : []);   // null = the first look: stock the jars today
    if (!$days) return;
    $cur['morning'] = $L; $cur['passes'] = (int)($cur['passes'] ?? 0) + count($days);
    if (q('UPDATE ppal_jobs SET result = ? WHERE id = ? AND result = ?', [json_encode($cur), $j['id'], $raw])->rowCount() !== 1) return;   // another tab took these mornings
    foreach ($days as $d) pj_pantry_pass($uid, $u, (int)$j['id'], $d);
}

/** One pass: collect the ready jars (as of game day $day, null = now), then start jars until the jars or the ingredients run out. */
function pj_pantry_pass(int $uid, array $u, int $jobId, ?int $day): void
{
    $collected = 0; $started = 0;
    if ($day === null) {
        foreach (pantry_jars_list($uid) as $jar) {
            if ($jar['left'] > 0) continue;
            [$ok, , $info] = pantry_collect_one($u, (int)$jar['id']);
            if ($ok) $collected += max(1, (int)($info['dishes'] ?? 1));
        }
    } else {
        [$rs, $rp] = [ '((ready_day IS NOT NULL AND ready_day <= ?) OR (ready_day IS NULL AND ready_at <= ?))', [$day, now()] ];
        foreach (q('SELECT id FROM pantry_jars WHERE user_id = ? AND collected_at IS NULL AND ' . $rs . ' ORDER BY id', array_merge([$uid], $rp))->fetchAll(PDO::FETCH_COLUMN) as $id) {
            [$ok, , $info] = pantry_collect_one($u, (int)$id, $day);
            if ($ok) $collected += max(1, (int)($info['dishes'] ?? 1));
        }
    }
    $plan = pj_station_order($uid, array_values(pj_station_all_recipes($uid, 'pantry')));
    for ($pass = 0; $pass < 30; $pass++) {
        $did = false;
        foreach ($plan as $rec) {
            if (pantry_free($uid, pantry_kind($rec)) < 1) continue;
            if (craft_fit(craft_stock($uid, (string)$rec['ingredients'], (int)$rec['id']), 0, 0) < 1) continue;
            [$ok] = pantry_start($u, $rec, 1, true, $day);
            if ($ok) { $started++; $did = true; }
        }
        if (!$did) break;
    }
    if (($collected || $started) && $jobId > 0) {
        $cur = json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$jobId]), true) ?: [];
        $cur['started'] = (int)($cur['started'] ?? 0) + $started; $cur['collected'] = (int)($cur['collected'] ?? 0) + $collected;
        q('UPDATE ppal_jobs SET result = ? WHERE id = ?', [json_encode($cur), $jobId]);
    }
}

/** 2.7.06: every known recipe of an area, whatever object makes it (a whole-station shift). id => recipe row. */
function pj_station_all_recipes(int $uid, string $area): array
{
    $out = [];
    foreach (craft_recipes($uid, $area) as $r) if ($r['known'] && recipe_shut_text($uid, (string)$r['slug']) === '') $out[(int)$r['id']] = $r;
    return $out;
}

/** 2.7.06: the order a pal tries recipes in: first the ones the gnome has never made (a new dish, a new preserve), then the rest by how little has been made, the list order breaking ties. */
function pj_station_order(int $uid, array $plan): array
{
    $made = [];
    foreach (q('SELECT recipe_id, made FROM user_recipes WHERE user_id = ?', [$uid])->fetchAll() as $m) $made[(int)$m['recipe_id']] = (int)$m['made'];
    $idx = array_keys($plan);
    usort($idx, fn($a, $b) => [$made[(int)$plan[$a]['id']] ?? 0, $a] <=> [$made[(int)$plan[$b]['id']] ?? 0, $b]);
    return array_map(fn($i) => $plan[$i], $idx);
}

/** Known recipes of an area that an object makes (rows from craft_recipes with 'ings'). */
function pj_station_recipes(int $uid, string $area, array $globs): array
{
    $out = [];
    foreach (craft_recipes($uid, $area) as $r) if ($r['known'] && recipe_shut_text($uid, (string)($r['slug'] ?? '')) === '' && craft_tag_match($globs, (string)($r['slug'] ?? ''))) $out[(int)$r['id']] = $r;
    return $out;
}

/**
 * Man a station: the pal works for $hours and makes what its object makes (mode 'all') or the chosen known recipes (up to 5), one make per
 * pj_station_minutes(). No energy is spent. Ingredients are taken NOW (one ledger, so recipes that share an item cannot both spend it); the output is
 * fixed now and arrives when the shift is collected. Cooking holds one of your pots.
 */
function pj_station_send(array $u, string $palUid, string $area, string $obj, string $mode, array $recipeIds, int $hours, bool $unequip = false, int $keep = 0): array
{
    $uid = (int)$u['id'];
    require_once __DIR__ . '/crafting.php';
    $fullOk = $area === 'pantry' || ($area === 'cooking' && ($obj === 'all' || $obj === ''));   // 2.7.06 (Josh): full time (hours 0) for a pal that keeps tending: the whole kitchen, the pantry
    if (!in_array($hours, PJ_TRIP_HOURS, true) && !($hours === 0 && $fullOk)) return [false, $fullOk ? 'Pick 1, 3 or 8 hours, or full time.' : 'Pick 1, 3 or 8 hours.'];
    if (!isset(CRAFT_CATEGORIES[$area])) return [false, 'Pals cannot work that area yet.'];
    if ($area === 'pantry') return pj_pantry_send($u, $palUid, $hours, $unequip);   // 2.7.06 (Josh): a pal tends the Pantry's jars
    $whole = ($obj === 'all' || $obj === '');   // 2.7.06 (Josh): one pal tends the WHOLE station, every recipe category it has; no object to pick
    $o = $whole ? ['id' => 'all', 'label' => CRAFT_CATEGORIES[$area][0], 'globs' => null] : pj_station_object($area, $obj);
    if (!$o) return [false, 'Pick a station.'];
    $stations = craft_stations($uid);
    if (($stations[$area] ?? 0) === 0) return [false, 'You need the building for that area first.'];
    [$p, $err] = pj_can_send($u, $palUid, $unequip);
    if (!$p) return [false, $err];
    $target = $area . ':' . ($whole ? 'all' : $obj);
    $passive = $area === 'cooking';   // pals only cook passively, in a pot of their own
    if ($passive && !cook_pots_on()) return [false, 'Pals cook in pots, and pots are switched off.'];
    if (!$passive) {   // a whole-station pal blocks the station's objects and the other way round
        $clash = $whole ? q_val("SELECT 1 FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND target LIKE ? AND state IN ('active','ready')", [$uid, $area . ':%'])
            : q_val("SELECT 1 FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND target IN (?, ?) AND state IN ('active','ready')", [$uid, $target, $area . ':all']);
        if ($clash) return [false, 'A pal is already working at the ' . $o['label'] . '.'];
    }
    if (!$passive && (int)q_val("SELECT COUNT(*) FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND day = ?", [$uid, landmark_day()]) >= pj_stations_per_day()) return [false, 'Your pals have worked enough shifts today (' . pj_stations_per_day() . ').'];
    $all = $whole ? pj_station_all_recipes($uid, $area) : pj_station_recipes($uid, $area, $o['globs']);
    if ($mode === 'chosen') {
        $ids = array_values(array_unique(array_map('intval', $recipeIds)));
        if (!$ids) return [false, 'Tick the recipes the pal should make, or pick "everything".'];
        if (count($ids) > 5) return [false, 'Pick up to 5 recipes.'];
        $plan = array_values(array_filter(array_map(fn($id) => $all[$id] ?? null, $ids)));
        if (count($plan) !== count($ids)) return [false, 'You can only pick recipes you know that this station makes.'];
    } else $plan = pj_station_order($uid, array_values($all));   // 2.7.06: what you have not made yet comes first
    if (!$plan) return [false, 'You know no recipes for the ' . $o['label'] . ' yet.'];
    $cookingArea = $area === 'cooking';
    if ($passive && $whole) {   // 2.7.06 (Josh): a whole-kitchen pal mans EVERY pot that is free (not one), whenever one frees up; full time or timed
        if (q_val("SELECT 1 FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND target = 'cooking:all' AND state IN ('active','ready')", [$uid])) return [false, 'A pal is already working the whole Kitchen.'];
        if ((int)($stations['cooking'] ?? 0) === 0 || cook_pot_limit($u) < 1) return [false, 'You need a Kitchen with a pot first.'];
        $keep = max(0, min(cook_pot_limit($u) - 1, $keep));
        $full = $hours === 0;
        $res = ['passive' => true, 'allpots' => true, 'full' => $full, 'keep' => $keep, 'hp' => (int)$p['hp'], 'rounds' => 0, 'area' => $area, 'obj' => $o['label'], 'served' => 0, 'cooks' => 0, 'skipped' => 0];
        if ($mode === 'chosen') $res['plans'] = array_map(fn($r) => (int)$r['id'], $plan);
        db()->beginTransaction();
        if (!pj_claim_pal($uid, $palUid, 'station')) { db()->rollBack(); return [false, $p['name'] . ' is already out.']; }
        db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $palUid, 'kind' => 'station', 'target' => 'cooking:all', 'plot_id' => null, 'day' => landmark_day(), 'tool' => 'passive',
            'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + ($full ? PJ_FULL_SECS : $hours * 3600)), 'last_tick' => now(), 'potions' => 0, 'state' => 'active', 'result' => json_encode($res)]);
        db()->commit();
        $jn = q_one("SELECT * FROM ppal_jobs WHERE user_id = ? AND pal_uid = ? AND state = 'active' ORDER BY id DESC LIMIT 1", [$uid, $palUid]);
        if ($jn) { $GLOBALS['pj_allpots_plan'] = null; pj_allpots_step($u, $jn, $res, time()); pj_passive_save($jn['id'], $res); }
        return [true, $p['name'] . ' takes over the Kitchen ' . ($full ? 'full time' : 'for ' . $hours . (gclock_on() ? ' game hours' : ' h')) . ': it keeps every pot' . ($keep > 0 ? ' but ' . $keep : '') . ' cooking (new dishes first, from anything in your satchel), checking every ' . intdiv(PJ_PASSIVE_TICK, 60) . ' game minutes. Call it home any time.' . gclock_pal_work_note()];
    }
    if ($passive) {   // one pal per pot: the pal holds it until the shift ends. The first recipe it can make now (else the first chosen) is its starting choice.
        if ((int)($stations['cooking'] ?? 0) === 0 || cook_pots_busy($uid) >= cook_pot_limit($u)) return [false, 'All your pots are busy. A pal needs a free pot.'];
        $kitchen3 = user_building_bonus($uid, 'kitchen')['feasts'];
        $first = $plan[0];
        foreach ($plan as $r) if ((!str_starts_with((string)$r['slug'], 'feast-') || $kitchen3) && craft_fit(craft_stock($uid, (string)$r['ingredients'], (int)$r['id']), 0, 0) > 0) { $first = $r; break; }
        db()->beginTransaction();
        if (!pj_claim_pal($uid, $palUid, 'station')) { db()->rollBack(); return [false, $p['name'] . ' is already out.']; }
        db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $palUid, 'kind' => 'station', 'target' => $target, 'plot_id' => null, 'day' => landmark_day(), 'tool' => 'passive',
            'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + $hours * 3600), 'last_tick' => now(), 'potions' => 0, 'state' => 'active',
            'result' => json_encode(['passive' => true, 'plan' => (int)$first['id'], 'hp' => (int)$p['hp'], 'rounds' => 0, 'area' => $area, 'obj' => $o['label'], 'served' => 0, 'cooks' => 0, 'skipped' => 0])]);
        db()->commit();
        return [true, $p['name'] . ' takes a pot for ' . $hours . (gclock_on() ? ' game hours' : ' h') . ' and cooks ' . (string)$first['out_name'] . ', checking it every ' . intdiv(PJ_PASSIVE_TICK, 60) . (gclock_on() ? ' game minutes' : ' min') . '. Change the dish on the pot, in your Kitchen.' . gclock_pal_work_note()];
    }
    $kitchen3 = !$cookingArea || user_building_bonus($uid, 'kitchen')['feasts'];
    $c = (int)$p['c'];
    $cap = max(1, intdiv($hours * 60, pj_station_minutes($c)));
    $have = [];
    foreach (q('SELECT i.slug, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ?', [$uid])->fetchAll() as $r) $have[(string)$r['slug']] = (int)$r['qty'];
    $rng = pj_rng(bin2hex(random_bytes(6)));
    $made = []; $takes = []; $makes = 0; $stopped = '';
    $outItem = [];
    $recipeMakes = [];   // recipe id => makes, counted into the owner's craft mastery when the shift is collected
    for ($guard = 0; $makes < $cap && $guard < 200; $guard++) {
        $did = false;
        foreach ($plan as $r) {
            if ($makes >= $cap) break;
            if (str_starts_with((string)$r['slug'], 'feast-') && !$kitchen3) continue;
            $need = pj_mastered_need($uid, $r);   // the owner's recipe mastery: lighter materials
            $ok = $need !== [];
            foreach ($need as $slug => $q) if (($have[(string)$slug] ?? 0) < (int)$q) { $ok = false; break; }
            if (!$ok) continue;
            foreach ($need as $slug => $q) { $have[(string)$slug] -= (int)$q; $takes[(string)$slug] = ($takes[(string)$slug] ?? 0) + (int)$q; }
            $n = pj_make_units($uid, $area, (int)$r['output_qty'], $c, $rng);   // category mastery yield + the pal's extra chance
            $made[(int)$r['output_item_id']] = ($made[(int)$r['output_item_id']] ?? 0) + $n;
            $outItem[(int)$r['output_item_id']] = (string)$r['out_name'];
            $recipeMakes[(int)$r['id']] = ($recipeMakes[(int)$r['id']] ?? 0) + 1;
            $makes++; $did = true;
            $xpBase = ($area === 'tools' ? 15 : 5);
            $xpTotal = ($xpTotal ?? 0) + $xpBase;
            $slugsMade[(string)$r['slug']] = ($slugsMade[(string)$r['slug']] ?? 0) + 1;
        }
        if (!$did) break;
    }
    if ($makes < 1) {
        $r0 = $plan[0];
        $stock = craft_stock($uid, (string)$r0['ingredients'], (int)$r0['id']);
        return [false, (craft_short_text($stock, 0, 999, 1) ?: 'Nothing in the plan can be made right now.') . ' Nothing was used.'];
    }
    db()->beginTransaction();
    foreach ($takes as $slug => $qty) {
        $iid = item_id_by_slug($slug);
        if (!$iid || !give_item($uid, $iid, -$qty)) { db()->rollBack(); return [false, 'Something changed in your satchel. Nothing was used.']; }
    }
    if (!pj_claim_pal($uid, $palUid, 'station')) { db()->rollBack(); return [false, $p['name'] . ' is already out.']; }
    $items = [];
    foreach ($made as $iid => $q) $items[] = [$iid, $q, $outItem[$iid]];
    $stopTxt = $makes < $cap ? 'Stopped after ' . $makes . ': out of ingredients for the rest.' : '';
    db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $palUid, 'kind' => 'station', 'target' => $target, 'plot_id' => null, 'day' => landmark_day(),
        'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + $hours * 3600), 'last_tick' => now(), 'potions' => 0, 'state' => 'active',
        'result' => json_encode(['items' => $items, 'makes' => $makes, 'recipes' => $recipeMakes, 'hp' => (int)$p['hp'], 'rounds' => 0, 'xp_base' => (int)($xpTotal ?? 0), 'area' => $area, 'obj' => $o['label'], 'stop' => $stopTxt])]);
    db()->commit();
    return [true, $p['name'] . ' takes the ' . $o['label'] . ' for ' . $hours . ' h: ' . $makes . ' make' . ($makes === 1 ? '' : 's') . ', no energy used.' . ($stopTxt !== '' ? ' ' . $stopTxt : '')];
}

// ---------------- shop shifts (3.0.06): a pal minds an NPC shop in a stop you have started mending ----------------

/**
 * Stops where a pal can work a shop shift: a stop place with an open NPC shop (not Mossbottom's) where at least one of the three bars (Repairs, Larder, Cheer) is above 0.
 * Returns list of ['lid','town','shop','shop_id','sum' (0..300),'busy' (a pal is already there)], by town name.
 */
function pj_shop_stops(int $uid): array
{
    require_once __DIR__ . '/stop_marks.php';
    $busy = array_flip(array_map(fn($t) => (int)substr((string)$t, 5), q("SELECT target FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND tool = 'shop' AND state IN ('active','ready')", [$uid])->fetchAll(PDO::FETCH_COLUMN)));
    $out = [];
    foreach (q("SELECT s.id AS shop_id, s.name AS shop, l.* FROM shops s JOIN locations l ON l.id = s.location_id WHERE s.open = 1 AND l.region <> ? AND l.kind <> 'hub' ORDER BY l.id, s.id", [HUB_REGION])->fetchAll() as $row) {
        $lid = (int)$row['id'];
        if (isset($out[$lid]) || !stop_is_place($row)) continue;   // one shop a stop: the first
        $sum = 0; foreach (array_keys(MARK_BARS) as $bar) $sum += mark_bar_get($uid, $lid, $bar);
        if ($sum < 1) continue;
        $out[$lid] = ['lid' => $lid, 'town' => (string)$row['name'], 'shop' => (string)$row['shop'], 'shop_id' => (int)$row['shop_id'], 'sum' => $sum, 'busy' => isset($busy[$lid])];
    }
    uasort($out, fn($a, $b) => strcmp($a['town'], $b['town']));
    return $out;
}

/** Petals for a shift: hours x (base + mending points x pj_shop_mend / 100) per hour, then +pj_shop_level_pct % per pal level above 1. At least 1. */
function pj_shop_pay(int $sum, int $palLevel, int $hours): int
{
    $perHour100 = pj_shop_base() * 100 + max(0, $sum) * pj_shop_mend();
    return max(1, intdiv($hours * $perHour100 * (100 + pj_shop_level_pct() * (max(1, $palLevel) - 1)), 10000));
}

/** Shop shifts started today (they also count in the station cap). */
function pj_shop_today(int $uid): int
{
    return (int)q_val("SELECT COUNT(*) FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND tool = 'shop' AND day = ?", [$uid, landmark_day()]);
}

/**
 * Send a pal to mind the NPC shop of a stop for $hours (1, 3 or 8). The pay is fixed now from how far the stop is mended and the pal's Crafting level; Collect pays it once.
 * One pal per stop; counts toward pj_stations_per_day and pj_shop_per_day. A station-kind job (tool 'shop', target 'shop:<location id>'), so settle, recall and collect are the station paths.
 */
function pj_shop_send(array $u, string $palUid, int $locId, int $hours, bool $unequip = false): array
{
    $uid = (int)$u['id'];
    if (!in_array($hours, PJ_TRIP_HOURS, true)) return [false, 'Pick 1, 3 or 8 hours.'];
    [$p, $err] = pj_can_send($u, $palUid, $unequip);
    if (!$p) return [false, $err];
    $stop = pj_shop_stops($uid)[$locId] ?? null;
    if (!$stop) return [false, 'Pals can only work a shop in a town where you have started mending something.'];
    if (pj_station_today($uid) >= pj_stations_per_day()) return [false, 'Your pals have worked enough shifts today (' . pj_stations_per_day() . ').'];
    if (pj_shop_today($uid) >= pj_shop_per_day()) return [false, 'Your pals have minded enough shops today (' . pj_shop_per_day() . ').'];
    db()->beginTransaction();
    if ($stop['busy'] || q_val("SELECT 1 FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND target = ? AND state IN ('active','ready')", [$uid, 'shop:' . $locId])) { db()->rollBack(); return [false, 'A pal is already working at ' . $stop['shop'] . '.']; }
    if (!pj_claim_pal($uid, $palUid, 'station')) { db()->rollBack(); return [false, $p['name'] . ' is already out.']; }
    $pay = pj_shop_pay((int)$stop['sum'], (int)$p['c'], $hours);
    db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $palUid, 'kind' => 'station', 'target' => 'shop:' . $locId, 'plot_id' => null, 'day' => landmark_day(), 'tool' => 'shop',
        'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + $hours * 3600), 'last_tick' => now(), 'potions' => 0, 'state' => 'active',
        'result' => json_encode(['coins' => $pay, 'items' => [], 'xp_base' => $hours * pj_shop_xp_hour(), 'hp' => (int)$p['hp'], 'rounds' => 0, 'area' => 'shop', 'obj' => $stop['shop'], 'town' => $stop['town'], 'hours' => $hours, 'mend' => (int)$stop['sum']])]);
    db()->commit();
    return [true, $p['name'] . ' goes to mind ' . $stop['shop'] . ' in ' . $stop['town'] . ' for ' . $hours . ' h. Pays about ' . money($pay) . '.'];
}

function pj_station_today(int $uid): int
{
    return (int)q_val("SELECT COUNT(*) FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND day = ?", [$uid, landmark_day()]);
}

// ---------------- passive cooking: a pal tends one pot ----------------

/**
 * Craft mastery: a pal's finished makes count for the owner like their own (user_recipes.made, same column crafting.php raises).
 * Only recipes the owner knows (a row exists). Called once per shift, from the collect that flips the job ready -> done.
 */
function pj_count_makes(int $uid, array $recipes): void
{
    foreach ($recipes as $rid => $n) {
        if ((int)$n > 0) q('UPDATE user_recipes SET made = made + ? WHERE user_id = ? AND recipe_id = ?', [(int)$n, $uid, (int)$rid]);
    }
}

/** Unix time of a stored UTC datetime. */
function pj_ts(string $d): int { return (int)strtotime($d . ' UTC'); }

/**
 * One check of a tending pal at time $t: serve the pal's pot if it is done, then, if the pot is free, start one make of the chosen recipe (the pal's
 * 'plan' in the job result). Missing ingredients or an unknown recipe just skip this check. One make per cook, so output follows pot time and stock.
 * $r (the job result) is updated in place: served (dishes), cooks, skipped, pal_xp.
 */
function pj_passive_step(array $u, array $j, array &$r, int $t): void
{
    if ((string)$j['target'] === 'cooking:all') { pj_allpots_step($u, $j, $r, $t); return; }   // 2.7.06: the whole-kitchen pal
    $uid = (int)$u['id'];
    require_once __DIR__ . '/crafting.php';
    $pot = q_one('SELECT * FROM cook_pots WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $j['pal_uid']]);
    if ($pot) {
        if (pj_ts((string)$pot['ready_at']) > $t) return;   // still cooking
        [$ok, , $info] = cook_collect_one($u, (int)$pot['id'], true);
        if ($ok) { $r['served'] = (int)($r['served'] ?? 0) + (int)$info['dishes']; $r['cooks'] = (int)($r['cooks'] ?? 0) + 1; $r['pal_xp'] = (int)($r['pal_xp'] ?? 0) + 3; $r['last'] = (string)$info['name']; }
    }
    $rid = (int)($r['plan'] ?? 0);
    $rec = $rid > 0 ? q_one('SELECT r.* FROM recipes r JOIN user_recipes ur ON ur.recipe_id = r.id AND ur.user_id = ? WHERE r.id = ?', [$uid, $rid]) : null;
    if (!$rec) { $r['skipped'] = (int)($r['skipped'] ?? 0) + 1; return; }
    if (str_starts_with((string)$rec['slug'], 'feast-') && !user_building_bonus($uid, 'kitchen')['feasts']) { $r['skipped'] = (int)($r['skipped'] ?? 0) + 1; return; }
    $stock = craft_stock($uid, (string)$rec['ingredients'], (int)$rec['id']);
    if (craft_fit($stock, 0, 0) < 1) { $r['skipped'] = (int)($r['skipped'] ?? 0) + 1; return; }
    require_once __DIR__ . '/gourmand.php';
    $pal = pj_pal($uid, (string)$j['pal_uid']);
    $score = gourmand_dish_score($u, $stock);
    db()->beginTransaction();
    foreach ($stock as $s) if ($s['id'] < 1 || !give_item($uid, $s['id'], -$s['qty'])) { db()->rollBack(); $r['skipped'] = (int)($r['skipped'] ?? 0) + 1; return; }
    $dishes = pj_make_units($uid, 'cooking', (int)$rec['output_qty'], $pal ? (int)$pal['c'] : 1);
    db_insert('cook_pots', ['user_id' => $uid, 'recipe_id' => $rid, 'makes' => 1, 'dishes' => $dishes, 'started_at' => gmdate('Y-m-d H:i:s', $t),
        'ready_at' => gmdate('Y-m-d H:i:s', $t + cook_seconds($u, $rec)), 'score' => $score, 'pal_uid' => (string)$j['pal_uid']]);
    db()->commit();
}

/**
 * 2.7.06 (Josh): one check of a whole-kitchen pal at time $t. It serves every one of ITS pots that is done, then starts a make in each pot that is free
 * (the gnome's own pots are left alone; "keep" pots stay free for the gnome). Dishes: first the ones you have never made, then the ones made least, from
 * anything in the satchel; a pin set on a pot (r.plan) goes first; "chosen" recipes (r.plans) limit the list. Two pots in one check start different dishes when they can.
 */
function pj_allpots_step(array $u, array $j, array &$r, int $t): void
{
    $uid = (int)$u['id'];
    require_once __DIR__ . '/crafting.php';
    require_once __DIR__ . '/gourmand.php';
    $palUid = (string)$j['pal_uid'];
    foreach (q('SELECT * FROM cook_pots WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $palUid])->fetchAll() as $pot) {
        if (pj_ts((string)$pot['ready_at']) > $t) continue;
        [$ok, , $info] = cook_collect_one($u, (int)$pot['id'], true);
        if ($ok) { $r['served'] = (int)($r['served'] ?? 0) + (int)$info['dishes']; $r['cooks'] = (int)($r['cooks'] ?? 0) + 1; $r['pal_xp'] = (int)($r['pal_xp'] ?? 0) + 3; $r['last'] = (string)$info['name']; }
    }
    $free = cook_pot_limit($u) - cook_pots_busy($uid) - max(0, (int)($r['keep'] ?? 0));
    if ($free < 1) return;
    $plan = $GLOBALS['pj_allpots_plan'] ?? null;
    if ($plan === null) {
        $all = pj_station_all_recipes($uid, 'cooking');
        $plan = !empty($r['plans']) ? array_values(array_filter(array_map(fn($id) => $all[(int)$id] ?? null, (array)$r['plans']))) : pj_station_order($uid, array_values($all));
        $pin = (int)($r['plan'] ?? 0);
        if ($pin > 0) usort($plan, fn($a, $b) => ((int)$b['id'] === $pin) <=> ((int)$a['id'] === $pin));   // stable enough: the pin first
        $GLOBALS['pj_allpots_plan'] = $plan;
    }
    $feasts = user_building_bonus($uid, 'kitchen')['feasts'];
    $pal = pj_pal($uid, $palUid);
    $used = [];
    for ($i = 0; $i < $free; $i++) {
        $pick = null; $stock = null;
        foreach ([false, true] as $again) {
            foreach ($plan as $rc) {
                if (!$again && isset($used[(int)$rc['id']])) continue;
                if (str_starts_with((string)$rc['slug'], 'feast-') && !$feasts) continue;
                $st = craft_stock($uid, (string)$rc['ingredients'], (int)$rc['id']);
                if (craft_fit($st, 0, 0) < 1) continue;
                $pick = $rc; $stock = $st; break 2;
            }
        }
        if (!$pick) { $r['skipped'] = (int)($r['skipped'] ?? 0) + 1; return; }
        $rec = q_one('SELECT * FROM recipes WHERE id = ?', [(int)$pick['id']]);
        if (!$rec) return;
        $score = gourmand_dish_score($u, $stock);
        db()->beginTransaction();
        foreach ($stock as $s) if ($s['id'] < 1 || !give_item($uid, $s['id'], -$s['qty'])) { db()->rollBack(); $r['skipped'] = (int)($r['skipped'] ?? 0) + 1; return; }
        $dishes = pj_make_units($uid, 'cooking', (int)$rec['output_qty'], $pal ? (int)$pal['c'] : 1);
        db_insert('cook_pots', ['user_id' => $uid, 'recipe_id' => (int)$rec['id'], 'makes' => 1, 'dishes' => $dishes, 'started_at' => gmdate('Y-m-d H:i:s', $t),
            'ready_at' => gmdate('Y-m-d H:i:s', $t + cook_seconds($u, $rec)), 'score' => $score, 'pal_uid' => $palUid]);
        db()->commit();
        $used[(int)$pick['id']] = true;
    }
}

/** Catch a passive job up on its 10-minute checks (never past its end). The last_tick claim makes two tabs run each check once. */
function pj_passive_tick(int $uid, array $j): void
{
    $last = pj_ts((string)$j['last_tick']);
    $n = min(PJ_PASSIVE_MAX, intdiv(min(time(), pj_ts((string)$j['ends_at'])) - $last, PJ_PASSIVE_TICK));
    if ($n < 1) return;
    if (q('UPDATE ppal_jobs SET last_tick = ? WHERE id = ? AND state = \'active\' AND last_tick = ?', [gmdate('Y-m-d H:i:s', $last + $n * PJ_PASSIVE_TICK), $j['id'], $j['last_tick']])->rowCount() !== 1) return;
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$u) return;
    $r = json_decode((string)$j['result'], true) ?: [];
    $GLOBALS['pj_allpots_plan'] = null;   // 2.7.06: the whole-kitchen pal works out its dish list once per catch-up
    for ($k = 1; $k <= $n; $k++) pj_passive_step($u, $j, $r, $last + $k * PJ_PASSIVE_TICK);
    pj_passive_save($j['id'], $r);
}

/** Save the counters without overwriting a recipe change made in the meantime. */
function pj_passive_save($jobId, array $r): void
{
    $cur = json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$jobId]), true) ?: [];
    foreach (['served', 'cooks', 'skipped', 'pal_xp', 'last', 'lost'] as $k) if (isset($r[$k])) $cur[$k] = $r[$k];
    q('UPDATE ppal_jobs SET result = ? WHERE id = ?', [json_encode($cur), $jobId]);
}

/** A passive shift is over: serve a finished pot, then let go of any pot still cooking (it becomes the gnome's own to collect). */
function pj_passive_finish(int $uid, int $jobId, bool $recall = false): void
{
    $j = q_one('SELECT * FROM ppal_jobs WHERE id = ?', [$jobId]);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$j || !$u) return;
    require_once __DIR__ . '/crafting.php';
    $r = json_decode((string)$j['result'], true) ?: [];
    $palNow = gclock_pal_now($uid);   // sleep-days: the pal work clock (real time with the clock off)
    foreach (q('SELECT * FROM cook_pots WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $j['pal_uid']])->fetchAll() as $pot) {   // 2.7.06: a whole-kitchen pal has several
        if (pj_ts((string)$pot['ready_at']) > $palNow) continue;
        [$ok, , $info] = cook_collect_one($u, (int)$pot['id'], true);
        if ($ok) { $r['served'] = (int)($r['served'] ?? 0) + (int)$info['dishes']; $r['cooks'] = (int)($r['cooks'] ?? 0) + 1; $r['pal_xp'] = (int)($r['pal_xp'] ?? 0) + 3; $r['last'] = (string)$info['name']; }
    }
    if ($recall) foreach (q('SELECT * FROM cook_pots WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $j['pal_uid']])->fetchAll() as $pot) {   // recalled mid-cook: half the dishes of each pot are lost
        $half = intdiv((int)$pot['dishes'], 2);
        if ($half < 1) q('UPDATE cook_pots SET collected_at = ? WHERE id = ?', [now(), $pot['id']]);
        else q('UPDATE cook_pots SET dishes = ? WHERE id = ?', [$half, $pot['id']]);
        $r['lost'] = (int)($r['lost'] ?? 0) + (int)$pot['dishes'] - $half;
    }
    // sleep-days: a pot the pal leaves behind used to keep its real-time ready_at and finished while the game clock stood still; it now cooks on the gnome's own clock
    if (gclock_on()) foreach (q('SELECT id, ready_at FROM cook_pots WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $j['pal_uid']])->fetchAll() as $pot) gclock_pot_release($uid, (int)$pot['id'], pj_ts((string)$pot['ready_at']) - $palNow);
    q('UPDATE cook_pots SET pal_uid = NULL WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $j['pal_uid']]);
    pj_passive_save($jobId, $r);
}

/** Change what a tending pal cooks next. It keeps the choice until changed or the shift ends. Returns [ok, message]. */
function pj_pot_set_recipe(array $u, int $jobId, int $recipeId): array
{
    $uid = (int)$u['id'];
    if (!ppal_ensure()) return [false, 'Pals are not available.'];
    pj_settle($uid);
    $j = q_one("SELECT * FROM ppal_jobs WHERE id = ? AND user_id = ? AND kind = 'station' AND tool = 'passive' AND state = 'active'", [$jobId, $uid]);
    if (!$j) return [false, 'That pal is not tending a pot any more.'];
    [$ar, $ob] = array_pad(explode(':', (string)$j['target'], 2), 2, '');
    require_once __DIR__ . '/crafting.php';
    if ($ob === 'all') {   // 2.7.06: the whole-kitchen pal: a pick is the dish it starts first, not its only dish
        $allr = pj_station_all_recipes($uid, $ar);
        if (!isset($allr[$recipeId])) return [false, 'You can only pick a recipe you know.'];
        $cur = json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$jobId]), true) ?: [];
        $cur['plan'] = $recipeId;
        q('UPDATE ppal_jobs SET result = ? WHERE id = ?', [json_encode($cur), $jobId]);
        $p = pj_pal($uid, (string)$j['pal_uid']);
        return [true, ($p['name'] ?? 'Your pal') . ' will start ' . (string)$allr[$recipeId]['out_name'] . ' first in any free pot.'];
    }
    $o = pj_station_object($ar, $ob);
    $all = $o ? pj_station_recipes($uid, $ar, $o['globs']) : [];
    if (!isset($all[$recipeId])) return [false, 'You can only pick a recipe you know that this station makes.'];
    $cur = json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$jobId]), true) ?: [];
    $cur['plan'] = $recipeId;
    q('UPDATE ppal_jobs SET result = ? WHERE id = ?', [json_encode($cur), $jobId]);
    $p = pj_pal($uid, (string)$j['pal_uid']);
    return [true, ($p['name'] ?? 'Your pal') . ' will cook ' . (string)$all[$recipeId]['out_name'] . ' next.'];
}

// ---------------- delve re-runs ----------------

/** Delves this gnome has cleared at least once: list of landmark rows (id, name, level, landscape) with clears. */
function pj_cleared_delves(int $uid): array
{
    $out = [];
    foreach (q("SELECT l.id, l.name, l.location_id, c.clears FROM landmark_clears c JOIN landmarks l ON l.id = c.landmark_id
                WHERE c.user_id = ? AND l.kind = 'delve' ORDER BY l.name", [$uid])->fetchAll() as $r) {
        $lm = landmark_at((int)$r['location_id']);   // the level comes from the side road to it
        $r['level'] = (int)($lm['level'] ?? 1);
        $r['landscape'] = (string)($lm['landscape'] ?? 'forest');
        $out[] = $r;
    }
    return $out;
}

/** Roll a delve re-run: 5 rooms; each is a fight against the delve's level. The chest pays about 60% of a real clear and never gives first-clear extras. */
function pj_roll_delve(array $p, array $lm, int|array $potions, string $seed): array
{
    $pack = pj_pack_of($potions); $packed = $pack;
    $rng = pj_rng($seed);
    $pal = $p['pal'];
    $a = $p['a'];
    $lvl = max(1, (int)$lm['level']);
    $hp = $p['hp'];
    $used = 0;
    $log = [];
    $rooms = 0;
    $fainted = false;
    for ($r = 1; $r <= DELVE_ROOMS; $r++) {
        $power = (int)$pal['grit'] + (int)$pal['nimble'] + 2 * $a;
        $foe = $lvl + $r;
        $win = max(25, min(92, 55 + 5 * ($power - $foe)));
        if ($rng(100) >= $win) {
            $dmg = 3 + $rng(4) + intdiv($foe, 3);
            $hp -= $dmg;
            $log[] = 'Room ' . $r . ': a tough fight, -' . $dmg . ' HP.';
        } else {
            $log[] = 'Room ' . $r . ': cleared.';
        }
        while ($hp > 0 && $hp <= intdiv($p['max'] * 4, 10) && array_sum($pack) > 0) {
            $used++; $hp = min($p['max'], $hp + pj_pack_drink($pack, (int)$p['max'])); $log[] = 'Drank a potion.';
        }
        if ($hp <= 0) { $hp = 0; $fainted = true; $log[] = 'Out of HP: heading home.'; break; }
        $rooms = $r;
    }
    $coins = 0; $items = [];
    if (!$fainted) {
        $coins = (int)round(random_int(20 + 5 * $lvl, 40 + 10 * $lvl) * max(0, (int)setting('ppal_delve_coin_pct')) / 100);
        $n = 1 + ($rng(100) < 50 ? 1 : 0);
        for ($i = 0; $i < $n; $i++) {
            $rare = $rng(100) < (int)round((20 + $lvl) * pj_rare_mult($a));   // v2.3.3: odds grow with Adventuring, no gate
            $it = q_one("SELECT i.id, i.name FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1 AND g.rarity = ? ORDER BY " . sql_random() . ' LIMIT 1', [$rare ? 'rare' : 'uncommon']);
            if ($it) $items[(int)$it['id']] = [(int)$it['id'], ($items[(int)$it['id']][1] ?? 0) + 1, (string)$it['name']];
        }
    }
    return ['rounds' => $rooms, 'coins' => $coins, 'items' => array_values($items), 'hp' => $hp, 'fainted' => $fainted, ...pj_pack_report($packed, $pack), 'log' => $log];
}

/** How a pal picks its way on a route, by calling: first kind in the list wins (Wayfinder the safe way, Thornblade the fights). Others go as the seed falls. */
const PJ_ROUTE_PREF = [
    'wayfinder' => ['shrine', 'treasure', 'mole', 'puzzle', 'mystery', 'fight'],
    'thornblade' => ['fight', 'treasure', 'mystery', 'puzzle', 'mole', 'shrine'],
];

/**
 * Delve redo (setting delve_v2 on): the pal walks today's route of the delve (dv_route, the same route the gnome sees today) with no screen.
 * Every row but the guardian's: a fight floor is two fights, a mystery or puzzle floor a trap, a treasure floor an extra find, a shrine heals, Mo finds
 * a few Petals. The pal turns back at the guardian's hall (never fights it) and brings home about 60% of a clear, as before.
 * Same result keys as pj_roll_delve ('rounds' is scaled to DELVE_ROOMS so the time out and the XP stay the same), plus 'path' (the node kinds taken).
 */
function pj_roll_delve_route(array $p, array $lm, int|array $potions, string $seed, string $routeSeed): array
{
    $pack = pj_pack_of($potions); $packed = $pack;
    require_once __DIR__ . '/delve_v2.php';
    $rng = pj_rng($seed);
    $pal = $p['pal'];
    $a = $p['a'];
    $lvl = max(1, (int)$lm['level']);
    $route = dv_route($routeSeed, dv2_slug($lm), dv_stages($lvl));
    $pref = PJ_ROUTE_PREF[$pal['calling'] ?? ''] ?? null;
    $power = (int)$pal['grit'] + (int)$pal['nimble'] + 2 * $a;
    $hp = $p['hp'];
    $used = 0;
    $log = [];
    $path = [];
    $done = 0;
    $fainted = false;
    $extraFinds = 0;
    $moleCoins = 0;
    $walk = $route['stages'] - 1;   // the guardian's row is left alone
    $at = null;
    for ($r = 0; $r < $walk && !$fainted; $r++) {
        $choices = dv_route_choices($route, $at);
        if (!$choices) break;
        if ($pref) {
            usort($choices, fn($x, $y) => array_search(dv_route_node($route, $x)['kind'], $pref, true) <=> array_search(dv_route_node($route, $y)['kind'], $pref, true));
            $at = $choices[0];
        } else {
            $at = $choices[$rng(count($choices))];
        }
        $kind = dv_route_node($route, $at)['kind'];
        $path[] = $kind;
        $foe = $lvl + $r + 1;
        $label = 'Stage ' . ($r + 1) . ' (' . $kind . ')';
        if ($kind === 'fight') {
            for ($k = 0; $k < 2; $k++) {
                $win = max(25, min(92, 55 + 5 * ($power - $foe)));
                if ($rng(100) >= $win) { $dmg = 3 + $rng(4) + intdiv($foe, 3); $hp -= $dmg; $log[] = $label . ': a tough fight, -' . $dmg . ' HP.'; }
                else $log[] = $label . ': won a fight.';
            }
        } elseif ($kind === 'mystery' || $kind === 'puzzle') {
            if ($rng(100) < 35) { $dmg = 2 + $rng(3) + intdiv($foe, 4); $hp -= $dmg; $log[] = $label . ': sprang a trap, -' . $dmg . ' HP.'; }
            else $log[] = $label . ': slipped past a trap.';
        } elseif ($kind === 'treasure') {
            $extraFinds++;
            $log[] = $label . ': found a cache.';
        } elseif ($kind === 'shrine') {
            $hp = $p['max'];
            $log[] = $label . ': rested at the shrine.';
        } else {
            $moleCoins += 5 + $lvl;
            $log[] = $label . ': Mo the mole found a few Petals.';
        }
        while ($hp > 0 && $hp <= intdiv($p['max'] * 4, 10) && array_sum($pack) > 0) {
            $used++; $hp = min($p['max'], $hp + pj_pack_drink($pack, (int)$p['max'])); $log[] = 'Drank a potion.';
        }
        if ($hp <= 0) { $hp = 0; $fainted = true; $log[] = 'Out of HP: heading home.'; break; }
        $done = $r + 1;
    }
    if (!$fainted) $log[] = 'Turned back at the guardian’s hall with the loot.';
    $coins = 0;
    $items = [];
    if (!$fainted) {
        $coins = (int)round(random_int(20 + 5 * $lvl, 40 + 10 * $lvl) * max(0, (int)setting('ppal_delve_coin_pct')) / 100) + $moleCoins;
        $n = 1 + ($rng(100) < 50 ? 1 : 0) + $extraFinds;
        for ($i = 0; $i < $n; $i++) {
            $rare = $rng(100) < 20 + $lvl && $a >= 5;
            $it = q_one("SELECT i.id, i.name FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1 AND g.rarity = ? ORDER BY " . sql_random() . ' LIMIT 1', [$rare ? 'rare' : 'uncommon']);
            if ($it) $items[(int)$it['id']] = [(int)$it['id'], ($items[(int)$it['id']][1] ?? 0) + 1, (string)$it['name']];
        }
    }
    $rounds = $walk > 0 ? (int)round(DELVE_ROOMS * $done / $walk) : 0;
    return ['rounds' => $rounds, 'coins' => $coins, 'items' => array_values($items), 'hp' => $hp, 'fainted' => $fainted, ...pj_pack_report($packed, $pack), 'log' => $log, 'path' => $path];
}

function pj_delve_send(array $u, string $palUid, int $lmId, int $potions, bool $unequip = false, array $more = []): array
{
    $uid = (int)$u['id'];
    $pack = pj_pack($potions, $more); $potions = array_sum($pack);   // v2.5.49
    $lm = null;
    foreach (pj_cleared_delves($uid) as $d) if ((int)$d['id'] === $lmId) $lm = $d;
    if (!$lm) return [false, 'Your pal can only re-run a delve you have cleared yourself.'];
    [$p, $err] = pj_can_send($u, $palUid, $unequip);
    if (!$p) return [false, $err];
    if (pj_runs_today($uid) >= pj_runs_per_day()) return [false, 'Your pals have done enough trips and delves for today (' . pj_runs_per_day() . ').'];
    if (q_val("SELECT 1 FROM ppal_jobs WHERE user_id = ? AND kind = 'delve' AND target = ? AND day = ?", [$uid, (string)$lmId, landmark_day()])) return [false, 'That delve needs a day to settle.'];
    if (!pj_take_pack($uid, $pack)) return [false, 'You do not have ' . pj_pack_words($pack) . '.'];
    if (!pj_claim_pal($uid, $palUid, 'delve')) { pj_give_pack($uid, $pack); return [false, $p['name'] . ' is already out.']; }
    require_once __DIR__ . '/delve_map.php';
    if (dv_on()) {
        require_once __DIR__ . '/delve_v2.php';
        $res = pj_roll_delve_route($p, $lm, $pack, bin2hex(random_bytes(6)), dv2_seed($uid, $lmId));
    } else {
        $res = pj_roll_delve($p, $lm, $pack, bin2hex(random_bytes(6)));
    }
    $res['potions_back'] = $potions - $res['potions_used'];
    $res['pack_back'] = pj_pack_left($res);
    $secs = $res['fainted'] ? max(600, (int)(3600 * $res['rounds'] / DELVE_ROOMS)) : 3600;
    db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $palUid, 'kind' => 'delve', 'target' => (string)$lmId, 'plot_id' => null, 'day' => landmark_day(), 'tool' => null,
        'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + $secs), 'last_tick' => now(), 'potions' => $potions, 'state' => 'active', 'result' => json_encode($res)]);
    return [true, $p['name'] . ' goes down ' . $lm['name'] . '. Back in ' . pj_ago($secs) . '.'];
}

// ---------------- collect ----------------

/**
 * Collect a ready trip or delve: the claim UPDATE (ready to done) comes first, so a double click pays once. Returns [ok, lines, head].
 * head (v2.3.3) is the receipt title ("Bramble is back from the forest."); lines are the receipt, faint first so a small haul makes sense.
 */
function pj_collect(array $u, int $jobId): array
{
    $uid = (int)$u['id'];
    pj_settle($uid);
    $j = q_one('SELECT * FROM ppal_jobs WHERE id = ? AND user_id = ?', [$jobId, $uid]);
    if (!$j || $j['state'] !== 'ready') return [false, ['Nothing to collect.'], ''];
    if (q("UPDATE ppal_jobs SET state = 'done' WHERE id = ? AND state = 'ready'", [$jobId])->rowCount() !== 1) return [false, ['Already collected.'], ''];
    $r = json_decode((string)$j['result'], true) ?: [];
    $p = pj_pal($uid, (string)$j['pal_uid']);
    $name = $p ? $p['name'] : 'Your pal';
    $where = $j['kind'] === 'delve' ? (string)(q_val('SELECT name FROM landmarks WHERE id = ?', [(int)$j['target']]) ?: 'the delve')
        : 'the ' . strtolower((string)(LANDSCAPES[$j['target']][1] ?? 'wilds'));
    $fainted = !empty($r['fainted']);
    $isStation = $j['kind'] === 'station';
    $isPassive = $isStation && ($j['tool'] ?? '') === 'passive';
    $head = $isStation ? $name . ' finished a shift at the ' . (string)($r['obj'] ?? 'station') . '.' : ($fainted ? $name . ' came home early from ' . $where . '.' : $name . ' is back from ' . $where . '.');
    $lines = [];
    $tot = ['coins' => 0, 'items' => [], 'axp' => 0, 'cxp' => 0, 'used' => 0, 'back' => 0, 'served' => 0];   // v2.5: totals, so Collect all can show one chest and a few chips
    if ($fainted) $lines[] = '😵 Out of HP, so ' . $name . ' turned back. Let them rest or give a potion.';
    if (!empty($r['coins'])) { give_petals($uid, (int)$r['coins'], ($j['tool'] ?? '') === 'shop' ? 'pal shop shift' : 'pal delve'); $tot['coins'] += (int)$r['coins']; $lines[] = '💰 ' . money((int)$r['coins']); }
    foreach ($r['items'] ?? [] as [$iid, $qty, $iname]) { give_item($uid, (int)$iid, (int)$qty); $tot['items'][(int)$iid] = ($tot['items'][(int)$iid] ?? 0) + (int)$qty; $lines[] = '🎁 ' . $iname . ' ×' . (int)$qty; }
    if ($isStation && ($j['tool'] ?? '') === 'jars') {   // 2.7.06: a pal that tended the Pantry's jars (what it collected is already in the satchel)
        $lines[] = '🫙 ' . $name . ' started ' . (int)($r['started'] ?? 0) . ' jar' . ((int)($r['started'] ?? 0) === 1 ? '' : 's') . ' and collected ' . (int)($r['collected'] ?? 0) . ' preserve' . ((int)($r['collected'] ?? 0) === 1 ? '' : 's') . ' (already in your satchel). Jars still ripening are yours to collect.';
        return [true, $lines, $head, $tot];
    }
    if ($isStation && ($j['tool'] ?? '') === 'shop') {   // 3.0.06: a shop shift: the pay is above, the pal's Crafting XP here
        if (!empty($r['recalled'])) $lines[] = 'ℹ️ Called home early: half of the pay so far.';
        if ($p && ($px = (int)($r['xp_base'] ?? 0)) > 0) { pj_add_c_xp($uid, $p['key'], $px); $tot['cxp'] += $px; $lv = pj_level($p['cxp'] + $px); $lines[] = '⭐ +' . $px . ' Crafting XP for ' . $p['name'] . ($lv > $p['c'] ? ': now level ' . $lv . '!' : ''); }
        return [true, $lines, $head, $tot];
    }
    if ($isPassive) {
        $tot['served'] = (int)($r['served'] ?? 0);
        $lines[] = !empty($r['cooks']) ? '🍲 ' . $name . ' served ' . (int)$r['served'] . ' dish' . ((int)$r['served'] === 1 ? '' : 'es') . ' from ' . (int)$r['cooks'] . ' cook' . ((int)$r['cooks'] === 1 ? '' : 's') . ' (already in your satchel).' : '🍃 Nothing was cooked.';
        if (!empty($r['lost'])) $lines[] = 'ℹ️ Called home early: ' . (int)$r['lost'] . ' dish' . ((int)$r['lost'] === 1 ? '' : 'es') . ' in the pot were lost.';
        if (!empty($r['skipped'])) $lines[] = 'ℹ️ ' . (int)$r['skipped'] . ' check' . ((int)$r['skipped'] === 1 ? '' : 's') . ' skipped: missing ingredients or no dish chosen.';
        if ($p && ($px = (int)($r['pal_xp'] ?? 0)) > 0) { pj_add_c_xp($uid, $p['key'], $px); $tot['cxp'] += $px; $lv = pj_level($p['cxp'] + $px); $lines[] = '⭐ +' . $px . ' Crafting XP for ' . $p['name'] . ($lv > $p['c'] ? ': now level ' . $lv . '!' : ''); }
        return [true, $lines, $head, $tot];
    }
    if (empty($r['coins']) && empty($r['items'])) $lines[] = $isStation ? '🍃 Nothing was made.' : '🍃 No finds this time.';
    if (!empty($r['recalled'])) $lines[] = 'ℹ️ Called home early: half of what was earned so far.';
    if ($isStation && !empty($r['stop'])) $lines[] = 'ℹ️ ' . $r['stop'];
    $used = (int)($r['potions_used'] ?? 0);
    $back = (int)($r['potions_back'] ?? 0);
    if (!empty($r['pack'])) pj_give_pack($uid, (array)($r['pack_back'] ?? []));   // v2.5.49: each tier goes back as itself
    elseif ($back) give_item($uid, pj_potion_id(), $back);
    $tot['used'] = $used; $tot['back'] = $back;
    if ($used || $back) $lines[] = '🧪 ' . ($used ? 'Drank ' . $used . ' potion' . ($used > 1 ? 's' : '') : '') . ($used && $back ? ', ' : '') . ($back ? $back . ' back in your satchel' : '') . '.';
    if ($isStation && !empty($r['recipes'])) pj_count_makes($uid, (array)$r['recipes']);   // craft mastery: the pal's makes count for the owner
    if ($isStation && $p) {   // v2.4.61: the XP of those makes is split: half to the gnome (Crafting XP), half to the pal's Crafting skill
        $base = (int)($r['xp_base'] ?? 0); $palXp = intdiv($base, 2); $gnomeXp = $base - $palXp;
        if ($gnomeXp > 0) { [$gx] = add_action_xp($uid, $gnomeXp, 'Crafting', (int)$u['level']); $tot['cxp'] += $gx; $lines[] = '⭐ +' . $gx . ' Crafting XP for you'; }
        if ($palXp > 0) { pj_add_c_xp($uid, $p['key'], $palXp); $tot['cxp'] += $palXp; $lv = pj_level($p['cxp'] + $palXp); $lines[] = '⭐ +' . $palXp . ' Crafting XP for ' . $p['name'] . ($lv > $p['c'] ? ': now level ' . $lv . '!' : ''); }
    } elseif ($p) {
        $xp = $j['kind'] === 'delve' ? 4 * (int)($r['rounds'] ?? 0) + ($fainted || !empty($r['recalled']) ? 0 : 10) : 2 * (int)($r['rounds'] ?? 0);
        pj_add_xp($uid, $p['key'], 0, $xp); $tot['axp'] += $xp;
        $lv = pj_level($p['axp'] + $xp);
        if ($xp > 0) $lines[] = '⭐ +' . $xp . ' Adventuring XP' . ($lv > $p['a'] ? ': now level ' . $lv . '!' : '');
        if (!empty($r['path'])) { require_once __DIR__ . '/delve_v2.php'; $lines[] = '🗺️ ' . $p['name'] . ' took the ' . implode(', ', array_map(fn($k) => DV2_KIND[$k][1] ?? $k, $r['path'])) . ' way' . (empty($r['fainted']) ? ' and turned back at the guardian.' : '.'); }
    }
    return [true, $lines, $head, $tot];
}

/**
 * v2.3.3: "2 pals home with loot" for Today and My Gnome: a small centred link to paljobs.php, or '' (closed, a guest, or nothing due).
 * One COUNT, no settling: a trip or delve whose time is up counts even before the jobs page marks it ready. Garden stays bring no loot, so they never show.
 */
function pj_home_count(array $u): int
{
    if (is_guest($u) || !pj_open($u) || !ppal_ensure()) return 0;
    gclock_freeze_pals((int)$u['id']);
    return (int)q_val("SELECT COUNT(*) FROM ppal_jobs WHERE user_id = ? AND kind IN ('trip','delve') AND (state = 'ready' OR (state = 'active' AND ends_at <= ?))", [(int)$u['id'], now()]);
}

function pj_home_notice_html(array $u): string
{
    $n = pj_home_count($u);
    if ($n < 1) return '';
    return '<p class="pjhome"><a href="' . e(url('paljobs.php')) . '">🧩 ' . ($n === 1 ? '1 pal' : $n . ' pals') . ' home with loot · <b>Collect</b></a></p>';
}

/** Give a pal at home a potion to drink: a Healing Potion, or a stronger tier (ALCHEMY_HEAL). */
function pj_heal(array $u, string $palUid, string $slug = PJ_POTION): array
{
    $uid = (int)$u['id'];
    if (!pj_open($u)) return [false, 'Pal jobs open at gnome level ' . pj_min_level() . '.'];
    $p = pj_pal($uid, $palUid);
    if (!$p || $p['status'] !== 'home') return [false, 'That pal is not at home.'];
    if ($p['hp'] >= $p['max']) return [false, $p['name'] . ' is already well.'];
    if (!isset(ALCHEMY_HEAL[$slug])) $slug = PJ_POTION;
    $id = alchemy_item_id($slug);
    if (!$id || !give_item($uid, $id, -1)) return [false, 'You have no ' . (q_val('SELECT name FROM items WHERE id = ?', [$id]) ?: 'Healing Potion') . '.'];
    $hp = min($p['max'], $p['hp'] + alchemy_pal_heal($slug, $p['max']));
    q("UPDATE ppal_found SET hp = ?, hp_at = ?, hp_tick = ? WHERE user_id = ? AND pal_uid = ? AND status = 'home'", [$hp, now(), gclock_tick_or_null($uid), $uid, $palUid]);
    return [true, $p['name'] . ' feels better (' . $hp . '/' . $p['max'] . ' HP).'];
}

/** "2 h 10 min" style. */
function pj_ago(int $secs): string
{
    $secs = max(0, $secs);
    if ($secs < 3600) return max(1, intdiv($secs + 59, 60)) . ' min';
    $h = intdiv($secs, 3600); $m = intdiv($secs % 3600, 60);
    return $h . ' h' . ($m ? ' ' . $m . ' min' : '');
}
