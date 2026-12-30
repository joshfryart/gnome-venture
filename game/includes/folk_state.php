<?php
declare(strict_types=1);

/*
 * How the folk are doing, from the mend steps of their place. Nothing is stored: 0 or 1 Sheltering, 2 Helping, 3 Back at work, 4 Home.
 *   a villager (stop_folk row)  the finished steps of their village; a hamlet follows its region (ruin 1, work 2, fixed 4)
 *   townsfolk (npcs row)        a region town follows the region's Mended %, 4 once its lamp is lit; Mossbottom is open for business: 3, and 4 when all five lamps are lit
 * FOLK_STATES has the word, the words when tapped and the class of each state (assets/folk5.css: .fst-0 grey ... .fst-4 gold frame).
 * Hearts and crowds follow the same steps: rwh_mend_step__folk_state() below, stop_folk_of() in stop_folk.php.
 */

const FOLK_STATES = [
    0 => ['Sheltering', 'Getting by under somebody else’s roof.'],
    1 => ['Sheltering', 'Getting by under somebody else’s roof.'],
    2 => ['Helping', 'Has turned up with a hammer.'],
    3 => ['Back at work', 'Open again. Slightly out of practice.'],
    4 => ['Home', 'Home. The boots are by the door.'],
];
/** The slot of the one who was brought home, behind every other villager of the place. */
const FOLK_HOME_SLOT = 90;

/** An npcs or stop_folk row => 0 to 4. $uid: whose world (0 = the signed-in gnome). 4 where nothing is broken (mending off). */
function folk_state($npcOrFolk, int $uid = 0): int
{
    if (!rw_fn('mend_on') || !mend_on() || !is_array($npcOrFolk)) return 4;
    $uid = $uid ?: (int)((current_user() ?? [])['id'] ?? 0);
    $loc = folk_state_loc((int)($npcOrFolk['location_id'] ?? $npcOrFolk['home_location_id'] ?? 0));
    if (!$loc || $uid < 1) return isset($npcOrFolk['location_id']) ? 0 : 3;
    if (isset($npcOrFolk['location_id'])) return folk_place_state($uid, $loc);
    $code = mend_code((int)($loc['region_id'] ?? 0));
    if ($code === '') return count(array_filter(R5, fn(string $c): bool => mend_lamp_lit($uid, $c))) === count(R5) ? 4 : 3;
    if (mend_lamp_lit($uid, $code)) return 4;
    return ['ruin' => 1, 'work' => 2, 'fixed' => 3][mend_region_look($uid, $code)];
}

/** The state of everyone who lives at a village. */
function folk_place_state(int $uid, array $loc): int
{
    if ($p = mend_stop($loc)) return min(4, count(mend_done($uid, $loc, $p)) + ($p['steps'] < 4 ? 2 * (int)(count(mend_done($uid, $loc, $p)) >= $p['steps']) : 0));
    $code = mend_hamlet($loc);
    return $code === '' ? 4 : ['ruin' => 1, 'work' => 2, 'fixed' => 4][mend_region_look($uid, $code)];
}

/** A locations row by id, once per page. */
function folk_state_loc(int $id): ?array
{
    static $c = [];
    return $id < 1 ? null : ($c[$id] ??= (q_one('SELECT * FROM locations WHERE id = ?', [$id]) ?: null));
}

/** How many villagers show at a village: 1 until its Bring home is done, then all (999); a hamlet by its region: 1, 2, all. */
function folk_crowd(int $uid, array $loc): int
{
    if ($uid < 1) return 999;
    if ($p = mend_stop($loc)) return $p['steps'] < 4 || in_array('home', mend_done($uid, $loc, $p), true) ? 999 : 1;
    $code = mend_hamlet($loc);
    return $code === '' ? 999 : ['ruin' => 1, 'work' => 2, 'fixed' => 999][mend_region_look($uid, $code)];
}

/** Does this villager never go visiting? The one who looks after an unfinished place (the roof is open), and the one who has only just come home. */
function folk_stays(array $folk): bool
{
    if (!rw_fn('mend_on') || !mend_on()) return false;
    $loc = folk_state_loc((int)($folk['location_id'] ?? 0));
    if ((int)($folk['slot'] ?? 0) === FOLK_HOME_SLOT) return true;
    if (!$loc || (int)($folk['slot'] ?? 0) > 3) return false;
    $uid = (int)((current_user() ?? [])['id'] ?? 0);
    return $uid > 0 && (mend_stop($loc) || mend_hamlet($loc) !== '') && folk_place_state($uid, $loc) < 4;
}

/** The one who came home to a village (data/mend_home.txt) as a villager of it, made the first time. Null when nobody is waited for there, or not home yet. */
function folk_homecomer(array $loc, int $uid): ?array
{
    static $busy = false;   // mend_home() asks for the villagers itself
    if ($busy || !($p = mend_stop($loc)) || $p['steps'] < 4) return null;
    $get = fn(): ?array => q_one('SELECT * FROM stop_folk WHERE location_id = ? AND slot = ?', [(int)$loc['id'], FOLK_HOME_SLOT]) ?: null;
    if ($uid < 1 || !in_array('home', mend_done($uid, $loc, $p), true)) return null;
    if ($row = $get()) return $row;
    $busy = true;
    try {
        $h = mend_home($loc);
        if ($h['art'] === '' || $h['name'] === '') return null;
        $sp = ucwords(str_replace('-', ' ', (string)preg_replace('/^folk-|-\d$/', '', $h['art'])));
        $pers = array_keys(TALK_LINES_MEND);
        db_insert('stop_folk', ['location_id' => (int)$loc['id'], 'slot' => FOLK_HOME_SLOT, 'name' => $h['name'], 'species' => $sp, 'personality' => $pers[crc32('home|' . $loc['slug']) % count($pers)],
            'role' => 'Home again', 'bio' => ucfirst((string)$h['who']) . '. Was ' . $h['where'] . '.']);
    } catch (PDOException $e) { /* made by another request */
    } finally { $busy = false; }
    return $get();
}

/** A finished step: whoever looks after the place likes you a heart more, and at the end the neighbours come back too. A region's 25, 50, 75, 100% and its lamp do the same for its lead. */
function rwh_mend_step__folk_state(array $unlocks, int $uid, array $loc, string $key): array
{
    require_once __DIR__ . '/stop_folk.php';
    require_once __DIR__ . '/friends.php';
    $p = mend_place($loc);
    if (!$p) return $unlocks;
    if ($p['kind'] === 'village' && in_array($key, MEND_KEYS, true)) {
        $m = q_one('SELECT * FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY slot LIMIT 1', [(int)$loc['id']]);
        if (!$m && stop_folk_ensure($loc)) $m = q_one('SELECT * FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY slot LIMIT 1', [(int)$loc['id']]);
        if ($m && ($n = stop_friend_heart_up($uid, (int)$m['id'])) > 0) $unlocks[] = ['folk', 'heart:s' . (int)$m['id'], $m['name'] . ' likes you more: ' . $n . ' of 5 hearts'];
        if ($key === 'home') {
            require_once __DIR__ . '/folk5_view.php';
            $n = long_table_count($uid);
            $unlocks[] = ['folk', 'chair:' . $n, $n < 35 ? 'A chair at the Long Table is taken. ' . (35 - $n + 1) . ' to go' : 'One chair is left at the Long Table, but it’s saved for someone'];
        }
        if ($key === 'home' && ($h = folk_homecomer($loc, $uid))) $unlocks[] = ['folk', 'home:s' . (int)$h['id'], $h['name'] . ' lives here again, and the neighbours are back'];
    }
    if ((str_starts_with($key, 'beat:') || $key === 'lamp') && ($n = q_one('SELECT id, name FROM npcs WHERE slug = ? AND active = 1', [R5_LEAD[$p['code']]]))
        && ($h = friend_heart_up($uid, (int)$n['id'], $key === 'lamp' ? 5 : 0)) > 0) $unlocks[] = ['folk', 'heart:n' . (int)$n['id'], $n['name'] . ' likes you more: ' . $h . ' of 5 hearts'];
    return $unlocks;
}

/** Mossbottom's Here page: the Long Table. */
function rwh_here_extra__folk_state(string $html, array $u, array $loc): string
{
    if (!mend_on() || (string)($loc['region'] ?? '') !== HUB_REGION || !in_array((string)($loc['kind'] ?? ''), ['hub', 'market'], true)) return $html;
    require_once __DIR__ . '/folk5_view.php';
    return $html . long_table_card((int)$u['id']);
}

/** What a villager or one of the townsfolk says today when they have nothing of their own to say about the mend: about the place, about nothing much, or ('') what they would have said anyway. */
function folk_line(int $uid, array $folk, int $state): string
{
    require_once __DIR__ . '/friends.php';
    $pers = isset(TALK_LINES[(string)$folk['personality']]) ? (string)$folk['personality'] : 'Cheerful';
    $h = crc32('line|' . $uid . '|' . ($folk['slug'] ?? 's' . $folk['id']) . '|' . gclock_my_date());
    if ($h % 3 === 0) return TALK_LINES_MEND[$pers][$state >= 4 ? 'after' : 'before'];
    return $h % 3 === 1 ? TALK_LINES[$pers][intdiv($h, 3) % count(TALK_LINES[$pers])] : '';
}
