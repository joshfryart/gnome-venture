<?php
declare(strict_types=1);
/**
 * Stop jobs v2 (claude/plan-stop-jobs-v2.md; 3.0.05). "Do here" at a village or haven job place is exactly three jobs, one for each bar of the stop, and
 * nothing else of its own: Repairs (the repair job of stop_jobs.php), Larder ("Stock the larder") and Cheer ("Help a local"), plus a nap (Rest, once a game
 * day) and a full sleep at the inn where the stop is an inn, and the stop's special when its time is on. There is no switch: this is the game.
 *
 *   Larder  3 stages. Each: BRING 1-3 local goods (items and quantities from data/stop_jobs2.txt, else a template from the stop's region), then WORK
 *           (one session a game day: energy, game minutes, a stat check; the same tier table as the repair job). Stage 3 done latches the Larder bar.
 *   Cheer   3 stages for one named villager of the stop: FIND (hand over the thing found: the gnome may SEARCH nearby once a game day for it, a stat
 *           check; after a miss the next search always finds it), HAND (lend a hand: the repair job's work sessions), DELIVER (carry it to a named neighbouring job
 *           place and hand it over there). Stage 3 done latches the Cheer bar.
 *
 * Store (stop_prog, per gnome and stop), prefix jl: (Larder) and jc: (Cheer): `stage` n = stages finished, `brought` n = 1 when the stage's goods are in,
 * `units` n = work units done in this stage, `v` n = 1 once the old-world step has run (stage from the bar, as the repair job does), and for Cheer
 * `to` n = location id of the stop the thing is to be delivered to (0 = none), `miss` n = 1 after a search that found nothing. stop_log (kind job): acts
 * jobl_bring jobl_work jobc_bring jobc_search jobc_work jobc_deliver, stop_rest, stop_inn.
 * Bars: written like the repair job writes Repairs: base of the stage + the share of its units, meter flag job (it does not decay), the latch through
 * mark_bar_add. Larder and Cheer points an act or a Trail Sight added before stay; the jobs continue from the bar (STOP_JOB_BASE).
 */

const STOP_JOBS2_PFX = ['larder' => 'jl', 'cheer' => 'jc'];
const STOP_JOBS2_NAME = ['repairs' => ['🔨', 'Repair job'], 'larder' => ['🥫', 'Stock the larder'], 'cheer' => ['💛', 'Help a local']];
const STOP_JOBS2_SEARCH = [1, 30];   // energy, game minutes of a search nearby
const STOP_JOBS2_STAGE_LINE = ['larder' => 'Stage %d of 3 of stocking the larder is done.', 'cheer' => 'Stage %d of 3 of helping out is done.'];

// ---------------------------------------------------------------- data

/** "slug:qty, slug:qty" => [[slug, qty], ...] (1-3 items, every one an existing item), or null. */
function stop_job2_items_parse(string $s): ?array
{
    $out = [];
    foreach (array_filter(array_map('trim', explode(',', $s)), 'strlen') as $p) {
        [$slug, $q] = array_pad(array_map('trim', explode(':', $p, 2)), 2, '1');
        if ($slug === '' || !item_id_by_slug($slug)) return null;
        $out[] = [$slug, max(1, min(20, (int)$q))];
    }
    return $out && count($out) <= 3 ? $out : null;
}

/** @return array{larder:array,cheer:array} data/stop_jobs2.txt by kind and location slug; a bad row is skipped (that stop uses the template). See the file's header. */
function stop_jobs2_data(): array
{
    static $d = null;
    if ($d !== null) return $d;
    require_once __DIR__ . '/stops.php';
    $d = ['larder' => [], 'cheer' => []];
    foreach (stops_file_rows('stop_jobs2.txt') as $r) {
        $kind = strtolower($r[0] ?? '');
        $slug = $r[1] ?? '';
        if ($slug === '') continue;
        if ($kind === 'larder' && count($r) >= 6) {
            $stages = [];
            foreach ([2, 3, 4] as $i) {
                [$items, $title, $aps] = array_pad(array_map('trim', explode('~', $r[$i], 3)), 3, '');
                $its = stop_job2_items_parse($items);
                $st = stop_job_stage_parse($title . ' ~ ' . $aps);
                if ($its && $st) $stages[] = ['items' => $its, 'title' => $st[0], 'aps' => $st[1]];
            }
            if (count($stages) === 3) $d['larder'][$slug] = ['thing' => 'the larder', 'stages' => $stages, 'done' => $r[5]];
        } elseif ($kind === 'cheer' && count($r) >= 8) {
            [$items, $line, $aps] = array_pad(array_map('trim', explode('~', $r[4], 3)), 3, '');
            $its = stop_job2_items_parse($items);
            $find = stop_job_stage_parse($line . ' ~ ' . $aps);
            $hand = stop_job_stage_parse($r[5]);
            [$target, $dline] = array_pad(array_map('trim', explode('~', $r[6], 2)), 2, '');
            if ($its && $find && $hand && $target !== '' && $dline !== '' && $r[2] !== '' && $r[3] !== '') {
                $d['cheer'][$slug] = ['thing' => 'a favour for {folk}', 'folk' => $r[2], 'hook' => $r[3], 'done' => $r[7], 'stages' => [
                    ['kind' => 'find', 'items' => $its, 'title' => $find[0], 'aps' => $find[1]],
                    ['kind' => 'hand', 'title' => $hand[0], 'aps' => $hand[1]],
                    ['kind' => 'deliver', 'target' => $target, 'title' => $dline]]];
            }
        }
    }
    return $d;
}

/** The village's own goods, for the template: ['crops' => [[slug, name]], 'wild' => [[slug, name]]] (edible crops of its region; common forage and fish of its landscape). */
function stop_job2_goods(array $loc): array
{
    static $c = [];
    $k = (int)$loc['region_id'] . '|' . (string)$loc['landscape'];
    if (isset($c[$k])) return $c[$k];
    $crops = array_map(fn($r) => [(string)$r['slug'], (string)$r['name']], q("SELECT DISTINCT i.id, i.slug, i.name FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id JOIN items i ON i.id = p.produce_item_id
        WHERE pr.region_id = ? AND i.edible = 1 ORDER BY i.id", [(int)$loc['region_id']])->fetchAll());
    $wild = [];
    foreach (q("SELECT i.slug, i.name, g.landscapes FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1 AND g.rarity = 'common' AND g.tool IN ('forage', 'rod', 'bucket') AND i.category = 'forage' ORDER BY i.id")->fetchAll() as $r) {
        if (preg_match('/sphagnum|cottongrass|shell|coir|sand|rubber|bromeliad|wing|scales|dust|glow|chirp|clay|salt/', (string)$r['slug'])) continue;
        if ($r['landscapes'] === 'any' || in_array((string)$loc['landscape'], array_map('trim', explode(',', (string)$r['landscapes'])), true)) $wild[] = [(string)$r['slug'], (string)$r['name']];
    }
    if (!$crops && !$wild) $wild = [['nettle', 'Nettle']];
    return $c[$k] = ['crops' => $crops ?: $wild, 'wild' => $wild ?: $crops];
}

/** The template Larder job of a stop with no written row: goods of its region and landscape, the same three work tasks everywhere. */
function stop_job2_fallback_larder(array $loc): array
{
    $g = stop_job2_goods($loc);
    $h = crc32('larder|' . $loc['slug']);
    $pick = fn(array $l, int $o) => $l[($h + $o) % count($l)];
    $a = $pick($g['crops'], 0); $b = $pick($g['wild'], 3); $c = $pick($g['crops'], 5); $d = $pick($g['wild'], 7);
    return ['thing' => 'the larder', 'done' => 'The shelves at {place} are full, and nobody will go hungry this winter.', 'stages' => [
        ['items' => [[$a[0], 2]], 'title' => 'Sort and wash the harvest', 'aps' => [['nimble', 'Sort it quickly'], ['sense', 'Pick out the best'], ['grit', 'Haul it in by the basket']]],
        ['items' => [[$b[0], 2]], 'title' => 'Cook it down', 'aps' => [['lore', 'Follow the old recipe'], ['sense', 'Taste as you go'], ['charm', 'Ask the cook for tips']]],
        ['items' => $c[0] === $d[0] ? [[$c[0], 2]] : [[$c[0], 1], [$d[0], 1]], 'title' => 'Preserve and store it', 'aps' => [['hardiness', 'Stir through the heat'], ['nimble', 'Seal every jar'], ['luck', 'Hope it keeps']]]]];
}

/** A job place next to this stop: the other end of a road or side path from it (roads first), else the next job place of its region by id. Null only when there is none. */
function stop_job2_neighbour(array $loc): ?array
{
    $lid = (int)$loc['id'];
    foreach (q("SELECT a_id, b_id FROM routes WHERE a_id = ? OR b_id = ? ORDER BY (kind = 'road') DESC, id", [$lid, $lid])->fetchAll() as $r) {
        $o = (int)$r['a_id'] === $lid ? (int)$r['b_id'] : (int)$r['a_id'];
        $l = $o > 0 && $o !== $lid ? q_one('SELECT * FROM locations WHERE id = ?', [$o]) : null;
        if ($l && stop_job_place($l)) return $l;
    }
    foreach (q("SELECT * FROM locations WHERE region_id = ? AND id <> ? AND kind IN ('village', 'haven') ORDER BY (id > ?) DESC, id", [(int)$loc['region_id'], $lid, $lid])->fetchAll() as $l) if (stop_job_place($l)) return $l;
    return null;
}

/** The template Cheer job: the stop's first villager, the signature act's name and blurb as the story, a find from the landscape, the signature's approaches as the help, a neighbour to carry it to. */
function stop_job2_fallback_cheer(array $loc): array
{
    $menu = stop_menu()[(string)$loc['slug']] ?? ['sig' => ''];
    $sig = stop_acts()[$menu['sig']] ?? null;
    $g = stop_job2_goods($loc);
    $find = $g['wild'][crc32('find|' . $loc['slug']) % count($g['wild'])];
    $aps = [];
    if ($sig && (string)$sig['kind'] === 'check') {
        foreach (explode(';', (string)$sig['spec']) as $o) {
            $pp = array_map('trim', explode(':', $o, 3));
            if (count($pp) === 3 && isset(GNOME_STATS[$pp[0]]) && $pp[2] !== '') $aps[] = [$pp[0], $pp[2]];
        }
    }
    if (count($aps) < 2) $aps = [['charm', 'Be kind about it'], ['grit', 'Roll up your sleeves'], ['sense', 'Work out what is needed']];
    $to = stop_job2_neighbour($loc);
    $name = $sig ? (string)$sig['name'] : 'a hand';
    return ['thing' => 'a favour for {folk}', 'folk' => '1', 'done' => '{folk} beams. Word of your kindness is all over {place} by supper.',
        'hook' => $sig ? '{folk} could use a hand with ' . lcfirst($name) . '. ' . trim((string)$sig['blurb']) : '{folk} could use a hand around {place}.',
        'stages' => [
            ['kind' => 'find', 'items' => [[$find[0], 1]], 'title' => '{folk} is missing ' . (preg_match('/^[aeiou]/i', $find[1]) ? 'an ' : 'a ') . $find[1] . '. Find one near {place}', 'aps' => [['sense', 'Search the lanes'], ['luck', 'Trust your luck'], ['nimble', 'Poke about the nooks']]],
            ['kind' => 'hand', 'title' => 'Lend a hand: ' . $name, 'aps' => array_slice($aps, 0, 3)],
            ['kind' => 'deliver', 'target' => $to ? (string)$to['slug'] : '', 'title' => 'Carry {folk}’s thanks to ' . ($to ? $to['name'] : 'a neighbour')]]];
}

/** The definition of a stop's Larder or Cheer job: the written row, else the template. Adds 'source' (file or fallback). */
function stop_job2_def(array $loc, string $bar): array
{
    static $c = [];
    $slug = (string)$loc['slug'];
    if (isset($c[$bar . '|' . $slug])) return $c[$bar . '|' . $slug];
    $file = stop_jobs2_data()[$bar][$slug] ?? null;
    $def = $file ?: ($bar === 'larder' ? stop_job2_fallback_larder($loc) : stop_job2_fallback_cheer($loc));
    $def['source'] = $file ? 'file' : 'fallback';
    return $c[$bar . '|' . $slug] = $def;
}

/** The villager of a Cheer job: a slot number (1-3) or a name; the stop's first villager when it names none that lives there. */
function stop_job2_folk(array $loc, array $def): ?array
{
    require_once __DIR__ . '/stop_folk.php';
    $folk = stop_folk_of($loc);
    if (!$folk) return null;
    $spec = (string)($def['folk'] ?? '1');
    if (ctype_digit($spec)) return $folk[max(0, min(count($folk), (int)$spec) - 1)];
    foreach ($folk as $f) if (strcasecmp((string)$f['name'], $spec) === 0) return $f;
    return $folk[0];
}

/** The stop a Cheer job's thing is carried to (a job place other than this one), or null: the job then ends with the hand stage. */
function stop_job2_target(array $loc, array $def): ?array
{
    $slug = (string)($def['stages'][2]['target'] ?? '');
    if ($slug === '' || $slug === (string)$loc['slug']) return null;
    $l = q_one('SELECT * FROM locations WHERE slug = ?', [$slug]);
    return $l && stop_job_place($l) ? $l : null;
}

// ---------------------------------------------------------------- store

function stop_job2_raw(int $uid, int $lid, string $bar): array
{
    $p = STOP_JOBS2_PFX[$bar];
    $out = ['stage' => 0, 'brought' => 0, 'units' => 0, 'v' => 0, 'to' => 0, 'miss' => 0];
    foreach (q('SELECT k, n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k LIKE ?', [$uid, $lid, $p . ':%'])->fetchAll() as $r) {
        $k = substr((string)$r['k'], strlen($p) + 1);
        if (isset($out[$k])) $out[$k] = (int)$r['n'];
    }
    $out['stage'] = max(0, min(3, $out['stage']));
    $out['units'] = max(0, $out['units']);
    return $out;
}

function stop_job2_put(int $uid, int $lid, string $bar, string $k, int $n): void
{
    stop_prog_set($uid, $lid, STOP_JOBS2_PFX[$bar] . ':' . $k, $n);
}

/** Run $fn inside a transaction with the gnome's row locked. $fn returns the result lines; a UserError is a refusal. Returns [ok, lines]. */
function stop_job2_tx(int $uid, int $lid, callable $fn): array
{
    db()->beginTransaction();
    try {
        stop_job_lock($uid);
        $lines = $fn();
        db()->commit();
        return [true, $lines];
    } catch (UserError $e) {
        if (db()->inTransaction()) db()->rollBack();
        mark_latched($uid, $lid, true);
        return [false, [$e->getMessage()]];
    } catch (PDOException $e) {
        if (db()->inTransaction()) db()->rollBack();
        mark_latched($uid, $lid, true);
        return [false, ['Something got in a muddle there. Try again.']];
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** The Larder or Cheer bar of a stop moves to $to (never down; $latch = stage 3 done: the bar latches with its perk). Inside the caller's transaction. Returns the lines. */
function stop_job2_bar_move(array $u, array $loc, string $bar, int $to, bool $latch): array
{
    $uid = (int)$u['id'];
    $lid = (int)$loc['id'];
    if (isset(mark_latched($uid, $lid, true)[$bar])) return [];
    if ($latch) {
        [, $perk] = mark_bar_add($uid, $loc, $bar, 100);
        if (!$perk) return [];
        rb_fx_note(['latch' => $bar]);
        return ['🌟 ' . STOP_METERS[$bar][1] . ' is ' . strtolower(MARK_BARS[$bar]) . ' at ' . $loc['name'] . ', for good. ' . trim($perk['icon'] . ' ' . $perk['name'] . ($perk['effect'] !== '' ? ': ' . $perk['effect'] : '')) . '.'];
    }
    if ($to > mark_bar_get($uid, $lid, $bar)) stop_prog_set($uid, $lid, 'meter:' . $bar, min(99, $to), ['d' => gclock_my_date(), 'mk' => 1, 'job' => 1]);
    return [];
}

/** The bar a job stands for: Larder like Repairs (stage base + share of the units); Cheer: nothing in the find stage, the hand stage's share, 67 while carrying. */
function stop_job2_bar_for(string $bar, int $stage, int $units, int $need): int
{
    if ($bar === 'cheer' && $stage === 0) return 0;
    if ($bar === 'cheer' && $stage === 2) return STOP_JOB_BASE[2];
    return stop_job_bar($stage, $units, $need);
}

/** The first read for a gnome who was here before: the stage from the bar (as the repair job: under 34, under 67, more). Nothing is taken away. In a transaction, lock held. */
function stop_job2_convert(int $uid, array $loc, string $bar, array $jp, array $def): void
{
    $lid = (int)$loc['id'];
    $stage = 0; $units = 0; $to = 0;
    if (isset(mark_latched($uid, $lid, true)[$bar])) {
        $stage = 3;
    } else {
        $b = mark_bar_get($uid, $lid, $bar);
        $stage = $b < 34 ? 0 : ($b < 67 ? 1 : 2);
        if ($bar === 'larder' || $stage === 1) $units = max(0, min($jp['units_need'], (int)round(max(0, $b - STOP_JOB_BASE[$stage]) / 33 * $jp['units_need'])));   // Cheer has work units in its hand stage only
        if ($bar === 'cheer' && $stage === 2 && ($t = stop_job2_target($loc, $def))) $to = (int)$t['id'];
        if ($b > 0) stop_prog_set($uid, $lid, 'meter:' . $bar, $b, ['d' => gclock_my_date(), 'mk' => 1, 'job' => 1]);
    }
    stop_job2_put($uid, $lid, $bar, 'stage', $stage);
    stop_job2_put($uid, $lid, $bar, 'brought', 0);
    stop_job2_put($uid, $lid, $bar, 'units', $units);
    stop_job2_put($uid, $lid, $bar, 'to', $to);
    stop_job2_put($uid, $lid, $bar, 'v', 1);
}

/** Is there anything stop_job2_settle would write? Read only. */
function stop_job2_unsettled(array $raw, bool $latched, string $bar, array $jp, array $loc, array $def): bool
{
    if (!$raw['v']) return true;
    if ($latched) return $raw['stage'] < 3;
    if ($raw['stage'] >= 3) return true;
    if ($bar === 'larder') return $raw['brought'] && $raw['units'] >= $jp['units_need'];
    if ($raw['stage'] === 1) return $raw['units'] >= $jp['units_need'];
    return $raw['stage'] === 2 && stop_job2_target($loc, $def) === null;
}

/** Bring the stored job to rest (inside a transaction, lock held): the old-world step, a stage whose goods and units are both in, the latch after stage 3. Returns the lines. */
function stop_job2_settle(array $u, array $loc, string $bar, array $jp): array
{
    $uid = (int)$u['id'];
    $lid = (int)$loc['id'];
    $def = stop_job2_def($loc, $bar);
    $folk = $bar === 'cheer' ? stop_job2_folk($loc, $def) : null;
    $lines = [];
    if (!stop_job2_raw($uid, $lid, $bar)['v']) stop_job2_convert($uid, $loc, $bar, $jp, $def);
    for ($i = 0; $i < 8; $i++) {
        $raw = stop_job2_raw($uid, $lid, $bar);
        if (isset(mark_latched($uid, $lid, true)[$bar])) {
            if ($raw['stage'] < 3) { stop_job2_put($uid, $lid, $bar, 'stage', 3); stop_job2_put($uid, $lid, $bar, 'brought', 0); stop_job2_put($uid, $lid, $bar, 'units', 0); stop_job2_put($uid, $lid, $bar, 'to', 0); }
            break;
        }
        $st = $raw['stage'];
        if ($bar === 'cheer' && $st === 2 && stop_job2_target($loc, $def) === null) { stop_job2_put($uid, $lid, $bar, 'stage', 3); continue; }   // nobody to carry it to: the job ends with the help
        if ($st >= 3) { $lines = array_merge($lines, stop_job2_bar_move($u, $loc, $bar, 100, true)); break; }
        if ($bar === 'larder' ? (!$raw['brought'] || $raw['units'] < $jp['units_need']) : ($st !== 1 || $raw['units'] < $jp['units_need'])) break;
        $new = $st + 1;
        stop_job2_put($uid, $lid, $bar, 'stage', $new);
        stop_job2_put($uid, $lid, $bar, 'brought', 0);
        stop_job2_put($uid, $lid, $bar, 'units', 0);
        if ($new >= 3) { $lines[] = STOP_JOBS2_NAME[$bar][0] . ' ' . stop_say($def['done'], $loc, $folk); continue; }
        $lines[] = STOP_JOBS2_NAME[$bar][0] . ' ' . sprintf(STOP_JOBS2_STAGE_LINE[$bar], $new);
        if ($bar === 'cheer' && $new === 2 && ($t = stop_job2_target($loc, $def))) {
            stop_job2_put($uid, $lid, $bar, 'to', (int)$t['id']);
            $lines[] = '📦 Now carry it to ' . $t['name'] . ' and hand it over there.';
        }
        $lines = array_merge($lines, stop_job2_bar_move($u, $loc, $bar, STOP_JOB_BASE[$new], false));
    }
    return $lines;
}

/** The job as stored after the lazy steps: ['done', 'stage', 'brought', 'units', 'to', 'miss', 'notes']. */
function stop_job2_sync(array $u, array $loc, string $bar, array $jp): array
{
    $uid = (int)$u['id'];
    $lid = (int)$loc['id'];
    $def = stop_job2_def($loc, $bar);
    $raw = stop_job2_raw($uid, $lid, $bar);
    $latched = isset(mark_latched($uid, $lid)[$bar]);
    $notes = [];
    if (stop_job2_unsettled($raw, $latched, $bar, $jp, $loc, $def)) {
        $notes = db_tx(function () use ($u, $loc, $bar, $jp, $uid): array {
            stop_job_lock($uid);
            return stop_job2_settle($u, $loc, $bar, $jp);
        });
        $raw = stop_job2_raw($uid, $lid, $bar);
        $latched = isset(mark_latched($uid, $lid, true)[$bar]);
    }
    $done = $latched || $raw['stage'] >= 3;
    return ['done' => $done, 'stage' => $done ? 3 : $raw['stage'], 'brought' => $done ? 0 : $raw['brought'], 'units' => $done ? 0 : $raw['units'], 'to' => $raw['to'], 'miss' => $raw['miss'], 'notes' => $notes];
}

// ---------------------------------------------------------------- the state

/** Item rows for a list of needs: [['label' =>, 'have' =>, 'need' =>, 'token' => slug, 'text' =>]] */
function stop_job2_needs(int $uid, array $items): array
{
    $out = [];
    foreach ($items as [$slug, $qty]) {
        $id = (int)item_id_by_slug($slug);
        $name = (string)q_val('SELECT name FROM items WHERE id = ?', [$id]);
        $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id]);
        $out[] = ['label' => $name, 'have' => $have, 'need' => $qty, 'token' => $slug, 'text' => $qty . ' ' . $name];
    }
    return $out;
}

function stop_job2_act(string $bar, string $step): string
{
    return ($bar === 'larder' ? 'jobl_' : 'jobc_') . $step;
}

/**
 * The Larder or Cheer job of a job place for a gnome, or null. Same keys as stop_job_state() (job names which one), plus: name, icon, story (what the job is about),
 * folk (the villager's name, Cheer), stage_kind (find / hand / deliver for Cheer, bring / work for Larder), search (Cheer's find stage: ['energy', 'minutes', 'worked_today',
 * 'why_not', 'can']), carry (Cheer's deliver stage: ['to' => stop name, 'slug', 'text']).
 */
function stop_job2_state(array $u, array $loc, string $bar): ?array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !isset(STOP_JOBS2_PFX[$bar]) || !stop_job_place($loc)) return null;
    if (mend_on()) return stop_job_mend_state($u, $loc, $bar);
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/stop_folk.php';
    require_once __DIR__ . '/gnome.php';
    $lid = (int)$loc['id'];
    $def = stop_job2_def($loc, $bar);
    $jp = stop_job_plan($uid, $loc);
    $s = stop_job2_sync($u, $loc, $bar, $jp);
    $folk = $bar === 'cheer' ? stop_job2_folk($loc, $def) : null;
    $say = fn(string $t): string => stop_say($t, $loc, $folk);
    [$icon, $name] = STOP_JOBS2_NAME[$bar];
    $out = ['job' => $bar, 'name' => $name, 'icon' => $icon, 'thing' => $say($def['thing']), 'story' => $bar === 'cheer' ? $say($def['hook']) : '', 'folk' => $folk ? (string)$folk['name'] : '',
        'stage' => $s['stage'], 'done' => $s['done'], 'landmark' => false, 'brought' => (bool)$s['brought'], 'needs' => [], 'can_bring' => false,
        'units' => $s['units'], 'units_need' => $jp['units_need'], 'sessions_left' => 0, 'minutes' => $jp['minutes'], 'energy' => $jp['energy'], 'task' => '', 'approaches' => [],
        'worked_today' => false, 'why_not' => null, 'done_line' => $say($def['done']), 'tier' => $jp['tier'], 'bar' => $s['done'] ? 100 : mark_bar_get($uid, $lid, $bar),
        'take' => '', 'notes' => $s['notes'], 'stage_kind' => '', 'search' => null, 'carry' => null];
    if ($s['done']) { $out['why_not'] = 'This job is finished.'; return $out; }
    $stage = $def['stages'][$s['stage']];
    $dc = 10 + $jp['tier'];
    $aps = function (array $list) use ($u, $dc, $say): array {
        $o = [];
        foreach ($list as [$stat, $label]) $o[] = ['stat' => $stat, 'label' => $say($label), 'pct' => stop_job_pct($u, $stat, $dc)];
        return $o;
    };
    $act = stop_job2_act($bar, 'work');
    if ($bar === 'cheer' && $stage['kind'] === 'deliver') {   // carrying: nothing to do at this stop
        $t = stop_job2_target($loc, $def);
        $out['stage_kind'] = 'deliver';
        $out['task'] = $say($stage['title']);
        $out['carry'] = ['to' => $t ? (string)$t['name'] : '', 'slug' => $t ? (string)$t['slug'] : '', 'text' => $say($stage['title'])];
        $out['why_not'] = 'Take it to ' . ($t ? $t['name'] : 'the next stop') . '.';
        return $out;
    }
    $out['task'] = $say($stage['title']);
    $out['approaches'] = $aps($stage['aps']);
    if (isset($stage['items']) && !$s['brought']) {   // bring (Larder) or the thing found (Cheer)
        $out['stage_kind'] = $bar === 'cheer' ? 'find' : 'bring';
        $out['needs'] = stop_job2_needs($uid, $stage['items']);
        $out['can_bring'] = !array_filter($out['needs'], fn($n) => $n['have'] < $n['need']);
        $out['take'] = implode(', ', array_column($out['needs'], 'text'));
        $out['why_not'] = STOP_JOB_BRING_FIRST_MSG;
        $out['sessions_left'] = (int)ceil(max(0, $jp['units_need'] - $s['units']) / 2);
        if ($bar === 'cheer') {
            $sj = ['energy' => STOP_JOBS2_SEARCH[0], 'minutes' => STOP_JOBS2_SEARCH[1]] + $jp;
            $sw = stop_job_worked_today($uid, $lid, 'jobc_search');
            $why = stop_job_work_refusal($u, $loc, $sj, $sw);
            $out['search'] = ['energy' => $sj['energy'], 'minutes' => $sj['minutes'], 'worked_today' => $sw, 'why_not' => $why, 'can' => $why === null];
        }
        return $out;
    }
    $out['stage_kind'] = 'work';
    $out['brought'] = true;
    $out['sessions_left'] = (int)ceil(max(0, $jp['units_need'] - $s['units']) / 2);
    $out['worked_today'] = stop_job_worked_today($uid, $lid, $act);
    $out['why_not'] = stop_job_work_refusal($u, $loc, $jp, $out['worked_today']);
    return $out;
}

// ---------------------------------------------------------------- the steps

/** Hand over the goods of the current stage (Larder: the stage's items; Cheer, stage 1: the thing found). All or nothing, no energy, no time. XP 10 x tier, +2 friendship. */
function stop_job2_bring(array $u, array $loc, string $bar): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !isset(STOP_JOBS2_PFX[$bar]) || !stop_job_place($loc)) return [false, 'There’s nothing like that here.'];
    if (mend_on()) return stop_job_mend_do($u, $loc, 'bring', $bar === 'larder' ? 3 : 4);
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/stop_folk.php';
    $lid = (int)$loc['id'];
    $jp = stop_job_plan($uid, $loc);
    $def = stop_job2_def($loc, $bar);
    [$ok, $lines] = stop_job2_tx($uid, $lid, function () use ($u, $loc, $bar, $jp, $def, $uid, $lid): array {
        $lines = stop_job2_settle($u, $loc, $bar, $jp);
        $raw = stop_job2_raw($uid, $lid, $bar);
        if ($raw['stage'] >= 3 || isset(mark_latched($uid, $lid, true)[$bar])) throw new UserError('This job is finished.');
        if ($raw['brought']) throw new UserError('Already handed over.');
        $stage = $def['stages'][$raw['stage']];
        if (!isset($stage['items'])) throw new UserError('Nothing to hand over now.');
        $needs = stop_job2_needs($uid, $stage['items']);
        if ($short = array_filter($needs, fn($n) => $n['have'] < $n['need'])) throw new UserError('You still need ' . implode(', ', array_map(fn($n) => ($n['need'] - $n['have']) . ' ' . $n['label'], $short)) . '.');
        foreach ($needs as $n) if (!give_item($uid, (int)item_id_by_slug($n['token']), -$n['need'])) throw new UserError('You still need ' . $n['text'] . '.');
        stop_job_log($u, $lid, stop_job2_act($bar, 'bring'), 'stage ' . ($raw['stage'] + 1));
        $xp = 10 * $jp['tier'];
        add_xp($uid, $xp, 'rest_stop');
        $folk = $bar === 'cheer' ? stop_job2_folk($loc, $def) : stop_job_mender($lid);
        if ($folk) stop_friend_add($uid, (int)$folk['id'], 2);
        $lines[] = ($bar === 'cheer' ? '🎁 You hand ' . stop_say('{folk}', $loc, $folk) . ' what you found: ' : '📦 You hand over the goods for the larder: ') . implode(', ', array_column($needs, 'text')) . '. +' . $xp . ' XP.';
        if ($bar === 'cheer') {   // the find stage ends with the hand-over
            stop_job2_put($uid, $lid, $bar, 'stage', 1);
            stop_job2_put($uid, $lid, $bar, 'units', 0);
            stop_job2_put($uid, $lid, $bar, 'miss', 0);
            $lines[] = '💛 Stage 1 of 3 of helping out is done.';
            $lines = array_merge($lines, stop_job2_bar_move($u, $loc, $bar, STOP_JOB_BASE[1], false));
        } else {
            stop_job2_put($uid, $lid, $bar, 'brought', 1);
        }
        return array_merge($lines, stop_job2_settle($u, $loc, $bar, $jp));
    });
    if (!$ok) return [false, $lines[0]];
    rb_fx_note(['k' => 'crate', 'r' => 'done', 'i' => '📦', 'crate' => 1]);
    return [true, stop_job_text($lines)];
}

/** The Lasting marks context of a Larder or Cheer work session: the repair job's (slot job); Cheer's help also counts as the stop's signature (its story). */
function stop_job2_mkact(array $loc, string $bar, array $jp): ?array
{
    $act = ['slug' => 'job_work', 'kind' => 'job', 'name' => STOP_JOBS2_NAME[$bar][1], 'blurb' => $bar === 'cheer' ? 'help a neighbour' : 'stock the larder', 'energy' => $jp['energy'], 'win' => STOP_JOB_WIN, 'lose' => STOP_JOB_MISS];
    $mk = mark_ctx_act($loc, $act, $jp['energy']);
    if ($mk) { $mk['slug'] = 'job_work'; if ($bar === 'cheer') $mk['slot'] = ['job', 'signature']; }
    return $mk ?: null;
}

/** One work session on the current stage (Larder: after the hand-over; Cheer: the hand stage). Once a game day per job; $opt = the approach. */
function stop_job2_work(array $u, array $loc, string $bar, int $opt): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !isset(STOP_JOBS2_PFX[$bar]) || !stop_job_place($loc)) return [false, 'There’s nothing like that here.'];
    if (mend_on()) return $bar === 'cheer' ? stop_job_mend_do($u, $loc, 'game', $opt) : [false, 'No heavy work left here.'];
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/stop_folk.php';
    require_once __DIR__ . '/gnome.php';
    $lid = (int)$loc['id'];
    $jp = stop_job_plan($uid, $loc);
    $def = stop_job2_def($loc, $bar);
    $mkAct = stop_job2_mkact($loc, $bar, $jp);
    mark_act_ctx($mkAct);
    $ok = false;
    try {
        [$done, $lines] = stop_job2_tx($uid, $lid, function () use ($u, $loc, $bar, $opt, $jp, $def, $mkAct, $uid, $lid, &$ok): array {
            $lines = stop_job2_settle($u, $loc, $bar, $jp);
            $raw = stop_job2_raw($uid, $lid, $bar);
            if ($raw['stage'] >= 3 || isset(mark_latched($uid, $lid, true)[$bar])) throw new UserError('This job is finished.');
            $stage = $def['stages'][$raw['stage']];
            if ($bar === 'larder' && !$raw['brought']) throw new UserError(STOP_JOB_BRING_FIRST_MSG);
            if ($bar === 'cheer' && $raw['stage'] !== 1) throw new UserError($raw['stage'] === 0 ? 'Find what is needed first.' : 'There is nothing to work on here. Carry it to its stop.');
            $folk = $bar === 'cheer' ? stop_job2_folk($loc, $def) : stop_job_mender($lid);
            [$ok, $got, , , $bonus] = stop_job_session($u, $loc, $jp, $stage['aps'], $opt, stop_job2_act($bar, 'work'), $mkAct, (int)($folk['id'] ?? 0), (string)($folk['name'] ?? ''));
            $units = min($jp['units_need'], $raw['units'] + ($ok ? 2 : 1));
            stop_job2_put($uid, $lid, $bar, 'units', $units);
            $left = (int)ceil(($jp['units_need'] - $units) / 2);
            $lines[] = STOP_JOBS2_NAME[$bar][0] . ' ' . stop_say((string)$stage['title'], $loc, $folk) . ': ' . ($ok ? 'good work, it goes well.' : 'slow going, but it all counts.') . ($got ? ' (' . implode(', ', $got) . ')' : '');
            if ($bonus !== '') $lines[] = $bonus;
            if (($rl = stop_job_miss_replay($uid, $lid, $mkAct, stop_job2_act($bar, 'work'), $ok)) !== '') $lines[] = $rl;   // says_it_back_twice, the_baboon_has_your_towel
            foreach (mark_job_charges($uid, $mkAct ?? []) as $ml) $lines[] = '🏅 ' . $ml;
            if ($bar === 'cheer') foreach (mark_job_charges($uid, $mkAct ?? [], 'signature') as $ml) $lines[] = '🏅 ' . $ml;   // the signature act is gone from Do here: its A3 gifts (slot=signature) fire on the Cheer help instead
            if ($units < $jp['units_need']) {
                $lines[] = $left === 1 ? 'One more day of work should finish this stage.' : 'About ' . $left . ' more days of work for this stage.';
                $lines = array_merge($lines, stop_job2_bar_move($u, $loc, $bar, stop_job2_bar_for($bar, $raw['stage'], $units, $jp['units_need']), false));
            }
            return array_merge($lines, stop_job2_settle($u, $loc, $bar, $jp));
        });
    } finally {
        mark_act_ctx(null, true);
    }
    if (!$done) return [false, $lines[0]];
    if (function_exists('calling_event')) calling_event($uid, 'townact', 'stop:job_work', 1, ['stop' => (string)$loc['slug']]);
    rb_fx_note(['k' => 'job', 'r' => $ok ? 'win' : 'miss', 'i' => STOP_JOBS2_NAME[$bar][0]]);
    return [true, stop_job_text($lines)];
}

/** Cheer, find stage: search nearby for the thing. Once a game day, 1 energy, 30 game minutes, a stat check; a find puts it in the Satchel, and the search after a miss always finds it. */
function stop_job2_search(array $u, array $loc, int $opt): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !stop_job_place($loc)) return [false, 'There’s nothing like that here.'];
    if (mend_on()) return stop_job_mend_do($u, $loc, 'search');
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/stop_folk.php';
    require_once __DIR__ . '/gnome.php';
    $lid = (int)$loc['id'];
    $bar = 'cheer';
    $jp = ['energy' => STOP_JOBS2_SEARCH[0], 'minutes' => STOP_JOBS2_SEARCH[1]] + stop_job_plan($uid, $loc);
    $def = stop_job2_def($loc, $bar);
    $mkAct = stop_job2_mkact($loc, $bar, $jp);
    mark_act_ctx($mkAct);
    $found = false;
    try {
        [$done, $lines] = stop_job2_tx($uid, $lid, function () use ($u, $loc, $opt, $jp, $def, $mkAct, $uid, $lid, $bar, &$found): array {
            $lines = stop_job2_settle($u, $loc, $bar, $jp);
            $raw = stop_job2_raw($uid, $lid, $bar);
            if ($raw['stage'] !== 0 || isset(mark_latched($uid, $lid, true)[$bar])) throw new UserError('There is nothing to search for now.');
            $stage = $def['stages'][0];
            $folk = stop_job2_folk($loc, $def);
            [$ok, $got, $stat] = stop_job_session($u, $loc, $jp, $stage['aps'], $opt, 'jobc_search', $mkAct, 0, '');
            $found = $ok || $raw['miss'] >= 1;
            if ($found) {
                $names = [];
                foreach ($stage['items'] as [$slug, $qty]) { give_item($uid, (int)item_id_by_slug($slug), $qty); $names[] = $qty . ' ' . q_val('SELECT name FROM items WHERE slug = ?', [$slug]); }
                stop_job2_put($uid, $lid, $bar, 'miss', 0);
                $lines[] = '🔎 You search around ' . $loc['name'] . ' and find ' . implode(', ', $names) . '. ' . ($ok ? '' : 'It was in the last place you looked. ') . 'Hand it to ' . ($folk['name'] ?? 'them') . '.' . ($got ? ' (' . implode(', ', $got) . ')' : '');
            } else {
                stop_job2_put($uid, $lid, $bar, 'miss', $raw['miss'] + 1);
                $lines[] = '🔎 You search around ' . $loc['name'] . ' and turn up nothing today, but you have an idea where to look next.' . ($got ? ' (' . implode(', ', $got) . ')' : '');
            }
            return $lines;
        });
    } finally {
        mark_act_ctx(null, true);
    }
    if (!$done) return [false, $lines[0]];
    rb_fx_note(['k' => 'job', 'r' => $found ? 'win' : 'miss', 'i' => '🔎']);   // the act effect, as for a work session (a find = win)
    return [true, stop_job_text($lines)];
}

/** A Cheer job's thing waiting to be handed over at THIS stop: [['src' => location row, 'def' => job def, 'folk' => name]] (none away from a job place). */
function stop_job2_incoming(array $u, array $loc): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !stop_job_place($loc)) return [];
    if (mend_on()) return stop_job2_mend_incoming($uid, $loc);
    $out = [];
    foreach (q("SELECT location_id FROM stop_prog WHERE user_id = ? AND k = 'jc:to' AND n = ? ORDER BY updated_at", [$uid, (int)$loc['id']])->fetchAll(PDO::FETCH_COLUMN) as $src) {
        $sl = q_one('SELECT * FROM locations WHERE id = ?', [(int)$src]);
        if (!$sl || (int)$src === (int)$loc['id'] || isset(mark_latched($uid, (int)$src)['cheer'])) continue;
        $def = stop_job2_def($sl, 'cheer');
        $folk = stop_job2_folk($sl, $def);
        $out[] = ['src' => $sl, 'def' => $def, 'folk' => $folk ? (string)$folk['name'] : 'a villager'];
    }
    return $out;
}

/** Mending: the neighbours of other villages who are HERE and may be brought home now. Same rows as stop_job2_incoming(). */
function stop_job2_mend_incoming(int $uid, array $loc): array
{
    $out = [];
    foreach (mend_places_of(mend_code((int)$loc['region_id'])) as $id => $src) {
        if (!mend_stop($src) || !in_array('home', mend_open_keys(mend_done($uid, $src, mend_place($src)), mend_place($src)), true)) continue;
        $h = mend_home($src);
        if ((int)($h['to']['id'] ?? 0) === (int)$loc['id']) $out[] = ['src' => $src, 'def' => stop_job2_def($src, 'cheer'), 'folk' => $h['name']];
    }
    return $out;
}

/** Hand the carried thing over at this stop ($srcId = the stop the job belongs to). Finishes stage 3 there and latches its Cheer bar. */
function stop_job2_deliver(array $u, array $loc, int $srcId): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !stop_job_place($loc)) return [false, 'There’s nothing like that here.'];
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/stop_folk.php';
    $src = q_one('SELECT * FROM locations WHERE id = ?', [$srcId]);
    if (!$src) return [false, 'You are not carrying that.'];
    if (mend_on()) return stop_job_mend_do($u, $src, 'bring', 4);
    $bar = 'cheer';
    $jp = stop_job_plan($uid, $src);
    [$ok, $lines] = stop_job2_tx($uid, $srcId, function () use ($u, $loc, $src, $bar, $jp, $uid, $srcId): array {
        $raw = stop_job2_raw($uid, $srcId, $bar);
        if ($raw['stage'] !== 2 || $raw['to'] !== (int)$loc['id'] || isset(mark_latched($uid, $srcId, true)[$bar])) throw new UserError('You are not carrying anything for ' . $loc['name'] . '.');
        $def = stop_job2_def($src, $bar);
        $folk = stop_job2_folk($src, $def);
        stop_job_log($u, $srcId, 'jobc_deliver', 'to ' . $loc['slug']);
        stop_job2_put($uid, $srcId, $bar, 'stage', 3);
        stop_job2_put($uid, $srcId, $bar, 'to', 0);
        $xp = 10 * $jp['tier'];
        add_xp($uid, $xp, 'rest_stop');
        if ($folk) stop_friend_add($uid, (int)$folk['id'], 3);
        $fresh = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        $got = stop_rewards($fresh, $loc, STOP_JOB_WIN, 1.0, $uid . '|' . $srcId . '|' . gclock_my_date() . '|jobc_deliver');
        $lines = ['📦 You hand it over at ' . $loc['name'] . '. +' . $xp . ' XP' . ($got ? ' (' . implode(', ', $got) . ')' : '') . '.', '💛 ' . stop_say($def['done'], $src, $folk)];
        return array_merge($lines, stop_job2_settle($u, $src, $bar, $jp));
    });
    if (!$ok) return [false, $lines[0]];
    rb_fx_note(['k' => 'crate', 'r' => 'done', 'i' => '📦', 'crate' => 1]);
    return [true, stop_job_text($lines)];
}

// ---------------------------------------------------------------- rest and the inn

/** The stop type that has beds: a wayfarers' inn. The rework: of the places to mend, the one whose Build opened the inn. */
function stop_job2_lodging(array $loc): bool
{
    if (rw_on() && mend_on() && ($p = mend_place($loc))) return place_service((string)$loc['slug'], $p['code']) === 'inn' && place_open((int)(current_user()['id'] ?? 0), 'inn', $p['code']);
    return stop_type_of($loc) === 'inn';
}

/** What a night at the inn costs (setting stop_inn_petals, default 30: a few Petals). */
function stop_job2_inn_fee(): int
{
    return max(0, (int)(setting('stop_inn_petals') === '' ? 30 : setting('stop_inn_petals')));
}

/**
 * The Rest card of a job place: a nap, once a game day at this stop (it counts toward nap_max_per_day with the hovel, bench and camp naps; it gives what the
 * gnome's next nap gives). State shape for local_svc_block: svc, name, icon, svc_key (work = can nap now, worked = napped here today, wait), why_not, line.
 */
function stop_job2_rest_state(array $u, array $loc): array
{
    $uid = (int)$u['id'];
    $today = stop_job_worked_today($uid, (int)$loc['id'], 'stop_rest');
    $why = null;
    if (!gclock_on()) $why = 'Rest needs the game clock.';
    elseif ($today) $why = 'You have rested here today. Come back tomorrow!';
    elseif (gclock_nap_full($u)) $why = gclock_nap_limit_msg();
    elseif (gclock_rested($u)) $why = GCLOCK_RESTED_MSG;
    elseif (($busy = gclock_busy_minutes($uid)) > 0) $why = 'You are still busy with a long job. Sleep, and finish it in the morning.';
    $mins = setting('nap_minutes') === '' ? 120 : max(1, (int)setting('nap_minutes'));
    return ['svc' => 'rest', 'job' => '_rest', 'name' => 'Rest', 'icon' => '🛏️', 'svc_key' => $today ? 'worked' : ($why === null ? 'work' : 'wait'), 'why_not' => $why, 'done' => false,
        'line' => 'Sit a while and nap: ' . round($mins / 60, 1) . ' game hours, +' . gclock_nap_pct($u) . '% energy. Once a day here; it counts as one of your naps.', 'energy' => 0, 'stage' => 0, 'landmark' => false];
}

/** Take the nap. Free; once a game day per stop; refused over the daily nap limit, when already rested, at a long job. */
function stop_job2_rest(array $u, array $loc): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !stop_job_place($loc)) return [false, 'There’s nothing like that here.'];
    require_once __DIR__ . '/stops.php';
    $lid = (int)$loc['id'];
    [$ok, $lines] = stop_job2_tx($uid, $lid, function () use ($u, $loc, $uid, $lid): array {
        $fresh = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        $st = stop_job2_rest_state($fresh, $loc);
        if ($st['why_not'] !== null) throw new UserError($st['why_not']);
        if (!($r = game_nap($uid))) throw new UserError('Something stirred. Try again.');
        stop_job_log($u, $lid, 'stop_rest', 'nap ' . (int)($r['nap'] ?? 1));
        $lines = [gclock_nap_text($r, 'You nap a while at ' . $loc['name'])];
        // lasting marks: the nap is the stop's rest act (the "first rest act" and "first act of the day" perks: a gift, 1 more energy, coins)
        $mk = mark_ctx_act($loc, ['slug' => 'stop_rest', 'kind' => 'rest', 'name' => 'Rest', 'blurb' => 'a nap', 'energy' => 0], 0);
        if ($mk) {
            $mk['slug'] = 'stop_rest';
            [, $ml] = mark_act_charges($uid, $mk, 0);
            $coins = mark_coins_on($uid, 'first_act_of_a_kind_at_the_stop', $mk) + mark_coins_on($uid, 'first_rest_act_at_the_stop', $mk);
            $lines = array_merge($lines, array_map(fn($x) => '🏅 ' . $x, $ml), $coins > 0 ? [mark_coins_line($coins)] : []);
        }
        return $lines;
    });
    if ($ok) rb_fx_note(['k' => 'rest', 'r' => 'win', 'i' => '🛏️']);   // the act effect of a rest (💤), as the old rest service had
    return [$ok, $ok ? stop_job_text($lines) : $lines[0]];
}

/** The inn card (where the stop is an inn): a full night's sleep for a few Petals; state shape as the Rest card. */
function stop_job2_inn_state(array $u, array $loc): ?array
{
    if (!stop_job2_lodging($loc)) return null;
    $fee = stop_job2_inn_fee();
    $why = !gclock_on() ? 'Beds need the game clock.' : ((int)$u['coins'] < $fee ? 'Not enough ' . setting('currency_name') . '.' : null);
    return ['svc' => 'inn', 'job' => '_inn', 'name' => 'Sleep at the inn', 'icon' => '🛌', 'svc_key' => $why === null ? 'work' : 'wait', 'why_not' => $why, 'done' => false, 'fee' => $fee,
        'line' => 'A proper bed for the night: a new day with full energy. ' . $fee . ' ' . setting('currency_name') . '.', 'energy' => 0, 'stage' => 0, 'landmark' => false];
}

/** Sleep at this stop's inn: pays the fee, then the night (next day, 06:00, the same rest as a bed at home; a late bedtime gives less). */
function stop_job2_inn(array $u, array $loc): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !stop_job_place($loc) || !stop_job2_lodging($loc)) return [false, 'There’s no inn here.'];
    require_once __DIR__ . '/stops.php';
    $lid = (int)$loc['id'];
    [$ok, $lines] = stop_job2_tx($uid, $lid, function () use ($u, $loc, $uid, $lid): array {
        $fresh = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        $st = stop_job2_inn_state($fresh, $loc);
        if ($st['why_not'] !== null) throw new UserError($st['why_not']);
        $fee = (int)$st['fee'];
        if ($fee > 0 && q('UPDATE users SET coins = coins - ? WHERE id = ? AND coins >= ?', [$fee, $uid, $fee])->rowCount() !== 1) throw new UserError('Not enough ' . setting('currency_name') . '.');
        if (!($r = game_sleep($uid))) throw new UserError('Something stirred. Try again.');
        stop_job_log($u, $lid, 'stop_inn', 'slept');
        return [($fee > 0 ? '−' . $fee . ' ' . setting('currency_name') . '. ' : '') . gclock_sleep_text($r, 'A proper bed at ' . $loc['name'] . '. A new day: energy full.', 'in a proper bed')];
    });
    if ($ok) rb_fx_note(['k' => 'rest', 'r' => 'win', 'i' => '🛌']);
    return [$ok, $ok ? stop_job_text($lines) : $lines[0]];
}

/** The card of a thing carried here ('deliver' service state), one per Cheer job waiting at this stop. */
function stop_job2_deliver_states(array $u, array $loc): array
{
    $out = [];
    foreach (stop_job2_incoming($u, $loc) as $in) {
        if (mend_on()) { $out[] = stop_job2_mend_card((int)$u['id'], $in); continue; }
        $out[] = ['svc' => 'deliver', 'job' => '_deliver', 'name' => 'Deliver for ' . $in['folk'], 'icon' => '📦', 'svc_key' => 'work', 'why_not' => null, 'done' => false, 'src' => (int)$in['src']['id'],
            'line' => stop_say('{folk} at ' . $in['src']['name'] . ' asked you to bring this here. Hand it over.', $in['src'], ['name' => $in['folk']]), 'energy' => 0, 'stage' => 0, 'landmark' => false];
    }
    return $out;
}

/** Mending: the card of a neighbour waiting at this stop. */
function stop_job2_mend_card(int $uid, array $in): array
{
    $src = $in['src'];
    $h = mend_home($src);
    $s = mend_step(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $src, mend_place($src), 'home');
    $short = array_filter($s['needs'], fn(array $n): bool => $n[2] < $n[1]);
    $say = fn(array $rows, bool $lack): string => implode(', ', array_map(fn(array $n): string => ($lack ? $n[1] - $n[2] : $n[1]) . ' ' . mend_need_name($n[0]), $rows));
    return ['svc' => 'deliver', 'job' => '_deliver', 'name' => 'Bring ' . $h['name'] . ' home', 'icon' => '💛', 'svc_key' => $short ? 'wait' : 'work', 'why_not' => $short ? 'Still missing: ' . $say($short, true) . '.' : null, 'done' => false,
        'src' => (int)$src['id'], 'line' => $h['name'] . ' belongs at ' . $src['name'] . '.' . ($s['needs'] ? ' First they want ' . $say($s['needs'], false) . '.' : ($s['line'] !== '' ? ' ' . $s['line'] : '')), 'energy' => 0, 'stage' => 0, 'landmark' => false];
}
