<?php
declare(strict_types=1);
/**
 * The goals of the Mending Book (rework section 10): 15 goals in 30 steps, none of a closed region, plus the one-time tidy of the old Almanac.
 * Steps are rows of almanac_milestones (kind 'key', unlock_key below); user_milestones keeps what is earned, as before.
 *   mend:<code>:50|100   that much of the region is mended        crops:<code>:bronze|silver|gold   its crop set (region_tier_progress)
 *   calm:<n>             kinds of creature calmed                 lamps:<n>                         regions with their lamp lit
 * Only the crop medals pay Petals (rework section 6): every other goal gives a title and a thing to place or plant.
 */

const ALMANAC5_MEDAL = ['bronze' => 100, 'silver' => 250, 'gold' => 500];   // Petals, times the region's tier
const ALMANAC5_CALM = [10 => ['Quiet Step', 'bird-box'], 25 => ['Calm Voice', 'birdbath'], 50 => ['Friend of the Rattled', 'fountain']];   // kinds calmed => title, a thing to place
const ALMANAC5_TITLES = ['NA' => 'Maple Mender', 'NWE' => 'Mist Mender', 'CA' => 'Maize Mender', 'CB' => 'Island Mender', 'SA' => 'Mountain Mender'];
const ALMANAC5_MENDED = ['NA' => 'silver-birch', 'NWE' => 'stone-lantern', 'CA' => 'sundial', 'CB' => 'hammock', 'SA' => 'gnome-statue'];   // a thing to place, once all of a region is mended
const ALMANAC5_VERSION = '1';

/** The 15 goals: key => ['icon', 'name', 'kind' => mend|crops|calm|lamps, 'code', 'steps' => [[unlock key, Petals, item slug, qty, title], ...]]. */
function almanac5_goals(): array
{
    static $g = null;
    if ($g !== null) return $g;
    $g = [];
    foreach (R5 as $code) {
        $g['mend-' . $code] = ['icon' => '🏮', 'name' => 'Mend ' . mend_region_name($code), 'kind' => 'mend', 'code' => $code,
            'steps' => [["mend:$code:50", 0, 'plain-compost', 5, null], ["mend:$code:100", 0, ALMANAC5_MENDED[$code], 1, ALMANAC5_TITLES[$code]]]];
    }
    foreach (R5 as $code) {
        $steps = [];
        foreach (ALMANAC5_MEDAL as $medal => $petals) $steps[] = ["crops:$code:$medal", $petals * rw_tier($code), null, 0, null];
        $g['crops-' . $code] = ['icon' => '🌾', 'name' => 'Crops of ' . mend_region_name($code), 'kind' => 'crops', 'code' => $code, 'steps' => $steps];
    }
    foreach (ALMANAC5_CALM as $n => [$title, $thing]) {
        $g['calm-' . $n] = ['icon' => '🐾', 'name' => 'Calm ' . $n . ' kinds', 'kind' => 'calm', 'code' => '', 'steps' => [["calm:$n", 0, $thing, 1, $title]]];
    }
    $g['lamps-1'] = ['icon' => '🕯️', 'name' => 'The first lamp', 'kind' => 'lamps', 'code' => '', 'steps' => [['lamps:1', 0, 'garden-bench', 1, 'Wick Trimmer']]];
    $g['lamps-5'] = ['icon' => '🌟', 'name' => 'All five lamps', 'kind' => 'lamps', 'code' => '', 'steps' => [['lamps:5', 0, 'lantern-tree', 1, 'Light of the Hollow']]];
    return $g;
}

/** [now, goal] of one step. */
function almanac5_step_progress(int $uid, string $key): array
{
    [$kind, $a, $b] = explode(':', $key) + [2 => ''];
    if ($kind === 'mend') return [min((int)$b, mend_region_pct($uid, $a)), (int)$b];
    if ($kind === 'calm') return [min((int)$a, almanac5_calmed($uid)), (int)$a];
    if ($kind === 'lamps') return [min((int)$a, count(array_filter(R5, fn(string $c): bool => mend_lamp_lit($uid, $c)))), (int)$a];
    $p = almanac5_tiers($uid, $a);
    $now = $goal = 0;
    foreach (['bronze' => ['staple'], 'silver' => ['staple', 'uncommon'], 'gold' => ['staple', 'uncommon', 'treasure', 'flower']][$b] as $part) {
        $now += min($p[$part]['have'], $p[$part]['need']);
        $goal += $p[$part]['need'];
    }
    return [$now, max(1, $goal)];
}

/** region_tier_progress() by region code, read once until $forget (three steps ask for the same numbers). */
function almanac5_tiers(int $uid, string $code, bool $forget = false): array
{
    static $t = [];
    if ($forget) $t = [];
    return $code === '' ? [] : ($t["$uid:$code"] ??= region_tier_progress($uid, almanac5_region_id($code)));
}

/** What a step asks, in a few words. */
function almanac5_step_text(string $key): string
{
    [$kind, $a, $b] = explode(':', $key) + [2 => ''];
    return match ($kind) {
        'mend' => (int)$b === 100 ? 'Mend all of it' : 'Mend ' . $b . '% of it',
        'crops' => ['bronze' => 'Bronze: grow every staple', 'silver' => 'Silver: and every uncommon crop', 'gold' => 'Gold: and all the rest, flowers too'][$b],
        'calm' => 'Win against ' . $a . ' different kinds of creature',
        default => (int)$a === 1 ? 'Finish a Great Repair' : 'Finish all five Great Repairs',
    };
}

/** What a step pays: "250 Petals", "5 Plain Compost", "the title Maple Mender". */
function almanac5_step_pay(array $s): string
{
    $out = [];
    if ($s[1] > 0) $out[] = number_format($s[1]) . ' Petals';
    if ($s[2] !== null) $out[] = $s[3] . ' ' . q_val('SELECT name FROM items WHERE slug = ?', [$s[2]]);
    if ($s[4] !== null) $out[] = 'the title ' . $s[4];
    return implode(' and ', $out);
}

/** Kinds of creature this gnome has calmed (won against) in the five regions. */
function almanac5_calmed(int $uid): int
{
    return count(array_filter(almanac5_met($uid), fn(int $st): bool => $st === 2));
}

/** creature slug => 1 met (fought, lost to or seen off), 2 calmed: the calm the trophies count. A creature of no trophy family, like a guardian, counts as calmed once beaten. */
function almanac5_met(int $uid): array
{
    static $c = [];
    if (isset($c[$uid])) return $c[$uid];
    require_once __DIR__ . '/pfcodex.php';
    $out = [];
    foreach (q("SELECT e.unlock_key FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id WHERE ue.user_id = ? AND e.unlock_key LIKE 'creature:%'", [$uid])->fetchAll(PDO::FETCH_COLUMN) as $k) $out[substr((string)$k, 9)] = 1;
    if (pfcx_ensure()) foreach (q("SELECT slug, won FROM pf_codex WHERE user_id = ? AND piece = ''", [$uid])->fetchAll() as $r) $out[(string)$r['slug']] = (int)$r['won'] === 1 && (pfd_trophy_kind($r) === '' || in_array($r['slug'], R5_BOSS, true)) ? 2 : 1;
    foreach (array_keys(pfd_grants($uid)) as $k) if (str_starts_with((string)$k, 'calm:')) $out[substr((string)$k, 5)] = 2;
    return $c[$uid] = array_intersect_key($out, pfd_roster());
}

function almanac5_region_id(string $code): int
{
    static $ids = null;
    $ids ??= q('SELECT code, id FROM regions')->fetchAll(PDO::FETCH_KEY_PAIR);
    return (int)($ids[$code] ?? 0);
}

/** The goal steps this gnome has just reached: paid and noted. Returns short lines for the toasts. */
function almanac5_check(int $uid): array
{
    almanac5_boot();
    almanac5_open_regions($uid);
    almanac5_tiers($uid, '', true);
    $keys = array_flip(array_column(array_merge(...array_values(array_column(almanac5_goals(), 'steps'))), 0));
    $open = q('SELECT m.* FROM almanac_milestones m LEFT JOIN user_milestones um ON um.milestone_id = m.id AND um.user_id = ? WHERE m.active = 1 AND um.milestone_id IS NULL', [$uid])->fetchAll();
    $msgs = [];
    foreach ($open as $m) {
        if (!isset($keys[$m['unlock_key']])) continue;   // a row from an older world
        [$now, $goal] = almanac5_step_progress($uid, (string)$m['unlock_key']);
        if ($now >= $goal && ($line = almanac_pay_milestone($uid, $m)) !== '') $msgs[] = $line;
    }
    return $msgs;
}

/** A region's page opens when the gnome gets there, not with its gold medal. */
function almanac5_open_regions(int $uid): void
{
    $here = q('SELECT DISTINCT r.code FROM regions r LEFT JOIN region_visits v ON v.region_id = r.id AND v.user_id = ?
               WHERE v.id IS NOT NULL OR r.id = (SELECT l.region_id FROM users u JOIN locations l ON l.id = u.location_id WHERE u.id = ?)', [$uid, $uid])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($here as $code) unlock_entries($uid, 'region:' . strtolower((string)$code));
}

/** Once for a world: the goals of the five regions instead of the old milestones, and no pages about what is gone (other players, treks, no-till, closed regions). */
function almanac5_boot(): void
{
    if (setting('almanac5_v') === ALMANAC5_VERSION) return;
    rw_load_modules();   // pfd_roster(), mend_region_name()
    set_setting('almanac_pfight', '1');   // pfight_pages() would add its help pages again
    almanac5_drop("chapter IN ('General', 'Callings', 'Treks')", []);   // How to play is in almanac_howto5.php
    $keep = array_map(fn(string $s): string => 'creature:' . $s, array_keys(pfd_roster()));
    almanac5_drop("chapter = 'Creatures' AND unlock_key NOT IN (" . implode(',', array_fill(0, count($keep), '?')) . ')', $keep);
    q('DELETE FROM user_milestones');
    q('DELETE FROM almanac_milestones');
    foreach (almanac5_goals() as $g) foreach ($g['steps'] as [$key, $petals, $item, $qty, $title]) {
        db_insert('almanac_milestones', ['name' => $g['name'], 'kind' => 'key', 'threshold' => 0, 'unlock_key' => $key, 'reward_coins' => $petals,
            'reward_item_id' => $item === null ? null : item_id_by_slug($item), 'reward_qty' => $qty, 'reward_title' => $title, 'active' => 1]);
    }
    set_setting('almanac5_v', ALMANAC5_VERSION);
    setting('__reload__');   // or a second check in this same request would tidy, and pay, again
}

/** Delete pages and what gnomes had read of them. */
function almanac5_drop(string $where, array $args): void
{
    q("DELETE FROM user_encyclopedia WHERE entry_id IN (SELECT id FROM encyclopedia_entries WHERE $where)", $args);
    q("DELETE FROM encyclopedia_entries WHERE $where", $args);
}

// ======================= The page =======================

/** Goals: 15 stamps on the left, the nearest three and the title to wear on the right; &e=<goal> = one goal in full. */
function mbk_goals(array $u, array $a): array
{
    $uid = (int)$u['id'];
    $goals = almanac5_goals();
    $got = array_fill_keys(q('SELECT m.unlock_key FROM user_milestones um JOIN almanac_milestones m ON m.id = um.milestone_id WHERE um.user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN), true);
    $h = '';
    $near = [];
    $full = 0;
    foreach ($goals as $k => $g) {
        $n = count(array_filter($g['steps'], fn(array $s): bool => isset($got[$s[0]])));
        $full += (int)($n === count($g['steps']));
        $h .= '<a class="mbk-goal ' . $g['kind'] . ($n === count($g['steps']) ? ' done' : ($n ? ' part' : '')) . ($k === $a['e'] ? ' sel' : '') . '" href="' . e(mbk_url('goals', ['e' => $k])) . '" aria-label="' . e($g['name'] . ', ' . $n . ' of ' . count($g['steps'])) . '"><span>'
            . ($g['code'] !== '' ? mbk_medal($g['code'], 40) : '') . '<i aria-hidden="true">' . $g['icon'] . '</i></span>' . '<b>' . ($g['code'] === '' ? e($g['name']) : mbk_goal_place($g['code'])) . '</b>' . mbk_dots($n, count($g['steps'])) . '</a>';
        foreach ($g['steps'] as $s) if (!isset($got[$s[0]])) { [$now, $goal] = almanac5_step_progress($uid, $s[0]); if ($now || in_array($g['code'], ['', mbk_here_code($u)], true)) $near[$k] = [$now / $goal, $g, $s, $now, $goal]; break; }
    }
    if (isset($goals[$a['e']])) $r = mbk_goal_full($uid, $goals[$a['e']], $got);
    else {
        uasort($near, fn(array $x, array $y): int => $y[0] <=> $x[0]);
        $r = mbk_head('Nearly there');
        foreach (array_slice($near, 0, 3, true) as $k => [, $g, $s, $now, $goal]) $r .= '<a class="mbk-near" href="' . e(mbk_url('goals', ['e' => $k])) . '"><b>' . e($g['name']) . '</b><span>' . e(almanac5_step_pay($s)) . '</span>' . mbk_bar($now, $goal, $now . ' of ' . $goal) . '</a>';
        $r .= mbk_title_form($u);
    }
    return ['l' => mbk_head('Goals', $full . ' of ' . count($goals)) . '<div class="mbk-goals">' . $h . '</div>', 'r' => $r, 'up' => $a['e'] !== '' ? mbk_url('goals') : ''];
}

/** A region's short name for a stamp, with a place to break. */
function mbk_goal_place(string $code): string
{
    return ['NA' => 'Maple&shy;wold', 'NWE' => 'Mist&shy;moor', 'CA' => 'Maize&shy;hollow', 'CB' => 'Sun&shy;sprinkle', 'SA' => 'Rain&shy;root'][$code];
}

function mbk_goal_full(int $uid, array $g, array $got): string
{
    $h = '';
    foreach ($g['steps'] as $s) {
        [$now, $goal] = almanac5_step_progress($uid, $s[0]);
        $done = isset($got[$s[0]]);
        $h .= '<li class="' . ($done ? 'done' : '') . '"><b>' . e(almanac5_step_text($s[0])) . '</b><span>' . e(ucfirst(almanac5_step_pay($s))) . '</span>' . ($done ? '' : mbk_bar($now, $goal, $now . ' of ' . $goal)) . '</li>';
    }
    $link = ['mend' => ['mend', ['r' => $g['code']], 'See the region'], 'crops' => ['grow', ['s' => $g['code']], 'See the crops'], 'calm' => ['wild', [], 'See the creatures'], 'lamps' => ['mend', [], 'See the lamps']][$g['kind']];
    return mbk_head(ucfirst($g['name'])) . '<ol class="mbk-aim">' . $h . '</ol>' . mbk_btn(mbk_url($link[0], $link[1]), $link[2], 'q');
}

/** Every title this gnome may wear. */
function mbk_titles(int $uid): array
{
    foreach (['journey', 'stop_pass', 'catfish', 'gourmand', 'trail_sights'] as $f) require_once __DIR__ . '/' . $f . '.php';
    $t = q('SELECT m.reward_title FROM user_milestones um JOIN almanac_milestones m ON m.id = um.milestone_id WHERE um.user_id = ? AND m.reward_title IS NOT NULL', [$uid])->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_unique(array_merge($t, journey_titles($uid), calling_titles($uid), stop_titles($uid), catfish_titles($uid), gourmand_titles($uid), trail_sight_titles($uid))));
}

function mbk_title_form(array $u): string
{
    $titles = mbk_titles((int)$u['id']);
    if (!$titles) return '<p class="mbk-p note">Some goals give you a title to wear after your name.</p>';
    $h = '<option value="">No title</option>';
    foreach ($titles as $t) $h .= '<option' . ($t === (string)$u['title'] ? ' selected' : '') . '>' . e((string)$t) . '</option>';
    return '<form class="mbk-title-pick" method="post" action="' . e(url('book.php')) . '">' . csrf_field() . '<label>Known as <select name="title">' . $h . '</select></label><button class="mbk-btn q">Wear it</button></form>';
}

/** Wear one of the earned titles, or none. */
function mbk_wear_title(array $u): void
{
    csrf_check();
    $want = (string)($_POST['title'] ?? '');
    if ($want === '' || in_array($want, mbk_titles((int)$u['id']), true)) {
        q('UPDATE users SET title = ? WHERE id = ?', [$want === '' ? null : $want, $u['id']]);
        flash($want === '' ? 'Title removed.' : 'You are now known as “' . $want . '”.');
    }
    redirect('book.php?b=goals');
}
