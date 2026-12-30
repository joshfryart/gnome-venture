<?php
declare(strict_types=1);
/**
 * 2.9.90 Rebuild the area (claude/plan-rebuild-final.md section 6, task 5). Behind `area_rebuild_on` (default 1) and Lasting marks
 * (`stop_marks_open`): with either off nothing here writes, pays or shows.
 *
 * Rebuild % per gnome and area, in integer tenths of a percent (B 0-1000, shown "46.3%"). Per village w in thousandths:
 *   latched 1000; Repairs bar 34-99: 500 + intdiv(400 x (bar - 34), 65); bar 0-33: intdiv(500 x bar, 34); the home village at least 500.
 *   B = intdiv(sum w, N), N = every village of the area (town_region_villages).
 * The best B is kept on the town row of stop_prog (k 'rb:best', only ever raised); the screen shows the best, never lower, and never under
 * ten times the town's stepped figure (town R, "region 30% mended"), which B can only equal or pass.
 * Town states stay on R; Standing and the Seal do not read B. A held crate gate at 33 gives w 485: Rebuild % waits for the crate.
 *
 * Milestones on B (names differ from the town state names on purpose): 15 First cart, 34 Scaffolds up, 50 Half mended, 75 Market day back,
 * 100 Rebuilt. Each is a stop_prog row 'rb:<n>' on the town row, inserted once; only the request whose insert worked pays (n = 1).
 * Old saves: the first read for a gnome and area (no 'rb:init' row) writes 'rb:init' and a silent 'rb:<n>' (n = 0) for every milestone at
 * or under B now: no reward, no letter. Only later crossings pay.
 * Section 4 contract: area_rb_after(), area_rb_row_html(), area_rb_tenths().
 */

require_once __DIR__ . '/stop_marks.php';
require_once __DIR__ . '/town_states.php';
require_once __DIR__ . '/stops.php';

/** Milestones: percent => [name, icon]. */
const AREA_RB_MS = [15 => ['First cart', '🛒'], 34 => ['Scaffolds up', '🏗️'], 50 => ['Half mended', '🧱'], 75 => ['Market day back', '🎪'], 100 => ['Rebuilt', '🏆']];
/** Wren's letters, one a milestone ({area}, {town}, {pct}). Same send call as stop_art_wren_check() (notify). */
const AREA_RB_LETTERS = [
    15 => 'A letter from Wren: “The first cart in a year rolled into {town} today. Turnips, mostly. The clerk stamped it twice to be sure. {area} is {pct} rebuilt.”',
    34 => 'A letter from Wren: “Scaffolds are up all over {area}. I have drawn them in pencil, in case they move.”',
    50 => 'A letter from Wren: “{area} is half mended. I have stopped writing “the ruins of” in front of it.”',
    75 => 'A letter from Wren: “Market day is back in {town}. Somebody sold me a cabbage I did not need. I was glad to buy it.”',
    100 => 'A letter from Wren: “Every stop in {area} is mended. I wrote your name at the foot of the page, where the builders go. Rebuilder of {area}.”',
];
/** With mending on: the region's beats (percent => [name, icon]) and Wren's letters for them, by region code, else '*'. They pay XP (mend.php), never Petals. */
const AREA_RB_BEATS = [25 => ['First smoke', '💨'], 50 => ['Half mended', '🧱'], 75 => ['Market day back', '🎪'], 100 => ['Mended', '🏮']];
const AREA_RB_BEAT_LETTERS = [
    '*' => [
        25 => 'A letter from Wren: “Smoke this morning, from an actual chimney. I drew it straight away, in case it stopped. It hasn’t stopped. {area} is {pct}% mended.”',
        50 => 'A letter from Wren: “{area} is half mended. I have stopped writing “the ruins of” in front of it.”',
        75 => 'A letter from Wren: “Market day is back in {town}. Somebody sold me a cabbage I did not need. I was glad to buy it.”',
        100 => 'A letter from Wren: “All of {area} is mended. I looked for something to put on tomorrow’s list and had to write “lunch”.”',
    ],
    'NA' => [
        25 => 'A letter from Wren: “I passed a kitchen window in the Maplewold with six people in it and one pie. They were arguing about who cuts. I stood in the road until it was settled. The grandmother cuts.”',
        50 => 'A letter from Wren: “Half the Maplewold is mended and the other half has come round to look. They bring their own chairs. Clover says that’s how you get good neighbours.”',
        75 => 'A letter from Wren: “Market day is back. Somebody sold me a cabbage I did not need. I was glad to buy it. Clover undercharged me, then got cross about it.”',
        100 => 'A letter from Wren: “The whole of the Maplewold is mended. There’s one bucket left, hanging on a nail at Maple & Furrow. I asked if I might draw it. Clover dusted it first.”',
    ],
    'NWE' => [
        25 => 'A letter from Wren: “Two people passed each other on the causeway today and both said good morning. Then both went home and told everybody the other one said it first.”',
        50 => 'A letter from Wren: “Half of Mistmoor has a bridge now. The other half has plenty to say about it, and they keep walking across it to tell us.”',
        75 => 'A letter from Wren: “Market day at Mistmoor. I bought a leek from a gnome who told me not to buy one from his neighbour. Then I bought one from the neighbour, who said exactly the same. They share a stall.”',
        100 => 'A letter from Wren: “Mistmoor is mended. I asked all six villages what the quarrel had been about. I have six pages, and it’s possible that it was a wheelbarrow.”',
    ],
    'CA' => [
        25 => 'A letter from Wren: “Somebody has left a bowl of beans on a doorstep in Maizehollow, with a note. The note says: this is one. Hazel was so pleased that she framed it.”',
        50 => 'A letter from Wren: “Half of Maizehollow is mended! I can hear a trumpet from here. It’s only playing the high bits, but it’s playing all of them.”',
        75 => 'A letter from Wren: “Market day under the paper flags. Everything was sold by the dozen, and every dozen was thirteen. I pointed this out. Hazel said yes, she knew. The extra one is so that nobody goes short.”',
        100 => 'A letter from Wren: “Maizehollow is mended. Hazel closed the red book today. She held it for a while. Then she opened a new one, ready to start counting again, and wrote: One.”',
    ],
    'CB' => [
        25 => 'A letter from Wren: “A boat went past this morning with washing on it. So somebody has a neighbour again, near enough to borrow a line from. I waved. The washing waved back.”',
        50 => 'A letter from Wren: “Half the Isles are mended. It used to be one island drumming at a time. Last night there were three at once, not quite together, and then for about a minute they were. It was lovely.”',
        75 => 'A letter from Wren: “Market day on the quay. Forty stalls and one straight line, and the line is Nettle’s. A child stood on it, looking right at her. She has offered the child a job.”',
        100 => 'A letter from Wren: “The Isles are mended. Everyone I asked said they’d always been fine. This time I looked behind them, and nothing had fallen down. There was only a jetty, standing up nicely.”',
    ],
    'SA' => [
        25 => 'A letter from Wren: “There’s a rope up the first cliff. An old lady came down it with a cake. She said she’d been meaning to, and it was only her knees that had stopped her. And the cliff.”',
        50 => 'A letter from Wren: “Halfway up the Reaches. The shouting has gone quieter. I was worried until I saw why. Folk can walk over and talk now, and they carry each other’s bags on the way.”',
        75 => 'A letter from Wren: “Market day, on four levels. You buy the bread at the bottom and the butter at the top, and by the time you’ve got them both you’ve met everybody. Rowan says he planned it that way.”',
        100 => 'A letter from Wren: “The Reaches are mended. I shouted good morning across the valley, out of habit. A door opened behind me and somebody said good morning back, with no need to shout.”',
    ],
];
/** The journey chapters that are not a part of any one area's rebuild. */
const AREA_RB_SKIP_CHAPTERS = ['the-crossing', 'the-last-page', 'the-long-table'];

function area_rb_on(): bool
{
    return stop_marks_on() && setting('area_rebuild_on') === '1';
}

/** Per-request cache of the raw B. */
function &area_rb_cache(): array
{
    static $c = [];
    return $c;
}

function area_rb_reset(): void
{
    $c = &area_rb_cache();
    $c = [];
}

/** One village's weight in thousandths (section 6.1). */
function area_rb_weight(int $bar, bool $latched, bool $home): int
{
    if ($latched || $bar >= 100) return 1000;
    $bar = max(0, $bar);
    $w = $bar >= TOWN_BAR_FLOOR ? 500 + intdiv(400 * ($bar - TOWN_BAR_FLOOR), 65) : intdiv(500 * $bar, TOWN_BAR_FLOOR);
    return $home ? max(500, $w) : $w;
}

/** B now (not the best), 0-1000. Computed from the villages of town_region_parts(), never from town_state(). */
function area_rb_raw(int $uid, int $rid): int
{
    if ($uid < 1 || $rid < 1) return 0;
    if (mend_on()) return 10 * mend_region_pct($uid, mend_code($rid));
    $c = &area_rb_cache();
    $k = $uid . ':' . $rid;
    if (isset($c[$k])) return $c[$k];
    $n = (int)town_region_parts($uid, $rid)['n'];
    $vill = town_region_villages($rid);
    if ($n < 1 || !$vill) return $c[$k] = 0;
    $in = implode(',', $vill);
    $latched = array_flip(array_map('intval', q("SELECT location_id FROM stop_marks WHERE user_id = ? AND bar = 'repairs' AND location_id IN ($in)", [$uid])->fetchAll(PDO::FETCH_COLUMN)));
    $metered = array_flip(array_map('intval', q("SELECT location_id FROM stop_prog WHERE user_id = ? AND k = 'meter:repairs' AND location_id IN ($in)", [$uid])->fetchAll(PDO::FETCH_COLUMN)));
    $home = (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
    $sum = 0;
    foreach ($vill as $lid) {
        $bar = isset($metered[$lid]) && !isset($latched[$lid]) ? mark_bar_get($uid, $lid, 'repairs') : 0;
        $sum += area_rb_weight($bar, isset($latched[$lid]), $lid === $home);
    }
    return $c[$k] = max(0, min(1000, intdiv($sum, $n)));
}

/** The row that holds an area's Rebuild rows: the town's location id, else the area's lowest-id village (0 when neither). */
function area_rb_anchor(int $rid): int
{
    $t = town_of_region($rid);
    if ($t) return (int)$t['id'];
    $v = town_region_villages($rid);
    return $v ? min($v) : 0;
}

/** The stepped figure of the town today (R best, percent) as tenths: Rebuild % is never shown under it. */
function area_rb_floor(int $uid, int $rid): int
{
    try { return 10 * max(0, min(100, town_r_best($uid, $rid))); } catch (Throwable $e) { return 0; }
}

/**
 * Bring the stored best up to B now and, on the first read for this gnome and area, record the milestones already passed (silent).
 * Returns the best B. Writes nothing while the feature is off.
 */
function area_rb_sync(int $uid, int $rid): int
{
    if (mend_on()) return area_rb_raw($uid, $rid);   // steps are never undone, so there is no best to keep
    $b = max(area_rb_raw($uid, $rid), area_rb_floor($uid, $rid));
    if (!area_rb_on() || $uid < 1 || $rid < 1 || ($tid = area_rb_anchor($rid)) < 1) return $b;
    $best = q_val('SELECT n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $tid, 'rb:best']);
    if ($best === false || $best === null) {
        try { db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'rb:best', 'n' => $b, 'data' => null, 'updated_at' => now()]); }
        catch (PDOException $e) { q('UPDATE stop_prog SET n = ?, updated_at = ? WHERE user_id = ? AND location_id = ? AND k = ? AND n < ?', [$b, now(), $uid, $tid, 'rb:best', $b]); }
    } elseif ($b > (int)$best) {
        q('UPDATE stop_prog SET n = ?, updated_at = ? WHERE user_id = ? AND location_id = ? AND k = ? AND n < ?', [$b, now(), $uid, $tid, 'rb:best', $b]);   // only ever up
    }
    $b = max($b, (int)$best);
    if (!q_val('SELECT 1 FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $tid, 'rb:init'])) {
        $first = false;
        try { db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'rb:init', 'n' => $b, 'data' => null, 'updated_at' => now()]); $first = true; }
        catch (PDOException $e) { /* another request made it */ }
        if ($first) foreach (AREA_RB_MS as $ms => $_) if ($b >= 10 * $ms) {
            try { db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'rb:' . $ms, 'n' => 0, 'data' => null, 'updated_at' => now()]); } catch (PDOException $e) {}
        }
    }
    return $b;
}

/** Best B in tenths, 0-1000 (section 4). Off: B now, nothing written. */
function area_rb_tenths(int $uid, int $rid): int
{
    return area_rb_sync($uid, $rid);
}

/** "46.3%" (100% without the tenth). */
function area_rb_pct(int $b): string
{
    $b = max(0, min(1000, $b));
    if (mend_on()) return intdiv($b, 10) . '%';
    return $b >= 1000 ? '100%' : intdiv($b, 10) . '.' . ($b % 10) . '%';
}

/** The bar's width class: rbw0 .. rbw100 in steps of 5 (CSP: no style attribute). */
function area_rb_wclass(int $b): string
{
    return 'rbw' . (intdiv(max(0, min(1000, $b)), 50) * 5);
}

/** The thin bar (looks only: the number is always written beside it). */
function area_rb_bar_html(int $b): string
{
    return '<span class="rbbar" aria-hidden="true"><span class="rbfill ' . area_rb_wclass($b) . '"></span></span>';
}

/** The area's name ("The Maplewold"); $short drops a leading "The " ("Maplewold"). */
function area_rb_name(int $rid, bool $short = false): string
{
    $n = (string)q_val('SELECT gnomish_name FROM regions WHERE id = ?', [$rid]);
    return $short ? (string)preg_replace('/^The\s+/i', '', $n) : $n;
}

/** The milestones in force. */
function area_rb_marks(): array
{
    return mend_on() ? AREA_RB_BEATS : AREA_RB_MS;
}

/** Mending: the beats between two Mended %, each once for good: writes its row, sends Wren's letter. [beat => line] */
function area_rb_beats(int $uid, int $rid, int $from, int $to): array
{
    $tid = area_rb_anchor($rid);
    $out = [];
    foreach (AREA_RB_BEATS as $ms => [$name, $icon]) {
        if ($from >= $ms || $to < $ms || isset(area_rb_held($uid, $rid)[$ms])) continue;
        db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'rb:' . $ms, 'n' => 1, 'data' => json_encode(['day' => gclock_day_no(q_one('SELECT * FROM users WHERE id = ?', [$uid]))]), 'updated_at' => now()]);
        $area = area_rb_name($rid);
        notify($uid, strtr(AREA_RB_BEAT_LETTERS[mend_code($rid)][$ms] ?? AREA_RB_BEAT_LETTERS['*'][$ms], ['{pct}' => $ms, '{area}' => $area, '{town}' => (string)(town_of_region($rid)['name'] ?? $area)]));
        rb_fx_note(['ms' => $ms, 'a' => strtolower(mend_code($rid))]);
        $out[$ms] = $icon . ' ' . $name . ': ' . mend_region_name(mend_code($rid)) . ' is ' . $ms . '% mended.';
    }
    return $out;
}

/** The milestone rows held: [ms => ['n' => 1 paid | 0 silent, 'data' => array]]. */
function area_rb_held(int $uid, int $rid): array
{
    $tid = area_rb_anchor($rid);
    if ($uid < 1 || $tid < 1) return [];
    $out = [];
    foreach (q("SELECT k, n, data FROM stop_prog WHERE user_id = ? AND location_id = ? AND k LIKE 'rb:%'", [$uid, $tid])->fetchAll() as $r) {
        $ms = (int)substr((string)$r['k'], 3);
        if (isset(area_rb_marks()[$ms]) && (string)$r['k'] === 'rb:' . $ms) $out[$ms] = ['n' => (int)$r['n'], 'data' => json_decode((string)$r['data'], true) ?: []];
    }
    ksort($out);
    return $out;
}

/** An item row by slug, or null. */
function area_rb_item(string $slug): ?array
{
    return q_one('SELECT id, name FROM items WHERE slug = ?', [$slug]) ?: null;
}

/** Pay one milestone (only after this request's insert worked). Returns the result line. */
function area_rb_pay(array $u, int $rid, int $ms): string
{
    $uid = (int)$u['id'];
    require_once __DIR__ . '/seals.php';
    require_once __DIR__ . '/stop_adopt.php';
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$rid]);
    $tier = max(1, region_tier_of($code));
    $area = area_rb_name($rid);
    $t = town_of_region($rid);
    $town = (string)($t['name'] ?? $area);
    $line = '';
    switch ($ms) {
        case 15:
            give_petals($uid, 50 * $tier, 'area_rebuild');
            $line = '🛒 First cart: a cart got through to ' . $town . '. ' . $area . ' is 15% rebuilt. +' . (50 * $tier) . ' Petals.';
            break;
        case 34:
        case 75:
            [$a, $b] = region_locals($code);
            $it = area_rb_item($ms === 34 ? $a : $b);
            if ($it) give_item($uid, (int)$it['id'], 3);
            $line = $ms === 34
                ? '🏗️ Scaffolds up in ' . $area . '.' . ($it ? ' The menders left you 3 ' . $it['name'] . '.' : '')
                : '🎪 Market day is back in ' . $town . '.' . ($it ? ' A stall keeper gave you 3 ' . $it['name'] . '.' : '');
            break;
        case 50:
            give_petals($uid, 100 * $tier, 'area_rebuild');
            give_xp($uid, 40 * $tier, 'area_rebuild');
            $line = '🧱 Half mended: ' . $area . ' is 50% rebuilt. +' . (100 * $tier) . ' Petals, +' . (40 * $tier) . ' XP.';
            break;
        case 100:
            require_once __DIR__ . '/trail_sight_extras.php';
            if (function_exists('trail_sight_give_title')) trail_sight_give_title($uid, 'Rebuilder of ' . $area);
            $line = '🏆 ' . $area . ' is rebuilt, every stop of it. New title: Rebuilder of ' . $area . '.';
            break;
    }
    require_once __DIR__ . '/trade.php';   // notify()
    notify($uid, strtr(AREA_RB_LETTERS[$ms], ['{area}' => $area, '{town}' => $town, '{pct}' => $ms . '%']));
    return $line;
}

/**
 * After a Repairs add (stop_marks.php mark_after) or a crate hand-in (crate.php): pay each milestone B has newly reached, once.
 * Returns the result lines; notes the fx `ms` of the highest one paid. [] when off, at the hub or nothing new.
 */
function area_rb_after(array $u, array $loc): array
{
    $uid = (int)($u['id'] ?? 0);
    $rid = (int)($loc['region_id'] ?? 0);
    if (mend_on() || !area_rb_on() || $uid < 1 || $rid < 1 || ($loc['kind'] ?? '') === 'hub') return [];
    area_rb_reset();
    if (function_exists('town_states_reset')) town_states_reset();
    $b = area_rb_sync($uid, $rid);   // a first read here records what is already passed, silent
    $tid = area_rb_anchor($rid);
    if ($tid < 1) return [];
    $held = area_rb_held($uid, $rid);
    $lines = [];
    $top = 0;
    $day = 0;
    try { $day = gclock_day_no(gclock_state($u)); } catch (Throwable $e) {}
    foreach (AREA_RB_MS as $ms => $_) {
        if ($b < 10 * $ms || isset($held[$ms])) continue;
        try { db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'rb:' . $ms, 'n' => 1, 'data' => json_encode(['day' => $day]), 'updated_at' => now()]); }
        catch (PDOException $e) { continue; }   // another request paid it
        $ln = area_rb_pay($u, $rid, $ms);
        if ($ln !== '') $lines[] = $ln;
        $top = $ms;
    }
    if ($top > 0 && function_exists('rb_fx_note')) rb_fx_note(['ms' => $top, 'a' => strtolower((string)q_val('SELECT code FROM regions WHERE id = ?', [$rid]))]);   // a: the keepsake (art wiring)
    return $lines;
}

/** One-line Rebuild row for the stop card (section 4): "🧱 Maplewold 46.3%" and a thin bar. '' when off or no area. */
function area_rb_row_html(int $uid, int $rid): string
{
    if (!area_rb_on() || $uid < 1 || $rid < 1 || !town_region_villages($rid)) return '';
    $b = area_rb_tenths($uid, $rid);
    return '<p class="rb-row"><span class="rb-lab">🧱 ' . e(area_rb_name($rid, true)) . ' <b>' . area_rb_pct($b) . '</b><span class="visually-hidden"> ' . (mend_on() ? 'mended' : 'rebuilt') . '</span></span>' . area_rb_bar_html($b) . '</p>';
}

/** One figure, for the map notes strip, the dock Now tab and the Warden fold: "46.3%" ('' when off or no area). */
function area_rb_figure(int $uid, int $rid): string
{
    if (!area_rb_on() || $uid < 1 || $rid < 1 || !town_region_villages($rid)) return '';
    return area_rb_pct(area_rb_tenths($uid, $rid));
}

/** The town banner's Rebuild block: the bar, then the strips of the milestones reached (cart mark, scaffold, bunting, plaque). */
function area_rb_banner_html(array $u, int $rid): string
{
    $uid = (int)($u['id'] ?? 0);
    if (!area_rb_on() || $uid < 1 || $rid < 1 || !town_region_villages($rid)) return '';
    $b = area_rb_tenths($uid, $rid);
    $held = area_rb_held($uid, $rid);
    $next = null;
    foreach (area_rb_marks() as $ms => $m) if ($b < 10 * $ms) { $next = [$ms, $m[0]]; break; }
    $h = '<div class="rb-ban">'
        . '<p class="rb-line">🧱 <b>' . (mend_on() ? 'Mended ' : 'Rebuilt ') . area_rb_pct($b) . '</b>' . ($next ? ' <small class="rb-next">Next: ' . e($next[1]) . ' at ' . $next[0] . '%</small>' : '') . '</p>'
        . area_rb_bar_html($b);
    require_once __DIR__ . '/items.php';   // art_drop: the drawn banner pieces and keepsake (claude/art-wiring-contract.md 2, 3), else the emoji and CSS strips
    $strip = fn(string $n): string => ($a = art_drop('assets/img/actfx/banner-' . $n . '.png')) ? ' rb-art-' . $n . ($a['src2'] !== '' ? ' rb-art2' : '') : '';
    if (isset($held[15]) || $b >= (mend_on() ? 250 : 150)) $h .= '<p class="rb-ms rb-cart">' . (mend_on() ? '💨' : (art_drop_img('assets/img/actfx/banner-cart.png', 16, 16, 'rb-artico') ?: '🛒')) . ' <span>' . (mend_on() ? 'There is smoke from a chimney.' : 'The first cart came through.') . '</span></p>';
    if (!mend_on() && (isset($held[34]) || $b >= 340)) $h .= '<p class="rb-ms rb-strip rb-scaf' . $strip('scaffold') . '"><span>🏗️ Scaffolds up</span></p>';
    if (isset($held[75]) || $b >= 750) $h .= '<p class="rb-ms rb-strip rb-bunt' . $strip('bunting') . '"><span>🎪 Market day is back</span></p>';
    if (isset($held[100]) || $b >= 1000) {
        $day = (int)($held[100]['data']['day'] ?? 0);
        $code = strtolower((string)q_val('SELECT code FROM regions WHERE id = ?', [$rid]));
        $keep = preg_match('/^[a-z]{2,4}$/', $code) ? art_drop_img('assets/img/actfx/keep-' . $code . '.png', 32, 32, 'rb-keep') : '';
        $h .= '<p class="rb-ms rb-plaque">🏆 ' . $keep . '<span>' . (mend_on() ? 'Mended' : 'Rebuilt') . ' by ' . e(function_exists('gnome_name') ? gnome_name($u) : (string)($u['username'] ?? '')) . ($day > 0 ? ', game day ' . $day : '') . '.</span></p>';
    }
    return $h . '</div>';
}

/**
 * The parts list (story only; it does not change B): the area's journey chapters but The Crossing and The Last Page, the Town square
 * (the town's own Repairs bar) and each ruined haven of the area. [['key', 'name', 'icon', 'done']].
 */
function area_rb_parts(int $uid, int $rid): array
{
    $out = [];
    try {
        require_once __DIR__ . '/journey_v2.php';
        $rows = q('SELECT * FROM quest_chapters WHERE region_id = ? AND active = 1 ORDER BY sort_order, id', [$rid])->fetchAll();
        $rows = journey_v2_on() ? journey_v2_in_play($rows) : array_values(array_filter($rows, fn($c) => !journey_is_v2($c)));
        foreach ($rows as $c) {
            if (in_array((string)$c['slug'], AREA_RB_SKIP_CHAPTERS, true)) continue;
            $name = trim((string)($c['project_name'] ?? '')) ?: (string)$c['title'];
            $done = $uid > 0 && (bool)q_val('SELECT 1 FROM user_quests WHERE user_id = ? AND chapter_id = ? AND done_at IS NOT NULL', [$uid, (int)$c['id']]);
            $out[] = ['key' => (string)$c['slug'], 'name' => $name, 'icon' => (string)($c['project_icon'] ?? '') ?: '📜', 'done' => $done];
        }
    } catch (Throwable $e) { /* no journey tables yet */ }
    if ($t = town_of_region($rid)) $out[] = ['key' => 'town', 'name' => 'Town square', 'icon' => '🏛️', 'done' => $uid > 0 && isset(mark_latched($uid, (int)$t['id'])['repairs'])];
    try {
        require_once __DIR__ . '/rebuild.php';
        foreach (q("SELECT l.id, l.name, m.id AS lm_id FROM locations l JOIN landmarks m ON m.location_id = l.id AND m.kind = 'haven' WHERE l.region_id = ? AND l.kind = 'haven' AND m.ruined = 1 ORDER BY l.id", [$rid])->fetchAll() as $h)
            $out[] = ['key' => '*', 'name' => (string)$h['name'], 'icon' => '🛖', 'done' => landmark_rebuilt_by(['id' => (int)$h['lm_id']], $uid)];
    } catch (Throwable $e) { /* no landmarks table */ }
    return $out;
}

/** Mending: the region's bar and its seven places with the steps done. */
function area_rb_steps_html(int $uid, int $rid, int $b): string
{
    $code = mend_code($rid);
    $places = mend_places_of($code);
    if (!$places) return '';
    $done = mend_done_map($uid, array_keys($places));
    $h = '<div class="rb-count"><p class="help rb-line">🧱 ' . e(area_rb_name($rid)) . ' mended <b>' . area_rb_pct($b) . '</b> <small class="muted">(' . mend_region_steps($uid, $code) . ' of 26 steps)</small></p>' . area_rb_bar_html($b)
        . '<details class="fold rb-parts"><summary>🗒️ Place by place</summary><ul class="rb-plist">';
    foreach ($places as $id => $l) {
        $of = mend_place($l)['steps']; $n = min($of, count($done[$id] ?? []));
        $h .= '<li class="rb-part' . ($n >= $of ? ' is-done' : '') . '"><span class="rb-tick" aria-hidden="true">' . ($n >= $of ? '✓' : '') . '</span><span class="rb-pname">' . e((string)$l['name']) . '</span><span class="rb-lead">' . $n . ' of ' . $of . '</span></li>';
    }
    return $h . '</ul></details></div>';
}

/** Wren's area page: the Rebuild bar, then the parts list in a fold (each row: project, tick, its lead when repair_leads.php is there). */
function area_rb_count_html(array $u, int $rid): string
{
    $uid = (int)($u['id'] ?? 0);
    if (!area_rb_on() || $uid < 1 || $rid < 1 || !town_region_villages($rid)) return '';
    $b = area_rb_tenths($uid, $rid);
    if (mend_on()) return area_rb_steps_html($uid, $rid, $b);
    $h = '<div class="rb-count"><p class="help rb-line">🧱 ' . e(area_rb_name($rid)) . ' rebuilt <b>' . area_rb_pct($b) . '</b> <small class="muted">(from the Repairs bars of its villages)</small></p>' . area_rb_bar_html($b);
    $parts = area_rb_parts($uid, $rid);
    if ($parts) {
        $lead = setting('repair_leads_on') === '1' && rb_fn('repair_leads', 'lead_part_html');
        $done = count(array_filter($parts, fn($p) => $p['done']));
        $h .= '<details class="fold rb-parts"><summary>🗒️ The rebuild, part by part <small class="muted">' . $done . ' of ' . count($parts) . ' done</small></summary><ul class="rb-plist">';
        foreach ($parts as $p) {
            $l = '';
            if ($lead) { try { $l = (string)lead_part_html($uid, $rid, $p['key']); } catch (Throwable $e) { $l = ''; } }
            $h .= '<li class="rb-part' . ($p['done'] ? ' is-done' : '') . '"><span class="rb-tick" aria-hidden="true">' . ($p['done'] ? '✓' : '') . '</span>'
                . '<span class="rb-pname">' . e($p['icon'] . ' ' . $p['name']) . ($p['done'] ? '<span class="visually-hidden"> (done)</span>' : '') . '</span>'
                . ($l !== '' ? '<span class="rb-lead">' . $l . '</span>' : '') . '</li>';
        }
        $h .= '</ul><p class="help">The story of the rebuild. Rebuild % itself comes from the Repairs bars of the villages.</p></details>';
    }
    return $h . '</div>';
}
