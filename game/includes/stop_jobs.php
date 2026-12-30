<?php
declare(strict_types=1);
/**
 * Stop jobs (claude/plan-stop-jobs.md, claude/proposal-stop-acts.md). Behind Lasting marks (`stop_marks_open`) and `stop_jobs_on` (default 1).
 * With the switch at 0 nothing here changes the game.
 *
 * A JOB PLACE is a village or haven that is a rest stop and has a row in data/stop_menu.txt and data/stop_jobs.txt (166 stops). Market towns and
 * the hub are never job places. At a job place:
 *   - stop_pool() gives a fixed menu (stop_job_pool): the special when its time is now, the signature, the services of the stop type, adopter tier acts.
 *   - the Repairs bar moves only from the REPAIR JOB: three stages, each "bring" (materials: the crate rows of data/repair_needs.txt for gates
 *     34 / 67 / 100) then "work" (one session a game day; energy, game minutes, a stat check; a win is 2 units, a miss 1). Stage 3 done latches the bar
 *     through mark_bar_add, so the perk, the stamp and everything that reads stop_marks work as before.
 *   - no act and no Trail Sight adds Repairs points (stop_marks.php: mark_act_bars_at, mark_bar_add); the crate holds and bank do not apply.
 *   - perks whose trigger the fixed menu took away fire on the signature act or a work session instead (data/stop_perks_jobs.txt, stop_marks.php:
 *     mark_catalogue; plan section 8g).
 *   - a ruined haven has no job of its own: its landmark rebuild is the job, and finishing it latches the bar (rebuild.php: rebuild_restore).
 *
 * Store (stop_prog, per gnome and stop): `job:stage` n = stages finished (0-3), `job:brought` n = 1 when the current stage's materials are in,
 * `job:units` n = work units done in the current stage, `job:v` n = 1 once the old-world step (plan section 7) has run.
 * stop_log: a hand-over is act `job_bring`, a work session act `job_work`, both kind `job` (the once-a-game-day record of work, and the day's "job step").
 *
 * Every state change runs in a transaction that first locks the gnome's row (UPDATE users SET id = id), then reads the state again, the way
 * stop_do() does: a double submit finds the step done and pays, takes and advances nothing.
 */

require_once __DIR__ . '/stop_marks.php';
require_once __DIR__ . '/stop_jobs2.php';   // 3.0.05: the Larder and Cheer jobs, the nap and the inn

/** Region tier => [work sessions per stage, game minutes per session, energy per session] (plan section 4). */
const STOP_JOB_TIERS = [1 => [1, 60, 1], 2 => [2, 60, 1], 3 => [2, 90, 2], 4 => [3, 90, 2], 5 => [3, 120, 2]];
/** The Repairs bar when a stage starts, and the crate gate each stage's bring uses. */
const STOP_JOB_BASE = [0, 34, 67];
const STOP_JOB_GATES = [34, 67, 100];
const STOP_JOB_ACT_KINDS = ['check', 'pick', 'power', 'contest'];
const STOP_JOB_SERVICE_KINDS = ['rest', 'buy', 'snack', 'swap', 'seedswap'];
const STOP_JOB_WIN = 'c=10:3,xp=5:1';
const STOP_JOB_MISS = 'xp=2';
const STOP_JOB_WORKED_MSG = 'You’ve worked on this today. Come back tomorrow!';
const STOP_JOB_BRING_FIRST_MSG = 'Hand over the materials first.';

/** Lasting marks on and stop_jobs_on 1. */
function stop_jobs_on(): bool
{
    return stop_marks_on() && setting('stop_jobs_on') === '1';
}

// ---------------------------------------------------------------- data

/** @return array<string,array{sig:string,special:string}> data/stop_menu.txt by location slug (special '' = none). */
function stop_menu(): array
{
    static $m = null;
    if ($m === null) {
        require_once __DIR__ . '/stops.php';
        $m = [];
        foreach (stops_file_rows('stop_menu.txt') as $r) {
            if (count($r) < 3 || $r[0] === '' || $r[1] === '' || $r[1] === '-') continue;
            $m[$r[0]] = ['sig' => $r[1], 'special' => $r[2] === '-' ? '' : $r[2]];
        }
    }
    return $m;
}

/** "task title ~ stat:label ; stat:label" => [title, [[stat, label], ...]], or null when it is not a stage (no title, under 2 or over 3 approaches, an unknown stat). */
function stop_job_stage_parse(string $s): ?array
{
    [$title, $aps] = array_pad(array_map('trim', explode('~', $s, 2)), 2, '');
    $out = [];
    foreach (array_filter(array_map('trim', explode(';', $aps)), 'strlen') as $ap) {
        [$stat, $label] = array_pad(array_map('trim', explode(':', $ap, 2)), 2, '');
        if (!isset(GNOME_STATS[$stat]) || $label === '') return null;
        $out[] = [$stat, $label];
    }
    return $title !== '' && count($out) >= 2 && count($out) <= 3 ? [$title, $out] : null;
}

/** @return array<string,array> data/stop_jobs.txt by location slug: ['thing' =>, 'stages' => [[title, [[stat, label], ...]] x 3], 'done' =>]. Bad rows are skipped. */
function stop_jobs_data(): array
{
    static $d = null;
    if ($d === null) {
        require_once __DIR__ . '/stops.php';
        require_once __DIR__ . '/gnome.php';
        $d = [];
        foreach (stops_file_rows('stop_jobs.txt') as $r) {
            if (count($r) < 6 || $r[0] === '' || $r[1] === '') continue;
            $stages = [];
            foreach ([2, 3, 4] as $i) if ($st = stop_job_stage_parse($r[$i])) $stages[] = $st;
            if (count($stages) !== 3) continue;
            $d[$r[0]] = ['thing' => $r[1], 'stages' => $stages, 'done' => $r[5]];
        }
    }
    return $d;
}

/** @return array<string,true> the slugs of data/stop_acts_sig.txt: acts offered only where a menu row names them, never in the old pool. */
function stop_sig_slugs(): array
{
    static $s = null;
    if ($s === null) {
        require_once __DIR__ . '/stops.php';
        $s = [];
        foreach (stops_file_rows('stop_acts_sig.txt') as $r) if (count($r) >= 12 && $r[0] !== '') $s[$r[0]] = true;
    }
    return $s;
}

/** A job place (plan section 1): jobs on, a village or haven that is a rest stop, with a menu row and a job row. Never a market town or the hub. */
function stop_job_place(array $loc): bool
{
    if (!stop_jobs_on() || !in_array((string)($loc['kind'] ?? ''), ['village', 'haven'], true) || (int)($loc['id'] ?? 0) < 1) return false;
    $slug = (string)($loc['slug'] ?? '');
    if ($slug === '' || !isset(stop_menu()[$slug]) || !isset(stop_jobs_data()[$slug])) return false;
    require_once __DIR__ . '/stops.php';
    return stop_is_place($loc);
}

/** The bar a Repairs feed goes to at a job place when the act or Sight names no other: the stop type's lean, or Cheer when that is Repairs. */
function stop_job_lean(array $loc): string
{
    require_once __DIR__ . '/stops.php';
    $lean = MARK_TYPE_LEAN[stop_type_of($loc)] ?? 'cheer';
    return $lean !== 'repairs' ? $lean : 'cheer';
}

/** The bar a one-bar feed (a Trail Sight) really goes to at this stop: Repairs is turned to the lean at a job place; anything else is kept. */
function stop_job_bar_for(array $loc, string $bar): string
{
    return $bar === 'repairs' && stop_job_place($loc) ? stop_job_lean($loc) : $bar;
}

// ---------------------------------------------------------------- the pool (plan section 3)

/**
 * The fixed menu of a job place, in the shape of stop_pool(): offer = the village-quest act (when one is asked), the special when its time is now,
 * the signature, the services, the unlocked adopter tier acts whose time is now; later = the special at another time, tier acts at another time.
 * Each row carries 'job_slot' => special | signature | service | tier.
 */
function stop_job_pool(array $loc, array $now, int $uid = 0): array
{
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/stop_adopt.php';
    $type = stop_type_of($loc);
    $region = stop_region_code($loc);
    $menu = stop_menu()[(string)$loc['slug']];
    $acts = stop_acts();
    $sigSlugs = stop_sig_slugs();
    $later = [];
    $offer = [];
    $sp = $menu['special'] !== '' ? ($acts[$menu['special']] ?? null) : null;
    if ($sp) {   // the special stays, a rare extra when its time comes
        if (stop_cond_ok((string)$sp['cond'], $now)) $offer[] = $sp + ['now' => true, 'job_slot' => 'special'];
        else array_unshift($later, $sp + ['job_slot' => 'special']);
    }
    // 3.0.05: no signature act, no services, no adopter tier acts any more: the three jobs (stop_jobs2.php) are what there is to do; the signature act's text is the Cheer job's story
    if ($game = mend_game_now()) $offer[] = $game;   // mend_do() is playing it for a Bring home
    if ($uid > 0 && setting('maplewold_side_quests_open') === '1') {   // the act a village quest step asks for, as in the old pool
        require_once __DIR__ . '/village_quests.php';
        if (($vqa = village_quest_pool_act($uid, $loc)) && !in_array($vqa['slug'], array_column($offer, 'slug'), true)) array_unshift($offer, $vqa);
    }
    foreach (stop_job_journey_acts($uid) as $jslug) {   // an act a step of Wren's Journey asks for by name stays on offer where the old pool had it (its stop types, its region), or the step could never be done
        $ja = $acts[$jslug] ?? null;
        if (!$ja || (int)$ja['tier'] > 0 || isset($sigSlugs[$jslug]) || in_array($jslug, array_column($offer, 'slug'), true) || in_array($jslug, array_column($later, 'slug'), true)) continue;
        $ts = array_map('trim', explode(',', (string)$ja['types']));
        if (!in_array($type, $ts, true)) continue;
        $rg = array_filter(array_map('trim', explode(',', (string)($ja['region'] ?? ''))));
        if ($rg && !in_array($region, $rg, true)) continue;
        if (stop_cond_parse((string)$ja['cond']) === [] || stop_cond_ok((string)$ja['cond'], $now)) $offer[] = $ja + ['job_slot' => 'journey'];
        else $later[] = $ja + ['job_slot' => 'journey'];
    }
    return ['offer' => $offer, 'later' => $later, 'tiers' => [], 'happening' => stop_happenings()[(string)($now['hp'] ?? '')] ?? null];
}

/**
 * The stop acts that open steps of the gnome's Journey (journey_v2.php: a step or its alt of kind `act`, spec = the act's slug) ask for by name.
 * The fixed menu would leave such an act on no stop at all, so stop_job_pool() keeps it on offer while the step is open. [] with the Journey off.
 */
function stop_job_journey_acts(int $uid): array
{
    if ($uid < 1 || setting('journey_v2_open') !== '1') return [];
    require_once __DIR__ . '/journey_v2.php';
    if (!journey_v2_on()) return [];
    $out = [];
    foreach (journey_v2_open_tasks($uid, ['act']) as $t) {
        if ((string)$t['kind'] === 'act' && (string)$t['spec'] !== '') $out[(string)$t['spec']] = true;
        $alt = journey_v2_alt($t);
        if ($alt && $alt[0] === 'act' && $alt[1] !== '') $out[$alt[1]] = true;
    }
    return array_keys($out);
}

/**
 * The two services stop jobs added to data/stop_acts.txt so that every stop type has one (plan section 3: rope_yard at workshops, chowder_pot at
 * jetties). A new world reads the file at install; a world that already holds its stop_acts rows gets the two here (bootstrap.php, once, marker
 * stop_jobs_serv_v). Adds what is missing, never changes a row. Returns the rows added.
 */
function stop_job_services_import(): int
{
    require_once __DIR__ . '/stops.php';
    $n = 0;
    foreach (stops_file_rows('stop_acts.txt') as $r) {
        if (count($r) < 12 || !in_array($r[0], ['rope_yard', 'chowder_pot'], true) || q_val('SELECT 1 FROM stop_acts WHERE slug = ?', [$r[0]])) continue;
        try {
            db_insert('stop_acts', ['slug' => $r[0], 'name' => $r[1], 'icon' => $r[2], 'types' => $r[3], 'cond' => $r[4], 'tier' => (int)$r[5], 'kind' => $r[6], 'energy' => (int)$r[7],
                'spec' => $r[8], 'win' => $r[9], 'lose' => $r[10], 'blurb' => $r[11], 'line_win' => $r[12] ?? '', 'line_lose' => $r[13] ?? '']);
            $n++;
        } catch (PDOException $e) { /* made by another request */ }
    }
    stop_acts(true);
    return $n;
}

// ---------------------------------------------------------------- the store

/** ['stage' => 0-3, 'brought' => 0/1, 'units' => n, 'v' => 0/1] as stored (no row = 0). One query. */
function stop_job_raw(int $uid, int $lid): array
{
    $out = ['stage' => 0, 'brought' => 0, 'units' => 0, 'v' => 0];
    foreach (q("SELECT k, n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k IN ('job:stage', 'job:brought', 'job:units', 'job:v')", [$uid, $lid])->fetchAll() as $r) {
        $out[substr((string)$r['k'], 4)] = (int)$r['n'];
    }
    $out['stage'] = max(0, min(3, $out['stage']));
    $out['units'] = max(0, $out['units']);
    return $out;
}

function stop_job_put(int $uid, int $lid, string $k, int $n): void
{
    stop_prog_set($uid, $lid, 'job:' . $k, $n);
}

/** The gnome's lock: one of its job steps (and stop acts) at a time. Call first inside the transaction, before any read. */
function stop_job_lock(int $uid): void
{
    q('UPDATE users SET id = id WHERE id = ?', [$uid]);
}

/** The ruined haven landmark of a stop (its rebuild is the job, plan section 6), or null. */
function stop_job_ruin(array $loc): ?array
{
    static $c = [];
    if (($loc['kind'] ?? '') !== 'haven' || mend_stop($loc)) return null;   // a haven that is mended in steps is never a ruin of its own
    $lid = (int)$loc['id'];
    if (!array_key_exists($lid, $c)) {
        $lm = q_one("SELECT * FROM landmarks WHERE location_id = ? AND kind = 'haven' ORDER BY id LIMIT 1", [$lid]);
        $c[$lid] = $lm && !empty($lm['ruined']) ? $lm : null;
    }
    return $c[$lid];
}

/**
 * The job numbers of a stop for a gnome: ['tier', 'sessions', 'minutes', 'energy', 'units_need', 'plan' (repair_plan), 'needs' => [stage => [[token, qty], ...]]].
 * The tier is the crate tier (REPAIR_REGION_TIER; the home village is tier 1). A stage with no crate row needs nothing.
 */
function stop_job_plan(int $uid, array $loc): array
{
    require_once __DIR__ . '/repair_needs.php';
    $plan = repair_plan($uid, $loc);
    $tier = max(1, min(5, (int)$plan['tier']));
    [$sessions, $minutes, $energy] = STOP_JOB_TIERS[$tier];
    $needs = [];
    foreach (STOP_JOB_GATES as $s => $g) $needs[$s] = $plan['gates'][$g] ?? [];
    return ['tier' => $tier, 'sessions' => $sessions, 'minutes' => $minutes, 'energy' => $energy, 'units_need' => $sessions * 2, 'plan' => $plan, 'needs' => $needs];
}

/** The Repairs bar the job stands for: base of the stage + the share of its units, under the next gate; 100 when all three stages are done. */
function stop_job_bar(int $stage, int $units, int $unitsNeed): int
{
    if ($stage >= 3) return 100;
    return min(STOP_JOB_GATES[$stage] - 1, STOP_JOB_BASE[$stage] + intdiv(33 * max(0, min($units, $unitsNeed)), max(1, $unitsNeed)));
}

/** Free crates left for this gnome (Wren pays a tier-1-row bring, setting repair_free_gates). */
function stop_job_free_left(int $uid): int
{
    require_once __DIR__ . '/repair_needs.php';
    return max(0, max(0, min(20, (int)setting('repair_free_gates'))) - repair_free_used($uid));
}

/** Take one free crate (compare-and-set on gatefree). True when this call took it. */
function stop_job_free_take(int $uid): bool
{
    $lim = max(0, min(20, (int)setting('repair_free_gates')));
    $used = repair_free_used($uid);
    if ($used >= $lim) return false;
    return q('UPDATE stop_prog SET n = n + 1, updated_at = ? WHERE user_id = ? AND location_id = 0 AND k = ? AND n = ? AND n < ?', [now(), $uid, 'gatefree', $used, $lim])->rowCount() === 1;
}

// ---------------------------------------------------------------- the Repairs bar

/**
 * Move the Repairs bar of a job place to $to (never down; $latch = stage 3 done: the bar latches through mark_bar_add, the path a full bar takes).
 * Then everything a Repairs change sets off today (mark_repairs_done: the picture's line, the town's lift, Wren's letters, Rebuild milestones).
 * Inside the caller's transaction. Returns the lines.
 */
function stop_job_bar_move(array $u, array $loc, int $to, bool $latch): array
{
    $uid = (int)$u['id'];
    $lid = (int)$loc['id'];
    $lines = [];
    if (isset(mark_latched($uid, $lid, true)['repairs'])) return $lines;
    $watch = mark_repairs_watch($uid, $loc);
    $cur = mark_bar_get($uid, $lid, 'repairs');
    if ($latch) {
        mark_job_feed(true);
        try { [, $perk] = mark_bar_add($uid, $loc, 'repairs', 100); } finally { mark_job_feed(false); }
        if ($perk) {
            $lines[] = '🌟 ' . STOP_METERS['repairs'][1] . ' is ' . strtolower(MARK_BARS['repairs']) . ' at ' . $loc['name'] . ', for good. ' . trim($perk['icon'] . ' ' . $perk['name'] . ($perk['effect'] !== '' ? ': ' . $perk['effect'] : '')) . '.';
            rb_fx_note(['latch' => 'repairs']);
        }
    } elseif ($to > $cur) {
        stop_prog_set($uid, $lid, 'meter:repairs', min(99, $to), ['d' => gclock_my_date(), 'mk' => 1, 'job' => 1]);   // job: the work done stays done, mark_decay does not lower it (mark_bar_get)
    } else {
        return $lines;
    }
    return array_merge($lines, mark_repairs_done($u, $loc, $watch));
}

// ---------------------------------------------------------------- old worlds (plan section 7)

/**
 * The first read of a job for a gnome who was here before: stage, brought and units from the Repairs bar, the gates paid and the crate bank.
 * Nothing is taken: the bar, Larder, Cheer, perks and latches stay. Inside a transaction, the lock held. Writes job:v = 1 last.
 */
function stop_job_convert(int $uid, array $loc, array $jp): void
{
    $lid = (int)$loc['id'];
    $need = $jp['units_need'];
    if (isset(mark_latched($uid, $lid, true)['repairs'])) {
        $stage = 3; $brought = 0; $units = 0;
    } else {
        $bar = mark_bar_get($uid, $lid, 'repairs');
        $paidRow = repair_prog_n($uid, $lid, 'gate:repairs');   // null when the stop never had gates, or its gates were never read
        $paid = (int)$paidRow;
        if ($paidRow === null && $bar >= 90 && ($loc['kind'] ?? '') === 'village' && repair_gates_on()) $paid = 100;   // the old first read of a village at 90 or more: "Wren left the last crate" (repair_gate_paid); the job keeps that gift
        $byGate = $paid >= 67 ? 2 : ($paid >= 34 ? 1 : 0);
        $byBar = $bar < 34 ? 0 : ($bar < 67 ? 1 : 2);   // a gate the tier does not have, or gates that were off: the bar says where the work stands
        $stage = max($byGate, $byBar);
        $brought = $paid >= STOP_JOB_GATES[$stage] ? 1 : 0;   // this stage's crate was handed in already
        $bank = repair_bank($uid, $lid);
        $units = (int)round(max(0, $bar - STOP_JOB_BASE[$stage]) / 33 * $need) + (int)round($bank / 33 * $need);
        $units = max(0, min($need, $units));
        if ($bar > 0) stop_prog_set($uid, $lid, 'meter:repairs', $bar, ['d' => gclock_my_date(), 'mk' => 1, 'job' => 1]);   // the job's bar from here on: it does not decay (mark_bar_get)
    }
    stop_job_put($uid, $lid, 'stage', $stage);
    stop_job_put($uid, $lid, 'brought', $brought);
    stop_job_put($uid, $lid, 'units', $units);
    stop_job_put($uid, $lid, 'v', 1);
}

// ---------------------------------------------------------------- settle: what follows from the stored state

/** Is there anything stop_job_settle would write? Read only. */
function stop_job_unsettled(int $uid, array $loc, array $raw, array $jp, bool $latched): bool
{
    if (!$raw['v']) return true;
    if ($latched) return $raw['stage'] < 3;
    if ($raw['stage'] >= 3) return true;   // finished but not latched: mend it
    if ($raw['brought']) return $raw['units'] >= $jp['units_need'];
    $needs = $jp['needs'][$raw['stage']];
    return !$needs || ($jp['plan']['t1'] && stop_job_free_left($uid) > 0);
}

/**
 * Bring the stored job to rest, inside a transaction with the lock held: the old-world step, a bring that needs nothing (or that Wren pays),
 * a stage whose materials and units are both in, the latch after stage 3. Returns the lines of what happened.
 */
function stop_job_settle(array $u, array $loc, array $jp): array
{
    $uid = (int)$u['id'];
    $lid = (int)$loc['id'];
    $lines = [];
    $job = stop_jobs_data()[(string)$loc['slug']];
    if (!stop_job_raw($uid, $lid)['v']) stop_job_convert($uid, $loc, $jp);
    for ($i = 0; $i < 8; $i++) {
        $raw = stop_job_raw($uid, $lid);
        $latched = isset(mark_latched($uid, $lid, true)['repairs']);
        if ($latched) {
            if ($raw['stage'] < 3) { stop_job_put($uid, $lid, 'stage', 3); stop_job_put($uid, $lid, 'brought', 0); stop_job_put($uid, $lid, 'units', 0); }
            break;
        }
        if ($raw['stage'] >= 3) { $lines = array_merge($lines, stop_job_bar_move($u, $loc, 100, true)); break; }
        if (!$raw['brought']) {
            $needs = $jp['needs'][$raw['stage']];
            if (!$needs) { stop_job_put($uid, $lid, 'brought', 1); continue; }
            if ($jp['plan']['t1'] && stop_job_free_take($uid)) {
                stop_job_put($uid, $lid, 'brought', 1);
                $lines[] = 'Wren left the materials for ' . $job['thing'] . ' at ' . $loc['name'] . '. Next time, bring your own.';
                continue;
            }
            break;
        }
        if ($raw['units'] < $jp['units_need']) break;
        // the stage is done
        $stage = $raw['stage'] + 1;
        stop_job_put($uid, $lid, 'stage', $stage);
        stop_job_put($uid, $lid, 'brought', 0);
        stop_job_put($uid, $lid, 'units', 0);
        if ($stage >= 3) {
            $lines[] = '🔨 ' . stop_say($job['done'], $loc, null);
            $lines = array_merge($lines, stop_job_bar_move($u, $loc, 100, true));
            break;
        }
        $lines[] = '🔨 Stage ' . $stage . ' of 3 is done on ' . $job['thing'] . '.';
        $lines = array_merge($lines, stop_job_bar_move($u, $loc, STOP_JOB_BASE[$stage], false));
    }
    return $lines;
}

/**
 * The job as it stands, after the lazy steps: ['landmark' => bool, 'done' => bool, 'stage', 'brought', 'units', 'notes' => lines of what a lazy step did].
 * A ruined haven: landmark true; its bar latches here when the gnome has finished the rebuild.
 */
function stop_job_sync(array $u, array $loc, ?array $jp = null): array
{
    $uid = (int)$u['id'];
    $lid = (int)$loc['id'];
    $notes = [];
    if ($lm = stop_job_ruin($loc)) {
        require_once __DIR__ . '/rebuild.php';
        $latched = isset(mark_latched($uid, $lid)['repairs']);
        if (!$latched && landmark_rebuilt_by($lm, $uid)) {
            $notes = db_tx(function () use ($u, $loc, $uid, $lid): array {
                stop_job_lock($uid);
                return isset(mark_latched($uid, $lid, true)['repairs']) ? [] : stop_job_bar_move($u, $loc, 100, true);
            });
            $latched = isset(mark_latched($uid, $lid, true)['repairs']);
        }
        return ['landmark' => true, 'done' => $latched, 'stage' => $latched ? 3 : 0, 'brought' => 0, 'units' => 0, 'notes' => $notes];
    }
    $jp ??= stop_job_plan($uid, $loc);
    $raw = stop_job_raw($uid, $lid);
    $latched = isset(mark_latched($uid, $lid)['repairs']);
    if (stop_job_unsettled($uid, $loc, $raw, $jp, $latched)) {
        $notes = db_tx(function () use ($u, $loc, $jp, $uid): array {
            stop_job_lock($uid);
            return stop_job_settle($u, $loc, $jp);
        });
        $raw = stop_job_raw($uid, $lid);
        $latched = isset(mark_latched($uid, $lid, true)['repairs']);
    }
    $done = $latched || $raw['stage'] >= 3;
    return ['landmark' => false, 'done' => $done, 'stage' => $done ? 3 : $raw['stage'], 'brought' => $done ? 0 : $raw['brought'], 'units' => $done ? 0 : $raw['units'], 'notes' => $notes];
}

// ---------------------------------------------------------------- the day's job step and the round bonus (plan section 5)

/** Did this gnome do a job step (a hand-over or a work session) at this stop this game day? */
function stop_job_step_today(int $uid, int $lid): bool
{
    return (bool)q_val("SELECT 1 FROM stop_log WHERE user_id = ? AND location_id = ? AND day = ? AND kind = 'job' AND act NOT IN ('stop_rest', 'stop_inn') LIMIT 1", [$uid, $lid, gclock_my_date()]);
}

function stop_job_worked_today(int $uid, int $lid, string $act = 'job_work'): bool
{
    return (bool)q_val("SELECT 1 FROM stop_log WHERE user_id = ? AND location_id = ? AND day = ? AND act = ? LIMIT 1", [$uid, $lid, gclock_my_date(), $act]);
}

/**
 * The job half of the day's round at a job place (mark_points asks): a job step was done today, or there is no step to do here
 * (the job is finished, or the stop is a ruined haven whose rebuild is the job).
 */
function stop_job_round_ready(int $uid, array $loc): bool
{
    $lid = (int)$loc['id'];
    if (isset(mark_latched($uid, $lid)['repairs']) || stop_job_ruin($loc)) return true;
    return stop_job_step_today($uid, $lid);
}

/**
 * Lasting marks (says_it_back_twice, the_baboon_has_your_towel; trig lost_signature_replay): a missed work session of any job at the perk's own stop
 * can be worked again today. Takes the charge, frees today's log row of the act, and returns the line ('' when nothing happens). Inside the session's transaction.
 */
function stop_job_miss_replay(int $uid, int $lid, ?array $mkAct, string $act, bool $ok): string
{
    if ($ok || !$mkAct) return '';
    $mkAct['slot'] = array_values(array_unique(array_merge((array)($mkAct['slot'] ?? []), ['signature'])));
    if (!mark_signature_replay($uid, $mkAct)) return '';
    q('DELETE FROM stop_log WHERE user_id = ? AND location_id = ? AND act = ? AND day = ?', [$uid, $lid, $act, gclock_my_date()]);
    return '🔁 You can work again today (a lasting mark).';
}

/** Log a job step (stop_log keeps UNIQUE (user, stop, visit_key, act): a later one in the same visit is "<visit>#2", as stop_do does). */
function stop_job_log(array $u, int $lid, string $act, string $note): void
{
    $uid = (int)$u['id'];
    $visit = stop_visit_key($u);
    $again = (int)q_val('SELECT COUNT(*) FROM stop_log WHERE user_id = ? AND location_id = ? AND act = ? AND (visit_key = ? OR visit_key LIKE ?)', [$uid, $lid, $act, $visit, $visit . '#%']);
    db_insert('stop_log', ['user_id' => $uid, 'location_id' => $lid, 'visit_key' => $again ? substr($visit, 0, 19) . '#' . ($again + 1) : $visit,
        'day' => gclock_my_date(), 'act' => $act, 'kind' => 'job', 'note' => substr($note, 0, 190), 'at' => now()]);
}

/**
 * The round bonus when the job step is the last of the three: call before the step is logged. Larder and Cheer were both fed by acts today and
 * this is the day's first job step: +mark_round to the lower of Larder and Cheer that is not full. Returns the line ('' for none).
 */
function stop_job_round_bonus(int $uid, array $loc): string
{
    $lid = (int)$loc['id'];
    $add = max(0, (int)setting('mark_round'));
    if ($add < 1 || stop_job_step_today($uid, $lid)) return '';
    $type = stop_type_of($loc);
    $acts = stop_acts();
    $fed = [];
    foreach (q("SELECT act FROM stop_log WHERE user_id = ? AND location_id = ? AND day = ? AND kind <> 'job'", [$uid, $lid, gclock_my_date()])->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        [$f, $s] = mark_act_bars_at($acts[(string)$slug] ?? ['slug' => (string)$slug], $loc, $type);
        $fed[$f] = true;
        if ($s !== '') $fed[$s] = true;
    }
    if (!isset($fed['larder'], $fed['cheer'])) return '';
    $low = mark_job_round_bar($uid, $lid, []);
    if ($low === '') return '';
    mark_bar_add($uid, $loc, $low, $add);
    return STOP_METERS[$low][0] . ' ' . STOP_METERS[$low][1] . ' +' . $add . ' (a full round today)';
}

// ---------------------------------------------------------------- the state (plan section 4)

/** The chance of a job approach in percent (stop_check's rule). */
function stop_job_pct(array $u, string $stat, int $dc): int
{
    return max(5, min(95, (21 - ($dc - eff_mod($u, $stat))) * 5));
}

/**
 * The repair job of a job place for a gnome, or null (not a job place, no gnome). Runs the lazy steps (old world, a free or empty bring).
 * Keys: thing, stage (finished stages), done, landmark, brought, needs [['label', 'have', 'need', 'token', 'text']], can_bring, units, units_need,
 * sessions_left, minutes, energy, task, approaches [['stat', 'label', 'pct']], worked_today, why_not, done_line; and tier, bar, take (what a
 * hand-over would take, as text), notes (lines of a lazy step that just ran).
 */
function stop_job_state(array $u, array $loc): ?array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !stop_job_place($loc)) return null;
    if (mend_on()) return stop_job_mend_state($u, $loc, 'repairs');
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/gnome.php';
    $lid = (int)$loc['id'];
    $job = stop_jobs_data()[(string)$loc['slug']];
    $jp = stop_job_plan($uid, $loc);
    $s = stop_job_sync($u, $loc, $jp);
    $out = ['job' => 'repairs', 'name' => 'Repair job', 'icon' => '🔨', 'thing' => $job['thing'], 'stage' => $s['stage'], 'done' => $s['done'], 'landmark' => $s['landmark'], 'brought' => (bool)$s['brought'], 'needs' => [], 'can_bring' => false,
        'units' => $s['units'], 'units_need' => $jp['units_need'], 'sessions_left' => 0, 'minutes' => $jp['minutes'], 'energy' => $jp['energy'], 'task' => '', 'approaches' => [],
        'worked_today' => false, 'why_not' => null, 'done_line' => stop_say($job['done'], $loc, null),
        'tier' => $jp['tier'], 'bar' => $s['done'] ? 100 : mark_bar_get($uid, $lid, 'repairs'), 'take' => '', 'notes' => $s['notes']];
    if ($s['landmark']) {
        $out['why_not'] = $s['done'] ? 'This job is finished.' : 'The rebuild is the job here.';
        return $out;
    }
    if ($s['done']) {
        $out['why_not'] = 'This job is finished.';
        return $out;
    }
    [$title, $aps] = $job['stages'][$s['stage']];
    $out['task'] = $title;
    $dc = 10 + $jp['tier'];
    foreach ($aps as [$stat, $label]) $out['approaches'][] = ['stat' => $stat, 'label' => stop_say($label, $loc, null), 'pct' => stop_job_pct($u, $stat, $dc)];
    $out['sessions_left'] = (int)ceil(max(0, $jp['units_need'] - $s['units']) / 2);
    $out['worked_today'] = stop_job_worked_today($uid, $lid);
    if (!$s['brought']) {
        $code = (string)$jp['plan']['code'];
        $needs = $jp['needs'][$s['stage']];
        $pick = repair_crate_pick($uid, $needs, $code);
        $locals = repair_locals($code);
        foreach ($pick['rows'] as [$t, $q, $have]) {
            $text = repair_token_text($t, $q, $code);
            $out['needs'][] = ['label' => in_array($t, ['a', 'b'], true) ? repair_item_name($locals[$t]) : trim((string)preg_replace('/^\d+\s/', '', $text)), 'have' => (int)$have, 'need' => (int)$q, 'token' => $t, 'text' => $text];
        }
        $out['can_bring'] = $needs && !$pick['short'];
        $out['take'] = repair_take_text($pick['take']);
        $out['why_not'] = STOP_JOB_BRING_FIRST_MSG;
        return $out;
    }
    $out['why_not'] = stop_job_work_refusal($u, $loc, $jp, $out['worked_today']);
    return $out;
}

/** Why a work session cannot start now (brought, not done), or null: once a game day, a long job carried over, closing time, energy. */
function stop_job_work_refusal(array $u, array $loc, array $jp, bool $workedToday): ?string
{
    $uid = (int)$u['id'];
    if ($workedToday) return STOP_JOB_WORKED_MSG;
    if (($busy = gclock_busy_minutes($uid)) > 0) return 'You are still busy with a long job. Sleep, and finish it in the morning (' . round($busy / 60, 1) . ' h left).';
    if ($why = gclock_closed_reason($u, $loc, $jp['minutes'])) return $why;
    $cost = gclock_on() ? game_energy_cost($u, $jp['energy']) : $jp['energy'];
    if ((int)($u['energy'] ?? 0) < $cost) return 'You need ' . $cost . ' energy for that.';
    return null;
}

/** The mender: the stop's first active villager (the one a crate hand-in befriends), or null. */
function stop_job_mender(int $lid): ?array
{
    return q_one('SELECT * FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY slot LIMIT 1', [$lid]) ?: null;
}

/** "a. b. c." from result lines. */
function stop_job_text(array $lines): string
{
    return implode(' ', array_map(fn($l) => preg_match('/[.!?)”]$/u', $l) ? $l : $l . '.', array_values(array_filter($lines, fn($l) => is_string($l) && $l !== ''))));
}

// ---------------------------------------------------------------- bring

/**
 * Hand over the materials of the current stage: all or nothing, 0 energy, 0 minutes, any hour. +XP 10 x tier, +2 friendship with the mender.
 * Returns [ok, message] the way stop_do() does (a refusal is [false, why]).
 */
function stop_job_bring(array $u, array $loc): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !stop_job_place($loc)) return [false, 'There’s nothing like that here.'];
    if (mend_on()) return stop_job_mend_do($u, $loc, 'bring', 2);
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/stop_folk.php';
    require_once __DIR__ . '/gnome.php';
    $lid = (int)$loc['id'];
    if (stop_job_ruin($loc)) return [false, 'The rebuild is the job here.'];
    $jp = stop_job_plan($uid, $loc);
    $job = stop_jobs_data()[(string)$loc['slug']];
    $lines = [];
    db()->beginTransaction();
    try {
        stop_job_lock($uid);
        $lines = stop_job_settle($u, $loc, $jp);   // under the lock: the state as it really is now
        $raw = stop_job_raw($uid, $lid);
        if ($raw['stage'] >= 3 || isset(mark_latched($uid, $lid, true)['repairs'])) throw new UserError('This job is finished.');
        if ($raw['brought']) throw new UserError('Already handed over.');
        $code = (string)$jp['plan']['code'];
        $pick = repair_crate_pick($uid, $jp['needs'][$raw['stage']], $code);
        if ($pick['short']) throw new UserError('You still need ' . implode(', ', array_map(fn($s) => repair_token_text($s[0], $s[1], $code), $pick['short'])) . '.');
        foreach ($pick['take'] as $id => [$name, $n]) {
            if (!give_item($uid, (int)$id, -$n)) throw new UserError('You still need ' . $n . ' ' . $name . '.');
        }
        $bonus = stop_job_round_bonus($uid, $loc);
        stop_job_log($u, $lid, 'job_bring', 'stage ' . ($raw['stage'] + 1));
        stop_job_put($uid, $lid, 'brought', 1);
        $xp = 10 * $jp['tier'];
        add_xp($uid, $xp, 'rest_stop');
        if ($mender = stop_job_mender($lid)) stop_friend_add($uid, (int)$mender['id'], 2);
        $lines[] = '📦 You hand over the materials for ' . $job['thing'] . ': ' . repair_take_text($pick['take']) . '. +' . $xp . ' XP.';
        if ($bonus !== '') $lines[] = $bonus;
        $lines = array_merge($lines, stop_job_settle($u, $loc, $jp));   // kept old-world work can finish the stage at once
        db()->commit();
    } catch (UserError $e) {
        if (db()->inTransaction()) db()->rollBack();
        mark_latched($uid, $lid, true);
        return [false, $e->getMessage()];
    } catch (PDOException $e) {
        if (db()->inTransaction()) db()->rollBack();
        mark_latched($uid, $lid, true);
        return [false, 'Something got in a muddle there. Try again.'];
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    rb_fx_note(['k' => 'crate', 'r' => 'done', 'i' => '📦', 'crate' => 1]);
    return [true, stop_job_text($lines)];
}

/**
 * The mechanics every work session shares (the repair job's and the Larder and Cheer jobs'): inside the caller's transaction with the gnome's row locked.
 * Checks why-not (once a game day for this $act, a long job carried over, closing time, energy), takes the approach $opt of $aps, charges energy and
 * the session's game minutes, rolls stop_check at 10 + tier, logs the step as $act (kind job), pays the win or miss reward, and on a win befriends
 * the villager $folkId (+1). Throws UserError on a refusal. Returns [ok, reward lines, stat, label, round bonus line].
 */
function stop_job_session(array $u, array $loc, array $jp, array $aps, int $opt, string $act, ?array $mkAct, int $folkId, string $folkName): array
{
    $uid = (int)$u['id'];
    $lid = (int)$loc['id'];
    $fresh = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if ($why = stop_job_work_refusal($fresh, $loc, $jp, stop_job_worked_today($uid, $lid, $act))) throw new UserError($why);
    if (!isset($aps[$opt])) throw new UserError('Pick how to go about it.');
    [$stat, $label] = $aps[$opt];
    $bonus = stop_job_round_bonus($uid, $loc);
    if (!spend_energy($uid, $jp['energy'])) throw new UserError('You need ' . (gclock_on() ? game_energy_cost($fresh, $jp['energy']) : $jp['energy']) . ' energy for that.');
    if (gclock_on()) {
        gclock_ledger_snap($uid);
        if (game_spend($uid, $jp['minutes']) === null) throw new UserError('Something got in a muddle there. Try again.');
    }
    $fresh = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    [$ok] = stop_check($fresh, $stat, 10 + $jp['tier']);
    if (!$ok && $mkAct && mark_roll(mark_fx($uid, 'check', $mkAct))) $ok = true;   // F16 lasting marks: a kinder check
    if (defined('GV_TEST_JOB_ROLL') && isset($GLOBALS['gv_test_job_roll'])) $ok = (bool)$GLOBALS['gv_test_job_roll'];   // tests define it (like GV_TEST_NO_CALENDAR) to count on a win or a miss; the game never does
    stop_job_log($u, $lid, $act, $stat . ($ok ? ' ok' : ' miss'));
    $got = stop_rewards($fresh, $loc, $ok ? STOP_JOB_WIN : STOP_JOB_MISS, 1.0, $uid . '|' . $lid . '|' . gclock_my_date() . '|' . $act);
    if ($ok && $folkId > 0) { stop_friend_add($uid, $folkId, 1); $got[] = '💛 ' . $folkName . ' likes you a little more'; }
    return [$ok, $got, $stat, $label, $bonus];
}

// ---------------------------------------------------------------- work

/**
 * One work session on the current stage: after the bring, once a game day per stop, inside opening hours, for the tier's energy and game minutes.
 * $opt = the approach (index into the stage's approaches); stop_check at difficulty 10 + tier; a win is 2 units, a miss 1.
 * Returns [ok, message] the way stop_do() does (a refusal is [false, why]).
 */
function stop_job_work(array $u, array $loc, int $opt): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !stop_job_place($loc)) return [false, 'There’s nothing like that here.'];
    if (mend_on()) return stop_job_mend_do($u, $loc, 'work', $opt);
    require_once __DIR__ . '/stops.php';
    require_once __DIR__ . '/stop_folk.php';
    require_once __DIR__ . '/gnome.php';
    $lid = (int)$loc['id'];
    if (stop_job_ruin($loc)) return [false, 'The rebuild is the job here.'];
    $jp = stop_job_plan($uid, $loc);
    $job = stop_jobs_data()[(string)$loc['slug']];
    $act = ['slug' => 'job_work', 'kind' => 'job', 'name' => 'Repair job', 'blurb' => 'mend and repair', 'energy' => $jp['energy'], 'win' => STOP_JOB_WIN, 'lose' => STOP_JOB_MISS];
    $mkAct = mark_ctx_act($loc, $act, $jp['energy']);   // lasting marks: stop coins (F15) and a kinder check (F16) count for the job too
    if ($mkAct) $mkAct['slug'] = 'job_work';
    mark_act_ctx($mkAct);
    $lines = [];
    $ok = false;
    $label = '';
    db()->beginTransaction();
    try {
        stop_job_lock($uid);
        $lines = stop_job_settle($u, $loc, $jp);   // under the lock: the state as it really is now
        $raw = stop_job_raw($uid, $lid);
        if ($raw['stage'] >= 3 || isset(mark_latched($uid, $lid, true)['repairs'])) throw new UserError('This job is finished.');
        if (!$raw['brought']) throw new UserError(STOP_JOB_BRING_FIRST_MSG);
        [$title, $aps] = $job['stages'][$raw['stage']];
        $mender = stop_job_mender($lid);
        [$ok, $got, , $label, $bonus] = stop_job_session($u, $loc, $jp, $aps, $opt, 'job_work', $mkAct, (int)($mender['id'] ?? 0), $mender ? (string)$mender['name'] : '');
        $units = min($jp['units_need'], $raw['units'] + ($ok ? 2 : 1));
        stop_job_put($uid, $lid, 'units', $units);
        $left = (int)ceil(($jp['units_need'] - $units) / 2);
        $lines[] = '🔨 ' . $title . ': ' . ($ok ? 'good work, it goes well.' : 'slow going, but it all counts.') . ($got ? ' (' . implode(', ', $got) . ')' : '');
        if ($bonus !== '') $lines[] = $bonus;
        if (($rl = stop_job_miss_replay($uid, $lid, $mkAct, 'job_work', $ok)) !== '') $lines[] = $rl;
        foreach (mark_job_charges($uid, $mkAct) as $ml) $lines[] = '🏅 ' . $ml;   // lasting marks: a daily gift that names the job's work day (data/stop_perks_jobs.txt, slot=job)
        if ($units < $jp['units_need']) {
            $lines[] = $left === 1 ? 'One more day of work should finish this stage.' : 'About ' . $left . ' more days of work for this stage.';
            $lines = array_merge($lines, stop_job_bar_move($u, $loc, stop_job_bar($raw['stage'], $units, $jp['units_need']), false));
        }
        $lines = array_merge($lines, stop_job_settle($u, $loc, $jp));
        db()->commit();
    } catch (UserError $e) {
        if (db()->inTransaction()) db()->rollBack();
        mark_latched($uid, $lid, true);
        return [false, $e->getMessage()];
    } catch (PDOException $e) {
        if (db()->inTransaction()) db()->rollBack();
        mark_latched($uid, $lid, true);
        return [false, 'Something got in a muddle there. Try again.'];
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    } finally {
        mark_act_ctx(null, true);
    }
    if (function_exists('calling_event')) calling_event($uid, 'townact', 'stop:job_work', 1, ['stop' => (string)$loc['slug']]);
    rb_fx_note(['k' => 'job', 'r' => $ok ? 'win' : 'miss', 'i' => '🔨']);
    return [true, stop_job_text($lines)];
}

// ---------------------------------------------------------------- havens (plan section 6)

/**
 * A gnome has finished the rebuild of a landmark (rebuild.php: rebuild_restore, inside its transaction): when it is the ruined haven of a job
 * place, the Repairs bar latches. Returns the lines as one string ('' when there is nothing to say).
 */
function stop_job_haven_rebuilt(array $u, array $lm): string
{
    $uid = (int)($u['id'] ?? 0);
    if (mend_on() || $uid < 1 || ($lm['kind'] ?? '') !== 'haven' || empty($lm['ruined']) || !stop_jobs_on()) return '';
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [(int)$lm['location_id']]);
    if (!$loc || !stop_job_place($loc)) return '';
    $lid = (int)$loc['id'];
    $lines = db_tx(function () use ($u, $loc, $uid, $lid): array {
        stop_job_lock($uid);
        return isset(mark_latched($uid, $lid, true)['repairs']) ? [] : stop_job_bar_move($u, $loc, 100, true);
    });
    return stop_job_text($lines);
}

// ---------------------------------------------------------------- mending (mend.php): the old cards and posts of "Do here" on top of the four steps

/** A mend step in the shape of stop_job_state() / stop_job2_state(): $bar repairs = Clear and Build, larder = Stock, cheer = Bring home. Null at a place without steps, and for a step that is not open yet. */
function stop_job_mend_state(array $u, array $loc, string $bar): ?array
{
    if (!mend_stop($loc)) return null;
    mend_load();
    $uid = (int)$u['id'];
    $m = mend_state($uid, (int)$loc['id']);
    $done = mend_done($uid, $loc, mend_place($loc));
    $isDone = in_array(array_search($bar, MEND_BAR, true), $done, true);
    $s = $m['steps'][$bar === 'repairs' ? (in_array('clear', $done, true) ? 'build' : 'clear') : array_search($bar, MEND_BAR, true)] ?? null;
    if (!$isDone && !$s) return null;
    $home = $bar === 'cheer' ? mend_home($loc) : null;
    [$icon, $name] = ['repairs' => ['🔨', 'Repair job'], 'larder' => ['🥫', 'Fill the shelves'], 'cheer' => ['💛', 'Bring ' . ($home['name'] ?? '') . ' home']][$bar];
    $work = $s && $s['block'];
    $needs = array_map(fn(array $n): array => ['label' => mend_need_name($n[0]), 'have' => $n[2], 'need' => $n[1], 'token' => $n[0], 'text' => $n[1] . ' ' . mend_need_name($n[0])], $s['needs'] ?? []);
    if ($s && $s['petals'] > 0) $needs[] = ['label' => (string)setting('currency_name'), 'have' => (int)$u['coins'], 'need' => $s['petals'], 'token' => 'petals', 'text' => money($s['petals'])];
    $out = ['job' => $bar, 'name' => $name, 'icon' => $icon, 'thing' => $bar === 'repairs' ? (string)(stop_jobs_data()[(string)$loc['slug']]['thing'] ?? $loc['name']) : $name, 'story' => $home && !$isDone ? $home['where'] : '', 'folk' => $home['name'] ?? '',
        'stage' => $isDone ? 3 : ($s['key'] === 'build' ? 1 : 0), 'done' => $isDone, 'landmark' => false, 'brought' => $work && !$needs, 'needs' => $needs, 'can_bring' => $s && ($needs || !$work) && $s['ready'] && !$s['to'],
        'units' => 0, 'units_need' => 2, 'sessions_left' => $work ? 1 : 0, 'minutes' => MEND_MINUTES, 'energy' => $s['energy'] ?? 0, 'task' => $s['title'] ?? '', 'worked_today' => false, 'why_not' => null,
        'approaches' => array_map(fn(array $w): array => ['stat' => $w[0], 'label' => $w[1] . (($w[3] ?? '') !== '' ? ' (' . $w[3] . ')' : ''), 'pct' => $w[2]], $s['ways'] ?? []), 'done_line' => $home ? $home['door'] : $loc['name'] . ($bar === 'repairs' ? ' stands again.' : ' has full shelves.'),
        'tier' => rw_tier(stop_region_code($loc)), 'bar' => mark_bar_get($uid, (int)$loc['id'], $bar), 'take' => implode(', ', array_column($needs, 'text')), 'notes' => $s ? array_values(array_filter(array_merge([$s['line']], $s['notes']), 'strlen')) : [], 'stage_kind' => $work ? 'work' : 'bring', 'search' => null, 'carry' => null];
    if ($isDone) return ['why_not' => 'This job is finished.'] + $out;
    if ($home && $s['ways']) {   // a Bring home whose game is still to be won: the old work form plays it
        $act = $s['kind']['act'];
        return ['brought' => true, 'needs' => [], 'can_bring' => false, 'stage_kind' => 'work', 'sessions_left' => 1, 'task' => $act['name'], 'energy' => (int)$act['energy'], 'minutes' => gclock_time_cost(stop_time_key($act)),
            'worked_today' => in_array($act['slug'], stop_done_today($uid, (int)$loc['id']), true)] + $out;
    }
    if ($s['to']) $out['carry'] = ['to' => $s['to'][2], 'slug' => $s['to'][1], 'text' => $home['name'] . ' is at ' . $s['to'][2] . ($needs ? ' and wants ' . $out['take'] : '')];
    if ($work && $needs) $out['why_not'] = STOP_JOB_BRING_FIRST_MSG;
    elseif ($work && mend_blocks_left($uid) < 1) $out['why_not'] = 'That is all the heavy work for today. Sleep on it.';
    elseif ($work && (int)$u['energy'] < game_energy_cost($u, $s['energy'])) $out['why_not'] = 'You need ' . game_energy_cost($u, $s['energy']) . ' energy for that.';
    return $out;
}

/** mend_do() with the [ok, text] answer of the old posts. */
function stop_job_mend_do(array $u, array $loc, string $act, int $opt = 0): array
{
    $r = mend_do($u, (int)$loc['id'], $act, max(0, $opt));
    if ($r['go'] !== '' && PHP_SAPI !== 'cli' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') redirect($r['go']);   // a fight or a puzzle first
    return [$r['ok'], mend_result_text($r)];
}
