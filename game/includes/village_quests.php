<?php
declare(strict_types=1);
/**
 * 2.8.101 Maplewold side quests (claude/PROPOSAL-HOLLOW-MASTER.md 17, claude/maplewold-side-quests-notes.md): the 17 off-road villages on the
 * Maplewold's map each have one long errand, data/journey_errands_villages.txt (pages and carried things: journey_extras_villages.txt).
 * Behind the setting maplewold_side_quests_open (default 1): with it off every function here returns nothing and no page changes.
 *
 *  - offered on the village's own Here page and place list (village_quest_card_html), once its trigger holds (regular@zone:Z: a Regular at a
 *    village of that zone of the quest's area); taken with a button; never timed, never failed, never needed by the main line.
 *  - steps go one at a time (user_village_quests.step). The step kinds of the file:
 *      talk WHO · find THING (a button at the village; names that are Sights, e.g. "the frozen pond", are those Sights used on the Trail)
 *      escort who:,from:,to: (meet, then walk in: two buttons) · deliver item:a/b:N,meal:N,from:,to: (a button; to:stop*N = N different villages)
 *      plant crop:a/b:N | flower:slug:N (harvests since the step began) · defeat creature:slug (beaten or charmed since the step began)
 *      act slug (that rest stop act done at the village: it feeds the village's bar; an act the village does not offer is a button) · visit giver
 *    WHERE: giver (the village), off (a place off the road in the area: the village itself is one), stop (another village of its zone).
 *    A carried thing (ITEM rows) is handed over with the step, never kept or sold.
 *  - harvests and fights reach here through calling_event() (village_quest_event).
 *  - the reward and first-time extra are paid with the game's own functions: stop_rewards (c, xp, item, fp, the map mark), unlock_entries (the
 *    Almanac page), trail_sight_give_title (the title), give_item (a seed: a gift, so the seed ladder's "one harvest and it stays" opens its shelf).
 *  - each finished quest counts for Standing's "Folk: errands" under the shared cap of 2 (with the Sight errands).
 */

require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/quest_data.php';   // QUEST_Q_COLS, QUEST_S_COLS, quest_data_row(), quest_extra_parts()

const VILLAGE_QUEST_KINDS = ['talk', 'find', 'escort', 'deliver', 'plant', 'defeat', 'act', 'visit'];

function village_quests_on(): bool
{
    return setting('maplewold_side_quests_open') === '1';
}

/** [tables, indexes, columns] for schema_statements(). One row a gnome a quest; step = the index of the step it is on (= the step count when all are done). */
function village_quests_schema(string $PK, string $ID, string $END): array
{
    $t = ["CREATE TABLE IF NOT EXISTS user_village_quests (
        user_id $ID NOT NULL,
        quest VARCHAR(40) NOT NULL,
        step INT NOT NULL DEFAULT 0,
        prog INT NOT NULL DEFAULT 0,
        alt_prog INT NOT NULL DEFAULT 0,
        state VARCHAR(12) NOT NULL DEFAULT '',
        data VARCHAR(190) NOT NULL DEFAULT '',
        how VARCHAR(12) NOT NULL DEFAULT '',
        step_at DATETIME NOT NULL,
        started_at DATETIME NOT NULL,
        done_at DATETIME NULL,
        PRIMARY KEY (user_id, quest)
    )$END"];
    return [$t, [], []];
}

// ---------------------------------------------------------------- data

/** id => the Q row + 'steps' (S rows in file order) + 'loc_slug' (v-na-2-1 from na-v21-acornby). None while the setting is off. */
function village_quests(): array
{
    if (!village_quests_on()) return [];
    static $c = null;
    if ($c !== null) return $c;
    $c = [];
    foreach (catalog_lines('journey_errands_villages.txt') as $r) {
        $kind = array_shift($r);
        if ($kind === 'Q' && ($q = quest_data_row($r, QUEST_Q_COLS, count(QUEST_Q_COLS)))) {
            foreach (['intro', 'outro'] as $k) $q[$k] = str_replace('\n', "\n", $q[$k]);
            $q['loc_slug'] = preg_match('/^([a-z]+)-v(\d)(\d+)-/', $q['id'], $m) ? 'v-' . $m[1] . '-' . $m[2] . '-' . $m[3] : '';
            $c[$q['id']] = $q + ['steps' => []];
        } elseif ($kind === 'S' && ($s = quest_data_row($r, QUEST_S_COLS, count(QUEST_S_COLS))) && isset($c[$s['errand']])) {
            $c[$s['errand']]['steps'][] = $s;
        }
    }
    return $c;
}

/** data/journey_extras_villages.txt: ['PAGE' => slug => row, 'ITEM' => slug => row]. */
function village_quest_extras(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $c = ['PAGE' => [], 'ITEM' => []];
    foreach (catalog_lines('journey_extras_villages.txt') as $r) {
        $type = (string)array_shift($r);
        if (isset($c[$type]) && ($row = quest_data_row($r, QUEST_EXTRA_COLS[$type], 3))) $c[$type][$row['slug']] = $row;
    }
    return $c;
}

/** The village a quest belongs to (by its location slug; by name in its area when an Admin renamed the slug), or null. */
function village_quest_loc(array $q): ?array
{
    static $c = [];   // the id only: the row is read fresh (an Admin may change its stop type)
    if (!array_key_exists($q['id'], $c)) {
        $id = (int)q_val("SELECT id FROM locations WHERE slug = ? AND kind = 'village'", [$q['loc_slug']]);
        if (!$id) {
            $name = ucfirst((string)preg_replace('/^[a-z]+-v\d+-/', '', $q['id']));
            $id = (int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = ? AND l.name = ? AND l.kind = 'village' ORDER BY l.id LIMIT 1", [$q['area'], $name]);
        }
        $c[$q['id']] = $id;
    }
    return $c[$q['id']] ? (q_one('SELECT * FROM locations WHERE id = ?', [$c[$q['id']]]) ?: null) : null;
}

/** The quest of a village (one a village), or null. */
function village_quest_for_loc(int $locId): ?array
{
    foreach (village_quests() as $q) if (($l = village_quest_loc($q)) && (int)$l['id'] === $locId) return $q;
    return null;
}

function village_quest_row(int $uid, string $id): ?array
{
    try { return q_one('SELECT * FROM user_village_quests WHERE user_id = ? AND quest = ?', [$uid, $id]) ?: null; } catch (Throwable $e) { return null; }   // before Upgrade database
}

/** Can the engine read every part of a trigger? (regular@zone:Z, regular@area) */
function village_quest_trigger_known(string $trigger): bool
{
    foreach (explode(',', $trigger) as $p) if (!preg_match('/^regular@(zone:\d+|area)$/', trim($p))) return false;
    return trim($trigger) !== '';
}

/** Does the trigger hold for this gnome now (read live)? */
function village_quest_trigger_ok(int $uid, array $q): bool
{
    require_once __DIR__ . '/journey_v2.php';
    $loc = village_quest_loc($q);
    if (!$loc || !village_quest_trigger_known($q['trigger'])) return false;
    if (village_quest_mended($uid, $loc)) return true;
    foreach (explode(',', $q['trigger']) as $p) {
        $sp = str_starts_with(trim($p), 'regular@zone:') ? ['zone' => (int)substr(trim($p), 13)] : [];
        if (!array_filter(journey_v2_villages((int)$loc['region_id'], $sp), fn($v) => journey_v2_regular($uid, (int)$v['id']))) return false;
    }
    return true;
}

/** Rework: a village with its Build done, or any in a region that is a quarter mended, has time for a long errand. */
function village_quest_mended(int $uid, array $loc): bool
{
    if (!rw_fn('mend_on') || !mend_on() || ($code = mend_code((int)$loc['region_id'])) === '') return false;
    return in_array('build', mend_done_map($uid, [(int)$loc['id']])[(int)$loc['id']] ?? [], true) || mend_region_pct($uid, $code) >= 25;
}

/** How to be offered the errand, for the closed card and a press that comes too early. */
function village_quest_trigger_text(string $where, string $region): string
{
    return rw_fn('mend_on') && mend_on() ? 'Finish Build here, or bring ' . preg_replace('/^The /', 'the ', $region) . ' to 25% mended.'
        : 'Become a Regular at a village of ' . $where . ': do three things there.';
}

/** What a finished errand pays: the row's own reward, and with the rework its Petals and XP by the village's level. */
function village_quest_reward(array $q, array $loc): string
{
    if (!rw_on()) return $q['reward'];
    require_once __DIR__ . '/levels.php';
    $L = max(1, stop_level($loc));
    $pay = ['c' => rw_fn('mend_cost') ? (int)round(mend_cost($L) / 4) : 0, 'xp' => share_xp(0.12, $L)];
    return (string)preg_replace_callback('/\b(c|xp)=\d+/', fn(array $m): string => $pay[$m[1]] > 0 ? $m[1] . '=' . $pay[$m[1]] : $m[0], $q['reward']);
}

/** The parts of a deliver spec the gnome must bring: [[type item|meal, [slugs], n]]. Carried things (ITEM rows) are not among them. */
function village_quest_needs(string $spec): array
{
    $carried = village_quest_extras()['ITEM'];
    $out = [];
    foreach (array_filter(array_map('trim', explode(',', $spec))) as $part) {
        $p = explode(':', $part);
        if ($p[0] === 'item' && count($p) >= 3) {
            $slugs = array_values(array_filter(explode('/', $p[1]), fn($s) => !isset($carried[$s])));
            if ($slugs) $out[] = ['item', $slugs, max(1, (int)$p[2])];
        } elseif ($p[0] === 'meal') $out[] = ['meal', [''], max(1, (int)($p[1] ?? 1))];
    }
    return $out;
}

/** Carried things of a spec: [[name, n]]. */
function village_quest_carried(string $spec): array
{
    $carried = village_quest_extras()['ITEM'];
    $out = [];
    foreach (array_filter(array_map('trim', explode(',', $spec))) as $part) {
        $p = explode(':', $part);
        if ($p[0] === 'item' && count($p) >= 3 && isset($carried[$p[1]])) $out[] = [(string)$carried[$p[1]]['name'], max(1, (int)$p[2])];
    }
    return $out;
}

/** How many of a need the gnome holds. */
function village_quest_have(int $uid, array $need): int
{
    require_once __DIR__ . '/rebuild.php';
    $n = 0;
    foreach ($need[1] as $slug) $n += array_sum(array_column(rebuild_supply($uid, [$need[0], $slug]), 'qty'));
    return $n;
}

/** Take the needs of a spec (inside the caller's transaction). '' or what is missing. */
function village_quest_take(int $uid, string $spec): string
{
    require_once __DIR__ . '/rebuild.php';
    foreach (village_quest_needs($spec) as $need) {
        if (village_quest_have($uid, $need) < $need[2]) return 'You are missing something: ' . village_quest_need_text($need) . '.';
        $left = $need[2];
        foreach ($need[1] as $slug) foreach (rebuild_supply($uid, [$need[0], $slug]) as $it) {
            $take = min($left, (int)$it['qty']);
            if ($take > 0 && !give_item($uid, (int)$it['id'], -$take)) return 'Something went missing from your satchel.';
            $left -= $take;
            if ($left <= 0) break 2;
        }
    }
    return '';
}

function village_quest_need_text(array $need): string
{
    if ($need[0] === 'meal') return $need[2] . ' home-cooked meal' . ($need[2] === 1 ? '' : 's');
    $names = array_map(fn($s) => (string)(q_val('SELECT name FROM items WHERE slug = ?', [$s]) ?: $s), $need[1]);
    return $need[2] . ' × ' . implode(' or ', $names);
}

// ---------------------------------------------------------------- places

/** Where the gnome stands (null while walking). */
function village_quest_here(array $u): ?array
{
    require_once __DIR__ . '/adventure.php';
    if (active_expedition((int)$u['id'])) return null;
    return q_one('SELECT * FROM locations WHERE id = ?', [(int)($u['location_id'] ?? 0)]) ?: null;
}

/** The villages a `stop` names for a quest: the other villages of its zone (else of its area, else the village itself). */
function village_quest_stops(array $q): array
{
    $loc = village_quest_loc($q);
    if (!$loc) return [];
    $vs = q("SELECT id, name FROM locations WHERE region_id = ? AND kind = 'village' AND zone_id = ? AND id <> ? ORDER BY id", [(int)$loc['region_id'], (int)$loc['zone_id'], (int)$loc['id']])->fetchAll();
    if (!$vs) $vs = q("SELECT id, name FROM locations WHERE region_id = ? AND kind = 'village' AND id <> ? ORDER BY id", [(int)$loc['region_id'], (int)$loc['id']])->fetchAll();
    return $vs ?: [['id' => $loc['id'], 'name' => $loc['name']]];
}

/** Is the gnome at WHERE? $seen = villages already used for a to:stop*N. */
function village_quest_at(array $u, array $q, string $where, array $seen = []): bool
{
    $here = village_quest_here($u);
    $loc = village_quest_loc($q);
    if (!$here || !$loc) return false;
    $where = (string)preg_replace('/\*\d+$/', '', $where);
    if (str_starts_with($where, 'v-')) return (string)$here['slug'] === $where;   // a named village
    if ($where === 'off') {
        require_once __DIR__ . '/roads.php';
        return (int)$here['region_id'] === (int)$loc['region_id'] && !in_array($here['kind'], ['market', 'hub'], true) && !on_road((int)$here['id']);
    }
    if ($where === 'stop') return in_array((int)$here['id'], array_map(fn($v) => (int)$v['id'], village_quest_stops($q)), true) && !in_array((int)$here['id'], $seen, true);
    return (int)$here['id'] === (int)$loc['id'];
}

function village_quest_where_text(array $q, string $where): string
{
    $loc = village_quest_loc($q);
    $where = (string)preg_replace('/\*\d+$/', '', $where);
    if ($where === 'off') return 'a place off the road in ' . ($loc['region'] ?? 'the area');
    if (str_starts_with($where, 'v-')) return (string)(q_val('SELECT name FROM locations WHERE slug = ?', [$where]) ?: 'the village');
    if ($where === 'stop') return implode(' or ', array_column(village_quest_stops($q), 'name'));
    return (string)($loc['name'] ?? 'the village');
}

// ---------------------------------------------------------------- steps

/** The Sights a find step names ("the frozen pond/the ice cave" => 309-frozenpond, 309-icecave), or [] when one of them is not a Sight. */
function village_quest_find_sights(string $spec): array
{
    $out = [];
    foreach (explode('/', $spec) as $name) {
        $compact = preg_replace('/[^a-z0-9]/', '', (string)preg_replace('/^the\s+/', '', strtolower(trim($name))));
        if ($compact === '') return [];
        try { $slug = (string)q_val('SELECT slug FROM trail_sight_rows WHERE slug LIKE ? ORDER BY id LIMIT 1', ['%-' . $compact]); } catch (Throwable $e) { return []; }
        if ($slug === '') return [];
        $out[] = $slug;
    }
    return $out;
}

/** "who:wick-kettleby" => "Wick Kettleby"; "the seventh seat" stays. */
function village_quest_who(string $who): string
{
    return preg_match('/^[a-z]+(-[a-z]+)+$/', $who) ? ucwords(str_replace('-', ' ', $who)) : $who;
}

/** Does a harvest or a fight count for a step condition? */
function village_quest_matches(string $kind, string $spec, string $evKind, string $target): bool
{
    if ($kind === 'plant' && $evKind === 'harvest') return in_array($target, explode('/', explode(':', $spec)[1] ?? ''), true);
    if ($kind === 'defeat' && $evKind === 'defeat') { require_once __DIR__ . '/journey_v2.php'; return (journey_v2_spec($spec)['creature'] ?? '') === $target; }
    return false;
}

/**
 * One condition of a step: ['now', 'goal', 'auto' (it finishes by itself), 'button' (label, '' = none here), 'why' (what to do / why not now)].
 * $part: [kind, spec, qty]; $prog: its counter; $row: the gnome's quest row.
 */
function village_quest_part_eval(array $u, array $q, array $part, int $prog, array $row): array
{
    require_once __DIR__ . '/journey_v2.php';
    [$kind, $spec, $qty] = $part;
    $uid = (int)$u['id'];
    $sp = journey_v2_spec($spec);
    $loc = village_quest_loc($q);
    $atGiver = village_quest_at($u, $q, 'giver');
    $goTo = 'Go to ' . ($loc['name'] ?? 'the village') . ' first.';
    $out = ['now' => 0, 'goal' => max(1, $qty), 'auto' => false, 'button' => '', 'why' => ''];
    switch ($kind) {
        case 'talk':
            return ['button' => $atGiver ? '💬 Talk to ' . village_quest_who($spec) : '', 'why' => $atGiver ? '' : $goTo] + $out;
        case 'visit':
            return ['button' => $atGiver ? '🏡 Done' : '', 'why' => $atGiver ? '' : $goTo] + $out;
        case 'find':
            $sights = village_quest_find_sights($spec);
            if ($sights) {
                $in = implode(',', array_fill(0, count($sights), '?'));
                try { $n = (int)q_val("SELECT COUNT(DISTINCT slug) FROM trail_sight_first WHERE user_id = ? AND slug IN ($in)", array_merge([$uid], $sights)); } catch (Throwable $e) { $n = 0; }
                return ['now' => $n, 'goal' => min(max(1, $qty), count($sights)), 'auto' => true, 'why' => 'Use them on the Trail: ' . str_replace('/', ', ', $spec) . '.'] + $out;
            }
            [$who, $where] = explode(',at:', $spec) + [1 => 'giver'];
            $at = village_quest_at($u, $q, $where);
            return ['button' => $at ? '🔎 Look for ' . village_quest_who($who) : '', 'why' => $at ? '' : 'Go to ' . village_quest_where_text($q, $where) . ' first.'] + $out;
        case 'escort':
            $who = village_quest_who((string)($sp['who'] ?? 'them'));
            if ($row['state'] !== 'met') {
                $at = village_quest_at($u, $q, (string)($sp['from'] ?? 'giver'));
                return ['button' => $at ? '👋 Meet ' . $who : '', 'why' => $at ? '' : 'Find ' . $who . ' at ' . village_quest_where_text($q, (string)($sp['from'] ?? 'giver')) . '.'] + $out;
            }
            $at = village_quest_at($u, $q, (string)($sp['to'] ?? 'giver'));
            return ['button' => $at ? '🚶 Walk ' . $who . ' in' : '', 'why' => $at ? '' : $who . ' walks with you. Bring them to ' . village_quest_where_text($q, (string)($sp['to'] ?? 'giver')) . '.'] + $out;
        case 'deliver':
            $to = (string)($sp['to'] ?? 'giver');
            $times = preg_match('/\*(\d+)$/', $to, $m) ? (int)$m[1] : 1;
            $seen = array_values(array_filter(array_map('intval', explode(',', (string)$row['data']))));
            if ($to !== '' && str_starts_with($to, 'stop')) $times = min($times, count(village_quest_stops($q)));
            $at = village_quest_at($u, $q, $to, $seen);
            $missing = array_values(array_filter(village_quest_needs($spec), fn($n) => village_quest_have($uid, $n) < $n[2]));
            $why = !$at ? 'Take it to ' . village_quest_where_text($q, $to) . ($times > 1 ? ' (' . $times . ' different ones)' : '') . '.'
                : ($missing ? 'You are missing ' . implode(', ', array_map('village_quest_need_text', $missing)) . '.' : '');
            return ['now' => count($seen), 'goal' => max(1, $times), 'button' => $at && !$missing ? '🤲 Hand over' : '', 'why' => $why] + $out;
        case 'plant':
            [, $slugs, $n] = explode(':', $spec) + [1 => '', 2 => '1'];
            $names = array_map(fn($s) => (string)(q_val('SELECT name FROM plants WHERE slug = ?', [$s]) ?: $s), explode('/', $slugs));
            $goal = max(1, (int)$n) * max(1, $qty);
            return ['now' => $prog, 'goal' => $goal, 'auto' => true, 'why' => 'Harvest ' . $goal . ' × ' . implode(' or ', $names) . ' in any garden.'] + $out;
        case 'defeat':
            $name = (string)(q_val('SELECT name FROM creatures WHERE slug = ?', [(string)($sp['creature'] ?? '')]) ?: 'it');
            return ['now' => $prog, 'auto' => true, 'why' => 'Meet a ' . $name . ' on the roads, and beat it or charm it.'] + $out;
        case 'act':
            require_once __DIR__ . '/stops.php';
            $a = stop_acts()[$spec] ?? null;
            $types = $a ? array_map('trim', explode(',', (string)$a['types'])) : [];
            $real = $a && $loc && (in_array(stop_type_of($loc), $types, true) || in_array('any', $types, true));
            if ($real) {
                $n = (int)(bool)q_val('SELECT 1 FROM stop_log WHERE user_id = ? AND location_id = ? AND act = ? AND (at >= ? OR day = ?)', [$uid, (int)$loc['id'], $spec, (string)$row['step_at'], gclock_my_date()]);
                if ($n || !$atGiver) return ['now' => $n, 'auto' => true, 'why' => $atGiver ? '' : 'At ' . $loc['name'] . ': ' . $a['name'] . '.'] + $out;
                $pool = stop_pool($loc, null, $uid);
                if (in_array($spec, array_column($pool['offer'], 'slug'), true)) return ['auto' => true, 'why' => 'Do “' . $a['name'] . '” in the list of things to do here.'] + $out;
                if (in_array($spec, array_column($pool['later'], 'slug'), true)) return ['auto' => true, 'why' => '“' . $a['name'] . '” is done ' . stop_cond_text((string)$a['cond']) . '. Come back then.'] + $out;
            }
            $what = $a ? (string)$a['name'] : ucfirst($spec);
            return ['button' => $atGiver ? '✨ ' . $what : '', 'why' => $atGiver ? '' : $goTo] + $out;
    }
    return $out;
}

/** The stop act the gnome's quest at this village is waiting for, as a stop_pool() offer row (its type's own act, tier 0, its time now), or null. */
function village_quest_pool_act(int $uid, array $loc): ?array
{
    if (!village_quests_on() || ($loc['kind'] ?? '') !== 'village') return null;
    $q = village_quest_for_loc((int)$loc['id']);
    $row = $q ? village_quest_row($uid, $q['id']) : null;
    $s = $row && !$row['done_at'] ? ($q['steps'][(int)$row['step']] ?? null) : null;
    if (!$s || $s['kind'] !== 'act') return null;
    $a = stop_acts()[$s['spec']] ?? null;
    if (!$a || (int)$a['tier'] > 0) return null;
    $types = array_map('trim', explode(',', (string)$a['types']));
    if (!in_array(stop_type_of($loc), $types, true) && !in_array('any', $types, true)) return null;
    if (stop_cond_parse((string)$a['cond']) !== [] && !stop_cond_ok((string)$a['cond'], stop_now($loc))) return null;
    return $a + ['explicit' => true, 'vquest' => true];
}

/**
 * The step the gnome is on: ['i', 'step' (S row), 'label', 'main' => part eval, 'alt' => part eval or null]. Null when all are done.
 */
function village_quest_step_eval(array $u, array $q, array $row): ?array
{
    require_once __DIR__ . '/journey_v2.php';
    $i = (int)$row['step'];
    $s = $q['steps'][$i] ?? null;
    if (!$s) return null;
    $main = village_quest_part_eval($u, $q, [$s['kind'], $s['spec'], (int)$s['qty']], (int)$row['prog'], $row);
    $alt = ($a = journey_v2_alt($s)) ? village_quest_part_eval($u, $q, $a, (int)$row['alt_prog'], $row + ['state' => '']) : null;
    return $main + ['i' => $i, 'step' => $s, 'label' => (string)$s['label'], 'alt' => $alt, 'carried' => village_quest_carried($s['spec'])];
}

/** Move a quest to its next step (only from the step it is on). */
function village_quest_advance(int $uid, string $id, int $from, string $how = ''): bool
{
    $set = 'step = step + 1, prog = 0, alt_prog = 0, state = \'\', data = \'\', step_at = ?' . ($how !== '' ? ', how = ?' : '');
    $args = $how !== '' ? [now(), $how, $uid, $id, $from] : [now(), $uid, $id, $from];
    return q("UPDATE user_village_quests SET $set WHERE user_id = ? AND quest = ? AND step = ? AND done_at IS NULL", $args)->rowCount() === 1;
}

/**
 * Where a gnome stands with a quest: ['state' => hidden|locked|open|active|ready|done, 'row' => …|null, 'eval' => step eval|null].
 * Steps that finish by themselves (acts, harvests, fights, Sights) latch here.
 */
function village_quest_state(array $u, array $q): array
{
    $out = ['state' => 'hidden', 'row' => null, 'eval' => null];
    if (!village_quests_on() || !village_quest_loc($q)) return $out;
    $uid = (int)$u['id'];
    $row = village_quest_row($uid, $q['id']);
    if (!$row) return ['state' => village_quest_trigger_ok($uid, $q) ? 'open' : 'locked'] + $out;
    if ($row['done_at']) return ['state' => 'done', 'row' => $row] + $out;
    for ($n = 0; $n < count($q['steps']); $n++) {
        $ev = village_quest_step_eval($u, $q, $row);
        if (!$ev) break;
        $how = '';
        if ($ev['auto'] && $ev['now'] >= $ev['goal']) $how = $row['how'] !== '' ? $row['how'] : 'main';
        elseif ($ev['alt'] && $ev['alt']['auto'] && $ev['alt']['now'] >= $ev['alt']['goal']) $how = 'peaceful';
        if ($how === '') return ['state' => 'active', 'row' => $row, 'eval' => $ev];
        village_quest_advance($uid, $q['id'], (int)$row['step'], $ev['step']['kind'] === 'defeat' ? $how : '');
        $row = village_quest_row($uid, $q['id']);
    }
    return ['state' => 'ready', 'row' => $row] + $out;
}

// ---------------------------------------------------------------- actions

/** Take on a quest at its village. [ok, message] */
function village_quest_start(array $u, string $id): array
{
    $q = village_quests()[$id] ?? null;
    if (!$q) return [false, 'There is no such errand.'];
    $loc = village_quest_loc($q);
    if (!$loc || !village_quest_at($u, $q, 'giver')) return [false, 'Go to ' . ($loc['name'] ?? 'the village') . ' first.'];
    if (village_quest_row((int)$u['id'], $id)) return [false, 'You have already taken this one on.'];
    if (!village_quest_trigger_ok((int)$u['id'], $q)) return [false, village_quest_trigger_text('this part of ' . $loc['region'], (string)$loc['region'])];
    try {
        db_insert('user_village_quests', ['user_id' => (int)$u['id'], 'quest' => $id, 'step' => 0, 'prog' => 0, 'alt_prog' => 0, 'state' => '', 'data' => '', 'how' => '', 'step_at' => now(), 'started_at' => now()]);
    } catch (PDOException $e) {
        return [false, 'You have already taken this one on.'];
    }
    return [true, '📜 You’ve taken on ' . $q['title'] . '. It is in your errand list.'];
}

/** Press the button of the step the gnome is on ($which: main or alt). [ok, message] */
function village_quest_do(array $u, string $id, string $which = 'main'): array
{
    $q = village_quests()[$id] ?? null;
    if (!$q) return [false, 'There is no such errand.'];
    $uid = (int)$u['id'];
    $st = village_quest_state($u, $q);
    if ($st['state'] !== 'active') return [false, $st['state'] === 'ready' ? 'All done: finish it with the villagers.' : 'That errand is not under way.'];
    $ev = $st['eval'];
    $row = $st['row'];
    $part = $which === 'alt' ? $ev['alt'] : $ev;
    if (!$part || $part['button'] === '') return [false, $part['why'] ?? 'Not here.'];
    $s = $ev['step'];
    [$kind, $spec] = $which === 'alt' ? journey_v2_alt($s) : [$s['kind'], $s['spec']];
    $done = '✅ ' . preg_replace('/^(.*?[.!])\s.*$/s', '$1', (string)$s['label']);
    if ($kind === 'escort' && $row['state'] !== 'met') {
        q("UPDATE user_village_quests SET state = 'met' WHERE user_id = ? AND quest = ? AND step = ?", [$uid, $id, (int)$row['step']]);
        return [true, '👋 ' . village_quest_who((string)(journey_v2_spec($spec)['who'] ?? 'They')) . ' comes along. Take your time. They’ll wait wherever you stop.'];
    }
    if ($kind === 'deliver') {
        db()->beginTransaction();
        if (($err = village_quest_take($uid, $spec)) !== '') { db()->rollBack(); return [false, $err]; }
        $seen = array_values(array_filter(array_map('intval', explode(',', (string)$row['data']))));
        $seen[] = (int)(village_quest_here($u)['id'] ?? 0);
        if (count($seen) < $part['goal']) {
            q('UPDATE user_village_quests SET data = ? WHERE user_id = ? AND quest = ? AND step = ?', [implode(',', $seen), $uid, $id, (int)$row['step']]);
            db()->commit();
            return [true, '🤲 Handed over. ' . ($part['goal'] - count($seen)) . ' more to go.'];
        }
        if (!village_quest_advance($uid, $id, (int)$row['step'], $which === 'alt' ? 'peaceful' : '')) { db()->rollBack(); return [false, 'That step is done already.']; }
        db()->commit();
        return [true, $done];
    }
    if (!village_quest_advance($uid, $id, (int)$row['step'], $which === 'alt' ? 'peaceful' : '')) return [false, 'That step is done already.'];
    return [true, $done];
}

/** All steps done: pay the reward and the first-time extra, once. [ok, message with the outro and what it gave] */
function village_quest_finish(array $u, string $id): array
{
    $q = village_quests()[$id] ?? null;
    if (!$q) return [false, 'There is no such errand.'];
    $uid = (int)$u['id'];
    $st = village_quest_state($u, $q);
    if ($st['state'] === 'done') return [false, 'You have finished this one already.'];
    if ($st['state'] !== 'ready') return [false, 'There is still something to do.'];
    $loc = village_quest_loc($q);
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/trail_sights.php';
    village_quests_ensure_pages();
    db()->beginTransaction();
    if (q('UPDATE user_village_quests SET done_at = ? WHERE user_id = ? AND quest = ? AND done_at IS NULL', [now(), $uid, $id])->rowCount() !== 1) { db()->rollBack(); return [false, 'You have finished this one already.']; }
    $lines = stop_rewards($u, $loc, village_quest_reward($q, $loc), 1.0, 'vquest:' . $id);
    foreach (quest_extra_parts($q['extra']) as [$k, $v]) {
        if ($k === 'item') $lines = array_merge($lines, stop_rewards($u, $loc, 'item=' . $v));
        elseif ($k === 'mark') $lines = array_merge($lines, stop_rewards($u, $loc, 'reveal=1'));
        elseif ($k === 'page') { if (unlock_entries($uid, 'vquest:' . $v) > 0) $lines[] = '📖 A new Almanac page'; }
        elseif ($k === 'title') { if (trail_sight_give_title($uid, $v)) $lines[] = '🏅 Title: ' . $v; }
        elseif ($k === 'seed') {
            [$slug, $n] = explode(':', $v) + [1 => '1'];
            $sid = (int)q_val('SELECT seed_item_id FROM plants WHERE slug = ? ORDER BY id LIMIT 1', [$slug]);
            if ($sid && give_item($uid, $sid, max(1, (int)$n))) $lines[] = '+' . max(1, (int)$n) . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$sid]);
        }
    }
    db()->commit();
    if (setting('journey_v2_open') === '1') { require_once __DIR__ . '/journey_v2.php'; journey_v2_errand_done($uid, $id); }
    $outro = $q['outro'];
    if ($q['kind'] === 'creature' && substr_count($outro, ';;') === 2) {
        $ends = array_map('trim', explode(';;', $outro));
        $outro = $ends[['beaten' => 0, 'charmed' => 1, 'peaceful' => 2][(string)$st['row']['how']] ?? 0];
    }
    return [true, '📜 ' . $q['title'] . ': ' . $outro . ($lines ? ' (' . implode(', ', array_filter($lines)) . ')' : '')];
}

/** calling_event() passes harvests and fights here: they count for the plant and defeat steps (and alts) the gnome is on. */
function village_quest_event(int $uid, string $kind, string $target, int $n, array $ctx = []): void
{
    if ($n <= 0 || $uid < 1 || !in_array($kind, ['harvest', 'defeat'], true) || !village_quests_on()) return;
    try { $rows = q('SELECT * FROM user_village_quests WHERE user_id = ? AND done_at IS NULL', [$uid])->fetchAll(); } catch (Throwable $e) { return; }
    require_once __DIR__ . '/journey_v2.php';
    $all = village_quests();
    foreach ($rows as $r) {
        $s = $all[$r['quest']]['steps'][(int)$r['step']] ?? null;
        if (!$s) continue;
        $args = [$n, $uid, $r['quest'], (int)$r['step']];
        if (village_quest_matches($s['kind'], $s['spec'], $kind, $target)) {
            $how = $kind === 'defeat' ? (!empty($ctx['peaceful']) ? 'charmed' : 'beaten') : '';
            q('UPDATE user_village_quests SET prog = prog + ?' . ($how !== '' ? ", how = '$how'" : '') . ' WHERE user_id = ? AND quest = ? AND step = ?', $args);
        } elseif (($a = journey_v2_alt($s)) && village_quest_matches($a[0], $a[1], $kind, $target)) {
            q('UPDATE user_village_quests SET alt_prog = alt_prog + ? WHERE user_id = ? AND quest = ? AND step = ?', $args);
        }
    }
}

// ---------------------------------------------------------------- Almanac pages, Standing

/** Make the 17 Almanac pages (chapter Villages, under the village's area), locked until the quest gives them. Adds only; safe to run again. */
function village_quests_ensure_pages(): void
{
    if (!village_quests_on()) return;
    $pages = village_quest_extras()['PAGE'];
    $sig = md5(json_encode($pages));
    if (setting('vquest_pages_sig') === $sig) return;
    $n = 0;
    foreach (village_quests() as $q) {
        $loc = village_quest_loc($q);
        foreach (quest_extra_parts($q['extra']) as [$k, $v]) {
            if ($k !== 'page' || !isset($pages[$v])) continue;
            $n++;
            try {
                if (q_val('SELECT 1 FROM encyclopedia_entries WHERE unlock_key = ?', ['vquest:' . $v])) continue;
                db_insert('encyclopedia_entries', ['chapter' => 'Villages', 'category' => (string)($loc['region'] ?? 'Villages'), 'title' => $pages[$v]['title'], 'body' => $pages[$v]['text'],
                    'unlock_key' => 'vquest:' . $v, 'hint' => 'Help someone at ' . ($loc['name'] ?? 'an off-road village') . ' with a long errand.', 'sort_order' => 900 + $n]);
            } catch (Throwable $e) {}
        }
    }
    set_setting('vquest_pages_sig', $sig);
}

/** Standing, Folk errands: finished quests of this area, under the cap of 2 shared with the Sight errands. Returns what to add. */
function village_quests_standing_errands(int $uid, int $rid): int
{
    if (!village_quests_on()) return 0;
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$rid]);
    try { $done = q('SELECT quest FROM user_village_quests WHERE user_id = ? AND done_at IS NOT NULL', [$uid])->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) { return 0; }
    $all = village_quests();
    $mine = count(array_filter($done, fn($id) => ($all[$id]['area'] ?? '') === $code));
    $sv = 0;
    if (setting('sights_v2_open') === '1') { require_once __DIR__ . '/trail_sights.php'; $sv = sights_v2_standing_errands($uid, $rid); }
    return max(0, min(2, $sv + $mine) - $sv);
}

// ---------------------------------------------------------------- pages

/** The quest card of a village (its Here page and place list). '' when it has none or the setting is off. $back: the page to come back to. */
function village_quest_card_html(array $u, array $loc, string $back = 'here.php'): string
{
    if (!village_quests_on()) return '';
    return (($loc['kind'] ?? '') === 'village' ? village_quest_own_card_html($u, $loc, $back) : '') . village_quest_away_html($u, $loc, $back);
}

/** The steps of other villages' quests that are done at this place (meet the miller at Windburrow, hand the ash over): one small card each, with its button. '' when none. */
function village_quest_away_html(array $u, array $loc, string $back): string
{
    try { $ids = q('SELECT quest FROM user_village_quests WHERE user_id = ? AND done_at IS NULL ORDER BY started_at', [(int)$u['id']])->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) { return ''; }   // before Upgrade database
    $h = '';
    foreach ($ids as $id) {
        $q = village_quests()[$id] ?? null;
        if (!$q || !($home = village_quest_loc($q)) || (int)$home['id'] === (int)$loc['id']) continue;
        $ev = village_quest_state($u, $q)['eval'];
        if (!$ev || ($ev['button'] === '' && ($ev['alt']['button'] ?? '') === '')) continue;
        $h .= '<div class="box vquest vquest--away"><h3>📜 ' . e($q['title']) . '</h3><p class="vquest__step"><b>Step ' . ($ev['i'] + 1) . ' of ' . count($q['steps']) . '</b> · ' . e($ev['label']) . '</p>'
            . ($ev['goal'] > 1 ? '<p class="help">' . (int)min($ev['now'], $ev['goal']) . ' of ' . (int)$ev['goal'] . '</p>' : '')
            . ($ev['button'] !== '' ? village_quest_form($q, $back, 'step', $ev['button']) : '')
            . (($ev['alt']['button'] ?? '') !== '' ? village_quest_form($q, $back, 'step', $ev['alt']['button'], '<input type="hidden" name="which" value="alt">') : '') . '</div>';
    }
    return $h;
}

/** One button of a quest card. */
function village_quest_form(array $q, string $back, string $do, string $label, string $extra = ''): string
{
    return '<form method="post" action="' . e(url('sidequest.php')) . '" class="inline">' . csrf_field()
        . '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="quest" value="' . e($q['id']) . '"><input type="hidden" name="back" value="' . e($back) . '">' . $extra
        . '<button class="btn small">' . e($label) . '</button></form>';
}

/** The card of the village's own quest. */
function village_quest_own_card_html(array $u, array $loc, string $back): string
{
    $q = village_quest_for_loc((int)$loc['id']);
    if (!$q) return '';
    village_quests_ensure_pages();
    $st = village_quest_state($u, $q);
    if (rw_on() && in_array($st['state'], ['open', 'locked'], true) && ($p = mend_place($loc)) && !in_array('build', mend_done((int)$u['id'], $loc, $p), true)) return '';   // nobody asks for a seat by the fire while the roof is down
    $title = '<h3>📜 ' . e($q['title']) . '</h3>';
    $form = fn(string $do, string $label, string $extra = '') => village_quest_form($q, $back, $do, $label, $extra);
    switch ($st['state']) {
        case 'locked':
            $zone = (string)q_val('SELECT name FROM zones WHERE id = ?', [(int)$loc['zone_id']]);
            return '<div class="box vquest vquest--locked">' . $title . '<p class="muted">Someone here has a long errand. '
                . e(village_quest_trigger_text($zone !== '' ? $zone : (string)$loc['region'], (string)$loc['region'])) . ' Then they will ask you.</p></div>';
        case 'open':
            return '<div class="box vquest">' . $title . '<p>' . nl2br(e($q['intro'])) . '</p><p class="help">5 steps · no hurry, nothing to fail · level ' . (int)$q['lv'] . ' or so</p>'
                . $form('start', '📜 Take it on') . '</div>';
        case 'ready':
            return '<div class="box vquest">' . $title . '<p>All 5 steps done.</p>' . $form('finish', '🎁 Finish') . '</div>';
        case 'done':
            return '<p class="box vquest vquest--done">📜 ' . e($q['title']) . ': done.</p>';
        case 'active':
            $ev = $st['eval'];
            $h = '<div class="box vquest">' . $title . '<p class="vquest__step"><b>Step ' . ($ev['i'] + 1) . ' of ' . count($q['steps']) . '</b> · ' . e($ev['label']) . '</p>';
            if ($ev['carried']) $h .= '<p class="help">You carry ' . e(implode(', ', array_map(fn($c) => $c[1] . ' × ' . $c[0], $ev['carried']))) . '.</p>';
            if ($ev['goal'] > 1) $h .= '<p class="help">' . (int)min($ev['now'], $ev['goal']) . ' of ' . (int)$ev['goal'] . '</p>';
            $h .= $ev['button'] !== '' ? $form('step', $ev['button']) : ($ev['why'] !== '' ? '<p class="muted">' . e($ev['why']) . '</p>' : '');
            if ($ev['alt']) {
                $h .= '<p class="vquest__alt"><small class="muted">Or, the peaceful way:</small> ';
                $h .= $ev['alt']['button'] !== '' ? $form('step', $ev['alt']['button'], '<input type="hidden" name="which" value="alt">') : '<small class="muted">' . e($ev['alt']['why']) . '</small>';
                $h .= '</p>';
            }
            return $h . '</div>';
    }
    return '';
}

/** The quests under way as errand list rows (the Requests tab). '' when none. */
function village_quests_errands_html(array $u): string
{
    if (!village_quests_on()) return '';
    try { $rows = q('SELECT quest FROM user_village_quests WHERE user_id = ? AND done_at IS NULL ORDER BY started_at', [(int)$u['id']])->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) { return ''; }
    $all = village_quests();
    $h = '';
    foreach ($rows as $id) {
        $q = $all[$id] ?? null;
        if (!$q || !($loc = village_quest_loc($q))) continue;
        $st = village_quest_state($u, $q);
        $next = $st['state'] === 'ready' ? 'Go back to ' . $loc['name'] . ' and finish it.' : ($st['eval']['label'] ?? '');
        $why = (string)($st['eval']['why'] ?? '');
        $n = $st['state'] === 'ready' ? count($q['steps']) : (int)($st['eval']['i'] ?? 0) + 1;
        $h .= '<li class="vquest-row">📜 <b>' . e($q['title']) . '</b> <span class="tag">at ' . e($loc['name']) . '</span> <small class="muted">Step ' . $n . ' of ' . count($q['steps']) . '</small>'
            . '<br><small class="muted">Next: ' . e($next) . '</small>' . ($why !== '' ? '<br><small class="muted">' . e($why) . '</small>' : '') . '</li>';
    }
    return $h;
}
