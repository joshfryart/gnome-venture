<?php
/**
 * Sleep-days: each gnome's personal game clock (design: claude/plan-sleep-days.md, section 13 and decisions 1-51).
 * users.game_day  = the day counter (+1 per sleep).
 * users.game_minute = minutes since 00:00 of the current game day (360 = 06:00 wake). May pass 1440 in a long action.
 * Live: started by the boot step sleep_days_start_2609 and used by gclock_rest_do (sleep, naps, resting); the real clock (hollow_clock.php) is unchanged.
 */

const GAME_WAKE_MINUTE = 360;    // 06:00
const GAME_TIRED_MINUTE = 1320;  // 22:00

// The rework's day (design.md section 13; each rule only counts with rw_on()).
const GAME_NIGHT_END = 1560;     // 02:00: the gnome falls asleep where they stand
const GAME_TIRED_CAP = 40;       // the most a tired hour adds to an energy cost, in percent
const GAME_ROUGH_PCT = 50;       // energy after a night on a bench, at a camp or asleep on their feet
const GAME_NAP_PCT = [40, 20];   // the two naps of a day
const GAME_NAP_BETTER = 50;      // the first nap once the level gate is passed
const GAME_FOOD_PCT = ['snack' => 10, 'preserve' => 10, 'meal' => 25, 'feast' => 50];   // home cooking, in percent of the bar
const GAME_FOOD_BOUGHT_PCT = 5;  // shop-bought food
const GAME_FILLING_A_DAY = 3;    // meals and feasts a game day
/** Keys of LEVEL_UNLOCKS (levels.php) this part of the game asks for. */
const GAME_LEVEL_KEYS = ['pals' => 'pal_jobs', 'pal_slot' => 'pal_jobs_more', 'nap' => 'nap_better', 'nap2' => 'nap_full', 'food' => 'energy_food', 'rough' => 'sleep_anywhere'];
/** Energy of an action by region (R5 order). Mend blocks are not here: setting mend_energy. */
const GAME_ENERGY_COSTS = ['gather' => [1, 1, 2, 2, 3], 'walk' => [1, 1, 2, 2, 3], 'wander' => [1, 1, 1, 1, 1], 'delve' => [2, 2, 2, 2, 2], 'lair' => [4, 4, 4, 4, 4]];

/** Schema pieces for schema.php (same shape as here_schema()). */
function game_clock_schema(string $PK, string $ID, string $END): array
{
    require_once __DIR__ . '/action_log.php';   // 2.6.27: player_actions table
    [$alt, $ali] = action_log_schema($PK, $ID, $END);
    return [$alt, $ali, [
        ['users', 'game_day', 'INT NOT NULL DEFAULT 0'], ['users', 'game_minute', 'INT NOT NULL DEFAULT ' . GAME_WAKE_MINUTE],
        ['cook_pots', 'ready_tick', 'INT NULL'],   // game tick (day*1440+minute) a game-clock pot is ready at; NULL = real ready_at
        ['dry_racks', 'ready_day', 'INT NULL'],     // game_day a drying bundle is ready on; NULL = real ready_at
        ['pantry_jars', 'ready_day', 'INT NULL'],   // game_day a game-clock jar is ready on; NULL = real ready_at
        ['player_jobs', 'tend_day', 'INT NULL'],    // last owner game_day whose tending was replayed and paid
        ['player_jobs', 'ends_day', 'INT NULL'],    // tend job deadline as the garden owner's game_day; NULL = real ends_at
        ['users', 'carry_minutes', 'INT NOT NULL DEFAULT 0'],   // work left at 22:00 that finishes after the next sleep (decisions 43-44)
        ['users', 'pal_real_at', 'INT NULL'],   // unix time the pal clocks were last held still (real time must not move pal work)
        ['users', 'pal_morning', 'INT NULL'],   // the game day of the last 06:00 whose pal work has been credited (one morning = one day of pal work, sleep or not)
        ['users', 'crew_morning', 'INT NULL'],  // the game day of the last 06:00 the garden crew has worked (pcrew_mornings): one pass per morning, slept or stayed up
        ['news', 'kind', "VARCHAR(10) NOT NULL DEFAULT 'news'"],   // 'news' (hand-written) or 'notes' (release notes posted per version)
        ['users', 'camp_naps', 'INT NOT NULL DEFAULT 0'],   // naps taken on the gear now in use (2 per gear)
        ['users', 'meal_day', 'INT NULL'], ['users', 'meal_count', 'INT NOT NULL DEFAULT 0'],   // rework: filling meals eaten on game day meal_day
        ['users', 'nap_day', 'INT NULL'], ['users', 'nap_count', 'INT NOT NULL DEFAULT 0'],   // 3.0.01 shrinking naps: naps taken on game day nap_day (another game_day = none yet today; hovel, bench and camp naps share it)
        ['shops', 'open_minute', 'INT NULL'], ['shops', 'close_minute', 'INT NULL'],          // closing hours (decision 41); NULL = default_open/close_minute
        ['locations', 'open_minute', 'INT NULL'], ['locations', 'close_minute', 'INT NULL'],
        ['landmark_repairs', 'settle_day', 'INT NULL'],   // game_day a finished repair stage was worked on while carried work was pending; it pays after the next sleep
        ['plot_tiles', 'grow_day', 'INT NULL'],    // the owner's game_day that growth is settled up to
        ['plot_tiles', 'water_day', 'INT NULL'],   // the owner's game_day the bed was last watered on
        ['plot_tiles', 'owed_days', 'INT NOT NULL DEFAULT 0'],   // dry days not yet grown; paid back when a watered day finishes (decision 54)
    ]];
}

/** Whole days from the season epoch to a 'Y-m-d' (the one-time start value for game_day). */
function game_clock_days_from_epoch(?string $today = null): int
{
    return max(0, hollow_day_number($today ?? hollow_today()) - hollow_day_number(hollow_season_epoch()));
}

/** [day, minute, tick, date, hour, dow, tired] for a users row. */
function gclock_state(array $u): array
{
    $day = max(0, (int)($u['game_day'] ?? 0));
    $min = max(0, (int)($u['game_minute'] ?? GAME_WAKE_MINUTE));
    $date = hollow_date_add(hollow_season_epoch(), $day);
    return [
        'day' => $day, 'minute' => $min, 'tick' => $day * 1440 + $min, 'date' => $date,
        'hour' => intdiv($min, 60) % 24, 'dow' => (int)gmdate('w', hollow_day_number($date) * 86400),
        'tired' => $min >= GAME_TIRED_MINUTE && $min >= game_tired_from($u),
    ];
}

/** The day number a player sees, everywhere (status pill, dock plate, hovel, rest summary, tour): the gnome's own day, counted from 1 (see below).
 *  users.game_day is 0-based inside the database; show this instead. Takes a users row or a gclock_state() result. */
function gclock_day_no(array $s): int
{
    $d = max(0, (int)($s['day'] ?? $s['game_day'] ?? 0));
    // 2.9.5: game days (sleeps) since the gnome began. users.game_day is 0-based for a gnome made after the one-time start, but a gnome that was there at the
    // one-time start (gclock_start_all) was put on that day's number (days since the season epoch, 330-odd): count from there. Never real days.
    $at = (string)setting('gclock_started');
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $at)) {
        $b = game_clock_days_from_epoch(substr($at, 0, 10));
        if ($b > 0 && $d >= $b) return $d - $b + 1;
    }
    return $d + 1;
}

/** The 'Y-m-d' personal systems pass to hollow_season / weather. */
function hollow_game_date(array $u): string
{
    return gclock_state($u)['date'];
}

function game_is_tired(array $u): bool
{
    return gclock_state($u)['tired'];
}

/** The minute the tired surcharge begins: 22:00, or midnight for a gnome who lit the Maplewold's lamp (lamp power "Lantern light"). $u may be a bare clock row: then the signed-in gnome counts. */
function game_tired_from(array $u): int
{
    if (!rw_on() || (int)($u['game_minute'] ?? 0) < GAME_TIRED_MINUTE) return GAME_TIRED_MINUTE;
    $uid = (int)($u['id'] ?? $GLOBALS['CURRENT_USER']['id'] ?? 0);
    return $uid > 0 && rw_fn('lamp_power') && lamp_power($uid, 'NA') ? 1440 : GAME_TIRED_MINUTE;
}

/** Tired surcharge in percent: +tired_surcharge_pct_per_hour (default 10) per game hour past 22:00 (decision 34). */
function game_surcharge_pct(array $u): int
{
    $over = max(0, (int)($u['game_minute'] ?? GAME_WAKE_MINUTE)) - game_tired_from($u);
    if ($over < 0) return 0;
    $per = setting('tired_surcharge_pct_per_hour');
    $pct = ((int)floor($over / 60) + 1) * ($per === '' ? 10 : max(0, (int)$per));   // 22:00-22:59 = 1 step, 23:00-23:59 = 2 ...
    return rw_on() ? min(GAME_TIRED_CAP, $pct) : $pct;
}

/** Energy cost with the tired surcharge (rounded up, never below the base). */
function game_energy_cost(array $u, int $base): int
{
    if ($base <= 0) return $base;
    return (int)ceil($base * (100 + game_surcharge_pct($u)) / 100);
}

/** The region code of the place the gnome is at, or set out from ('' = the hub). */
function game_here_code(int $uid): string
{
    return (string)(q_val('SELECT g.code FROM users u JOIN locations l ON l.id = u.location_id JOIN regions g ON g.id = l.region_id WHERE u.id = ?', [$uid]) ?: '');
}

/**
 * Base energy of 'gather', 'walk' (one road), 'wander', 'delve' or 'lair' in a region: later regions cost more. A gathering tool one tier above the
 * region takes 1 off, never under 1. The tired surcharge is not in it: spend_energy() adds that.
 */
function game_action_energy(string $what, ?string $code, int $toolTier = 0): int
{
    $tier = rw_tier($code);
    $n = GAME_ENERGY_COSTS[$what][$tier - 1] ?? 1;
    return $what === 'gather' && $toolTier > $tier ? max(1, $n - 1) : $n;
}

/**
 * Can the gnome spend $minutes? Fails only when a place closes before the action ends (decision 17).
 * Being tired never blocks. Returns [ok, reason, tired_after, surcharge_pct].
 */
function game_can_spend(array $u, int $minutes, ?int $closesAt = null): array
{
    $s = gclock_state($u);
    $end = $s['minute'] + max(0, $minutes);
    if ($closesAt !== null && $end > $closesAt) return [false, 'closed', $end >= GAME_TIRED_MINUTE, game_surcharge_pct($u)];
    return [true, '', $end >= GAME_TIRED_MINUTE, game_surcharge_pct($u)];
}

/**
 * Spend game minutes. Atomic against a second tab: the update only applies if day and minute are still what we read.
 * Returns the new users-row fields ['game_day','game_minute'] or null when blocked or the race was lost.
 */
function game_spend(int $uid, int $minutes, ?int $closesAt = null): ?array
{
    $u = q('SELECT * FROM users WHERE id = ?', [$uid])->fetch();
    if (!$u) return null;
    [$ok] = game_can_spend($u, $minutes, $closesAt);
    if (!$ok) return null;
    $minutes = max(0, $minutes);
    $n = q('UPDATE users SET game_minute = game_minute + ? WHERE id = ? AND game_day = ? AND game_minute = ?',
        [$minutes, $uid, (int)$u['game_day'], (int)$u['game_minute']])->rowCount();
    if ($n !== 1) return null;
    gclock_plot_clock(0, true);
    return ['game_day' => (int)$u['game_day'], 'game_minute' => (int)$u['game_minute'] + $minutes];
}

/**
 * 3.0.01 short night (Josh, 2026-12-11): the share (0-100, %) of a full rest a sleep gives when the gnome goes to bed at this game minute.
 * The wake is always 06:00 of the next game day. The share is the time from bedtime to that 06:00, out of sleep_full_hours (default 6):
 * bed at or before 00:00 = 100, 01:00 = 83, 03:00 = 50, 05:00 = 16, at or after 06:00 = 0 (the sleep is still allowed: the day only moves on by sleeping).
 * A day starts at minute 360 (06:00) and midnight is minute 1440, so 01:00 is 1500 and the passed 06:00 is 1800.
 * sleep_full_hours 0 = every sleep is a full rest, as before 3.0.01.
 */
function gclock_sleep_share(int $minute): int
{
    return gclock_sleep_pct($minute, 100);
}

/**
 * % of max energy a sleep in a place that gives $placePct (a bed 100, a bench bench_sleep_energy_pct) brings at this bedtime: the place's share
 * times the night's share, rounded down once (bench 30% at 03:00 = 15%, at 01:00 = 25%).
 */
function gclock_sleep_pct(int $minute, int $placePct = 100): int
{
    $placePct = max(0, min(100, $placePct));
    if (rw_on()) return $placePct;   // the place decides, not the hour: 02:00 ends every night anyway
    $full = gclock_setting_int('sleep_full_hours', 6) * 60;
    if ($full <= 0) return $placePct;
    $left = $minute < GAME_WAKE_MINUTE ? GAME_WAKE_MINUTE - $minute : 1440 + GAME_WAKE_MINUTE - $minute;   // game minutes until the next 06:00 (a clock set before 06:00 by hand: until that 06:00)
    if ($left >= $full) return $placePct;
    return $left <= 0 ? 0 : intdiv($placePct * $left, $full);
}

/** The line a rest screen shows BEFORE the player confirms a sleep that gives less than a full rest ('' for a full night). $minute = the bedtime (after any chores). */
function gclock_sleep_note(int $minute, int $placePct = 100): string
{
    $share = gclock_sleep_share($minute);
    if ($share >= 100) return '';
    $pct = gclock_sleep_pct($minute, $placePct);
    if ($pct <= 0) return 'No night left: you will wake at 06:00 on the next day with no energy or health back.';
    return 'Short night' . ($placePct < 100 ? ' on a bench' : '') . ': you will wake at 06:00 with about ' . $pct . '% of a full rest.';
}

/** The true result line after a sleep. $res = what game_sleep returned, $full = the text of a full night, $where = 'in bed', 'on the bench' ... for a short one. */
function gclock_sleep_text(array $res, string $full, string $where): string
{
    if (rw_on() && (int)($res['pct'] ?? 100) < 100) return 'You slept ' . $where . '. A new day, and at least ' . (int)$res['pct'] . '% of your energy.';
    if ((int)($res['share'] ?? 100) >= 100) return $full;
    $pct = (int)($res['pct'] ?? 0);
    if ($pct <= 0) return 'You lay down ' . $where . ' with no night left. A new day, but no energy or health back.';
    return 'A short night ' . $where . '. A new day, with about ' . $pct . '% of a full rest.';
}

/** Percent of a full rest a night away from a bed gives (bench, camp). */
function gclock_rough_pct(array $u): int
{
    if (!rw_on()) return gclock_setting_int('bench_sleep_energy_pct', 30);
    return level_has_key($u, 'rough') ? 100 : GAME_ROUGH_PCT;
}

/** Is a gate of GAME_LEVEL_KEYS open for this gnome? */
function level_has_key(array $u, string $k): bool
{
    return rw_fn('level_has') && level_has($u, GAME_LEVEL_KEYS[$k]);
}

/** The level a gate of GAME_LEVEL_KEYS first opens at, $default while the table has no such row. */
function level_of_key(string $k, int $default): int
{
    rw_fn('level_has');
    foreach (LEVEL_UNLOCKS as $lv => $rows) foreach ($rows as $row) if ($row[0] === GAME_LEVEL_KEYS[$k]) return (int)$lv;
    return $default;
}

/** Food and town boosts end with the day: a sleep clears them. Those tied to a walk or a delve keep their own end. */
function gclock_end_boosts(int $uid): void
{
    q('UPDATE users SET buff = NULL, buff_until = NULL, buff2 = NULL, buff2_until = NULL, town_stat = NULL, town_amt = 0, town_until = NULL, ev_gather_until = NULL, ev_sale_until = NULL WHERE id = ?', [$uid]);
    q("UPDATE users SET ev_stat = NULL, ev_amt = 0, ev_until = NULL, ev_day = NULL WHERE id = ? AND COALESCE(ev_scope, '') = ''", [$uid]);
    try { q('UPDATE users SET ev_disc = NULL WHERE id = ?', [$uid]); } catch (PDOException $e) { /* the column is newer than some saves */ }   // Sight discounts last until you sleep
    try { q("UPDATE users SET ev2_stat = NULL, ev2_amt = 0, ev2_until = NULL, ev2_day = NULL WHERE id = ? AND COALESCE(ev2_scope, '') = ''", [$uid]); } catch (PDOException $e) { /* the second slot is made on first use */ }
}

/** The stored end of a boost: with the rework far away (the next sleep ends it), else $minutes real minutes from now. */
function gclock_boost_until(int $minutes): string
{
    return gmdate('Y-m-d H:i:s', time() + (rw_on() ? 20 * 365 * 86400 : $minutes * 60));
}

/** How long that is, in words. */
function gclock_boost_text(int $minutes): string
{
    return rw_on() ? 'until you sleep' : 'for ' . $minutes . ' minutes';
}

/** The gnome's own time as UNIX seconds (one game day = one day), for stamps that are only compared with each other. The real time without a gnome. */
function gclock_vnow(): int
{
    $s = rw_one_clock() ? gclock_me() : null;
    return $s ? hollow_day_number(hollow_season_epoch()) * 86400 + $s['tick'] * 60 : time();
}

/**
 * Sleep: next day, 06:00. Energy: $energyPct of the maximum (a bed 100, a bench less) times the night's share (gclock_sleep_share: a late bedtime
 * gives less, 3.0.01); a rest of under 100% never lowers energy. The caller checks the place (home, inn, town, camp).
 * Returns the new game_day and game_minute, plus 'share' (the night's share, %) and 'pct' (% of a full rest the gnome got, place and night together).
 */
function game_sleep(int $uid, int $energyPct = 100): ?array
{
    $u = q('SELECT * FROM users WHERE id = ?', [$uid])->fetch();
    if (!$u) return null;
    $max = max_energy($u);
    $share = gclock_sleep_share((int)$u['game_minute']);
    $pct = gclock_sleep_pct((int)$u['game_minute'], $energyPct);
    $new = $pct >= 100 ? $max : max((int)$u['energy'], (int)floor($max * max(0, $pct) / 100));   // a weak rest never lowers energy
    $carry = max(0, (int)($u['carry_minutes'] ?? 0));   // unfinished work resumes first thing in the morning
    $wake = GAME_WAKE_MINUTE + $carry;
    if (rw_on()) $wake = max($wake, (int)$u['game_minute'] - 1440);   // up past 06:00: the clock never goes back
    $n = q('UPDATE users SET game_day = game_day + 1, game_minute = ?, carry_minutes = 0, energy = ? WHERE id = ? AND game_day = ? AND game_minute = ?',
        [$wake, $new, $uid, (int)$u['game_day'], (int)$u['game_minute']])->rowCount();
    if ($n !== 1) return null;
    gclock_plot_clock(0, true);
    if (rw_on()) gclock_end_boosts($uid);
    game_new_day($uid);
    gclock_heal($u, $pct);   // a night's sleep heals as much as it restores energy (a bench or a short night heals less)
    if (function_exists('tour_after_sleep')) tour_after_sleep($uid);   // Wren's tour: one sleep ripens the radish and ends the sleep step (the dock's Rest piece posts the same form)
    $res = ['game_day' => (int)$u['game_day'] + 1, 'game_minute' => $wake, 'share' => $share, 'pct' => $pct];
    return rw_on() ? rw_hook('slept', $res, $uid) : $res;
}

/**
 * 02:00: a gnome still up falls asleep where they are and wakes at 06:00 with half their energy; nothing is lost. Runs at the start of every page
 * (gclock_crew_mornings), so an action that ends later than 02:00 is finished first. Waits while a creature stands in the way. True when they slept.
 */
function gclock_night_end(array $u): bool
{
    if (!rw_on() || !gclock_on() || empty($u['id']) || (int)($u['game_minute'] ?? 0) < GAME_NIGHT_END) return false;
    $uid = (int)$u['id'];
    if (gclock_in_encounter($uid)) return false;
    $pct = gclock_rough_pct($u);
    if (!game_sleep($uid, $pct)) return false;
    flash('🌙 At two in the night your eyes simply closed. You wake where you dropped, ' . ($pct >= 100 ? 'fully rested' : 'with half your energy') . '. Nothing is lost.', 'ok');
    return true;
}

/** Is something standing in the gnome's way on a walk or in a delve? */
function gclock_in_encounter(int $uid): bool
{
    return (bool)q_val("SELECT 1 FROM expeditions WHERE user_id = ? AND status = 'active' AND encounter IS NOT NULL AND encounter <> '' LIMIT 1", [$uid]);
}

/** Filling meals (meal or feast) eaten this game day. */
function gclock_meals_today(array $u): int
{
    $d = $u['meal_day'] ?? null;
    return $d !== null && $d !== '' && (int)$d === (int)($u['game_day'] ?? 0) ? max(0, (int)($u['meal_count'] ?? 0)) : 0;
}

/** What kind of food this is for the energy rule: snack, meal, feast, preserve, 'bought', or '' (a raw crop, a find or a potion: its own small number counts). */
function gclock_food_kind(array $item): string
{
    if (str_starts_with((string)($item['slug'] ?? ''), 'bought-')) return 'bought';
    $t = ($item['category'] ?? '') === 'food' ? home_dish_tier((int)($item['id'] ?? 0)) : '';
    return isset(GAME_FOOD_PCT[$t]) ? $t : '';
}

/** Energy a food gives this gnome, a share of their bar: snack 10%, meal 25%, feast 50%, shop-bought 5% (two level gates add a tenth each). $flat = the item's own number, used for a raw crop or find. */
function gclock_food_energy(array $u, array $item, int $flat): int
{
    $k = gclock_food_kind($item);
    if ($k === '' || $flat <= 0) return max(0, $flat);
    $pct = $k === 'bought' ? GAME_FOOD_BOUGHT_PCT : GAME_FOOD_PCT[$k];
    $more = rw_fn('level_count') ? 10 * level_count($u, GAME_LEVEL_KEYS['food']) : 0;
    return max(1, (int)round(max_energy($u) * $pct * (100 + $more) / 10000));
}

/** Why this food must wait ('' = it can be eaten): three filling meals a game day. */
function gclock_food_full(array $u, array $item): string
{
    if (!in_array(gclock_food_kind($item), ['meal', 'feast'], true) || gclock_meals_today($u) < GAME_FILLING_A_DAY) return '';
    return 'You are full: ' . GAME_FILLING_A_DAY . ' big meals today. A snack still fits, and tomorrow there is room again.';
}

/** Count a filling meal, in the same transaction that takes the food. */
function gclock_food_eaten(array $u, array $item): void
{
    if (!in_array(gclock_food_kind($item), ['meal', 'feast'], true)) return;
    q('UPDATE users SET meal_count = CASE WHEN meal_day = game_day THEN meal_count + 1 ELSE 1 END, meal_day = game_day WHERE id = ?', [(int)$u['id']]);
}

/**
 * 3.0.01: users.nap_day and users.nap_count reach a world whose version is not bumped (a dev copy, a server that got the files without a new
 * APP_VERSION); a version upgrade adds them through game_clock_schema(). Once per world (marker nap_cols_3001); a fresh install already has them.
 */
function gclock_nap_columns(): void
{
    if (db()->inTransaction()) return;   // never inside a transaction (MySQL would commit it); the next request does it
    foreach ([['nap_day', 'INT NULL'], ['nap_count', 'INT NOT NULL DEFAULT 0']] as [$col, $def]) {
        try { q("SELECT $col FROM users LIMIT 1"); } catch (Throwable $e) { db()->exec("ALTER TABLE users ADD COLUMN $col $def"); }
    }
    set_setting('nap_cols_3001', '1');
}

/** 3.0.01 shrinking naps: the steps of the setting nap_shrink (default "100,50,25"), each a % of nap_energy_pct for the 1st, 2nd, 3rd ... nap of a game day; the last one repeats. Empty or "100" = every nap gives the same. */
function gclock_nap_steps(): array
{
    $out = [];   // setting() gives the default while no value is stored; a stored empty text switches the shrinking off
    foreach (explode(',', setting('nap_shrink')) as $p) if (is_numeric(trim($p))) $out[] = max(0, min(100, (int)trim($p)));
    return $out ?: [100];
}

/** Naps this gnome has taken on the game day they are on (users.nap_count counts for users.nap_day; any other day = none yet). */
function gclock_naps_today(array $u): int
{
    $d = $u['nap_day'] ?? null;
    return $d !== null && $d !== '' && (int)$d === (int)($u['game_day'] ?? 0) ? max(0, (int)($u['nap_count'] ?? 0)) : 0;
}

/** 3.0.04 never-sleep loop: most naps a gnome may take in one game day (setting nap_max_per_day, default 2; 0 = no limit). Hovel, bench and camp naps share it. */
function gclock_nap_limit(): int
{
    return max(0, gclock_setting_int('nap_max_per_day', 2));
}

/** True when this gnome has used up today's naps (the next one is refused until a sleep starts the next game day). */
function gclock_nap_full(array $u): bool
{
    $l = gclock_nap_limit();
    return $l > 0 && gclock_naps_today($u) >= $l;
}

/** The plain refusal for a nap over the limit: "You have napped twice today. Time for a proper sleep tonight." */
function gclock_nap_limit_msg(): string
{
    $l = gclock_nap_limit();
    return 'You have napped ' . ($l === 1 ? 'once' : ($l === 2 ? 'twice' : $l . ' times')) . ' today. Time for a proper sleep tonight.';
}

/** % of max energy (and of health) the gnome's NEXT nap gives: nap_energy_pct (default 40) times the step for that nap of the day (40, 20, 10, 10 ... by default). */
function gclock_nap_pct(array $u): int
{
    if (rw_on()) {
        $first = level_has_key($u, 'nap') ? GAME_NAP_BETTER : GAME_NAP_PCT[0];
        return gclock_naps_today($u) < 1 || level_has_key($u, 'nap2') ? $first : GAME_NAP_PCT[1];
    }
    $base = setting('nap_energy_pct') === '' ? 40 : max(0, min(100, (int)setting('nap_energy_pct')));
    $steps = gclock_nap_steps();
    $step = $steps[min(gclock_naps_today($u), count($steps) - 1)];
    return (int)round($base * $step / 100);
}

/** The nap rule in words, from the settings: "40% of your energy bar for the first nap of a day, then 20%, then 10% for each nap after that" (or one number when naps do not shrink). */
function gclock_nap_ladder_text(): string
{
    if (rw_on() && ($me = current_user())) {
        [$a, $b] = [gclock_nap_pct(['nap_count' => 0] + $me), gclock_nap_pct(['nap_count' => 1, 'nap_day' => $me['game_day']] + $me)];
        return $a . '% of your energy bar' . ($a === $b ? '' : ' for the first nap of a day, then ' . $b . '%') . '. At most ' . gclock_nap_limit() . ' naps a day';
    }
    $base = setting('nap_energy_pct') === '' ? 40 : max(0, min(100, (int)setting('nap_energy_pct')));
    $p = array_map(fn(int $st): int => (int)round($base * $st / 100), gclock_nap_steps());
    $lim = gclock_nap_limit();   // 3.0.04: only that many naps a day, so the ladder stops there
    if ($lim > 0) { $p = array_slice($p, 0, $lim); while (count($p) < $lim) $p[] = $p[count($p) - 1]; }
    $cap = $lim > 0 ? '. At most ' . $lim . ' nap' . ($lim === 1 ? '' : 's') . ' a day' : '';
    if (count(array_unique($p)) === 1) return $p[0] . '% of your energy bar' . $cap;
    $t = $p[0] . '% of your energy bar for the first nap of a day';
    for ($i = 1; $i < count($p); $i++) $t .= ', then ' . $p[$i] . '%' . ($lim === 0 && $i === count($p) - 1 ? ' for each nap after that' : '');
    return $t . $cap . '. A sleep starts the count again';
}

/**
 * Nap: spend nap_minutes (default 120) and gain a share of max energy; the day does not change (decision 42).
 * 3.0.01: the share shrinks with every nap of the game day (gclock_nap_pct); the count is written in the same compare-and-set as the clock, so a double submit counts once.
 * Returns the new game_day and game_minute, plus 'pct' (% this nap gave), 'gain' (energy really gained), 'nap' (its number today) and 'next_pct' (what the next nap today gives).
 */
/** 3.0.02: nothing to rest for: energy full and health full. Such a nap is refused, so it neither passes 2 hours nor uses up the day's bigger nap. */
function gclock_rested(array $u): bool
{
    if ((int)$u['energy'] < max_energy($u)) return false;
    require_once __DIR__ . '/health.php';
    [$hp, $max] = hp_get($u);
    return $hp >= $max;
}

const GCLOCK_RESTED_MSG = 'You are already rested: energy and health are full. Save the nap for later.';

function game_nap(int $uid): ?array
{
    $u = q('SELECT * FROM users WHERE id = ?', [$uid])->fetch();
    if (!$u) return null;
    $mins = setting('nap_minutes') === '' ? 120 : max(1, (int)setting('nap_minutes'));
    $pct = gclock_nap_pct($u);
    $max = max_energy($u);
    $gain = (int)floor($max * $pct / 100);
    $nth = gclock_naps_today($u) + 1;
    $n = q('UPDATE users SET game_minute = game_minute + ?, nap_day = ?, nap_count = ?, energy = CASE WHEN energy + CAST(? AS INTEGER) > CAST(? AS INTEGER) THEN CAST(? AS INTEGER) ELSE energy + CAST(? AS INTEGER) END WHERE id = ? AND game_day = ? AND game_minute = ?',
        [$mins, (int)$u['game_day'], $nth, $gain, $max, $max, $gain, $uid, (int)$u['game_day'], (int)$u['game_minute']])->rowCount();
    if ($n !== 1) return null;
    gclock_plot_clock(0, true);
    gclock_heal($u, $pct);
    return ['game_day' => (int)$u['game_day'], 'game_minute' => (int)$u['game_minute'] + $mins, 'pct' => $pct, 'nap' => $nth,
        'gain' => max(0, min($max, (int)$u['energy'] + $gain) - (int)$u['energy']), 'next_pct' => gclock_nap_pct(['nap_day' => $u['game_day'], 'nap_count' => $nth] + $u)];
}

/** The true result line after a nap: $lead ('You nap a while'), what it gave, and a word when the next one gives less. */
function gclock_nap_text(array $res, string $lead): string
{
    $gain = (int)($res['gain'] ?? 0);
    $t = $lead . ($gain > 0 ? ' and feel a little better (+' . $gain . ' energy).' : '. Your energy was already full.');
    if (gclock_nap_limit() > 0 && (int)($res['nap'] ?? 0) >= gclock_nap_limit()) $t .= ' That was your last nap today: sleep tonight.';   // 3.0.04
    elseif ((int)($res['next_pct'] ?? 0) < (int)($res['pct'] ?? 0)) $t .= ' Each nap gives less until you sleep: the next one gives ' . (int)$res['next_pct'] . '%.';
    return $t;
}

// ---------------------------------------------------------------------------------------------------------------------
// Garden growth on game-days (decisions 12, 52, 53). Behind the setting game_clock_on (default on).
// ---------------------------------------------------------------------------------------------------------------------

/** SQL for "the game_day of the gnome who owns this tile's plot", for UPDATE plot_tiles ... SET grow_day = (...). */
const GCLOCK_OWNER_DAY_SQL = '(SELECT u.game_day FROM plots pl JOIN users u ON u.id = pl.user_id WHERE pl.id = plot_tiles.plot_id)';
/** "water_day = the owner's game_day", never lowering a later day: the garden crew's 06:00 pass while the gnome stayed up waters for the coming day (pcrew_mornings). */
const GCLOCK_WATER_DAY_SQL = '(CASE WHEN water_day IS NOT NULL AND water_day > ' . GCLOCK_OWNER_DAY_SQL . ' THEN water_day ELSE ' . GCLOCK_OWNER_DAY_SQL . ' END)';

function gclock_on(): bool
{
    return in_array(strtolower(trim(setting('game_clock_on'))), ['1', 'on', 'true', 'yes'], true);   // tolerant: a saved 'on' counts too
}

/** The plot owner's game_day. Memoised per request; pass $reset after a sleep. */
function gclock_plot_day(int $plotId, bool $reset = false): int
{
    return gclock_plot_clock($plotId, $reset)[0];
}

/** [game_day, game_minute] of the plot owner. Memoised per request; every clock change (spend, nap, sleep) resets it. */
function gclock_plot_clock(int $plotId, bool $reset = false): array
{
    static $memo = [];
    if ($reset) { $memo = []; return [0, 0]; }
    if (!isset($memo[$plotId])) {
        $r = q_one('SELECT u.game_day, u.game_minute FROM plots pl JOIN users u ON u.id = pl.user_id WHERE pl.id = ?', [$plotId]);
        $memo[$plotId] = [(int)($r['game_day'] ?? 0), (int)($r['game_minute'] ?? GAME_WAKE_MINUTE)];
    }
    return $memo[$plotId];
}

/**
 * A "virtual clock" in UNIX seconds for the plot owner: the season epoch plus their game ticks. The no-till upkeep walk (bed_tick) and
 * its stored maint_at run on this, so the same code works on game time. At the one-time start it is close to the real clock.
 */
function gclock_plot_vnow(int $plotId): int
{
    [$d, $m] = gclock_plot_clock($plotId);
    return (int)strtotime(hollow_season_epoch() . ' 00:00:00 UTC') + $d * 86400 + $m * 60;
}

/** The plot owner's game date 'Y-m-d' (flag on), else the real Hollow date. Weather, pest checks and daily stamps of a garden use this. */
function gclock_plot_date(int $plotId): string
{
    return gclock_on() ? hollow_date_add(hollow_season_epoch(), gclock_plot_day($plotId)) : hollow_today();
}

/** Sleeps a plant needs, from its grow_minutes band (tiers 1-6: 15/40/90/180/360/720 min). Setting grow_days_by_tier, default 1,2,3,5,7,10. */
function gclock_grow_sleeps(array $p): int
{
    $days = array_map('intval', explode(',', setting('grow_days_by_tier') !== '' ? setting('grow_days_by_tier') : '1,2,3,5,7,10'));
    $days = array_pad($days, 6, end($days) ?: 1);
    $m = (int)$p['grow_minutes'];
    $tier = $m <= 20 ? 0 : ($m <= 60 ? 1 : ($m <= 120 ? 2 : ($m <= 240 ? 3 : ($m <= 480 ? 4 : 5))));
    return max(1, $days[$tier]);
}

/**
 * Settle a bed's growth up to its owner's game_day. Each finished game-day counts if the bed was watered that day (water_day) or it rained,
 * and adds one sleep's share of growth_seconds (grow_minutes*60 / sleeps) times soil speed and that day's season/weather.
 * growth_seconds keeps its old scale, so everything that reads it (ready, percent, harvest) is unchanged.
 */
function gclock_tile_grow(array $t, ?array $p, ?int $today = null): array
{
    if (empty($t['plant_id']) || !$p) return $t;
    if (g5_on()) return g5_grow($t, $p, $today);
    $today ??= gclock_plot_day((int)$t['plot_id']);
    $from = $t['grow_day'] === null || $t['grow_day'] === '' ? $today : (int)$t['grow_day'];
    $need = max(1, (int)$p['grow_minutes'] * 60);
    $sleeps = gclock_grow_sleeps($p);
    $share = $need / $sleeps;
    $owed = max(0, (int)($t['owed_days'] ?? 0));
    $gs = (int)$t['growth_seconds'];
    $base = soil_speed($t);
    $slowPest = !empty($t['pest']) ? max(0, min(90, (int)setting('pest_slow_pct'))) / 100 : 0.0;
    $water = ($t['water_day'] ?? null) === null || ($t['water_day'] ?? '') === '' ? null : (int)$t['water_day'];
    $epoch = hollow_season_epoch();
    $carryPct = gclock_water_carry_pct($t, $p);
    $n = 0;
    for ($d = $from; $d < $today && $n++ < 60; $d++) {
        $fx = garden_day_fx($t, $p, hollow_date_add($epoch, $d));
        $carried = $water !== null && $water === $d - 1 && $carryPct > 0 && hollow_unit('carry|' . $t['id'] . '|' . $d) * 100 < $carryPct;   // rain barrel, shade and the like make a watering last into the next day
        if ($water !== $d && !$carried && empty($fx['wet'])) { $owed = min($owed + 1, $sleeps); continue; }   // a dry day is owed, not lost
        $days = 1 + $owed;
        $owed = 0;
        $gs += (int)($share * $days * $base * $fx['speed'] * (1 - $slowPest));
        if (!empty($fx['nip'])) $t['nipped'] = 1;
    }
    $t['growth_seconds'] = min($gs, $need);
    $t['grow_day'] = $from === $today + 1 ? $from : $today;   // the garden crew's 06:00 pass while the gnome stayed up settles one day ahead (pcrew_mornings): a look before the sleep must not undo it, or that day would grow twice
    $t['owed_days'] = $owed;
    return $t;
}

// ---------------------------------------------------------------------------------------------------------------------
// Where a gnome can rest (decisions 21-25, 26-28, 30-33). Settings: inn_fee_petals 110, inn_chore_minutes 180 (2.9.90, was 240),
// bench_sleep_energy_pct 30, villager_sleep_friend_level 4 (index in FRIEND_LEVELS), camping_gear_nap_charges 2.
// ---------------------------------------------------------------------------------------------------------------------

/** 2.9.90 rebuild the area (claude/plan-rebuild-final.md section 3): inn chores take 3 game hours (was 4). A stored live row wins. */
const GCLOCK_INN_CHORE_MINUTES = 180;

function gclock_setting_int(string $name, int $default): int
{
    $v = setting($name);
    return $v === '' ? $default : (int)$v;
}

/** The camping gear item id (made on first use; sold and crafted later). */
function gclock_gear_item_id(): int
{
    gclock_ensure_camping();
    return (int)item_id_by_slug('camping-gear');
}

/** Parts of camping gear (decision 50). The parts' own base prices are small (1, 8, 8), but a craft's real cost is its inputs: the first recipes (bog iron, coir, cottongrass) came to about 216 Petals of base value against 100 in a shop (decision 31). 2.7.58 added cheaper alt recipes in crafts.txt (flint pins, clay pot, coir canvas, about 125 in all); the shop price stays 100. */
const GCLOCK_CAMP_ITEMS = [
    'canvas-sheet' => ['Canvas Sheet', 'A stiff sheet of waxed canvas. Becomes a tent roof.', 8],
    'metal-pins' => ['Metal Pins', 'Short iron tent pins, hammered flat at one end.', 1],
    'camping-pot' => ['Camping Pot', 'A small blackened pot with a bail handle. Fits a fire and a pack.', 8],
    'camping-gear' => ['Camping Gear', 'Rope, pins, canvas, planks and a little pot. Two naps on the road, or one night.', 100],
];

/** Make the camping items if missing, and put the gear on sale in the Home & curios (decor) shops. Safe to call often. */
function gclock_ensure_camping(): void
{
    static $done = false;
    if ($done) return;
    foreach (GCLOCK_CAMP_ITEMS as $slug => [$name, $desc, $price]) {
        if (!item_id_by_slug($slug)) db_insert('items', ['name' => $name, 'slug' => $slug, 'category' => 'part', 'rarity' => 20, 'base_price' => $price, 'description' => $desc, 'edible' => 0, 'tradable' => 1]);
    }
    $done = true;
    $gear = (int)item_id_by_slug('camping-gear');
    if (!$gear || rw_on()) return;   // rework: a camp on the road is free, so no shop sells the gear
    $price = gclock_setting_int('camping_gear_price', 100);
    foreach (q("SELECT id FROM shops WHERE open = 1 AND shop_type = 'decor'")->fetchAll(PDO::FETCH_COLUMN) as $shopId) {
        if (q_val('SELECT 1 FROM shop_stock WHERE shop_id = ? AND item_id = ?', [$shopId, $gear])) continue;
        db_insert('shop_stock', ['shop_id' => $shopId, 'item_id' => $gear, 'price_min' => $price, 'price_max' => $price, 'max_stock' => 3, 'restock_chance' => 40, 'current_stock' => 1, 'current_price' => $price]);
    }
}

/**
 * What the gnome can do to rest right now. Each option: ['key','label','kind' => sleep|nap,'cost' => text,'ok' => bool,'why' => text].
 * Where: 'road' (on a trail), 'home' (in the home village), 'town' (any other village).
 */
function gclock_rest_options(array $u): array
{
    $uid = (int)$u['id'];
    $out = [];
    $nap = gclock_setting_int('nap_minutes', 120) / 60;
    $napPct = gclock_nap_pct($u);   // 3.0.01 shrinking naps: what the NEXT nap gives (40, 20, 10 ... through a game day)
    $min = (int)($u['game_minute'] ?? GAME_WAKE_MINUTE);
    $benchPct = gclock_rough_pct($u);
    $chore = gclock_setting_int('inn_chore_minutes', GCLOCK_INN_CHORE_MINUTES);
    $napNote = gclock_naps_today($u) > 0 && $napPct < gclock_nap_pct(['nap_count' => 0] + $u) ? 'Nap ' . (gclock_naps_today($u) + 1) . ' today: each nap gives less until you sleep.' : '';
    // 'note': what the player must know before confirming ('' = nothing): a short night gives less than a full rest (3.0.01), a later nap gives less. 'pct': % of max energy it gives.
    $napFull = gclock_nap_full($u);   // 3.0.04: today's naps are used up: every nap option is off, with the reason
    if ($napFull) $napNote = '';
    $opt = function (string $key, string $label, string $kind, string $cost, bool $ok = true, string $why = '') use (&$out, $min, $benchPct, $chore, $napPct, $napNote, $napFull) {
        if ($kind === 'nap' && $napFull) { $ok = false; $why = gclock_nap_limit_msg(); }
        $bed = $min + ($key === 'inn_chores' ? $chore : 0);   // the chores come first, so the night is shorter by them
        $place = $key === 'bench' || ($key === 'camp_sleep' && rw_on()) ? $benchPct : 100;
        $out[] = ['key' => $key, 'label' => $label, 'kind' => $kind, 'cost' => $cost, 'ok' => $ok, 'why' => $why,
            'note' => $kind === 'nap' ? $napNote : gclock_sleep_note($bed, $place), 'pct' => $kind === 'nap' ? $napPct : gclock_sleep_pct($bed, $place)];
    };
    if (rw_on() && gclock_camps_here($u)) {   // on the road, at a wonder, a haven or a lair: a camp, free
        $free = !gclock_in_encounter($uid);
        $why = $free ? '' : 'Deal with what is in front of you first.';
        $opt('camp_sleep', 'Camp for the night', 'sleep', 'free, ' . ($benchPct >= 100 ? 'all' : $benchPct . '%') . ' of your energy back', $free, $why);
        $opt('camp_nap', 'Nap at camp (' . $nap . ' h, +' . $napPct . '% energy)', 'nap', 'free', $free, $why);
        return $out;
    }
    if (function_exists('active_expedition') && active_expedition($uid)) {
        $gear = gclock_gear_item_id();
        $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $gear]);
        $why = $have > 0 ? '' : 'You need camping gear.';
        $opt('camp_sleep', 'Camp for the night', 'sleep', 'uses up your camping gear', $have > 0, $why);
        $opt('camp_nap', 'Nap at camp (' . $nap . ' h, +' . $napPct . '% energy)', 'nap', $u['camp_naps'] > 0 ? 'last nap on this gear' : '1 of ' . gclock_setting_int('camping_gear_nap_charges', 2) . ' naps on a gear', $have > 0, $why);
        return $out;
    }
    $home = (int)($u['location_id'] ?? 0) === 0 || (int)$u['location_id'] === (int)($u['home_village_id'] ?? 0);
    if ($home) {
        $opt('home_sleep', 'Sleep in your hovel', 'sleep', 'free');
        $opt('home_nap', 'Nap in your hovel (' . $nap . ' h, +' . $napPct . '% energy)', 'nap', 'free');
        return $out;
    }
    $fee = gclock_inn_fee($uid);
    $opt('inn_pay', 'Rent a room at the inn', 'sleep', $fee . ' ' . setting('currency_name'), (int)$u['coins'] >= $fee, 'Not enough ' . setting('currency_name') . '.');
    $opt('inn_chores', 'Help around the inn for a bed', 'sleep', ($chore / 60) . ' game hours of chores');
    $opt('bench', 'Sleep on a bench in the park', 'sleep', $benchPct >= 100 ? 'free' : 'free, only ' . gclock_sleep_pct($min, $benchPct) . '% energy back');
    $opt('bench_nap', 'Nap on a bench (' . $nap . ' h, +' . $napPct . '% energy)', 'nap', 'free');
    $need = gclock_setting_int('villager_sleep_friend_level', 4);
    $host = null;
    require_once __DIR__ . '/friends.php';
    foreach (q('SELECT n.name, f.points FROM npcs n JOIN npc_friends f ON f.npc_id = n.id AND f.user_id = ? WHERE n.home_location_id = ?', [$uid, (int)$u['location_id']])->fetchAll() as $r) {
        if (friend_level((int)$r['points'])['index'] >= $need) { $host = $r['name']; break; }
    }
    $opt('villager', $host ? 'Stay with ' . $host : 'Stay with a friendly villager', 'sleep', 'free', $host !== null, 'A villager here must be a ' . (FRIEND_LEVELS[$need][1] ?? 'closer friend') . ' first.');
    return $out;
}

/** Is a camp the only bed here? On a walk or in a delve, and at any place without an inn (wonder, haven, lair). Their own home village is never one. */
function gclock_camps_here(array $u): bool
{
    if (q_val("SELECT 1 FROM expeditions WHERE user_id = ? AND status = 'active' LIMIT 1", [(int)$u['id']])) return true;
    $loc = (int)($u['location_id'] ?? 0);
    if ($loc === 0 || $loc === (int)($u['home_village_id'] ?? 0)) return false;
    return !in_array((string)q_val('SELECT kind FROM locations WHERE id = ?', [$loc]), ['village', 'market', 'hub'], true);
}

/** The inn's price for this gnome (2.7.00: a Trail Sight can take a share off for a while). */
function gclock_inn_fee(int $uid): int
{
    $fee = gclock_setting_int('inn_fee_petals', 110);
    if (rw_on()) $fee = (int)ceil($fee * [36, 60, 85, 100, 100][rw_tier(game_here_code($uid)) - 1] / 100);   // 40 Petals in the first region, where a whole day's mending costs 80
    require_once __DIR__ . '/trail_sight_extras.php';
    $d = trail_sight_disc_pct($uid, 'rest');
    return $d > 0 ? max(1, (int)round($fee * (100 - $d) / 100)) : $fee;
}

/** Do one rest option. Returns [ok, message]. Pays costs; refuses if the option is not on offer. */
function gclock_rest(int $uid, string $key, int $campRecipe = 0): array
{
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$u) return [false, 'No such gnome.'];
    $found = null;
    foreach (gclock_rest_options($u) as $o) if ($o['key'] === $key) $found = $o;
    if (!$found) return [false, 'You can’t rest that way here.'];
    if (!$found['ok']) return [false, $found['why'] ?: 'Not right now.'];
    $pre = ['recipe' => null];
    if ($campRecipe > 0 && str_starts_with($key, 'camp_')) {
        $pre = gclock_camp_check($u, $campRecipe);   // decision 32/49: one pot at camp, ready when you wake
        if ($pre['error'] ?? '') return [false, $pre['error']];
    }
    $res = gclock_rest_do($uid, $key, $u);
    if ($res[0] && !empty($pre['recipe'])) $res[1] .= ' ' . gclock_camp_cook($uid, $pre['recipe']);
    return $res;
}

/** Check a camp meal before resting: a known cooking recipe, a free pot and the ingredients. Returns ['recipe' => row] or ['error' => text]. */
function gclock_camp_check(array $u, int $recipeId): array
{
    require_once __DIR__ . '/crafting.php';
    $uid = (int)$u['id'];
    $r = q_one("SELECT * FROM recipes WHERE id = ? AND category = 'cooking'", [$recipeId]);
    if (!$r || !q_val('SELECT 1 FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, $recipeId])) return ['error' => 'You don’t know that camp meal.'];
    $energy = craft_energy_cost($u, 'cooking', (int)$r['energy'], (string)($r['tier'] ?: 'meal'), (string)($r['slug'] ?? ''));
    if (craft_fit(craft_stock($uid, (string)$r['ingredients'], (int)$r['id']), $energy, (int)$u['energy']) < 1) return ['error' => 'You are missing something for that camp meal (ingredients or energy).'];
    return ['recipe' => $r];
}

/** After the rest: start the pot, ready at once (it cooked while you slept). */
function gclock_camp_cook(int $uid, array $r): string
{
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    [$ok, $msg, $info] = cook_start($u, $r, 1, 1, true);
    if (!$ok) return 'The camp meal did not work out: ' . $msg;
    foreach ($info['ids'] as $id) q('UPDATE cook_pots SET ready_tick = ?, ready_at = ? WHERE id = ?', [gclock_user_tick($uid), now(), $id]);
    return '🍲 Your camp meal is ready to collect.' . (($info['mk'] ?? []) ? ' ' . implode(' ', $info['mk']) : '');
}

function gclock_rest_do(int $uid, string $key, array $u): array
{
    $stir = [false, 'Something stirred. Try again.'];
    switch ($key) {
        case 'home_sleep': case 'villager':
            return ($r = game_sleep($uid)) ? [true, gclock_sleep_text($r, 'You sleep soundly. A new day: energy full.', 'in bed')] : $stir;
        case 'home_nap': case 'bench_nap':
            if (gclock_nap_full($u)) return [false, gclock_nap_limit_msg()];   // 3.0.04
            if (gclock_rested($u)) return [false, GCLOCK_RESTED_MSG];
            return ($r = game_nap($uid)) ? [true, gclock_nap_text($r, 'You nap a while')] : $stir;
        case 'bench':
            return ($r = game_sleep($uid, gclock_rough_pct($u))) ? [true, gclock_sleep_text($r, rw_on() ? 'A night on the bench, and you slept like a stone. A new day: energy full.' : 'A stiff night on the bench. A new day, a little rested.', 'on the bench')] : $stir;
        case 'inn_pay':
            $fee = gclock_inn_fee($uid);
            if (q('UPDATE users SET coins = coins - ? WHERE id = ? AND coins >= ?', [$fee, $uid, $fee])->rowCount() !== 1) return [false, 'Not enough ' . setting('currency_name') . '.'];
            if (!($r = game_sleep($uid))) { q('UPDATE users SET coins = coins + ? WHERE id = ?', [$fee, $uid]); return $stir; }
            return [true, gclock_sleep_text($r, 'A proper bed. A new day: energy full.', 'in a proper bed')];
        case 'inn_chores':
            if (!game_spend($uid, gclock_setting_int('inn_chore_minutes', GCLOCK_INN_CHORE_MINUTES))) return $stir;
            return ($r = game_sleep($uid)) ? [true, gclock_sleep_text($r, 'You swept and stacked all evening, then slept well. A new day: energy full.', 'after the chores')] : $stir;
        case 'camp_sleep': case 'camp_nap':
            if ($key === 'camp_nap' && gclock_nap_full($u)) return [false, gclock_nap_limit_msg()];   // 3.0.04, before the gear is taken
            if ($key === 'camp_nap' && gclock_rested($u)) return [false, GCLOCK_RESTED_MSG];   // before the gear is taken
            if (rw_on()) {
                if ($key === 'camp_nap') return ($r = game_nap($uid)) ? [true, gclock_nap_text($r, 'You nap at camp')] : $stir;
                return ($r = game_sleep($uid, gclock_rough_pct($u))) ? [true, gclock_sleep_text($r, 'You camp under the stars. A new day: energy full.', 'under the stars')] : $stir;
            }
            $gear = gclock_gear_item_id();
            if (!give_item($uid, $gear, -1)) return [false, 'You need camping gear.'];   // taken now; a nap with a charge left gives it back below
            if ($key === 'camp_sleep') {
                q('UPDATE users SET camp_naps = 0 WHERE id = ?', [$uid]);
                return ($r = game_sleep($uid)) ? [true, gclock_sleep_text($r, 'You camp under the stars. A new day: energy full.', 'under the stars')] : $stir;
            }
            $charges = gclock_setting_int('camping_gear_nap_charges', 2);
            $used = (int)$u['camp_naps'] + 1;
            if ($used < $charges) { give_item($uid, $gear, 1); q('UPDATE users SET camp_naps = ? WHERE id = ?', [$used, $uid]); }
            else q('UPDATE users SET camp_naps = 0 WHERE id = ?', [$uid]);   // the last nap uses the gear up
            return ($r = game_nap($uid)) ? [true, gclock_nap_text($r, 'You nap at camp')] : $stir;
    }
    return [false, 'Unknown rest.'];
}

// ---------------------------------------------------------------------------------------------------------------------
// Cook pots on the game clock (decision 45: 4x longer, ready_tick). A pot made under game_clock_on has ready_tick; old pots
// keep ready_at (real time). A pot a pal tends keeps ready_at too, but on the PAL work clock (gclock_pal_now: held still against
// real time, moved pal_hours_per_sleep hours at every 06:00); when the pal lets go of it, it gets a ready_tick (gclock_pot_release).
// ---------------------------------------------------------------------------------------------------------------------

/** The gnome's game tick (day*1440 + minute). */
function gclock_user_tick(int $uid): int
{
    $r = q_one('SELECT game_day, game_minute FROM users WHERE id = ?', [$uid]);
    return $r ? gclock_state($r)['tick'] : 0;
}

/** Real seconds of cooking -> game minutes (cook_time_multiplier, default 4). */
function gclock_pot_minutes(int $secs): int
{
    return max(1, (int)ceil($secs / 60) * max(1, gclock_setting_int('cook_time_multiplier', 4)));
}

/** SQL + params for "this pot is ready" (columns of cook_pots, no alias). */
function gclock_pot_ready(int $uid): array
{
    return ['((ready_tick IS NOT NULL AND ready_tick <= ?) OR (ready_tick IS NULL AND ready_at <= ?))', [gclock_user_tick($uid), now()]];
}

/**
 * "Now" on a gnome's pal work clock, as UNIX seconds, to compare with the stored times of a running pal job or a pal-tended pot. With the sleep-days clock
 * on this is the last moment the pal clocks were held (users.pal_real_at): real seconds since then do not count, so ready_at - gclock_pal_now() only
 * shrinks when a 06:00 moves the pal clocks (gclock_pal_mornings). With the clock off it is the real time.
 */
function gclock_pal_now(int $uid): int
{
    if (!gclock_on()) return time();
    $v = q_val('SELECT pal_real_at FROM users WHERE id = ?', [$uid]);
    return $v === null || $v === false || $v === '' ? time() : min(time(), (int)$v);
}

/** A pal lets go of a pot that is still cooking (shift over, or called home): from here it cooks on the gnome's own clock, like a pot the gnome started. No-op with the clock off. */
function gclock_pot_release(int $uid, int $potId, int $secsLeft): void
{
    if (!gclock_on()) return;
    q('UPDATE cook_pots SET ready_tick = ? WHERE id = ? AND user_id = ? AND collected_at IS NULL', [gclock_user_tick($uid) + ($secsLeft > 0 ? gclock_pot_minutes($secsLeft) : 0), $potId, $uid]);
}

/** Game hours of pal work each 06:00 gives (setting pal_hours_per_sleep, default 8). */
function gclock_pal_hours(): int
{
    return max(0, gclock_setting_int('pal_hours_per_sleep', 8));
}

/** "15 min of pal work left · pals work at 6am" for the seconds a pal-tended pot still needs on the pal work clock. */
function gclock_pal_left_text(int $secs): string
{
    return gclock_span_text(max(1, (int)ceil($secs / 60))) . ' of pal work left · pals work at 6am game time';
}

/** One sentence for a pal that was just sent to work on game time. '' with the clock off. */
function gclock_pal_work_note(): string
{
    return gclock_on() ? ' Pals work at 6am game time, ' . gclock_pal_hours() . ' game hours every morning (whether or not you sleep); real time does not count.' : '';
}

// Pantry jars: ready after N sleeps (decision 12). A jar's real cook_minutes are read as real days: 1 day = 1 sleep.

function gclock_jar_days(array $recipe): int
{
    return max(1, (int)ceil(max(0, (int)$recipe['cook_minutes']) / 1440));
}

/** SQL + params for "this jar is ready" (columns of pantry_jars, no alias). */
function gclock_jar_ready(int $uid): array
{
    $r = q_one('SELECT game_day FROM users WHERE id = ?', [$uid]);
    return ['((ready_day IS NOT NULL AND ready_day <= ?) OR (ready_day IS NULL AND ready_at <= ?))', [(int)($r['game_day'] ?? 0), now()]];
}

// ---------------------------------------------------------------------------------------------------------------------
// The one new-day hook (decision 56). Pal jobs keep their real-time code; a sleep moves their clocks forward instead.
// ---------------------------------------------------------------------------------------------------------------------

/** Called once after every sleep. Only does anything while game_clock_on is 1. */
function game_new_day(int $uid): void
{
    if (!gclock_on()) return;
    gclock_freeze_pals_real($uid);
    gclock_pal_mornings($uid, true);   // pal work is credited per 06:00 morning, not per sleep; a sleep lands on one new 06:00
    require_once __DIR__ . '/pal_crew.php';
    pcrew_save_report($uid, (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]), ['slept' => true]);   // v2.6.40: the Hovel Today tab opens on this
    pcrew_mornings($uid, true);   // the garden crew works this morning, unless it already did at this 06:00 while the gnome stayed up (once per morning, not per sleep)
    // a helper tending this gnome's garden through a player job works the new day (paid pro rata)
    require_once __DIR__ . '/player_jobs.php';
    foreach (q("SELECT * FROM player_jobs WHERE poster_id = ? AND kind = 'tend' AND status = 'taken' AND ends_day IS NOT NULL", [$uid])->fetchAll() as $pj) pjob_replay_days($pj);
}

/**
 * Pal work runs on game time only (Josh, 2026-11-08): real seconds since the last look are pushed back onto every running job and
 * pal-tended pot, so only sleeps (and nothing else) bring them closer to done. Cheap, safe to call often. First call only stamps the time.
 */
function gclock_freeze_pals(int $uid): void
{
    if (!gclock_on()) return;
    gclock_freeze_pals_real($uid);
    gclock_pal_mornings($uid);   // and every 06:00 the clock has reached since the last look gives the pals a whole day of work (whether the gnome slept or not)
}

/**
 * Page-load hook (bootstrap): the garden crew works a 06:00 the gnome reached by staying up, without waiting for a sleep (Josh 2026-11-26: "should pick in the
 * morning for that day, so you don't need to do anything"). Cheap: reads the users row it is given and loads the crew code only when a morning is due.
 * True when the crew worked (the caller re-reads the users row).
 */
function gclock_crew_mornings(array $u): bool
{
    if (!gclock_on() || !empty($u['guest']) || empty($u['id'])) return false;
    if (gclock_night_end($u)) return true;   // the sleep has done the crew's morning too
    if (!array_key_exists('crew_morning', $u)) { require_once __DIR__ . '/pal_crew.php'; pcrew_boot(); return false; }   // the column comes with "Upgrade database"; pcrew_boot adds it
    if ($u['crew_morning'] !== null && $u['crew_morning'] !== '' && gclock_crew_day($u) <= (int)$u['crew_morning']) return false;
    require_once __DIR__ . '/pal_crew.php';
    return pcrew_mornings((int)$u['id']);
}

/** The morning the garden crew works for a users row (game_day, game_minute): the latest 06:00 reached, at most one day past game_day (the garden's own day only moves at a sleep). */
function gclock_crew_day(array $u): int
{
    $s = gclock_state($u);
    return min((int)floor(($s['tick'] - GAME_WAKE_MINUTE) / 1440), $s['day'] + 1);
}

/** The game day of the latest 06:00 this gnome's clock has reached: a sleep lands on 06:00 of the next day, and staying up past 06:00 reaches it on its own. */
function gclock_morning_day(int $uid): int
{
    return (int)floor((gclock_user_tick($uid) - GAME_WAKE_MINUTE) / 1440);
}

/**
 * Pal work happens at 06:00 game time, for the whole day ahead (Josh, 2026-11-18): each 06:00 the clock reaches moves every running pal job and pal-tended pot
 * pal_hours_per_sleep hours (default 8) closer to done. The morning is counted from the game clock, so sleeping at 05:59 and sleeping at noon each pass exactly one
 * 06:00, staying up past 06:00 passes it without a sleep, and sleeping after that does not pass it twice. $slept: called from a sleep, so a gnome with no
 * baseline yet gets this one morning. Safe to call often (a compare-and-set on users.pal_morning); catches up at most 30 mornings.
 */
function gclock_pal_mornings(int $uid, bool $slept = false): void
{
    if (!gclock_on()) return;
    $L = gclock_morning_day($uid);
    $last = q_val('SELECT pal_morning FROM users WHERE id = ?', [$uid]);
    if ($last === null || $last === false || $last === '') {
        q('UPDATE users SET pal_morning = ? WHERE id = ? AND pal_morning IS NULL', [$slept ? $L - 1 : $L, $uid]);
        if (!$slept) return;
        $last = $L - 1;
    }
    $last = (int)$last;
    if ($L <= $last) return;
    if (q('UPDATE users SET pal_morning = ? WHERE id = ? AND pal_morning = ?', [$L, $uid, $last])->rowCount() !== 1) return;   // another tab got it
    $h = gclock_setting_int('pal_hours_per_sleep', 8);
    if ($h > 0) gclock_shift_pal_clocks($uid, min(30, $L - $last) * $h * 3600);
}

/** Hold the pal clocks still against real time (see gclock_freeze_pals). */
function gclock_freeze_pals_real(int $uid): void
{
    if (!gclock_on()) return;
    $last = q_val('SELECT pal_real_at FROM users WHERE id = ?', [$uid]);
    $t = time();
    if ($last === null || $last === false || $last === '') { q('UPDATE users SET pal_real_at = ? WHERE id = ? AND pal_real_at IS NULL', [$t, $uid]); return; }
    $d = $t - (int)$last;
    if ($d === 0) return;   // under 0: the phone's clock was set back; the pal clocks go back with it, so the work left stays the same
    if (q('UPDATE users SET pal_real_at = ? WHERE id = ? AND pal_real_at = ?', [$t, $uid, (int)$last])->rowCount() !== 1) return;   // another tab got it
    gclock_shift_pal_clocks($uid, -$d);
}

/**
 * Move a gnome's running pal work $secs closer to done: active jobs get started_at, ends_at and last_tick earlier (so progress,
 * passive ticks and the end time all jump ahead), and pots a pal tends get their start and ready time earlier.
 * 2.6.91 (Josh: the pal delve "runs in real time and should run on Game Time"): delve re-runs are on game time like trips, shifts and garden stays (they used to be left out).
 * Pal-tended pots are not on the gnome's tick because a pal's cooking is checked by the real-time job code.
 */
function gclock_shift_pal_clocks(int $uid, int $secs): void
{
    foreach (q("SELECT id, started_at, ends_at, last_tick FROM ppal_jobs WHERE user_id = ? AND state = 'active'", [$uid])->fetchAll() as $j) {
        $sh = fn($v) => $v === null || $v === '' ? $v : gmdate('Y-m-d H:i:s', (int)strtotime($v . ' UTC') - $secs);
        q('UPDATE ppal_jobs SET started_at = ?, ends_at = ?, last_tick = ? WHERE id = ?', [$sh($j['started_at']), $sh($j['ends_at']), $sh($j['last_tick']), $j['id']]);
    }
    foreach (q('SELECT id, started_at, ready_at FROM cook_pots WHERE user_id = ? AND collected_at IS NULL AND pal_uid IS NOT NULL', [$uid])->fetchAll() as $p) {
        $sh = fn($v) => $v === null || $v === '' ? $v : gmdate('Y-m-d H:i:s', (int)strtotime($v . ' UTC') - $secs);
        q('UPDATE cook_pots SET started_at = ?, ready_at = ? WHERE id = ?', [$sh($p['started_at']), $sh($p['ready_at']), $p['id']]);
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Time costs (plan section 11, decision 48). Only actions of 10+ game minutes cost time. Setting time_<key> overrides.
// ---------------------------------------------------------------------------------------------------------------------

const GCLOCK_TIME_DEFAULTS = [
    'travel' => 10,        // per trail section
    'wander' => 20, 'gather' => 10, 'craft' => 15,   // craft is per unit
    'arrange' => 10, 'seed' => 10, 'shift' => 240, 'sapling' => 10, 'tend' => 10, 'repair' => 480,
    'lair' => 120, 'landmark' => 20, 'stop' => 15, 'water_other' => 10,
    'sight' => 10,         // v2.6.68: using a Trail Sight (the big set pieces on a map)
    // 2.9.90 rebuild the area (claude/plan-rebuild-final.md section 3): town acts by their energy (0 / 1-4 / 5-8+), a library read or quiz,
    // a journey stage hand-in. Charged only while act_time_by_kind is on (gclock_act_time_on); off = free, as before.
    'town_lo' => 10, 'town_mid' => 20, 'town_hi' => 40, 'town_read' => 10, 'journey_stage' => 30,
];

// ---------------------------------------------------------------------------------------------------------------------
// 2.9.90 rebuild the area (plan-rebuild-final.md sections 2-3): stop act minutes by kind, as a % of time_stop (nearest 5 minutes).
// Switch act_time_by_kind (needs Lasting marks on): 0 = every stop act costs time_stop and town acts / journey stages are free, as before.
// ---------------------------------------------------------------------------------------------------------------------

/** Stop act kind => its time group (act_<group>); every other kind (check, craft, tend) is work, keyed by the act's own energy. */
const GCLOCK_ACT_KIND_GROUP = [
    'buy' => 'buy', 'snack' => 'buy', 'swap' => 'buy', 'seedswap' => 'buy',
    'gossip' => 'quick', 'pick' => 'quick', 'power' => 'quick', 'collect' => 'quick',
    'contest' => 'round', 'thread' => 'round',
    'lore' => 'sit', 'rest' => 'sit',
];

/** Default % of time_stop per group (settings act_pct_<group>, 0-800). */
const GCLOCK_ACT_PCT = ['buy' => 0, 'quick' => 67, 'round' => 133, 'sit' => 200, 'work_e0' => 100, 'work_e1' => 200, 'work_e2' => 300, 'work_e3' => 400];

/** Stop acts take time by kind, town acts and journey stages take time: act_time_by_kind 1 and Lasting marks on. */
function gclock_act_time_on(): bool
{
    return setting('act_time_by_kind') === '1' && setting('stop_marks_open') === '1';
}

/**
 * The time key of a stop act row (section 3): 'stop' while the switch is off; else act_buy / act_quick / act_round / act_sit by kind,
 * or act_work_e0 .. act_work_e3 by the act's own energy from its data row (3 or more = e3), whatever a lasting mark later makes free.
 */
function gclock_stop_key(array $a): string
{
    if (!gclock_act_time_on()) return 'stop';
    $g = GCLOCK_ACT_KIND_GROUP[(string)($a['kind'] ?? '')] ?? null;
    return 'act_' . ($g ?? 'work_e' . min(3, max(0, (int)($a['energy'] ?? 0))));
}

/** Minutes of a stop act group: intdiv(time_stop * pct + 250, 500) * 5, the nearest 5 minutes. A changed time_stop scales every row. */
function gclock_act_minutes(string $group): int
{
    $v = setting('act_pct_' . $group);
    $pct = $v === '' ? (GCLOCK_ACT_PCT[$group] ?? 100) : max(0, min(800, (int)$v));
    return intdiv(gclock_time_cost('stop') * $pct + 250, 500) * 5;
}

/** The time key of a town act (section 3): town_read for a library read or quiz, else town_lo / town_mid / town_hi by its energy; null = free (switch off). */
function gclock_town_key(array $a): ?string
{
    if (!gclock_act_time_on()) return null;
    if (in_array((string)($a['kind'] ?? ''), ['read', 'quiz'], true)) return 'town_read';
    $e = max(0, (int)($a['energy'] ?? 0));
    return $e === 0 ? 'town_lo' : ($e <= 4 ? 'town_mid' : 'town_hi');
}

/** Minutes the rework changes, unless the setting was changed by hand: a work block or a shift is two hours. */
const GCLOCK_TIME_RW = ['repair' => 120, 'shift' => 120];

/** Game minutes one unit of an action costs (0 = free). */
function gclock_time_cost(string $key): int
{
    if (str_starts_with($key, 'act_') && isset(GCLOCK_ACT_PCT[substr($key, 4)])) return gclock_act_minutes(substr($key, 4));   // 2.9.90: stop act by kind
    $v = setting('time_' . $key);
    if (isset(GCLOCK_TIME_RW[$key]) && rw_on() && ($v === '' || (int)$v === GCLOCK_TIME_DEFAULTS[$key])) return GCLOCK_TIME_RW[$key];
    return $v === '' ? (GCLOCK_TIME_DEFAULTS[$key] ?? 0) : max(0, (int)$v);
}

/** Spend the game time for an action, after its energy was paid. Does nothing while game_clock_on is 0. Never blocks (being tired never blocks). */
function gclock_charge(int $uid, string $key, int $units = 1): void
{
    if (!gclock_on()) return;
    $m = gclock_time_cost($key) * max(1, $units);
    if ($m <= 0) return;
    gclock_ledger_snap($uid);
    if (in_array($key, GCLOCK_SPLIT_KEYS, true) && !rw_on()) { gclock_charge_split($uid, $m); return; }   // rework: a two-hour block just runs late, nothing waits for the morning
    game_spend($uid, $m);
}

/** Long actions that may run past 22:00 and finish after the next sleep (decision 43). */
const GCLOCK_SPLIT_KEYS = ['shift', 'repair'];

/**
 * Spend $m minutes; whatever would pass 22:00 is carried to the morning instead (no tired surcharge on it) and the gnome is busy
 * until they sleep (decision 44). Returns the carried minutes.
 */
function gclock_charge_split(int $uid, int $m): int
{
    $u = q_one('SELECT game_day, game_minute, carry_minutes FROM users WHERE id = ?', [$uid]);
    if (!$u) return 0;
    $now = (int)$u['game_minute'];
    $today = max(0, GAME_TIRED_MINUTE - $now);          // minutes left before 22:00
    $spendNow = min($m, $today);
    $carry = $m - $spendNow;
    q('UPDATE users SET game_minute = game_minute + ?, carry_minutes = carry_minutes + ? WHERE id = ? AND game_day = ? AND game_minute = ?',
        [$spendNow, $carry, $uid, (int)$u['game_day'], $now]);
    return $carry;
}

/** Minutes of work still waiting for the next sleep (0 = free to act). */
function gclock_busy_minutes(int $uid): int
{
    return gclock_on() ? max(0, (int)q_val('SELECT carry_minutes FROM users WHERE id = ?', [$uid])) : 0;
}

// ---------------------------------------------------------------------------------------------------------------------
// Closing hours (decisions 17, 41). A shop or stop row may carry open_minute / close_minute; blank = settings
// default_open_minute (360 = 06:00) and default_close_minute (1320 = 22:00). Inns are open all night and never call this.
// ---------------------------------------------------------------------------------------------------------------------

/** [open, close] minutes of the day for a shop / location row (null row = the defaults). */
function gclock_place_hours(?array $row): array
{
    $o = $row['open_minute'] ?? null;
    $c = $row['close_minute'] ?? null;
    $do = setting('default_open_minute');
    $dc = setting('default_close_minute');
    return [
        ($o !== null && $o !== '') ? (int)$o : ($do === '' ? GAME_WAKE_MINUTE : (int)$do),
        ($c !== null && $c !== '') ? (int)$c : ($dc === '' ? GAME_TIRED_MINUTE : (int)$dc),
    ];
}

/**
 * Null when the place is open for an action of $minutes starting now, else a short reason. Flag off = always open.
 * $mayRunLate (split actions, decision 43): only the start must be inside opening hours.
 */
function gclock_closed_reason(array $u, ?array $row, int $minutes = 0, bool $mayRunLate = false): ?string
{
    if (!gclock_on()) return null;
    [$open, $close] = gclock_place_hours($row);
    $now = gclock_state($u)['minute'];
    $fmt = fn(int $m): string => sprintf('%02d:%02d', intdiv($m, 60) % 24, $m % 60);
    if ($now < $open) return 'Closed for now. It opens at ' . $fmt($open) . '.';
    if ($now >= $close && rw_on()) return 'It is ' . $fmt($now) . ': closed for the night. It opens at ' . $fmt($open) . ', after you sleep.';
    if ($now >= $close) return 'Closed for the day. Come back after you sleep (it opens at ' . $fmt($open) . ').';
    if (!$mayRunLate && $minutes > 0 && $now + $minutes > $close) return 'Too late to start that here: it closes at ' . $fmt($close) . '.';
    return null;
}

// ---------------------------------------------------------------------------------------------------------------------
// The logged-in gnome's own date / hour / weekday, for personal systems (NPC chat and gifts, stop limits, errands, festivals,
// NPC schedules). Flag off, or no logged-in gnome (cron, guests of shared pages): the real Hollow clock, exactly as before.
// ---------------------------------------------------------------------------------------------------------------------

/** gclock_state() of the logged-in gnome, read fresh; null when the flag is off or nobody is logged in. */
function gclock_me(): ?array
{
    if (!gclock_on() || !($cu = current_user()) || empty($cu['id'])) return null;
    $u = q_one('SELECT game_day, game_minute FROM users WHERE id = ?', [(int)$cu['id']]);
    return $u ? gclock_state($u) : null;
}

function gclock_my_date(): string
{
    $s = gclock_me();
    return $s ? $s['date'] : hollow_date('Y-m-d');
}

function gclock_my_hour(): int
{
    $s = gclock_me();
    return $s ? $s['hour'] : hollow_hour();
}

function gclock_my_dow(): int
{
    $s = gclock_me();
    return $s ? $s['dow'] : hollow_dow();
}

/** The weather the logged-in gnome sees now: their own game day (admin force reaches it) with the flag on, else the real weather. */
function gclock_my_weather(?string $region = null): string
{
    if (!gclock_me()) return hollow_weather($region);
    return hollow_weather_forced() ?: hollow_weather($region, gclock_my_date());
}

/** The little clock pill for the status strip: game time, day number, tired mark. Links to the Rest page. */
function gclock_pill(array $u, bool $line = false): string
{
    $s = gclock_state($u);
    $t = sprintf('%02d:%02d', intdiv($s['minute'], 60) % 24, $s['minute'] % 60);
    $carry = max(0, (int)($u['carry_minutes'] ?? 0));
    $title = 'Day ' . gclock_day_no($s) . ', ' . $t . ($s['tired'] ? ' (tired: +' . game_surcharge_pct($u) . '% energy)' : '') . ($carry > 0 ? '; ' . round($carry / 60, 1) . ' h of work waits for tomorrow' : '') . '. Open the Rest page to nap or sleep.';
    if ($line) return '<a class="stl gclkl' . ($s['tired'] ? ' tired' : '') . '" href="' . e(url('hovel.php')) . '" title="' . e($title) . '">🕐 <b>' . $t . '</b> <small>day ' . gclock_day_no($s) . '</small>' . ($s['tired'] ? ' 😴' : '') . '</a>';
    return '<span class="st gclk' . ($s['tired'] ? ' tired' : '') . '" title="' . e($title) . '"><a href="' . e(url('hovel.php')) . '">🕐 <b>' . $t . '</b> <small>day ' . gclock_day_no($s) . '</small>' . ($s['tired'] ? ' 😴' : '') . '</a></span>';
}

// Drying racks: like pantry jars, ready after N sleeps (the real dry_hours read as days, minimum 1).
function gclock_rack_days(): int
{
    return max(1, (int)ceil(max(1, (int)setting('dry_hours')) / 24));
}

/** SQL + params for "this bundle is ready" (columns of dry_racks, no alias). */
function gclock_rack_ready(int $uid): array
{
    $day = (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]);
    return ['((ready_day IS NOT NULL AND ready_day <= ?) OR (ready_day IS NULL AND ready_at <= ?))', [$day, now()]];
}

/** The gnome's game tick when the flag is on, else null (stored beside real timestamps so each can be read by the right clock). */
function gclock_tick_or_null(int $uid): ?int
{
    return gclock_on() ? gclock_user_tick($uid) : null;
}

/** Admin settings for sleep-days, merged into settings_schema(). Every default is what the code already uses when the setting is blank. */
function gclock_settings(): array
{
    $i = fn(string $label, int $d, int $min = 0, int $max = 100000): array => ['label' => 'Sleep-days: ' . $label, 'type' => 'int', 'default' => (string)$d, 'min' => $min, 'max' => $max];
    $out = [
        'game_clock_on' => ['label' => 'Sleep-days: ON (each gnome has their own game clock; energy comes back by sleeping; garden, jars, pots, jobs, NPCs and festivals follow it). Do not turn on before the start step is done.', 'type' => 'bool', 'default' => '1'],
        'trickle_energy_cap_pct' => $i('energy slowly comes back by itself (while away or online) up to this % of max; sleep still gives the full bar (0 = no trickle)', 50, 0, 100),
        'trickle_energy_seconds' => $i('the trickle gives +1 energy every this many real seconds', 300, 30, 3600),
        'nap_minutes' => $i('a nap takes this many game minutes', 120, 10, 480),
        'nap_energy_pct' => $i('a nap gives this % of max energy (the first nap of a game day; see the next line)', 40, 0, 100),
        'nap_max_per_day' => $i('most naps in one game day (hovel, bench and camp share it; a further nap is refused until the gnome sleeps; 0 = no limit)', 2, 0, 20),
        'nap_shrink' => ['label' => 'Sleep-days: shrinking naps: what the 1st, 2nd, 3rd ... nap of a game day gives, as % of the nap energy above (comma list; the last number repeats; a sleep starts the count again; hovel, bench and camp naps share it). Empty or 100 = every nap gives the same', 'type' => 'text', 'default' => '100,50,25'],
        'sleep_full_hours' => $i('short night: a sleep gives a full rest only when at least this many game hours are left until 06:00 (bed at 03:00 with 6 = 50% of the energy and healing; bed at or after 06:00 = none, the day still moves on). 0 = every sleep is a full rest', 6, 0, 24),
        'tired_surcharge_pct_per_hour' => $i('extra energy cost per game hour past 22:00 (%)', 10, 0, 100),
        'bench_sleep_energy_pct' => $i('a night on a bench gives this % of max energy', 30, 0, 100),
        'inn_fee_petals' => $i('inn room price (Petals)', 110, 0, 100000),
        'inn_chore_minutes' => $i('inn chores for a bed take this many game minutes (2.9.90: 180, was 240)', GCLOCK_INN_CHORE_MINUTES, 0, 960),
        'villager_sleep_friend_level' => $i('villager lets you sleep over from this friendship level (0 = first, 4 = best)', 4, 0, 6),
        'camping_gear_nap_charges' => $i('camping gear: naps per gear (a full sleep uses it up)', 2, 1, 10),
        'camping_gear_price' => $i('camping gear shop price (Petals)', 100, 1, 100000),
        'cook_time_multiplier' => $i('cooking pots take this many times longer on the game clock', 4, 1, 100),
        'mastery_tiers' => ['label' => 'Craft mastery: makes of one recipe for each tier (comma list)', 'type' => 'text', 'default' => '10,50,200'],
        'mastery_material_cuts' => ['label' => 'Craft mastery: materials cut % per recipe tier (max 50)', 'type' => 'text', 'default' => '10,25,50'],
        'category_mastery_tiers' => ['label' => 'Craft mastery: total makes in a category for each tier (comma list)', 'type' => 'text', 'default' => '100,500,2000'],
        'mastery_yield_pct' => $i('craft mastery: +% yield per category tier', 5, 0, 50),
        'mastery_energy_pct' => $i('craft mastery: -% energy per category tier', 5, 0, 50),
        'job_month_days' => $i('a job-board month is this many sleeps', 28, 7, 120),
        'pal_hours_per_sleep' => $i('pal jobs and pots advance this many hours per game morning (06:00)', 8, 0, 24),
        'trail_pickup_tenths' => $i('Trail finds (✨) come back this many tenths of a game day after you took them on that stretch (55 = 5.5 days; 0 = they come back on the next walk)', 55, 0, 3000),
        'npc_clockwork' => $i('1 = every villager has a weekly clockwork of 2-3 doings (strolls, errands, visits to Trail Sights); 0 = the old random presence', 1, 0, 1),
        'npc_away_pct' => $i('chance a villager is away on a given game day (no chat or gift that day), %', 25, 0, 90),
        'default_open_minute' => $i('shops and stops open at this minute of the day (360 = 06:00)', 360, 0, 1439),
        'default_close_minute' => $i('shops and stops close at this minute of the day (1320 = 22:00)', 1320, 1, 1440),
        'hp_crop_heal' => ['label' => 'Sleep-days: health from eating a crop: everyday, uncommon or flower, treasure, legendary (four numbers, comma separated)', 'type' => 'text', 'default' => '1,2,3,4'],
        'hp_dish_heal' => ['label' => 'Sleep-days: health from a home-cooked snack, meal, feast (three numbers; bought food gives 1)', 'type' => 'text', 'default' => '2,3,4'],
        'amend_game_multiplier' => $i('soil improvers (compost etc.) take their listed minutes times this to work in, in game minutes (96 turns 15 minutes into one sleep); the nutrients are released over the same time', 96, 1, 2000),
        'mulch_game_multiplier' => $i('mulch cover lasts its listed hours times this, in game hours (24 game hours = one sleep; 1 = straw lasts 6 sleeps)', 1, 1, 50),
        'grow_days_by_tier' => ['label' => 'Sleep-days: sleeps a crop needs for growth tiers 1-6 (six numbers, comma separated)', 'type' => 'text', 'default' => '1,2,3,5,7,10'],
    ];
    foreach (GCLOCK_TIME_DEFAULTS as $k => $m) $out['time_' . $k] = $i('game minutes an action costs: ' . $k . ' (0 = free)', $m, 0, 1440);
    // 2.9.90 rebuild the area (claude/plan-rebuild-final.md sections 2-3): stop acts by kind, town acts, journey stages
    $out['act_time_by_kind'] = ['label' => 'Sleep-days: stop acts take time by kind (buying free, a quick go 10 min, a round 20, a long sit 30, work 15 / 30 / 45 / 60 min by its energy, all as % of time_stop); town acts take 10 / 20 / 40 min (library 10) with the busy check and tired surcharge; a journey stage hand-in takes 30 min. Needs Lasting marks on. Off = every stop act costs time_stop, town acts and stages are free, as before (2.9.90)', 'type' => 'select', 'default' => '1', 'options' => ['0' => 'Off', '1' => 'On']];
    $pctLabel = ['buy' => 'buy, snack, swap, seed swap', 'quick' => 'gossip, pick, power, collect', 'round' => 'contest, story thread', 'sit' => 'lore, rest',
        'work_e0' => 'check, craft, tend with 0 energy', 'work_e1' => 'check, craft, tend with 1 energy', 'work_e2' => 'check, craft, tend with 2 energy', 'work_e3' => 'check, craft, tend with 3+ energy'];
    foreach (GCLOCK_ACT_PCT as $g => $pct) $out['act_pct_' . $g] = $i('stop act time by kind: ' . $pctLabel[$g] . ' takes this % of time_stop, to the nearest 5 minutes (2.9.90)', $pct, 0, 800);
    return $out;
}

/**
 * THE ONE-TIME START (called once by the boot step sleep_days_start_2609 (bootstrap.php:616)). Puts a gnome's game date on today's Hollow date (so festival windows,
 * stop_log days and seasons line up at the moment the flag is turned on) at 06:00, and clears any carried work.
 * Returns the number of gnomes changed. Safe to run twice (it sets, it does not add).
 */
function gclock_start_all(?string $today = null): int
{
    $day = game_clock_days_from_epoch($today);
    return q('UPDATE users SET game_day = ?, game_minute = ?, carry_minutes = 0, camp_naps = 0, nap_day = NULL, nap_count = 0', [$day, GAME_WAKE_MINUTE])->rowCount();
}

// Health (Josh, 2026-11-08): no timed healing. Sleep and naps heal the same % as the energy they give; potions as before;
// food from the garden heals a little (hp_crop_heal: everyday, uncommon or flower, treasure, legendary = 1,2,3,4).

/** Heal a gnome by $pct of max health (sleep, nap). No-op when health is off. */
function gclock_heal(array $u, int $pct): int
{
    require_once __DIR__ . '/health.php';
    return $pct > 0 ? hp_heal_pct($u, min(100, $pct)) : 0;
}

/** Health a raw crop or find gives when eaten: 0 for anything that is not produce. */
function gclock_crop_heal(array $item): int
{
    if (($item['category'] ?? '') !== 'produce') return 0;
    $v = array_map('intval', array_pad(array_map('trim', explode(',', setting('hp_crop_heal') !== '' ? setting('hp_crop_heal') : '1,2,3,4')), 4, '1'));
    $plant = q_one('SELECT id, kind FROM plants WHERE produce_item_id = ?', [(int)$item['id']]);
    if (!$plant) return max(0, $v[0]);
    $tiers = q('SELECT tier FROM plant_regions WHERE plant_id = ?', [(int)$plant['id']])->fetchAll(PDO::FETCH_COLUMN);
    $rank = ['staple' => 0, 'flower' => 1, 'uncommon' => 1, 'treasure' => 2];
    $band = $tiers ? min(array_map(fn($t) => $rank[$t] ?? 0, $tiers)) : ($plant['kind'] === 'flower' ? 1 : 0);
    if ($band === 2 && (int)($item['rarity'] ?? 0) >= 80) $band = 3;   // a legendary crop
    return max(0, $v[$band]);
}

/** The value to store in plot_tiles.maint_at "now": the owner's virtual game time with the flag on, else the real time. */
function gclock_maint_now(int $plotId): string
{
    return gclock_on() ? gmdate('Y-m-d H:i:s', gclock_plot_vnow($plotId)) : now();
}

/** Health any food gives when eaten (Josh, decision 58): crops 1-4, finds by rarity, home-cooked snack/meal/feast (hp_dish_heal 2,3,4), bought food 1. */
function gclock_food_heal(array $item): int
{
    $cat = (string)($item['category'] ?? '');
    if ($cat === 'produce') return gclock_crop_heal($item);
    $v = array_map('intval', array_pad(array_map('trim', explode(',', setting('hp_crop_heal') !== '' ? setting('hp_crop_heal') : '1,2,3,4')), 4, '1'));
    if ($cat === 'forage') {
        $r = (int)($item['rarity'] ?? 0);
        return max(0, $v[$r >= 80 ? 3 : ($r >= 45 ? 2 : ($r >= 20 ? 1 : 0))]);
    }
    if ($cat === 'supply' || empty($item['edible'])) return 0;   // potions heal by their own rule
    $tier = (string)home_dish_tier((int)$item['id']);
    if ($tier === '' || strncmp((string)$item['slug'], 'bought-', 7) === 0) return 1;
    $d = array_map('intval', array_pad(array_map('trim', explode(',', setting('hp_dish_heal') !== '' ? setting('hp_dish_heal') : '2,3,4')), 3, '3'));
    return max(0, $d[['snack' => 0, 'meal' => 1, 'feast' => 2][$tier] ?? 1]);
}

/** The owner's "now" in UNIX seconds for a plot: the virtual game clock with the flag, else the real time. For settle_until and similar stamps. */
function gclock_plot_now(int $plotId): int
{
    return gclock_on() && $plotId > 0 ? gclock_plot_vnow($plotId) : time();
}

/** "about 1 sleep" / "3 sleeps" for a span of game minutes (1440 = one sleep), for labels that used to say minutes. */
function gclock_sleeps_text(int $minutes): string
{
    if (rw_on() && $minutes < 1440) return $minutes < 240 ? gclock_span_text($minutes) : '1 sleep';
    if ($minutes < 1440) return $minutes . ' game min';
    $n = (int)ceil($minutes / 1440);
    return $n . ' sleep' . ($n === 1 ? '' : 's');
}

// ---------------------------------------------------------------------------------------------------------------------
// The cost ledger: every energy point and game minute spent during a request is added up and shown to the player once, as
// "⚡ −3 · 🕐 +15 min (now 14:35)". Nothing is hidden: if it cost something, the page says so.
// ---------------------------------------------------------------------------------------------------------------------

/** Remember a gnome's energy and clock before this request first changes them. The summary is the difference at the end, so an action that rolls back shows nothing. */
function gclock_ledger_snap(int $uid): void
{
    if (!gclock_on() || isset($GLOBALS['gclock_ledger'][$uid])) return;
    $r = q_one('SELECT energy, game_day, game_minute, carry_minutes FROM users WHERE id = ?', [$uid]);
    if ($r) $GLOBALS['gclock_ledger'][$uid] = ['energy' => (int)$r['energy'], 'day' => (int)$r['game_day'], 'tick' => (int)$r['game_day'] * 1440 + (int)$r['game_minute'], 'carry' => (int)$r['carry_minutes']];
}

/** The one-line summary text for a tally, or '' when nothing was spent. $nowMinute = the clock afterwards. */
function gclock_cost_line(int $energy, int $minutes, ?int $nowMinute = null, int $carry = 0): string
{
    $bits = [];
    if ($energy > 0) $bits[] = '⚡ −' . $energy . ' energy';
    if ($minutes > 0) {
        $h = intdiv($minutes, 60);
        $span = $h > 0 ? $h . ' h' . ($minutes % 60 ? ' ' . ($minutes % 60) . ' min' : '') : $minutes . ' min';
        $bits[] = '🕐 +' . $span . ($nowMinute !== null ? ' (now ' . sprintf('%02d:%02d', intdiv($nowMinute, 60) % 24, $nowMinute % 60) . ')' : '');
    }
    if ($carry > 0) $bits[] = round($carry / 60, 1) . ' h of it waits for tomorrow';
    return $bits ? implode(' · ', $bits) : '';
}

/** Turn what changed during this request into a message for the logged-in gnome and clear it. Safe to call any number of times. */
function gclock_ledger_flush(): void
{
    if (empty($GLOBALS['gclock_ledger']) || !function_exists('current_user')) return;
    $L = $GLOBALS['gclock_ledger'];
    $GLOBALS['gclock_ledger'] = [];
    if (!gclock_on() || !($cu = current_user()) || empty($L[(int)$cu['id']])) return;
    $s = $L[(int)$cu['id']];
    $row = q_one('SELECT energy, game_day, game_minute, carry_minutes FROM users WHERE id = ?', [(int)$cu['id']]);
    if (!$row) return;
    $minutes = ((int)$row['game_day'] * 1440 + (int)$row['game_minute']) - $s['tick'];
    $carry = max(0, (int)$row['carry_minutes'] - $s['carry']);
    $line = gclock_cost_line(max(0, $s['energy'] - (int)$row['energy']), max(0, $minutes) + $carry, (int)$row['game_minute'], $carry);
    if ($line !== '' && (int)$row['game_day'] === $s['day']) flash($line, 'ok');   // a sleep (day change) has its own message
}

// ---------------------------------------------------------------------------------------------------------------------
// Telling the player what things cost, BEFORE they click. gclock_cost_guide() is the full list (Rest page); gclock_cost_tag() is
// the little " · ⚡3 · 🕐15 min" for a button label. Both read the same settings the game charges from, so they cannot drift.
// ---------------------------------------------------------------------------------------------------------------------

/** "15 min" / "2 h" / "8 h" for game minutes. */
function gclock_span_text(int $minutes): string
{
    if ($minutes <= 0) return 'no time';
    if ($minutes === 1440 && rw_on()) return 'one day';
    if ($minutes < 60) return $minutes . ' min';
    $h = intdiv($minutes, 60);
    return $h . ' h' . ($minutes % 60 ? ' ' . ($minutes % 60) . ' min' : '');
}

/**
 * Button-label tag for an action: energy (with the tired surcharge for this gnome) and game time. '' with the flag off.
 * $energy 0 = free of energy; null = leave the energy out (its own label says it). $units multiplies the time (crafting).
 */
function gclock_cost_tag(?array $u, ?int $energy, string $timeKey = '', int $units = 1): string
{
    if (!gclock_on()) return '';
    $bits = [];
    if ($energy !== null) {
        $e = $u ? game_energy_cost($u, $energy) : $energy;
        $bits[] = $energy > 0 ? '⚡' . $e . ($e !== $energy ? ' (tired)' : '') : 'no energy';
    }
    if ($timeKey !== '') {
        $m = gclock_time_cost($timeKey) * max(1, $units);
        $bits[] = $m > 0 ? '🕐' . gclock_span_text($m) : 'no game time';
    }
    return $bits ? ' · ' . implode(' · ', $bits) : '';
}

/** Every kind of action with its energy and game-time cost: [[label, energy text, time text], ...]. */
function gclock_cost_guide(?array $u = null): array
{
    $t = fn(string $k, int $units = 1): string => gclock_time_cost($k) > 0 ? gclock_span_text(gclock_time_cost($k) * $units) : 'none';
    $e = fn(int $n): string => $n > 0 ? (string)($u ? game_energy_cost($u, $n) : $n) : 'none';
    $nap = gclock_setting_int('nap_minutes', 120);
    $napPct = rw_on() && $u ? gclock_nap_pct($u) : gclock_setting_int('nap_energy_pct', 40);
    $code = rw_on() && !empty($u['id']) ? game_here_code((int)$u['id']) : null;
    $a = fn(string $what, int $old): string => $e($code === null ? $old : game_action_energy($what, $code));   // rework: by region
    $late = rw_on() ? '' : ' (anything past 22:00 waits for tomorrow, and you cannot start another timed job until you sleep)';
    return [
        ['Walk one trail section', 'shown on the walk button', $t('travel') . ' per section'],
        ['Wander off the path', $a('wander', 1), $t('wander')],
        ['Gather', $a('gather', 1), $t('gather')],
        ['Craft', 'shown on the recipe', $t('craft') . ' per item'],
        ['Arrange flowers', $e(max(0, (int)setting('arrange_energy'))), $t('arrange')],
        ['Pack a seed packet', 'none', $t('seed')],
        ['Use a Trail Sight (a big set piece on a map)', 'shown on the button', $t('sight')],
        ...(rw_on() ? [] : [['Florist shift', $e(max(0, (int)setting('florist_energy'))), $t('shift') . $late]]),
        ['Work on a landmark repair', 'shown on the button', $t('repair') . ($late === '' ? '' : ' (same rule as a shift)')],
        ['Visit a landmark', $e(1), $t('landmark')],
        ...($code !== null ? [['Go down a delve', $a('delve', 1), $t('landmark')]] : []),
        ['Enter a lair', $a('lair', 2), $t('lair')],
        ['Rest-stop activity', 'shown on the activity', gclock_act_time_on()   // 2.9.90: by kind (section 3)
            ? 'by kind: buying ' . $t('act_buy') . ', a quick go ' . $t('act_quick') . ', a round ' . $t('act_round') . ', a long sit ' . $t('act_sit') . ', work ' . $t('act_work_e0') . ' to ' . $t('act_work_e3') . ' by its energy'
            : $t('stop')],
        ...(gclock_act_time_on() ? [['Something in a market town (the Green, teahouse, library)', 'shown on the button', $t('town_lo') . ' / ' . $t('town_mid') . ' / ' . $t('town_hi') . ' by its energy (library ' . $t('town_read') . ')'],
            ['Hand in a journey stage', 'none', $t('journey_stage')]] : []),
        ['Plant a sapling', 'shown on the button', $t('sapling')],
        ['Tend (pals, community beds)', 'shown on the button', $t('tend')],
        ['Water a friend’s plot', 'shown on the button', $t('water_other')],
        ['Garden taps: till, plant, water, weed, harvest', 'shown on the button', 'none (the crops move on when you sleep)'],
        ['Nap (needs a seat or bed)', 'gives +' . $napPct . '% energy and health', gclock_span_text($nap)],
        ['Sleep', 'refills energy and health (a bench' . ($late === '' ? ' or a camp' : '') . ' gives ' . ($u ? gclock_rough_pct($u) : GAME_ROUGH_PCT) . '%)', 'jumps to 06:00 of the next day'],
    ];
}

/** What a rest option will do, in plain numbers: "clock 14:05 -> 16:05 · energy 12 -> 28 (+16)". */
function gclock_option_effect(array $u, array $o): string
{
    $s = gclock_state($u);
    $fmt = fn(int $m): string => sprintf('%02d:%02d', intdiv($m, 60) % 24, $m % 60);
    $max = max_energy($u);
    $en = (int)$u['energy'];
    if (($o['kind'] ?? '') === 'nap') {
        $mins = gclock_setting_int('nap_minutes', 120);
        $gain = (int)floor($max * (int)($o['pct'] ?? gclock_nap_pct($u)) / 100);   // 3.0.01: what THIS nap gives (naps shrink through a game day)
        $new = min($max, $en + $gain);
        return 'clock ' . $fmt($s['minute']) . ' → ' . $fmt($s['minute'] + $mins) . ' (+' . gclock_span_text($mins) . ') · energy ' . $en . ' → ' . $new . ' (+' . ($new - $en) . ')';
    }
    $key = (string)($o['key'] ?? '');
    $bed = $s['minute'] + ($key === 'inn_chores' ? gclock_setting_int('inn_chore_minutes', GCLOCK_INN_CHORE_MINUTES) : 0);
    $pct = (int)($o['pct'] ?? gclock_sleep_pct($bed, $key === 'bench' ? gclock_rough_pct($u) : 100));   // 3.0.01: the place's share times the night's share (a late bedtime gives less)
    $new = $pct >= 100 ? $max : max($en, (int)floor($max * $pct / 100));
    $extra = $key === 'inn_chores' ? ' · the chores take ' . gclock_span_text(gclock_setting_int('inn_chore_minutes', GCLOCK_INN_CHORE_MINUTES)) . ' first' : '';
    return 'clock ' . $fmt($s['minute']) . ' → 06:00 next day (+' . gclock_span_text(max(0, 1440 - $s['minute'] + GAME_WAKE_MINUTE)) . ') · energy ' . $en . ' → ' . $new . ' (+' . ($new - $en) . ')' . $extra;
}

/** After a rest: "Day 6, 06:00 (+8 h 30 min) · ⚡ 12 → 40 (+28) · ❤️ +9". $before/$after = users rows (energy, game_day, game_minute). */
function gclock_rest_summary(array $before, array $after, int $hpGain = 0): string
{
    $fmt = fn(int $m): string => sprintf('%02d:%02d', intdiv($m, 60) % 24, $m % 60);
    $spent = ((int)$after['game_day'] * 1440 + (int)$after['game_minute']) - ((int)$before['game_day'] * 1440 + (int)$before['game_minute']);
    $day = (int)$after['game_day'] !== (int)$before['game_day'] ? 'Day ' . gclock_day_no($after) . ', ' : '';
    $bits = [$day . $fmt((int)$after['game_minute']) . ' (+' . gclock_span_text(max(0, $spent)) . ')'];
    $bits[] = '⚡ ' . (int)$before['energy'] . ' → ' . (int)$after['energy'] . ' (' . ((int)$after['energy'] >= (int)$before['energy'] ? '+' : '') . ((int)$after['energy'] - (int)$before['energy']) . ')';
    if ($hpGain > 0) $bits[] = '❤️ +' . $hpGain . ' health';
    return implode(' · ', $bits);
}

// ---------------------------------------------------------------------------------------------------------------------
// Hired helpers (Tool Shed). A normal hire lives on the owner's virtual game clock: contract days are game days, visits come every
// helper_visit_hours GAME hours, so every sleep brings a full day of visits. A pal on garden duty (pj_job) keeps its pal-job timers.
// ---------------------------------------------------------------------------------------------------------------------

/** "Now" for a hire: the owner's virtual clock for a normal hire with the flag on, else the real time. */
function gclock_hire_now(array $hire): int
{
    return gclock_on() && empty($hire['pj_job']) && !empty($hire['plot_id']) ? gclock_plot_vnow((int)$hire['plot_id']) : time();
}

/**
 * Replay a helper's watering by game day: each game day with a visit, a thirsty bed is watered (water_day = that day) and grows
 * that day's share; days with no visit stay dry (owed, as for the player). Counts waterings like the real-time version.
 */
function gclock_helper_water_tile(array $t, array $p, array $visits, array &$stats, ?array &$raw, bool $virtual = true): array
{
    $epoch = (int)strtotime(hollow_season_epoch() . ' 00:00:00 UTC');
    $today = gclock_plot_day((int)$t['plot_id']);
    $before = $stats['water'];
    $days = [];
    if ($virtual) foreach ($visits as $v) $days[intdiv($v - $epoch, 86400)] = true;
    else for ($i = 0; $i < count($visits) && $i < 60; $i++) $days[$today - $i] = true;   // a pal on garden duty: its pal-job timers give a number of visits, each waters one game day, latest first
    ksort($days);
    $lw0 = $t['water_day'] ?? null;
    foreach (array_keys($days) as $d) {
        if ($d > $today) break;
        if (($t['grow_day'] ?? '') !== '' && $t['grow_day'] !== null && $d < (int)$t['grow_day']) continue;   // before the bed was last settled
        $t = gclock_tile_grow($t, $p, $d);                 // settle the days before this visit
        if ((int)$t['growth_seconds'] >= (int)$p['grow_minutes'] * 60) break;   // ready: nothing more to water
        if (($t['water_day'] ?? null) === null || (int)$t['water_day'] < $d) { $t['water_day'] = $d; $stats['water']++; }
        if ($d < $today) $t = gclock_tile_grow($t, $p, $d + 1);   // that day, watered (today is not finished yet)
    }
    $t = gclock_tile_grow($t, $p, $today);                // and on to today
    $write = fn() => q('UPDATE plot_tiles SET growth_seconds = ?, grow_day = ?, owed_days = ?, water_day = ?, nipped = ? WHERE id = ?',
        [$t['growth_seconds'], $t['grow_day'], $t['owed_days'], $t['water_day'] ?? null, (int)($t['nipped'] ?? 0), $t['id']]);
    if ($raw === null) { $write(); return $t; }
    if (tile_write_guarded($raw, $write)) {
        $raw = array_merge($raw, ['growth_seconds' => $t['growth_seconds'], 'grow_day' => $t['grow_day'], 'owed_days' => $t['owed_days'], 'water_day' => $t['water_day'] ?? null]);
        return $t;
    }
    $stats['water'] = $before;
    return annotate_tile($raw, $p);
}

/**
 * Chance (percent) that a watering also covers the NEXT game day. A watering normally lasts its own game day; whatever makes it last
 * longer in real time (rain barrel levels 25/40/55%, a barrel or shade tree beside the bed, a damp climate) becomes
 * the chance of a second day. Rolled once per bed and day, the same for everyone who looks.
 */
function gclock_water_carry_pct(array $t, ?array $p): int
{
    $rain = !empty($t['_rain']) ? [1 => 1.25, 2 => 1.40, 3 => 1.55][min(3, (int)$t['_rain'])] : 1.0;
    $barrel = !empty($t['_barrel']) ? 1 + (int)setting('yard_barrel_percent') / 100 : 1.0;
    $shade = !empty($t['_shade']) ? 1 + (int)setting('yard_shade_percent') / 100 : 1.0;
    $clim = max(0.2, 1 + ((int)($t['_clim']['water'] ?? 0) + ((int)($t['mulch'] ?? 0) <= 0 ? (int)($t['_clim']['water_bare'] ?? 0) : 0)) / 100);
    return (int)max(0, min(90, round(($rain * $barrel * $shade * $clim - 1) * 100)));
}

/** The weekday name ("Monday") on the logged-in gnome's own date (real weekday with the flag off). */
function gclock_my_weekday(): string
{
    return gclock_me() ? gmdate('l', hollow_day_number(gclock_my_date()) * 86400) : hollow_date('l');
}

/**
 * "Moving on" (decision on NPCs): with sleep-days a villager is away on some game days, so sleeping fast cannot farm friendship.
 * Deterministic per villager and date (setting npc_away_pct, default 25%), same for everyone. $key: 'n<id>' town NPC, 's<id>' stop villager.
 * Always false with the flag off, and never for a gnome who is not logged in.
 */
function gclock_npc_away(string $key): bool
{
    if (!gclock_me()) return false;
    if ($key !== '' && $key[0] === 'n') {   // 2.6.34: calling mentors never go visiting family (they hold the chapters)
        static $mentorIds = null;
        if ($mentorIds === null) {
            require_once __DIR__ . '/calling_quests.php';
            $slugs = array_merge(array_column(CALLING_MENTORS, 1), rw_on() ? array_merge(array_values(R5_LEAD), ['marigold-puddleby']) : []);   // nor do those who look after a region
            $mentorIds = array_map('intval', q('SELECT id FROM npcs WHERE slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')', $slugs)->fetchAll(PDO::FETCH_COLUMN));
        }
        if (in_array((int)substr($key, 1), $mentorIds, true)) return false;
    }
    $v = setting('npc_away_pct');
    $pct = $v === '' ? 25 : max(0, min(90, (int)$v));
    return $pct > 0 && hollow_unit('away|' . $key . '|' . gclock_my_date()) * 100 < $pct;
}
