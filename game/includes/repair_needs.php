<?php
declare(strict_types=1);
/**
 * 2.9.90 rebuild the area, repair crates (claude/plan-rebuild-final.md section 5). Behind Lasting marks (`stop_marks_open`) and `repair_items_on`.
 *
 * A village's Repairs bar holds at 33, 66 and 99 (gates 34, 67, 100: the rows of its tier in data/repair_needs.txt) until the gnome hands in a
 * crate of materials on the stop card (game/crate.php). Points earned meanwhile go to a bank (no cap) and are paid in with the crate.
 * No gates at the market towns or havens (only kind 'village'), none for Larder or Cheer. Gates are paid in order; a paid gate stays paid.
 *
 * Store (stop_prog): on the stop `gate:repairs` n = highest gate paid (0 / 34 / 67 / 100), `gatebank:repairs` n = banked points;
 * on location 0 `gatefree` n = free crates used (data old = Repairs latches when first read), `gatelesson` = the veteran notice was given.
 * Section 4 contract: repair_gates_on, repair_gate_filter, repair_gate_lines, repair_gate_row_html, repair_gate_state.
 * The filter never calls mark_bar_add (a nested add would skip it); the bank only moves by SQL n = n + ? and a compare-and-set to 0.
 */

require_once __DIR__ . '/stop_marks.php';
require_once __DIR__ . '/stops.php';
require_once __DIR__ . '/stop_adopt.php';   // region_locals(), rebuild_supply() (rebuild.php)

/** Region code => tier (section 5.3). A region not listed: tier 3. */
const REPAIR_REGION_TIER = ['NA' => 1, 'CA' => 2, 'NWE' => 2, 'CB' => 3, 'SA' => 3, 'SE' => 3, 'EE' => 3, 'MENA' => 4, 'CSA' => 4, 'WCA' => 4, 'ESA' => 4,
    'EA' => 5, 'SEA' => 5, 'OC' => 5];
const REPAIR_GATES = [34, 67, 100];
const REPAIR_BUILT = ['building-stone', 'timber-plank', 'rope'];
const REPAIR_TOKENS = ['a', 'b', 'built', 'fine', 'rare', 'meal'];
/** Order the tokens are filled from the satchel: the named finds, rare before fine, then built and meals. */
const REPAIR_TAKE_ORDER = ['a', 'b', 'rare', 'fine', 'built', 'meal'];
const REPAIR_WHAT_IS = 'At set points the menders need materials. Hand in the crate and the work goes on. Points you earn meanwhile are kept.';

/** Marks on and repair_items_on 1. */
function repair_gates_on(): bool
{
    return !mend_on() && stop_marks_on() && setting('repair_items_on') === '1';
}

/**
 * A stop that can have gates: a village (no market towns, havens or the hub), with an id. Stop jobs (stop_jobs.php): not a job place. There the
 * repair job's bring takes the crate's place, so nothing holds the bar, nothing is banked and no crate row is drawn.
 */
function repair_gate_place(array $loc): bool
{
    return ($loc['kind'] ?? '') === 'village' && (int)($loc['id'] ?? 0) > 0 && !mark_job_place($loc);
}

/**
 * data/repair_needs.txt: ['T' => [tier => [gate => [[token, qty], ...]]], 'R' => [code => [gate => ...]]]. Bad rows are skipped.
 * $file: another file (tests). Cached per file.
 */
function repair_needs_data(?string $file = null): array
{
    static $c = [];
    $file ??= __DIR__ . '/data/repair_needs.txt';
    if (isset($c[$file])) return $c[$file];
    $out = ['T' => [], 'R' => []];
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $x = array_map('trim', explode('|', $line));
        if (count($x) < 4 || !in_array($x[0], ['T', 'R'], true) || !in_array((int)$x[2], REPAIR_GATES, true)) continue;
        $needs = repair_needs_parse($x[3]);
        if (!$needs) continue;
        $key = $x[0] === 'T' ? (int)$x[1] : strtoupper($x[1]);
        if ($x[0] === 'T' && ($key < 1 || $key > 9)) continue;
        if ($x[0] === 'R' && !preg_match('/^[A-Z]{2,5}$/', (string)$key)) continue;
        $out[$x[0]][$key][(int)$x[2]] = $needs;
    }
    foreach ($out as &$g) foreach ($g as &$rows) ksort($rows);
    unset($g, $rows);
    return $c[$file] = $out;
}

/** "a:3,built:1" => [['a', 3], ['built', 1]]. Unknown tokens and qty < 1 are dropped; a token twice adds up. */
function repair_needs_parse(string $s): array
{
    $out = [];
    foreach (array_filter(array_map('trim', explode(',', $s)), 'strlen') as $p) {
        [$t, $q] = array_pad(array_map('trim', explode(':', $p, 2)), 2, '1');
        if (!in_array($t, REPAIR_TOKENS, true) || !preg_match('/^\d+$/', $q) || (int)$q < 1) continue;
        $out[$t] = ($out[$t] ?? 0) + min(999, (int)$q);
    }
    $r = [];
    foreach ($out as $t => $q) $r[] = [$t, $q];
    return $r;
}

/** The tier of a region code (1-5). */
function repair_region_tier(string $code): int
{
    return rw_on() ? rw_tier(strtoupper($code)) : (REPAIR_REGION_TIER[strtoupper($code)] ?? 3);   // the rework: the five in play order
}

/** The gnome's home village id. */
function repair_home(int $uid): int
{
    return (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
}

/**
 * The gate plan of a village for a gnome: ['tier' => int, 'code' => region, 'home' => bool, 't1' => uses the tier 1 row, 'gates' => [gate => needs]].
 * The home village: the tier 1 row with that region's {a}. Region rows (R) override the tier rows gate by gate.
 */
function repair_plan(int $uid, array $loc): array
{
    $code = stop_region_code($loc);
    $home = $uid > 0 && (int)$loc['id'] === repair_home($uid);
    $tier = $home ? 1 : repair_region_tier($code);
    $d = repair_needs_data();
    $gates = $d['T'][$tier] ?? [];
    if (!$home && isset($d['R'][strtoupper($code)])) foreach ($d['R'][strtoupper($code)] as $g => $n) $gates[$g] = $n;
    ksort($gates);
    return ['tier' => $tier, 'code' => $code, 'home' => $home, 't1' => $tier === 1, 'gates' => $gates];
}

/** ['a' => slug, 'b' => slug] of a region. */
function repair_locals(string $code): array
{
    [$a, $b] = region_locals($code);
    return ['a' => $a, 'b' => $b];
}

function repair_item_name(string $slug): string
{
    static $c = [];
    return $c[$slug] ??= (BUILDING_ITEMS[$slug][0] ?? (string)(q_val('SELECT name FROM items WHERE slug = ?', [$slug]) ?: ucwords(str_replace('-', ' ', $slug))));
}

/** How a token reads in a list: "3 Birch Log", "2 building materials (stone, plank or rope)", "1 fine find". */
function repair_token_text(string $tok, int $qty, string $code): string
{
    $loc = repair_locals($code);
    return match ($tok) {
        'a', 'b' => $qty . ' ' . repair_item_name($loc[$tok]),
        'built' => $qty . ' ' . ($qty === 1 ? 'building material' : 'building materials') . ' (stone, plank or rope)',
        'fine' => $qty . ' ' . ($qty === 1 ? 'uncommon or rare find' : 'uncommon or rare finds'),
        'rare' => $qty . ' ' . ($qty === 1 ? 'rare find' : 'rare finds'),
        'meal' => $qty . ' ' . ($qty === 1 ? 'home-cooked meal' : 'home-cooked meals'),
        default => $qty . ' ' . $tok,
    };
}

/** "3 Birch Log, 1 building material (stone, plank or rope)" for a gate's needs. */
function repair_needs_text(array $needs, string $code): string
{
    return implode(', ', array_map(fn($n) => repair_token_text($n[0], $n[1], $code), $needs));
}

/** The satchel rows a token can take, in take order: [['id', 'name', 'qty', 'price'], ...]. */
function repair_supply(int $uid, string $tok, string $code): array
{
    $base = 'SELECT i.id, i.name, i.slug, i.base_price, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0';
    switch ($tok) {
        case 'a': case 'b':
            return q($base . ' AND i.slug = ?', [$uid, repair_locals($code)[$tok]])->fetchAll();
        case 'built':
            $rows = q($base . ' AND i.slug IN (?, ?, ?)', array_merge([$uid], REPAIR_BUILT))->fetchAll();
            usort($rows, fn($x, $y) => [(int)$y['qty'], (string)$x['slug']] <=> [(int)$x['qty'], (string)$y['slug']]);   // the kind held most first, then slug
            return $rows;
        case 'fine':
            return q($base . " AND i.id IN (SELECT item_id FROM gatherables WHERE rarity IN ('uncommon', 'rare'))
                ORDER BY CASE WHEN i.id IN (SELECT item_id FROM gatherables WHERE rarity = 'uncommon') THEN 0 ELSE 1 END, i.base_price, i.name", [$uid])->fetchAll();
        case 'rare':
            return q($base . " AND i.id IN (SELECT item_id FROM gatherables WHERE rarity = 'rare') ORDER BY i.base_price, i.name", [$uid])->fetchAll();
        case 'meal':
            return array_map(fn($r) => $r + ['slug' => ''], rebuild_supply($uid, ['meal', '']));
    }
    return [];
}

/**
 * What a crate would take now: ['take' => [item_id => [name, qty]], 'short' => [[token, qty missing]], 'rows' => [[token, need, have]], 'pick' => hash].
 * No item is counted twice (an uncommon local find that is also a fine find is taken once).
 */
function repair_crate_pick(int $uid, array $needs, string $code): array
{
    $by = [];
    foreach ($needs as [$t, $q]) $by[$t] = $q;
    $used = [];
    $take = [];
    $short = [];
    $rows = [];
    foreach (REPAIR_TAKE_ORDER as $tok) {
        if (!isset($by[$tok])) continue;
        $want = $by[$tok];
        $got = 0;
        foreach (repair_supply($uid, $tok, $code) as $r) {
            $id = (int)$r['id'];
            $free = (int)$r['qty'] - ($used[$id] ?? 0);
            if ($free <= 0) continue;
            $n = min($free, $want - $got);
            if ($n <= 0) break;
            $used[$id] = ($used[$id] ?? 0) + $n;
            $take[$id] = [(string)$r['name'], ($take[$id][1] ?? 0) + $n];
            $got += $n;
        }
        $rows[$tok] = [$tok, $want, $got];
        if ($got < $want) $short[] = [$tok, $want - $got];
    }
    $ordered = [];
    foreach ($needs as [$t]) if (isset($rows[$t])) $ordered[] = $rows[$t];
    ksort($take);
    $sig = implode(',', array_map(fn($id, $v) => $id . ':' . $v[1], array_keys($take), $take));
    return ['take' => $take, 'short' => $short, 'rows' => $ordered, 'pick' => substr(hash('sha256', $sig), 0, 16)];
}

/** "3 Birch Log, 1 Timber Plank, 1 Oak Gall" of a take list. */
function repair_take_text(array $take): string
{
    return implode(', ', array_map(fn($v) => $v[1] . ' ' . $v[0], $take));
}

// ---------------------------------------------------------------- the store

/** Per-request notes: lines to say ('lines' by location), holds seen ('held' by location => [added, bank]). */
function &repair_req(): array
{
    static $r = ['lines' => [], 'held' => []];
    return $r;
}

function repair_note(int $lid, string $line): void
{
    $r = &repair_req();
    if (!in_array($line, $r['lines'][$lid] ?? [], true)) $r['lines'][$lid][] = $line;
}

/** Insert a stop_prog row when absent (never overwrites). True when this call made it. */
function repair_prog_insert(int $uid, int $lid, string $k, int $n, array $data = []): bool
{
    if (q_val('SELECT 1 FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $lid, $k])) return false;
    try {
        db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $lid, 'k' => $k, 'n' => $n, 'data' => $data ? json_encode($data) : null, 'updated_at' => now()]);
        return true;
    } catch (PDOException $e) { return false; }   // another request made it
}

function repair_prog_n(int $uid, int $lid, string $k): ?int
{
    $v = q_val('SELECT n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $lid, $k]);
    return $v === null || $v === false ? null : (int)$v;
}

/** Free crates used by the gnome (gatefree on location 0). First read: n = Repairs latches already held (data old = the same). */
function repair_free_used(int $uid): int
{
    $n = repair_prog_n($uid, 0, 'gatefree');
    if ($n !== null) return $n;
    $old = (int)q_val("SELECT COUNT(*) FROM stop_marks WHERE user_id = ? AND bar = 'repairs'", [$uid]);
    repair_prog_insert($uid, 0, 'gatefree', $old, ['old' => $old]);
    return (int)repair_prog_n($uid, 0, 'gatefree');
}

/** The gnome's Repairs latches when gatefree was first read (veterans). */
function repair_old_latches(int $uid): int
{
    repair_free_used($uid);
    [, $d] = stop_prog_get($uid, 0, 'gatefree');
    return (int)($d['old'] ?? 0);
}

/**
 * The highest gate paid at a village (0 / 34 / 67 / 100). First read, no row (section 5.4, lazy, insert only if absent): latched = 100; else bar
 * >= 90 = 100 and one notice "Wren left the last crate at <stop>."; else the highest gate of the tier at or under the bar; else 0.
 */
function repair_gate_paid(int $uid, array $loc): int
{
    $lid = (int)$loc['id'];
    $n = repair_prog_n($uid, $lid, 'gate:repairs');
    if ($n !== null) return $n;
    $plan = repair_plan($uid, $loc);
    $bar = isset(mark_latched($uid, $lid)['repairs']) ? 100 : mark_bar_get($uid, $lid, 'repairs');
    $g = 0;
    $note = false;
    if ($bar >= 100) $g = 100;
    elseif ($bar >= 90) { $g = 100; $note = true; }
    else foreach (array_keys($plan['gates']) as $gate) if ($gate <= $bar) $g = $gate;
    if (repair_prog_insert($uid, $lid, 'gate:repairs', $g) && $note) repair_note($lid, 'Wren left the last crate at ' . $loc['name'] . '.');
    return (int)repair_prog_n($uid, $lid, 'gate:repairs');
}

/** The next unpaid gate of the plan after $paid, or 0 when every gate is paid. */
function repair_next_gate(array $plan, int $paid): int
{
    foreach (array_keys($plan['gates']) as $g) if ($g > $paid) return $g;
    return 0;
}

function repair_bank(int $uid, int $lid): int
{
    return max(0, (int)repair_prog_n($uid, $lid, 'gatebank:repairs'));
}

/** Add to the bank (SQL n = n + ?). */
function repair_bank_add(int $uid, int $lid, int $n): void
{
    if ($n <= 0) return;
    repair_prog_insert($uid, $lid, 'gatebank:repairs', 0);
    q('UPDATE stop_prog SET n = n + ?, updated_at = ? WHERE user_id = ? AND location_id = ? AND k = ?', [$n, now(), $uid, $lid, 'gatebank:repairs']);
}

/** Take the whole bank: compare-and-set to 0 from the value read. Returns what was taken (0 when empty or another request took it first). */
function repair_bank_take(int $uid, int $lid): int
{
    for ($try = 0; $try < 3; $try++) {
        $b = repair_bank($uid, $lid);
        if ($b <= 0) return 0;
        if (q('UPDATE stop_prog SET n = 0, updated_at = ? WHERE user_id = ? AND location_id = ? AND k = ? AND n = ?', [now(), $uid, $lid, 'gatebank:repairs', $b])->rowCount() === 1) return $b;
    }
    return 0;
}

/** Pay a gate: compare-and-set from the gate paid before. True when this call paid it. */
function repair_gate_cas(int $uid, int $lid, int $from, int $to): bool
{
    return q('UPDATE stop_prog SET n = ?, updated_at = ? WHERE user_id = ? AND location_id = ? AND k = ? AND n = ?', [$to, now(), $uid, $lid, 'gate:repairs', $from])->rowCount() === 1;
}

/** Is the next gate one Wren pays (a free crate: it uses the tier 1 row and the gnome has free crates left)? */
function repair_gate_free(int $uid, array $plan): bool
{
    return $plan['t1'] && repair_free_used($uid) < max(0, min(20, (int)setting('repair_free_gates')));
}

/** Wren pays the next gate (tier 1 row, free crates left): gatefree n = n + 1 and the gate, once. Returns the gate paid now (or the old one). */
function repair_free_pay(int $uid, array $loc, array $plan, int $paid, int $g): int
{
    $lim = max(0, min(20, (int)setting('repair_free_gates')));
    $used = repair_free_used($uid);
    if ($used >= $lim) return $paid;
    if (q('UPDATE stop_prog SET n = n + 1, updated_at = ? WHERE user_id = ? AND location_id = 0 AND k = ? AND n = ? AND n < ?', [now(), $uid, 'gatefree', $used, $lim])->rowCount() !== 1) return $paid;
    if (!repair_gate_cas($uid, (int)$loc['id'], $paid, $g)) {   // paid by another request a moment ago: give the free crate back
        q('UPDATE stop_prog SET n = n - 1 WHERE user_id = ? AND location_id = 0 AND k = ? AND n > 0', [$uid, 'gatefree']);
        return (int)repair_prog_n($uid, (int)$loc['id'], 'gate:repairs');
    }
    repair_note((int)$loc['id'], 'Wren left a crate here. Next stop, bring your own: ' . repair_needs_text($plan['gates'][$g] ?? [], $plan['code']) . '.');
    return $g;
}

// ---------------------------------------------------------------- section 4

/**
 * The points a Repairs add may give now (mark_bar_add, through core's mark_gate_filter). The rest goes to the bank. With repair_items_on 0 the whole
 * bank is paid in (no gate). A bank left while the gate above it is open is paid in first. Never calls mark_bar_add.
 */
function repair_gate_filter(int $uid, array $loc, int $cur, int $pts): int
{
    $pts = max(0, $pts);
    if ($uid < 1 || !stop_marks_on() || !repair_gate_place($loc)) return $pts;
    $lid = (int)$loc['id'];
    if (!repair_gates_on()) return $pts + repair_bank_take($uid, $lid);   // switch off: the bank is paid in, no gate
    $plan = repair_plan($uid, $loc);
    $paid = repair_gate_paid($uid, $loc);
    $g = repair_next_gate($plan, $paid);
    $bank = repair_bank($uid, $lid);
    if ($g > 0 && $cur + $pts + $bank >= $g - 1 && repair_gate_free($uid, $plan)) {   // a free crate: Wren pays it when the bar first reaches g - 1
        $paid = repair_free_pay($uid, $loc, $plan, $paid, $g);
        $g = repair_next_gate($plan, $paid);
    }
    $room = $g > 0 ? max(0, $g - 1 - $cur) : PHP_INT_MAX;
    $take = ($bank > 0 && $room > $pts) ? repair_bank_take($uid, $lid) : 0;
    $total = $pts + $take;
    $add = min($total, $room);
    $rest = $total - $add;
    if ($rest > 0) repair_bank_add($uid, $lid, $rest);
    if ($g > 0 && $cur + $add >= $g - 1) {
        $r = &repair_req();
        $r['held'][$lid] = [$add, repair_bank($uid, $lid), $g];
    }
    return $add;
}

/** The held / free-crate lines for the result text of an act (once each; mark_after). */
function repair_gate_lines(int $uid, array $loc): array
{
    if ($uid < 1 || !repair_gate_place($loc)) return [];
    $lid = (int)$loc['id'];
    $r = &repair_req();
    $out = $r['lines'][$lid] ?? [];
    unset($r['lines'][$lid]);
    if (isset($r['held'][$lid]) && repair_gates_on()) {
        [$add, $bank, $g] = $r['held'][$lid];
        unset($r['held'][$lid]);
        $plan = repair_plan($uid, $loc);
        if (repair_next_gate($plan, repair_gate_paid($uid, $loc)) === $g && isset($plan['gates'][$g])) {
            $what = repair_needs_text($plan['gates'][$g], $plan['code']);
            $out[] = ($add > 0 ? 'Held: hand in the crate (' : 'Hand in the crate (') . $what . ').' . ($bank > 0 ? ' ' . $bank . ' banked.' : '');
            if (repair_old_latches($uid) >= 1 && repair_prog_insert($uid, 0, 'gatelesson', 1))
                $out[] = 'Repairs now need a crate of materials at set points. Your finished stops are untouched.';
        }
    }
    return $out;
}

/**
 * [paid, next, held 0/1, bank, needs[]] of a village for a gnome. next 0 = every gate paid. needs: the next gate's tokens, each
 * ['token', 'qty', 'have', 'text', 'name'] (name: the item for a / b, else the token's words). [] when there are no gates here.
 */
function repair_gate_state(int $uid, array $loc): array
{
    if ($uid < 1 || !repair_gates_on() || !repair_gate_place($loc)) return [];
    $lid = (int)$loc['id'];
    $plan = repair_plan($uid, $loc);
    $paid = repair_gate_paid($uid, $loc);
    $g = repair_next_gate($plan, $paid);
    $latched = isset(mark_latched($uid, $lid)['repairs']);
    if ($latched) { $paid = 100; $g = 0; }
    $bar = $latched ? 100 : mark_bar_get($uid, $lid, 'repairs');
    $needs = [];
    if ($g > 0) {
        $pick = repair_crate_pick($uid, $plan['gates'][$g], $plan['code']);
        $loc2 = repair_locals($plan['code']);
        foreach ($pick['rows'] as [$t, $q, $have]) $needs[] = ['token' => $t, 'qty' => $q, 'have' => $have, 'text' => repair_token_text($t, $q, $plan['code']),
            'name' => in_array($t, ['a', 'b'], true) ? repair_item_name($loc2[$t]) : trim(preg_replace('/^\d+\s/', '', repair_token_text($t, $q, $plan['code'])))];
    }
    $held = $g > 0 && $bar >= $g - 1 && !repair_gate_free($uid, $plan) ? 1 : 0;
    return [$paid, $g, $held, repair_bank($uid, $lid), $needs];
}

/** Pay in a bank that has room above it (its gate paid, or switch off). Through mark_bar_add, so the filter caps it again. Returns the points added. */
function repair_gate_settle(int $uid, array $loc): int
{
    if ($uid < 1 || !stop_marks_on() || !repair_gate_place($loc)) return 0;
    $lid = (int)$loc['id'];
    if (isset(mark_latched($uid, $lid)['repairs']) || repair_bank($uid, $lid) <= 0) return 0;
    $cur = mark_bar_get($uid, $lid, 'repairs');
    if (repair_gates_on()) {
        $g = repair_next_gate(repair_plan($uid, $loc), repair_gate_paid($uid, $loc));
        if ($g > 0 && $cur >= $g - 1) return 0;   // held: the bank waits for the crate
    }
    $b = repair_bank_take($uid, $lid);
    if ($b <= 0) return 0;
    [$now] = mark_bar_add($uid, $loc, 'repairs', $b);
    return max(0, $now - $cur);
}

/** "Birch Log needs a Hatchet (Tool shop, level 3)." for each local find of the crate whose tool the gnome lacks. */
function repair_tool_lines(int $uid, array $needs, string $code): array
{
    require_once __DIR__ . '/tools.php';
    $out = [];
    $loc = repair_locals($code);
    foreach ($needs as [$t]) {
        if (!in_array($t, ['a', 'b'], true)) continue;
        $g = q_one('SELECT g.tool, g.rarity FROM gatherables g JOIN items i ON i.id = g.item_id WHERE i.slug = ?', [$loc[$t]]);
        if (!$g || (string)$g['tool'] === '' || tool_power($uid, (string)$g['tool']) > 0) continue;
        $tier = ['common' => 1, 'uncommon' => 2, 'rare' => 3][(string)$g['rarity']] ?? 1;
        foreach (TOOL_ITEMS as $row) if ($row[0] === (string)$g['tool'] && (int)$row[1] === $tier) {
            $out[] = repair_item_name($loc[$t]) . ' needs a ' . $row[2] . ' (Tool shop, level ' . (int)$row[4] . ').';
            break;
        }
    }
    return array_values(array_unique($out));
}

/** The gnome's other open asks for the same items: stop tiers of the stops they look after, and journey stages. Lines. */
function repair_shared_sinks(int $uid, array $needs, string $code): array
{
    $loc = repair_locals($code);
    $slugs = [];
    foreach ($needs as [$t]) {
        if (in_array($t, ['a', 'b'], true)) $slugs[$loc[$t]] = true;
        if ($t === 'built') foreach (REPAIR_BUILT as $s) $slugs[$s] = true;
        if (in_array($t, ['fine', 'meal'], true)) $slugs[$t] = true;
    }
    $out = [];
    try {
        foreach (stop_adopted_by($uid) as $a) {
            $l = q_one('SELECT * FROM locations WHERE id = ?', [(int)$a['location_id']]);
            if (!$l) continue;
            $next = stop_tiers_for($l)[(int)$a['tier'] + 1] ?? null;
            if (!$next) continue;
            foreach (stop_tier_needs($next) as [$k, $q]) if (isset($slugs[$k])) $out[] = $a['name'] . ' (your stop, next upgrade): ' . $q . ' ' . stop_need_label($k);
        }
    } catch (Throwable $e) { /* stop tiers not there */ }
    if (function_exists('journey_v2_open_tasks') || (is_file(__DIR__ . '/journey_v2.php') && (require_once __DIR__ . '/journey_v2.php') && function_exists('journey_v2_open_tasks'))) {
        try {
            require_once __DIR__ . '/journey.php';
            foreach (journey_v2_open_tasks($uid, ['deliver']) as $t) {
                foreach (journey_needs((string)$t['spec']) as [$type, $slug, $q]) {
                    $k = $type === 'item' ? $slug : $type;
                    if (isset($slugs[$k])) $out[] = 'Journey: ' . $t['label'] . ': ' . $q . ' ' . ($type === 'item' ? repair_item_name($slug) : stop_need_label($k));
                }
            }
        } catch (Throwable $e) { /* journey tables not there */ }
    }
    return array_values(array_unique($out));
}

/**
 * The crate row under the Repairs bar (stop card, Do tab bars): '' when there is no unpaid gate (or no gates here).
 * Pays a waiting bank in first. Free crate: says Wren will leave it. Else the need, "you have", and a <details> with the exact items and
 * the form (POST game/crate.php: csrf, loc, gate, pick). Short: what is missing and the missing tools. Fold: what this is and the shared asks.
 */
function repair_gate_row_html(int $uid, array $loc): string
{
    if ($uid < 1 || !repair_gates_on() || !repair_gate_place($loc)) return '';
    repair_gate_settle($uid, $loc);
    $lid = (int)$loc['id'];
    if (isset(mark_latched($uid, $lid, true)['repairs'])) return '';
    $plan = repair_plan($uid, $loc);
    $paid = repair_gate_paid($uid, $loc);
    $g = repair_next_gate($plan, $paid);
    if ($g < 1 || !isset($plan['gates'][$g])) return '';
    $needs = $plan['gates'][$g];
    $code = $plan['code'];
    $what = repair_needs_text($needs, $code);
    $bar = mark_bar_get($uid, $lid, 'repairs');
    $bank = repair_bank($uid, $lid);
    $held = $bar >= $g - 1;
    $h = '<div class="crate' . ($held ? ' crate-held' : '') . '" data-gate="' . $g . '">';   // the stop card's wrapper carries id="crate" (the Do tab bars can be on the same page)
    if (repair_gate_free($uid, $plan)) {
        return $h . '<p class="crate-line"><span class="crate-ico" aria-hidden="true">📦</span> <span class="crate-need">Wren will leave this crate (' . e($what) . ') when Repairs reaches ' . ($g - 1) . '.</span></p></div>';
    }
    $pick = repair_crate_pick($uid, $needs, $code);
    $haveTxt = implode(', ', array_map(fn($r) => $r[2] . ' of ' . $r[1], $pick['rows']));
    $h .= '<p class="crate-line"><span class="crate-ico" aria-hidden="true">📦</span> <span class="crate-need">' . ($held ? 'Held at ' . $bar . '. ' : 'At ' . ($g - 1) . ': ') . 'crate of ' . e($what) . '</span>'
        . ' <span class="crate-have">you have ' . e($haveTxt) . '</span>' . ($bank > 0 ? ' <span class="crate-bank">' . $bank . ' banked</span>' : '');
    if (!$pick['short']) {
        $h .= '</p><details class="crate-give"><summary class="btn crate-btn">Hand in</summary><p class="crate-take">It takes: ' . e(repair_take_text($pick['take'])) . '.</p>'
            . '<form method="post" action="' . e(url('crate.php')) . '" class="crate-form">' . csrf_field()
            . '<input type="hidden" name="loc" value="' . $lid . '"><input type="hidden" name="gate" value="' . $g . '"><input type="hidden" name="pick" value="' . e($pick['pick']) . '">'
            . '<input type="hidden" name="back" value="' . e(repair_back()) . '">'
            . '<button type="submit" class="btn crate-btn">Give these</button></form></details>';
    } else {
        $h .= ' <span class="crate-short">Short: ' . e(implode(', ', array_map(fn($s) => repair_token_text($s[0], $s[1], $code), $pick['short']))) . '</span></p>';
        foreach (repair_tool_lines($uid, $needs, $code) as $tl) $h .= '<p class="crate-tool">' . e($tl) . '</p>';
    }
    $sinks = repair_shared_sinks($uid, $needs, $code);
    $h .= '<details class="stb-more crate-more"><summary>What is this?</summary><p class="help">' . e(REPAIR_WHAT_IS) . '</p>';
    if ($sinks) $h .= '<p class="help">Also asked of you:</p><ul class="crate-sinks">' . implode('', array_map(fn($s) => '<li>' . e($s) . '</li>', $sinks)) . '</ul>';
    return $h . '</details></div>';
}

/** The page the crate form returns to: the page that drew it, when it is a plain game page. */
function repair_back(): string
{
    $p = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    return in_array($p, ['town.php', 'world.php'], true) ? $p : 'here.php';
}

/** The card's next line while a gate holds: "Held at 33. The crate: 3 Birch Log. You have 1." ('' when not held). */
function repair_gate_next_line(int $uid, array $loc): string
{
    $s = repair_gate_state($uid, $loc);
    if (!$s || !$s[2]) return '';
    $plan = repair_plan($uid, $loc);
    $have = array_map(fn($n) => $n['have'], $s[4]);
    $bar = mark_bar_get($uid, (int)$loc['id'], 'repairs');
    return 'Held at ' . $bar . '. The crate: ' . repair_needs_text($plan['gates'][$s[1]], $plan['code']) . '. You have ' . (count($have) === 1 ? $have[0] : implode(' / ', $have)) . '.';
}

/**
 * Hand in the crate of the next gate at this village (game/crate.php). All or nothing, one transaction: the user row lock, the gate compare-and-set,
 * each item with qty >= n. Then the bank is paid in (at least 1 point), +XP 10 x tier, +2 friendship with the mender (first active villager).
 * 0 energy, 0 minutes, any hour. Returns [ok, message].
 */
function repair_crate_hand_in(array $u, array $loc, int $gate, string $pick): array
{
    $uid = (int)$u['id'];
    if (mark_job_place($loc)) return stop_job_bring($u, $loc);   // stop jobs: the crate is the bring of the repair job
    if (!repair_gates_on() || !repair_gate_place($loc)) return [false, 'There is no crate to hand in here.'];
    $lid = (int)$loc['id'];
    if (isset(mark_latched($uid, $lid, true)['repairs'])) return [false, 'Already handed in.'];
    $plan = repair_plan($uid, $loc);
    $paid = repair_gate_paid($uid, $loc);
    $g = repair_next_gate($plan, $paid);
    if ($g < 1 || $gate !== $g) return [false, $gate <= $paid ? 'Already handed in.' : 'That crate is not the next one here.'];
    if (repair_gate_free($uid, $plan)) return [false, 'Wren will leave this crate for you.'];
    $p = repair_crate_pick($uid, $plan['gates'][$g], $plan['code']);
    if (!hash_equals($p['pick'], $pick)) return [false, 'Your satchel changed. Check the list again.'];
    if ($p['short']) return [false, 'Crate is short: ' . implode(', ', array_map(fn($s) => repair_token_text($s[0], $s[1], $plan['code']), $p['short'])) . '.'];
    $res = repair_crate_take($uid, $lid, $paid, $g, $p['take']);
    if (!$res[0]) return $res;
    $cur = mark_bar_get($uid, $lid, 'repairs');
    $bank = repair_bank_take($uid, $lid);
    [$now, $perk] = mark_bar_add($uid, $loc, 'repairs', max(1, $bank));
    add_xp($uid, 10 * $plan['tier'], 'rest_stop');
    require_once __DIR__ . '/stop_folk.php';
    $mender = q_one('SELECT * FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY slot LIMIT 1', [$lid]);
    if ($mender) stop_friend_add($uid, (int)$mender['id'], 2);
    $lines = ['📦 You hand in the crate at ' . $loc['name'] . ': ' . repair_take_text($p['take']) . '.',
        STOP_METERS['repairs'][0] . ' ' . STOP_METERS['repairs'][1] . ' +' . max(0, $now - $cur) . ' (' . $now . '), +' . (10 * $plan['tier']) . ' XP.'];
    if ($perk) {
        $lines[] = '🌟 ' . STOP_METERS['repairs'][1] . ' is ' . strtolower(MARK_BARS['repairs']) . ' at ' . $loc['name'] . ', for good. ' . trim($perk['icon'] . ' ' . $perk['name'] . ($perk['effect'] !== '' ? ': ' . $perk['effect'] : '')) . '.';
        rb_fx_note(['latch' => 'repairs']);
    }
    foreach (repair_gate_lines($uid, $loc) as $l) $lines[] = $l;
    if (setting('stop_art_states_open') === '1') {
        require_once __DIR__ . '/stop_art.php';
        if (stop_art_on()) {
            stop_art_reset();
            if (($al = stop_art_change_line($cur, $now, $now >= 100, (string)$loc['name'])) !== '') $lines[] = $al;
            if (function_exists('town_states_reset')) town_states_reset();
            stop_art_wren_check($uid, $loc);
        }
    }
    if (function_exists('mark_area_ready') && mark_area_ready()) foreach ((array)area_rb_after($u, $loc) as $al) if (is_string($al) && $al !== '') $lines[] = $al;
    rb_fx_note(['k' => 'crate', 'r' => 'done', 'i' => '📦', 'crate' => 1]);
    return [true, implode(' ', array_map(fn($l) => preg_match('/[.!?)]$/u', $l) ? $l : $l . '.', $lines))];
}

/**
 * The all-or-nothing part of a hand-in, one transaction: lock the gnome's row, pay the gate by compare-and-set from $paid (0 rows = "Already
 * handed in."), take each item with qty >= n (one short = roll back, "Crate is short: 1 Birch Log."). Returns [ok, message].
 */
function repair_crate_take(int $uid, int $lid, int $paid, int $g, array $take): array
{
    return db_tx(function () use ($uid, $lid, $paid, $g, $take): array {
        q('UPDATE users SET id = id WHERE id = ?', [$uid]);   // the gnome's lock
        if (!repair_gate_cas($uid, $lid, $paid, $g)) { db()->rollBack(); return [false, 'Already handed in.']; }
        foreach ($take as $id => [$name, $n]) {
            if (!give_item($uid, (int)$id, -$n)) {
                db()->rollBack();
                $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$id]);
                return [false, 'Crate is short: ' . max(1, $n - $have) . ' ' . $name . '.'];
            }
        }
        return [true, ''];
    });
}
