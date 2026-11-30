<?php
declare(strict_types=1);

// Player perks (2.6.33): a full stop meter (Repairs, Larder, Cheer) gives the PLAYER a perk that works everywhere for
// perk_days (7) game days. Same perk again = refresh, no stack. At most perk_max (3) run; a 4th drops the one ending soonest.
// Which perk: seeded by (player, stop, game day) from that meter's pool, preferring one that is not already running.
// Numbers are admin settings (perk_*). Design notes: docs/stop-perk-ideas.md.

const PLAYER_PERKS = [   // key => [meter, icon, name, text]
    'light_feet'   => ['repairs', '🥾', 'Light Feet', 'Walking a road costs 1 less energy'],
    'good_bones'   => ['repairs', '🦴', 'Good Bones', 'Healing gives 25% more'],
    'seasoned'     => ['larder', '🧂', 'Seasoned', 'Home-cooked dishes give 20% more energy'],
    'green_thumb'  => ['larder', '🌱', 'Green Thumb', 'Harvests: 10% chance of one extra'],
    'packed_lunch' => ['larder', '🥪', 'Packed Lunch', 'Meal and potion boosts last 25% longer'],
    'slow_simmer'  => ['larder', '🍲', 'Slow Simmer', 'Pots cook 20% faster'],
    'spring_step'  => ['cheer', '👟', 'Spring in Step', 'Walking takes 15% less time'],
    'bright_mood'  => ['cheer', '😊', 'Bright Mood', '10% more XP from everything'],
    'silver_tongue' => ['cheer', '🗣️', 'Silver Tongue', 'Shops charge 5% less'],
];

/** Lasting marks (stop_marks.php) replace these perks: none is granted while stop_marks_open is on, running ones end on their date,
 *  and perk_old_retired (with marks on; default on since 2.9.89) ends them all at once (proposal-stop-perks.md section 8). Each gnome with an old perk
 *  still running is settled once at that moment: player_perks_retire_pay() below. */
function player_perks_retired(): bool
{
    return setting('stop_marks_open') === '1' && setting('perk_old_retired') === '1';
}

/** perk key => last day (Y-m-d), running now. */
function player_perks_active(int $uid, bool $refresh = false): array
{
    static $cache = [];
    if ($uid < 1 || player_perks_retired()) return [];
    $today = gclock_my_date();
    if ($refresh || !isset($cache[$uid]) || $cache[$uid][0] !== $today) {
        $out = [];
        try {
            foreach (q('SELECT perk_key, until FROM player_perks WHERE user_id = ?', [$uid])->fetchAll() as $r) {
                if ((string)$r['until'] >= $today && isset(PLAYER_PERKS[$r['perk_key']])) $out[(string)$r['perk_key']] = (string)$r['until'];
            }
        } catch (Throwable $e) { $out = []; }   // table not made yet (before Upgrade database)
        $cache[$uid] = [$today, $out];
    }
    return $cache[$uid][1];
}

function player_perk(int $uid, string $key): bool
{
    return isset(player_perks_active($uid)[$key]);
}

/** Percent change helper: $n scaled by the perk's setting when it runs. */
function player_perk_pct(int $uid, string $key, string $setting): int
{
    return player_perk($uid, $key) ? (int)setting($setting) : 0;
}

/** Days left (1 = last day) for a running perk. */
function player_perk_days_left(string $until): int
{
    return max(1, stop_days_between(gclock_my_date(), $until) + 1);
}

/** Give a perk for a filled meter. Returns [key, refreshed?, dropped key or '']. */
function player_perk_grant(int $uid, int $locId, string $meter): array
{
    $pool = array_keys(array_filter(PLAYER_PERKS, fn($p) => $p[0] === $meter));
    if (!$pool) return ['', false, ''];
    $run = player_perks_active($uid, true);
    $today = gclock_my_date();
    $start = crc32($uid . '|' . $locId . '|' . $today) % count($pool);
    $key = $pool[$start];
    for ($i = 0; $i < count($pool); $i++) if (!isset($run[$pool[($start + $i) % count($pool)]])) { $key = $pool[($start + $i) % count($pool)]; break; }
    $days = max(1, (int)setting('perk_days'));
    $until = gmdate('Y-m-d', strtotime($today . ' 12:00:00 UTC +' . ($days - 1) . ' days'));
    $refreshed = isset($run[$key]);
    $dropped = '';
    if (!$refreshed && count($run) >= max(1, (int)setting('perk_max'))) {
        asort($run);
        $dropped = (string)array_key_first($run);
        q('DELETE FROM player_perks WHERE user_id = ? AND perk_key = ?', [$uid, $dropped]);
    }
    if (q_val('SELECT 1 FROM player_perks WHERE user_id = ? AND perk_key = ?', [$uid, $key])) {
        q('UPDATE player_perks SET until = ?, meter = ?, from_location_id = ? WHERE user_id = ? AND perk_key = ?', [$until, $meter, $locId, $uid, $key]);
    } else {
        db_insert('player_perks', ['user_id' => $uid, 'perk_key' => $key, 'meter' => $meter, 'until' => $until, 'from_location_id' => $locId]);
    }
    player_perks_active($uid, true);
    return [$key, $refreshed, $dropped];
}

/** Line for a new perk. */
function player_perk_line(array $res): string
{
    [$key, $refreshed] = $res;
    if ($key === '') return '';
    [, $ico, $name, $text] = PLAYER_PERKS[$key];
    return '🌟 ' . $ico . ' ' . $name . ($refreshed ? ' refreshed' : '') . ': ' . $text . ', everywhere, for ' . max(1, (int)setting('perk_days')) . ' days.';
}

/** Rows for the header effects list: [icon, name, what it does, seconds left]. */
function player_perk_effects(int $uid): array
{
    $out = [];
    foreach (player_perks_active($uid) as $key => $until) {
        [, $ico, $name, $text] = PLAYER_PERKS[$key];
        $d = player_perk_days_left($until);
        $out[] = [$ico, $name, $text . ' · ' . $d . ' day' . ($d === 1 ? '' : 's') . ' left', $d * 86400];
    }
    return $out;
}

/** HTML for the Perks card: your running perks, account-wide. */
function player_perks_html(int $uid): string
{
    $run = player_perks_active($uid);
    $h = '<h4>Your perks (work everywhere)</h4>';
    if (!$run) return $h . '<div class="pkempty"><span>None yet. Fill a bar at any stop to earn one.</span></div>';
    foreach ($run as $key => $until) {
        [, $ico, $name, $text] = PLAYER_PERKS[$key];
        $d = player_perk_days_left($until);
        $h .= '<div class="pkperk"><span class="pkbadge">' . e($ico) . '</span><div class="pkpt"><b>' . e($name) . '</b><span class="pkfx">' . e($text) . '</span></div>'
            . '<div class="pkleft"><small>' . $d . ' day' . ($d === 1 ? '' : 's') . ' left</small></div></div>';
    }
    return $h;
}

// ---------------------------------------------------------------- 2.9.89: the retirement, once per gnome

const PERK_RETIRE_PETALS_PER_DAY = 10;   // what one day left on one old perk is worth when the old perks are retired (3 perks x 7 days = 210 Petals at most)
const PERK_RETIRE_MARK = '_retired';     // a player_perks row with this key = this gnome was settled (until = the day); PLAYER_PERKS never has it, so it never runs

/** The gnome's own game day (sleep-days clock), without needing them to be the current user. */
function player_perks_today_of(int $uid): string
{
    if (function_exists('gclock_on') && gclock_on() && ($r = q_one('SELECT game_day, game_minute FROM users WHERE id = ?', [$uid]))) return (string)gclock_state($r)['date'];
    return hollow_date('Y-m-d');
}

/**
 * Settle one gnome when the old 7-day perks are retired (player_perks_retired()): each old perk still running pays PERK_RETIRE_PETALS_PER_DAY
 * Petals per day it had left, the rows end yesterday (so switching the retirement off again does not bring paid days back), and a notice says so
 * on the next page. Exactly once: the marker row (UNIQUE user_id + perk_key) is the claim. A gnome with no running old perk gets only the marker.
 * Returns the Petals paid (0 = nothing to pay, already settled, or not retired).
 */
function player_perks_retire_pay(int $uid): int
{
    if ($uid < 1 || !player_perks_retired()) return 0;
    try {
        if (q_val('SELECT 1 FROM player_perks WHERE user_id = ? AND perk_key = ?', [$uid, PERK_RETIRE_MARK])) return 0;
        require_once __DIR__ . '/stop_living.php';   // stop_days_between
        $today = player_perks_today_of($uid);
        $run = [];
        foreach (q('SELECT perk_key, until FROM player_perks WHERE user_id = ?', [$uid])->fetchAll() as $r) {
            if (isset(PLAYER_PERKS[$r['perk_key']]) && (string)$r['until'] >= $today) $run[(string)$r['perk_key']] = max(1, stop_days_between($today, (string)$r['until']) + 1);
        }
        db()->beginTransaction();
        try {
            db_insert('player_perks', ['user_id' => $uid, 'perk_key' => PERK_RETIRE_MARK, 'meter' => 'paid', 'until' => $today, 'from_location_id' => null]);   // the claim: a second tab fails here
        } catch (Throwable $e) { db()->rollBack(); return 0; }
        $petals = 0;
        foreach ($run as $days) $petals += PERK_RETIRE_PETALS_PER_DAY * min(30, $days);
        if ($run) {
            q('UPDATE player_perks SET until = ? WHERE user_id = ? AND perk_key <> ? AND until >= ?', [gmdate('Y-m-d', strtotime($today . ' 12:00:00 UTC -1 day')), $uid, PERK_RETIRE_MARK, $today]);
            give_petals($uid, $petals, 'old perks retired');
            $names = implode(', ', array_map(fn($k) => PLAYER_PERKS[$k][2] . ' (' . $run[$k] . ' day' . ($run[$k] === 1 ? '' : 's') . ' left)', array_keys($run)));
            require_once __DIR__ . '/trade.php';
            notify($uid, 'Your old 7-day perks have been retired: ' . $names . '. Lasting marks take their place. For the days you had left you get ' . money_txt($petals) . '.');
        }
        db()->commit();
        player_perks_active($uid, true);
        return $petals;
    } catch (Throwable $e) {
        try { if (db()->inTransaction()) db()->rollBack(); } catch (Throwable $e2) {}
        error_log('player_perks_retire_pay: ' . $e->getMessage());
        return 0;
    }
}

/** Settle every gnome that still has an old perk row (the one-time step when the retirement goes on; boot step perk_old_retire_2989). Returns the gnomes paid. */
function player_perks_retire_all(): int
{
    if (!player_perks_retired()) return 0;
    $n = 0;
    try {
        foreach (q('SELECT DISTINCT user_id FROM player_perks')->fetchAll() as $r) if (player_perks_retire_pay((int)$r['user_id']) > 0) $n++;
    } catch (Throwable $e) { error_log('player_perks_retire_all: ' . $e->getMessage()); }
    return $n;
}
