<?php
// Activities: each is a generator on a bot that does one small piece of play through the pages and returns true when it did something.
require_once __DIR__ . '/bot.php';
require_once __DIR__ . '/fight.php';
require_once __DIR__ . '/observe.php';

const GVB_FIGHT_BOT = ['fighter' => 'look', 'explorer' => 'chain', 'generalist' => 'greedy', 'mender' => 'defensive', 'townsfolk' => 'charm', 'trader' => 'chain', 'gardener' => 'newbie', 'cook' => 'newbie', 'palkeeper' => 'newbie', 'homebody' => 'random'];

/** Go to bed (or nap). Uses the rest options the game offers where the bot stands. Returns true when the clock moved. */
function gvb_act_rest(GvbBot $b, bool $nap = false): Generator
{
    if ($b->atHome()) {   // at home the two buttons are always there (gnome.php?tab=today): no need to load the page first
        $k = $nap ? 'home_nap' : 'home_sleep'; $e0 = $b->energy(); $at = $b->minute(); $t0 = $b->tick();
        $res = yield from $b->post('hovel.php', ['back' => 'today', 'do' => $k], 'sleep:' . $k);
        if ($b->tick() !== $t0) { $b->rec?->sleep($b, $k, $nap, $e0, $b->energy(), $b->tick() - $t0, $at); if (!$nap) $b->rec?->first($b, 'first_sleep', $k); return true; }
    }
    $r = yield from $b->get('gnome.php?tab=today');
    $forms = gvb_forms($r, 'hovel.php');
    if (!$forms) { $r = yield from $b->get('hovel.php?t=sleep'); $forms = gvb_forms($r, 'hovel.php'); }
    $have = [];   // key => form
    foreach ($forms as $f) foreach ($f['b'] as $bt) if ($bt[0] === 'do' && !$bt[3]) $have[$bt[1]] ??= [$f, $bt];
    $order = $nap ? ['home_nap', 'bench_nap', 'camp_nap'] : ['home_sleep', 'villager', 'inn_pay', 'camp_sleep', 'inn_chores', 'bench'];
    if (!$nap && $b->coins() < 60) $order = ['home_sleep', 'villager', 'camp_sleep', 'inn_chores', 'inn_pay', 'bench'];
    foreach ($order as $k) {
        if (!isset($have[$k])) continue;
        $e0 = $b->energy(); $at = $b->minute(); $t0 = $b->tick(); $home0 = $b->atHome();
        $res = yield from $b->submit($have[$k][0], $have[$k][1], 'sleep:' . $k);
        if ($b->tick() !== $t0) {
            $b->rec?->sleep($b, $k, $nap, $e0, $b->energy(), $b->tick() - $t0, $at);
            if (!$nap && !$home0) $b->rec?->first($b, 'sleep_away_from_home', $k . ' at ' . ($b->st['loc_name'] ?? ''));
            if (!$nap) $b->rec?->first($b, 'first_sleep', $k);
            return true;
        }
    }
    return false;
}

/** One fight, from the first board to the end. Returns 'won', 'lost', 'fled' or 'stuck'. */
function gvb_act_fight(GvbBot $b): Generator
{
    $policy = GVB_FIGHT_BOT[$b->role] ?? 'chain';
    $b->rec?->first($b, 'first_fight');
    $next = null;   // the board as the last move's own request saw it afterwards
    for ($i = 0; $i < 80; $i++) {
        $exp = $b->st['exp'] ?? null;
        if (!$exp || $exp['enc'] !== 'creature') break;
        $ev = $next ?? yield from $b->evalReq('gvb_eval_fight', ['bot' => $policy]); $next = null;
        if (!is_array($ev) || empty($ev['posts'])) {
            // not a board fight (or no state): use whatever fight buttons the page has
            $r = yield from $b->get('adventure.php'); $done = false;
            if (empty($b->mem['pfi_seen']) && ($fs = gvb_forms($r, 'puzzlebox.php', ['do' => 'pfi_seen']))) { $b->mem['pfi_seen'] = 1; yield from $b->submit($fs[0], null, 'ui:fight_intro_seen'); }
            if (!empty($b->st['exp']['pf'])) continue;
            foreach (['pfv_go', 'pf_finish', 'fighton', 'attack', 'auto', 'flee', 'pf_run'] as $do) { $fs = gvb_forms($r, 'adventure.php', ['do' => $do]); if ($fs) { yield from $b->submit($fs[0], gvb_btns($fs[0])[0] ?? null, 'fight:' . $do); $done = true; break; } }
            if (!$done) return 'stuck';
            continue;
        }
        $hp0 = (int)$exp['hp'];
        foreach ($ev['posts'] as $p) {
            $res = yield from $b->post('adventure.php', $p, 'fight:' . $p['do'], ['fight_next' => $policy]);
            $next = $res['ok'] && is_array($res['fight'] ?? null) && !empty($res['fight']['posts']) ? $res['fight'] : null;
            if (!$res['ok']) { if ($p['do'] === 'pfb_play' || $p['do'] === 'pfb_flip') { $pass = yield from $b->post('adventure.php', ['do' => 'pfb_pass', 'nonce' => $p['nonce'], 'turn' => $p['turn']], 'fight:pfb_pass'); if (!$pass['ok']) { $run = yield from $b->post('adventure.php', ['do' => 'pf_run', 'nonce' => $p['nonce']], 'fight:pf_run'); if (!$run['ok']) return 'stuck'; } } break; }
        }
        $now = $b->st['exp'] ?? null;
        if (($ev['info']['over'] ?? '') !== '' || !$now || $now['enc'] !== 'creature') {
            $over = (string)($ev['info']['over'] ?? '');
            if ($over === '' ) continue;
            $won = in_array($over, ['seen_off', 'charmed'], true);
            $b->rec?->count($b, $won ? 'fw' : 'fl');
            if ($won) $b->rec?->first($b, 'first_fight_won', (string)($ev['info']['creature'] ?? ''));
            return $won ? 'won' : 'lost';
        }
    }
    if (($b->st['exp']['enc'] ?? '') === 'creature') return 'stuck';
    return 'won';
}

/** Deal with whatever the road shows next: a fight, a choice, the trail. $want: 'arrive' (walk on), 'sights' (use Sights on the way), 'gather'. Returns false when nothing could be done. */
function gvb_act_road_step(GvbBot $b, array $want = []): Generator
{
    $exp = $b->st['exp'] ?? null; if (!$exp) return false;
    if ($exp['enc'] === 'creature') { $o = yield from gvb_act_fight($b); return $o !== 'stuck'; }
    if ($exp['kind'] === 'walk' && $exp['enc'] === '' && empty($want['sights']) && empty($want['gather']) && ($b->mem['blind_no'] ?? '') !== $exp['id'] . ':' . $exp['step']) {
        // nothing wanted from this stretch: walk on without loading the page first (the game still checks the move); if that changes nothing, look at the page
        $s0 = json_encode($exp); $t0 = $b->tick();
        $res = yield from $b->post('adventure.php', ['do' => 'trail_walkon'], 'road:walkon_unseen');
        if ($res['ok'] && (json_encode($b->st['exp'] ?? null) !== $s0 || $b->tick() !== $t0)) return true;
        $b->mem['blind_no'] = $exp['id'] . ':' . $exp['step'];
        $exp = $b->st['exp'] ?? null; if (!$exp) return true;
        if ($exp['enc'] === 'creature') { $o = yield from gvb_act_fight($b); return $o !== 'stuck'; }
    }
    $r = yield from $b->get('adventure.php');
    $exp = $b->st['exp'] ?? null; if (!$exp) return true;   // the page itself ended the walk
    if ($exp['enc'] === 'creature') { $o = yield from gvb_act_fight($b); return $o !== 'stuck'; }
    $all = gvb_forms($r, 'adventure.php');
    $by = []; foreach ($all as $f) { $do = $f['f']['do'] ?? ''; if ($do === '') foreach ($f['b'] as $bt) if ($bt[0] === 'do' && !$bt[3]) { $do = $bt[1]; break; } $by[$do][] = $f; }
    // encounters first: a problem, a choice, someone met
    foreach (['solve' => 'road:problem', 'choose' => 'road:choice', 'meet' => 'road:meet'] as $do => $key) if (!empty($by[$do])) {
        $cands = []; foreach ($by[$do] as $f) foreach (gvb_btns($f) as $bt) $cands[] = [$f, $bt];
        if ($cands) { [$f, $bt] = $b->pick($cands); $res = yield from $b->submit($f, $bt, $key); return true; }
    }
    if (!empty($by['pf_finish'])) { yield from $b->submit($by['pf_finish'][0], gvb_btns($by['pf_finish'][0])[0] ?? null, 'fight:pf_finish'); return true; }
    if (!empty($by['pf_retry']) ) { yield from $b->submit($by['pf_retry'][0], gvb_btns($by['pf_retry'][0])[0] ?? null, 'fight:pf_retry'); return true; }
    $kind = $exp['kind'];
    if ($kind === 'walk') {
        if (!empty($by['trail_arrive'])) { $res = yield from $b->submit($by['trail_arrive'][0], gvb_btns($by['trail_arrive'][0])[0] ?? null, 'road:arrive'); if ($res['ok']) return true; }
        if (!empty($by['trail_toll'])) { $cands = []; foreach ($by['trail_toll'] as $f) foreach (gvb_btns($f) as $bt) $cands[] = [$f, $bt]; if ($cands) {
            usort($cands, fn($x, $y) => (int)($y[0]['f']['pay'] ?? 0) <=> (int)($x[0]['f']['pay'] ?? 0));   // pay when it can, else the old road
            foreach ($cands as [$f, $bt]) { if (($f['f']['pay'] ?? '') === '1' && gvb_label_cost($bt[2])[0] > $b->coins()) continue; $res = yield from $b->submit($f, $bt, ($f['f']['pay'] ?? '') === '1' ? 'road:toll' : 'road:toll_old_road'); if ($res['ok']) return true; }
        } }
        // Sights on this stretch (the "walk there" buttons and the Sight's own form)
        if (!empty($want['sights']) && $b->energy() >= 1) {
            if (!empty($by['sight'])) { $cands = []; foreach ($by['sight'] as $f) foreach (gvb_btns($f) as $bt) $cands[] = [$f, $bt]; $seen = $b->mem['sight_tried'] ?? []; $cands = array_values(array_filter($cands, fn($c) => empty($seen[$exp['id'] . ':' . ($c[0]['f']['slug'] ?? '') . ':' . $c[1][1]])));
                if ($cands) { [$f, $bt] = $b->pick($cands); $b->mem['sight_tried'][$exp['id'] . ':' . ($f['f']['slug'] ?? '') . ':' . $bt[1]] = 1; if (count($b->mem['sight_tried']) > 60) $b->mem['sight_tried'] = array_slice($b->mem['sight_tried'], -30, null, true); $extra = []; foreach ($f['sel'] as $sn => $vals) if (!isset($f['f'][$sn]) && $vals) $extra[$sn] = $b->pick($vals); $res = yield from $b->submit($f, $bt, 'sight:use', $extra); if ($res['ok']) $b->rec?->first($b, 'first_sight', (string)($f['f']['slug'] ?? '')); return true; } }
            foreach ($by['trail_go'] ?? [] as $f) foreach ($f['b'] as $bt) if ($bt[0] === 'gosg' && !$bt[3] && empty($b->mem['sg_tried'][$exp['id'] . ':' . $bt[1]])) { $b->mem['sg_tried'] = array_slice($b->mem['sg_tried'] ?? [], -40, null, true); $b->mem['sg_tried'][$exp['id'] . ':' . $bt[1]] = 1; $res = yield from $b->submit($f, $bt, 'sight:walk_to'); return true; }
        }
        if (!empty($want['gather']) && $b->energy() >= 2 && !empty($by['gather']) && empty($b->mem['gathered'][$exp['id'] . ':' . $exp['step']])) {
            $f = $by['gather'][0]; $bt = gvb_btns($f)[0] ?? null;
            if ($bt) { $b->mem['gathered'] = [$exp['id'] . ':' . $exp['step'] => 1]; $res = yield from $b->submit($f, $bt, 'gather:trail'); return true; }
        }
        foreach (['trail_walkon', 'trail_next', 'continue'] as $do) if (!empty($by[$do])) { $bt = gvb_btns($by[$do][0])[0] ?? null; if ($bt) { $t0 = $b->tick(); $s0 = json_encode($b->st['exp']); $res = yield from $b->submit($by[$do][0], $bt, 'road:' . $do); if ($res['ok'] && (json_encode($b->st['exp']) !== $s0 || $b->tick() !== $t0)) return true; } }
        foreach (['trail_next', 'trail_arrive'] as $do) { $t0 = $b->tick(); $s0 = json_encode($b->st['exp']); $res = yield from $b->post('adventure.php', ['do' => $do], 'road:' . $do); if ($res['ok'] && (json_encode($b->st['exp'] ?? null) !== $s0 || $b->tick() !== $t0)) return true; }
        // walk by the map: any lit cell (the furthest listed)
        foreach ($by['trail_go'] ?? [] as $f) { $go = array_values(array_filter($f['b'], fn($bt) => $bt[0] === 'go' && !$bt[3])); if ($go) { $res = yield from $b->submit($f, $go[count($go) - 1], 'road:trail_go'); if ($res['ok']) return true; } }
        if (!empty($by['trail_back'])) { $res = yield from $b->submit($by['trail_back'][0], gvb_btns($by['trail_back'][0])[0] ?? null, 'road:turn_back'); return $res['ok']; }
        return false;
    }
    // off the path, a delve, a lair: prefer going on, then leaving
    $prefs = match ($kind) {
        'explore' => ['visit', 'gather', 'deeper', 'roam', 'return', 'back'],
        'delve' => ['chest', 'route', 'quick', 'next', 'go', 'leave'],
        'lair' => ['lair_engage', 'go', 'leave'],
        default => ['continue', 'next', 'leave', 'return'],
    };
    $depthCap = (int)($want['depth'] ?? 3);
    if ($kind === 'explore' && ($exp['depth'] >= $depthCap || $b->energy() < 2)) $prefs = ['return', 'back'];
    if ($kind === 'delve' && ($exp['hp'] * 3 < $exp['max_hp'] || $b->energy() < 2)) $prefs = ['chest', 'leave', 'next', 'go'];
    if ($kind === 'lair' && $exp['hp'] * 3 < $exp['max_hp']) $prefs = ['leave', 'lair_engage', 'go'];
    foreach ($prefs as $do) if (!empty($by[$do])) {
        $cands = []; foreach ($by[$do] as $f) foreach (gvb_btns($f) as $bt) $cands[] = [$f, $bt];
        if (!$cands) continue;
        [$f, $bt] = $do === 'go' ? $cands[count($cands) - 1 - $b->rnd(min(3, count($cands)))] : $b->pick($cands);
        $extra = []; foreach ($f['sel'] as $sn => $vals) if (!isset($f['f'][$sn]) && $vals) $extra[$sn] = $b->pick($vals);
        $s0 = json_encode($b->st['exp']); $t0 = $b->tick();
        $res = yield from $b->submit($f, $bt, $kind . ':' . $do, $extra);
        if ($res['ok'] && (json_encode($b->st['exp'] ?? null) !== $s0 || $b->tick() !== $t0)) return true;
    }
    return false;
}

// ---- the map and travel ---------------------------------------------------------------------------------------------
/** World-wide static map (read once through gvb_eval_map) with an adjacency index. */
final class GvbMap
{
    public array $locs = []; public array $routes = []; public array $regions = []; public array $shops = []; public array $adj = [];
    public static function from(array $m): self
    {
        $o = new self; $o->locs = $m['locs']; $o->routes = $m['routes']; $o->regions = $m['regions']; $o->shops = $m['shops'];
        ksort($o->locs); ksort($o->routes); ksort($o->regions); ksort($o->shops);
        foreach ($o->routes as $id => [$a, $bb, $steps, $lv, $kind]) { $o->adj[$a][] = [$bb, $id, $steps, $lv, $kind]; $o->adj[$bb][] = [$a, $id, $steps, $lv, $kind]; }
        foreach ($o->adj as &$l) usort($l, fn($x, $y) => $x[1] <=> $y[1]);
        return $o;
    }
    /** Shortest way (by steps; roads over the bot's level cost more) from $from to any place accepted by $goal. Returns [[route_id, to_id], ...] or null. */
    public function path(int $from, callable $goal, int $level = 99, ?callable $allow = null): ?array
    {
        $dist = [$from => 0]; $prev = []; $pq = new SplPriorityQueue(); $pq->insert($from, 0); $n = 0;
        while (!$pq->isEmpty()) {
            $u = $pq->extract(); $n++;
            if ($u !== $from && $goal($u, $this->locs[$u] ?? [])) { $p = []; while (isset($prev[$u])) { array_unshift($p, [$prev[$u][1], $u]); $u = $prev[$u][0]; } return $p; }
            foreach ($this->adj[$u] ?? [] as [$v, $rid, $steps, $lv]) {
                if ($allow && !$allow($v, $this->locs[$v] ?? [], $rid)) continue;
                $w = max(1, $steps) + max(0, $lv - $level) * 3;
                $d = $dist[$u] + $w;
                if (!isset($dist[$v]) || $d < $dist[$v]) { $dist[$v] = $d; $prev[$v] = [$u, $rid]; $pq->insert($v, -$d * 1000 - $v % 1000); }
            }
        }
        return null;
    }
}

/** A community garden tending shift holds the gnome (a real-time timer): end the shift so it can leave. */
function gvb_end_shift(GvbBot $b): Generator
{
    yield from $b->post('community.php', ['do' => 'end_shift'], 'social:end_shift');
}
/** Walk one road from where the bot stands: start it, then deal with the road until it ends (arrived, turned back or sent home). Returns 'arrived' | 'back' | 'refused' | 'stuck' | 'paused'. */
function gvb_act_walk(GvbBot $b, int $routeId, array $want = [], int $maxSteps = 80): Generator
{
    if (!$b->onRoad()) {
        $from = (int)$b->st['location_id'];
        $res = yield from $b->post('adventure.php', ['do' => 'start', 'route_id' => (string)$routeId], 'road:start');
        if (!$res['ok'] || !$b->onRoad()) {
            $msg = (string)($res['msg'] ?? '');
            if (!preg_match('~energy|tending shift~i', $msg)) $b->mem['unknown'][$routeId] = $b->dayIndex();   // unknown way, a Warden's door, a dark tunnel...: try other roads for a few days
            if (str_contains($msg, 'tending shift')) yield from gvb_end_shift($b);
            return 'refused';
        }
    }
    $from = (int)($b->st['location_id'] ?? 0);
    for ($i = 0; $i < $maxSteps && $b->onRoad(); $i++) {
        if (!empty($want['until']) && $b->minute() >= $want['until']) return 'paused';
        $ok = yield from gvb_act_road_step($b, $want);
        if (!$ok) { $b->mem['road_stuck'] = ($b->mem['road_stuck'] ?? 0) + 1; if ($b->mem['road_stuck'] >= 3) { $b->mem['road_stuck'] = 0; return 'stuck'; } } else $b->mem['road_stuck'] = 0;
    }
    if ($b->onRoad()) return 'stuck';
    return (int)($b->st['location_id'] ?? 0) !== $from ? 'arrived' : 'back';
}

// ---- the generic "use what the page offers" activity -----------------------------------------------------------------------
const GVB_DENY_DO = ['rename', 'switch', 'dismiss', 'delete', 'reset', 'pfd_toggle', 'pfd_auto', 'pfd_quick', 'pulse', 'save', 'undo', 'dest_forget', 'dest_opts', 'explore', 'start', 'travel', 'tea_preview',
    'home_sleep', 'home_nap', 'inn_pay', 'inn_chores', 'bench', 'bench_nap', 'villager', 'camp_sleep', 'camp_nap', 'block', 'unblock', 'remove', 'pm_end', 'uncellar', 'cellar', 'dig', 'critter_rename', 'unupgrade', 'crew_recall', 'pal_recall', 'stamp_clear', 'heap_out', 'set_region', 'theme', 'later', 'skip'];

/** Petals and energy a button says it costs: [petals, energy, minutes] (0 when the label does not say). */
function gvb_label_cost(string $label): array
{
    $p = preg_match('~(\d[\d,]*)\s*Petals~u', $label, $m) ? (int)str_replace(',', '', $m[1]) : 0;
    if (preg_match('~for (\d[\d,]*)$~u', $label, $m)) $p = (int)str_replace(',', '', $m[1]);
    $e = preg_match('~⚡\s*(\d+)~u', $label, $m) ? (int)$m[1] : 0;
    $t = preg_match('~🕐\s*(\d+)\s*(h|min)?~u', $label, $m) ? (int)$m[1] * (($m[2] ?? '') === 'h' ? 60 : 1) : 0;
    return [$p, $e, $t];
}

/** Candidate (form, button, key) triples of a page for the bot: enabled, not on the deny list, affordable by what the label says. */
function gvb_cands(GvbBot $b, array $res, string $prefix, array $o = []): array
{
    $out = []; $spare = (int)($o['keep_petals'] ?? 0);
    foreach ($res['forms'] ?? [] as $f) {
        $page = strtok($f['a'], '?');
        if (in_array($page, GVB_BLOCKED_PAGES, true) || in_array($page, ['theme.php', 'tour.php', 'world.php', 'hovel.php', 'quick.php', 'dockstate.php', 'adventure.php', 'puzzlebox.php'], true) && empty($o['pages'][$page])) continue;
        if (!empty($o['only_pages']) && !in_array($page, $o['only_pages'], true)) continue;
        foreach (gvb_btns($f) as $bt) {
            $do = (string)($f['f']['do'] ?? ''); if ($bt[0] === 'do') $do = $bt[1];
            if (in_array($do, GVB_DENY_DO, true) || in_array($do, $o['deny'] ?? [], true)) continue;
            if (!empty($o['only']) && !in_array($do, $o['only'], true)) continue;
            $kind = (string)($f['f']['kind'] ?? '');
            if (!empty($o['kind']) && !$o['kind']($kind, $f, $bt)) continue;
            if (($f['f']['item_id'] ?? '') === '0' && $bt[0] !== 'item_id' && empty($f['sel']['item_id']) && empty($o['item0'])) continue;   // a picker with nothing picked
            [$p, $e] = gvb_label_cost($bt[2]);
            if ($p > max(0, $b->coins() - $spare) || $e > $b->energy()) continue;
            $key = $prefix . ':' . ($do !== '' ? $do : 'submit') . ($kind !== '' ? ':' . $kind : '');
            $out[] = [$f, $bt, $key];
        }
    }
    return $out;
}
/** Fill what a form still needs (number boxes, unselected lists, text) and submit it. */
function gvb_submit_filled(GvbBot $b, array $f, ?array $bt, string $key, array $extra = [], array $o = []): Generator
{
    foreach ($f['in'] as $n => [$ty, $min, $max]) if (!isset($f['f'][$n]) && !isset($extra[$n])) $extra[$n] = $ty === 'number' || $ty === 'range' ? (string)max(1, (int)($min ?? 1)) : ($ty === 'textarea' || $ty === 'text' || $ty === 'search' ? 'Bot' : '1');
    foreach ($f['sel'] as $n => $vals) if ((!isset($f['f'][$n]) || $f['f'][$n] === '' || $f['f'][$n] === '0') && !isset($extra[$n]) && $vals) { $nz = array_values(array_filter($vals, fn($v) => $v !== '' && $v !== '0')); if ($nz) $extra[$n] = $b->pick($nz); }
    return yield from $b->submit($f, $bt, $key, $extra, $o);
}
/** GET a page and use one thing it offers. Returns true when an action went through. */
function gvb_crawl(GvbBot $b, string $page, string $prefix, array $o = []): Generator
{
    $r = yield from $b->get($page, $o['get'] ?? []);
    if (($r['status'] ?? 0) >= 300 && empty($r['forms'])) return false;
    $c = gvb_cands($b, $r, $prefix, $o);
    if (!$c) return false;
    $n = max(1, (int)($o['n'] ?? 1)); $did = false; $used = [];
    for ($i = 0; $i < $n && $c; $i++) {
        $idx = $b->rnd(count($c)); [$f, $bt, $key] = $c[$idx]; array_splice($c, $idx, 1);
        if (isset($used[$key])) continue; $used[$key] = 1;
        $res = yield from gvb_submit_filled($b, $f, $bt, $key, [], $o['req'] ?? []);
        $did = $did || $res['ok'];
        if ($b->onRoad() || $b->dead) break;
    }
    return $did;
}

// ---- named activities (gvb_a_*): each returns true when it did something ---------------------------------------------------
function gvb_a_garden(GvbBot $b): Generator
{
    $g = yield from $b->evalReq('gvb_eval_garden');
    if (!is_array($g) || empty($g['tiles'])) return false;
    $did = false; $b->mem['garden'] = ['ready' => $g['ready'], 'growing' => $g['growing'], 'seeds' => array_sum(array_column($g['seeds'], 1))];
    if ($g['ready'] > 0 && $b->energy() >= 1) { $r = yield from $b->post('garden.php', ['do' => 'harvest_all'], 'garden:harvest_all'); $did = $did || $r['ok']; }
    $unt = array_values(array_filter($g['tiles'], fn($t) => $t[2] === 'untilled')); $emp = array_values(array_filter($g['tiles'], fn($t) => $t[2] === 'empty'));
    $seedN = array_sum(array_column($g['seeds'], 1));
    if ($g['ready'] > 0) { $g2 = yield from $b->evalReq('gvb_eval_garden'); if (is_array($g2) && !empty($g2['tiles'])) { $g = $g2; $unt = array_values(array_filter($g['tiles'], fn($t) => $t[2] === 'untilled')); $emp = array_values(array_filter($g['tiles'], fn($t) => $t[2] === 'empty')); $seedN = array_sum(array_column($g['seeds'], 1)); } }
    if ($g['ready'] > 0 && $emp && $b->energy() >= 1) { $r = yield from $b->post('garden.php', ['do' => 'replant_all'], 'garden:replant_all'); $did = $did || $r['ok']; }
    if ($unt && $seedN > 0 && $b->energy() >= 2) {
        $n = min(count($unt), intdiv($b->energy(), 2), max(1, $seedN - count($emp)));
        if ($n > 0) { $r = yield from $b->post('garden.php', ['do' => 'batch', 'act' => 'till', 'sq' => array_map(fn($t) => $t[0] . '-' . $t[1], array_slice($unt, 0, $n))], 'garden:till'); $did = $did || $r['ok']; if ($r['ok']) $emp = array_merge($emp, array_slice($unt, 0, $n)); }
    }
    if ($emp && $seedN > 0 && $b->energy() >= 1) {
        $poor = $b->mem['poor_seed'] ?? []; $day = $b->dayIndex();   // seeds the soil was too poor for: other seeds first for 10 days
        $seeds = $g['seeds']; usort($seeds, fn($x, $y) => ((($poor[$x[0]] ?? -99) > $day - 10) <=> (($poor[$y[0]] ?? -99) > $day - 10)) ?: $x[0] <=> $y[0]);
        [$sid1, $q1] = $seeds[0]; $n = min(count($emp), $b->energy(), $q1); $seed = [$sid1 => (string)$n];
        $r = yield from $b->post('garden.php', ['do' => 'batch', 'act' => 'plant', 'sq' => array_map(fn($t) => $t[0] . '-' . $t[1], array_slice($emp, 0, $n)), 'seed' => $seed], 'garden:plant'); $did = $did || $r['ok'];
        if ($r['ok']) $b->rec?->first($b, 'first_planting');
        elseif (str_contains((string)$r['msg'], 'richer soil')) $b->mem['poor_seed'][$sid1] = $day;
    }
    if ($g['thirsty'] > 0 && $b->energy() >= 1) { $r = yield from $b->post('garden.php', ['do' => 'water_all'], 'garden:water_all'); $did = $did || $r['ok']; }
    if ($g['weedy'] > 0 && $b->energy() >= 1) { $r = yield from $b->post('garden.php', ['do' => 'weed_all'], 'garden:weed_all'); $did = $did || $r['ok']; }
    return $did;
}
/** The other garden tabs: buildings, animals, helpers, expanding, the yard. */
function gvb_a_garden_more(GvbBot $b): Generator
{
    if (!empty($b->mem['no_cat']) && $b->rnd(2) === 0) return yield from gvb_crawl($b, 'garden.php?t=bld', 'garden_more', ['only' => ['build'], 'keep_petals' => 20]);   // a missing Kitchen or workbench: build it when the page offers it
    $page = $b->pick(['garden.php', 'garden.php?t=bld', 'garden.php?t=an', 'garden.php?t=help', 'garden.php?t=grow', 'yard.php', 'tend.php', 'residential.php', 'gnomebeds.php', 'rainbarrel.php', 'hollow.php']);
    return yield from gvb_crawl($b, $page, 'garden_more', ['deny' => ['water_all', 'harvest_all', 'batch', 'weed_all', 'replant_all'], 'keep_petals' => 150]);
}
/** The rest stop the bot stands in: its acts, or (with $jobs) its repair job first. */
function gvb_a_stop(GvbBot $b, bool $jobsFirst = false, int $n = 2): Generator
{
    if ($b->onRoad()) return false;
    $r = yield from $b->get('here.php');
    if ($b->onRoad()) return false;
    $isLocal = fn($f) => ($f['f']['do'] ?? '') === 'local';
    $c = array_values(array_filter(gvb_cands($b, $r, 'stop', ['only' => ['local'], 'keep_petals' => 40]), fn($x) => true));
    if ($b->energy() >= gvb_emax($b)) $c = array_values(array_filter($c, fn($x) => !preg_match('~room_rest|woodstove_mitts~', (string)($x[0]['f']['kind'] ?? ''))));   // rest acts refuse a rested gnome
    $jobs = array_values(array_filter($c, fn($x) => str_starts_with((string)($x[0]['f']['kind'] ?? ''), '_job')));
    $acts = array_values(array_filter($c, fn($x) => !str_starts_with((string)($x[0]['f']['kind'] ?? ''), '_job')));
    $b->mem['here'] = ['loc' => (int)($b->st['location_id'] ?? 0), 'day' => $b->dayIndex(), 'jobs' => count($jobs), 'acts' => count($acts)];
    $did = false; $doneKinds = [];
    for ($i = 0; $i < $n; $i++) {
        $pool = ($jobsFirst && $jobs) ? $jobs : ($acts ?: $jobs);
        if (!$jobsFirst && $jobs && $b->rnd(4) === 0) $pool = $jobs;
        $pool = array_values(array_filter($pool, fn($x) => empty($doneKinds[$x[0]['f']['kind'] ?? ''])));
        if (!$pool) { if ($jobsFirst && $acts) { $jobsFirst = false; continue; } break; }
        [$f, $bt] = $b->pick($pool); $kind = (string)($f['f']['kind'] ?? ''); $doneKinds[$kind] = 1;
        $isJob = str_starts_with($kind, '_job');
        $key = $isJob ? 'stopjob:' . substr($kind, 5) : 'stop:act:' . $kind;
        if (strtok($f['a'], '?') === 'here.php') $f['a'] = 'town.php';   // the stop's act forms carry no action; the page script posts them to data-post = town.php
        $res = yield from gvb_submit_filled($b, $f, $bt, $key);
        if ($res['ok']) { $did = true; if ($isJob) { $b->rec?->count($b, $kind === '_job_bring' ? 'jb' : 'jw'); $b->rec?->first($b, 'first_stop_job', $kind . ' at ' . ($b->st['loc_name'] ?? '')); } }
        if ($b->onRoad() || $b->energy() <= 0) break;
    }
    return $did;
}
/** Villagers of the village the bot stands in (the folk overlay): chat, gifts, errands, deliveries. */
function gvb_a_folk(GvbBot $b): Generator
{
    if ($b->onRoad() || ($b->st['loc_kind'] ?? '') !== 'village') return false;
    $h = yield from $b->get('here.php', ['grep' => ['folk' => '~stopfolk\.php\?folk=(\d+)~']]);
    $ids = array_values(array_unique($h['grep']['folk'][1] ?? []));
    if (!$ids) return false;
    $r = yield from $b->get('stopfolk.php?folk=' . $b->pick($ids), ['ajax' => 'fetch', 'json' => 1]);
    $c = gvb_cands($b, $r, 'folk', ['pages' => []]);
    if (!$c) return false;
    $did = false;
    for ($i = 0; $i < 2 && $c; $i++) {
        $idx = $b->rnd(count($c)); [$f, $bt, $key] = $c[$idx]; array_splice($c, $idx, 1);
        $res = yield from gvb_submit_filled($b, $f, $bt, $key, [], ['ajax' => 'fetch', 'json' => 1]);
        $did = $did || $res['ok'];
    }
    return $did;
}
/** A market town or the hub: one of its square spots (benches, the library, the notice board, the tea house...). */
function gvb_a_town(GvbBot $b): Generator
{
    if ($b->onRoad()) return false;
    $hub = !in_array($b->st['loc_kind'] ?? '', ['market', 'hub'], true);   // Mossbottom's square can be looked into from anywhere
    $q = $hub ? 'hub=1' : '';
    $r = yield from $b->get('town.php' . ($q ? '?' . $q : ''), ['grep' => ['spot' => '~town\.php\?(?:hub=1&(?:amp;)?)?spot=(\d+)~']]);
    $spots = array_values(array_unique($r['grep']['spot'][1] ?? []));
    $c = gvb_cands($b, $r, 'town', ['only_pages' => ['town.php'], 'keep_petals' => 50, 'item0' => !empty($b->mem['satchel_any'])]);
    if (!$c && $spots) { $r = yield from $b->get('town.php?' . ($q ? $q . '&' : '') . 'spot=' . $b->pick($spots)); $c = gvb_cands($b, $r, 'town', ['only_pages' => ['town.php'], 'keep_petals' => 50, 'item0' => !empty($b->mem['satchel_any'])]); }
    if (!$c) return false;
    [$f, $bt, $key] = $b->pick($c);
    $extra = []; if (($f['f']['item_id'] ?? '') === '0') { $sat = $b->mem['satchel_any'] ?? null; if ($sat) $extra['item_id'] = (string)$sat; }
    $res = yield from gvb_submit_filled($b, $f, $bt, $key, $extra);
    return $res['ok'];
}
/** A shop where the bot stands (or one of Mossbottom's): sell crops and spare finds, buy seeds or whatever the role wants. */
function gvb_a_shop(GvbBot $b, GvbMap $map, string $mode = 'both'): Generator
{
    if ($b->onRoad()) return false;
    $here = (int)($b->st['location_id'] ?? 0);
    $ids = []; foreach ($map->shops as $id => [$loc, $type]) if ($loc === $here) $ids[] = $id;
    if (!$ids) return false;
    $sid = $b->pick($ids); $did = false; $type = $map->shops[$sid][1];
    if ($mode !== 'buy') {
        $r = yield from $b->get('shop.php?id=' . $sid . '&tab=sell');
        $c = gvb_cands($b, $r, 'shop', ['only' => ['sell_crops', 'sell'], 'pages' => []]);
        $crops = array_values(array_filter($c, fn($x) => ($x[0]['f']['do'] ?? '') === 'sell_crops'));
        $one = array_values(array_filter($c, fn($x) => ($x[0]['f']['do'] ?? '') === 'sell' && $x[0]['in']));
        if ($crops && ($b->mem['garden']['ready'] ?? 0) >= 0) { $res = yield from $b->submit($crops[0][0], $crops[0][1], 'shop:sell_crops'); $did = $did || $res['ok']; }
        elseif ($one) { [$f, $bt] = $b->pick($one); $res = yield from $b->submit($f, $bt, 'shop:sell'); $did = $did || $res['ok']; }
    }
    if ($mode !== 'sell' && $b->coins() > 60) {
        $r = yield from $b->get('shop.php?id=' . $sid);
        $c = gvb_cands($b, $r, 'shop', ['deny' => ['sell', 'sell_crops'], 'pages' => [], 'keep_petals' => 30]);
        $c = array_values(array_filter($c, fn($x) => !(($x[0]['f']['do'] ?? '') === 'buy' && !$x[0]['in'])));   // not "Buy all"
        if ($c) { [$f, $bt, $key] = $b->pick($c); $res = yield from gvb_submit_filled($b, $f, $bt, $key . ':' . $type); $did = $did || $res['ok']; }
    }
    return $did;
}
/** Kitchen, pantry and the craft tables: collect what is done, then make something the stock allows. $cats = recipe categories to prefer. */
function gvb_a_craft(GvbBot $b, array $cats = []): Generator
{
    if ($b->onRoad()) return false;
    $c = yield from $b->evalReq('gvb_eval_craftable');
    if (!is_array($c)) return false;
    $did = false;
    $today = $b->dayIndex();   // pots and jars finish on the real clock: after a "not ready" the bot looks again the next day
    if (($c['pots'] ?? 0) > 0 && ($b->mem['pots_no'] ?? -1) !== $today) { $r = yield from $b->post('crafting.php?c=cooking', ['do' => 'collect_all'], 'cook:collect_all'); $did = $did || $r['ok']; if (!$r['ok']) $b->mem['pots_no'] = $today; }
    if (($c['jars'] ?? 0) > 0 && ($b->mem['jars_no'] ?? -1) !== $today) { $r = yield from $b->post('crafting.php?c=pantry', ['do' => 'jar_collect_all'], 'pantry:jar_collect_all'); $did = $did || $r['ok']; if (!$r['ok']) $b->mem['jars_no'] = $today; }
    $can = $c['can'] ?? [];
    if ($cats) { $pref = array_values(array_filter($can, fn($x) => in_array($x[1], $cats, true))); if ($pref) $can = $pref; }
    $no = $b->mem['no_cat'] ?? []; $day = $b->dayIndex();
    $can = array_values(array_filter($can, fn($x) => ($no[$x[1]] ?? -99) < $day - 2));   // a table the game said this gnome has not got yet (no Kitchen...): try again in 3 days
    if (!$can) { $b->mem['craft_none'] = $b->dayIndex(); return $did; }
    [$rid, $cat, $slug, $e, $fit] = $b->pick($can);
    $key = ['cooking' => 'cook:make', 'pantry' => 'pantry:make', 'potions' => 'alchemy:make', 'tools' => 'craft:tools', 'garden' => 'craft:garden', 'building' => 'craft:building', 'decor' => 'craft:decor'][$cat] ?? 'craft:' . $cat;
    $r = yield from $b->post('crafting.php?c=' . $cat, ['recipe_id' => (string)$rid, 'qty' => $fit >= 2 && $b->rnd(2) ? '2' : '1'], $key);
    if ($r['ok']) $b->rec?->first($b, 'first_' . strtok($key, ':'), $slug);
    elseif (preg_match('~You need a|need an? |unlock|level~i', (string)$r['msg'])) $b->mem['no_cat'][$cat] = $day;
    return $did || $r['ok'];
}
/** The Satchel: eat something when energy is low, or use what the page offers (read a guide, open a packet, mend a tool, drink a potion). */
function gvb_a_satchel(GvbBot $b, bool $eatOnly = false): Generator
{
    $r = yield from $b->get('inventory.php');
    $eat = gvb_cands($b, $r, 'satchel', ['only' => ['eat']]);
    if ($eat && ($eatOnly || $b->energy() * 2 <= 10)) { [$f, $bt, $key] = $b->pick($eat); $res = yield from $b->submit($f, $bt, 'satchel:eat'); return $res['ok']; }
    if ($eatOnly) return false;
    $c = gvb_cands($b, $r, 'satchel', ['deny' => ['eat']]);
    if (!$c) return false;
    [$f, $bt, $key] = $b->pick($c); $res = yield from gvb_submit_filled($b, $f, $bt, $key);
    return $res['ok'];
}
/** Tasks: take a daily job, hand in or claim what is done, orders and requests. */
function gvb_a_jobs(GvbBot $b): Generator
{
    $page = $b->pick(['jobs.php', 'jobs.php', 'jobs.php?t=requests', 'jobs.php?t=journey', 'jobs.php?t=jobs&p=weekly']);
    $r = yield from $b->get($page);
    $c = gvb_cands($b, $r, 'jobs', ['deny' => ['reroll', 'abandon'], 'only_pages' => ['jobs.php', 'town.php', 'book.php', 'journey.php']]);
    $claim = array_values(array_filter($c, fn($x) => !in_array($x[0]['f']['do'] ?? '', ['take'], true)));
    if ($claim) $c = $claim;
    if (!$c) return false;
    [$f, $bt, $key] = $b->pick($c); $res = yield from gvb_submit_filled($b, $f, $bt, $key);
    return $res['ok'];
}
/** The gnome's own page: spend stat points, pick a calling when offered, furnish the hovel, brew tea. */
function gvb_a_self(GvbBot $b): Generator
{
    $tab = (int)($b->st['stat_points'] ?? 0) > 0 ? 'stats' : $b->pick(['stats', 'calling', 'furnish', 'today', 'gnome']);
    $r = yield from $b->get('gnome.php?tab=' . $tab);
    $o = ['pages' => ['hovel.php' => 1], 'only_pages' => ['gnome.php', 'hovel.php'], 'deny' => ['dye', 'kettle_buy'], 'keep_petals' => 200];
    if ($tab === 'stats' && (int)($b->st['stat_points'] ?? 0) > 0) $o['only'] = ['stat'];
    $c = gvb_cands($b, $r, 'self', $o);
    if (!$c) return false;
    [$f, $bt, $key] = $b->pick($c); $res = yield from gvb_submit_filled($b, $f, $bt, $key);
    return $res['ok'];
}
/** Step off the trail and explore the wilds for a while (the wander), until back. */
function gvb_a_wander(GvbBot $b, int $depth = 2): Generator
{
    if ($b->onRoad() || $b->energy() < 2) return false;
    $res = yield from $b->post('adventure.php', ['do' => 'explore'], 'explore:start');
    if (!$res['ok'] && str_contains((string)$res['msg'], 'tending shift')) yield from gvb_end_shift($b);
    if (!$res['ok'] || !$b->onRoad()) return false;
    $b->rec?->first($b, 'first_wander');
    for ($i = 0; $i < 40 && $b->onRoad(); $i++) { $ok = yield from gvb_act_road_step($b, ['depth' => $depth]); if (!$ok) break; }
    if ($b->onRoad() && ($b->st['exp']['kind'] ?? '') === 'explore') { yield from $b->post('adventure.php', ['do' => 'return'], 'explore:return'); }
    return true;
}
/** A lair, a delve or a wonder the bot stands at: whatever the Here page offers for it (enter, look, rebuild). */
function gvb_a_place(GvbBot $b): Generator
{
    if ($b->onRoad()) return false;
    $r = yield from $b->get('here.php');
    $c = gvb_cands($b, $r, 'place', ['pages' => ['adventure.php' => 1], 'deny' => ['local', 'trail_resume'], 'only_pages' => ['adventure.php', 'here.php', 'landmark.php', 'town.php']]);
    $c = array_values(array_filter($c, fn($x) => !in_array($x[0]['f']['do'] ?? '', ['start', 'explore'], true)));
    if (!$c) { $r = yield from $b->get('landmark.php'); $c = gvb_cands($b, $r, 'landmark', ['only_pages' => ['landmark.php']]); }
    if (!$c) return false;
    [$f, $bt, $key] = $b->pick($c); $res = yield from gvb_submit_filled($b, $f, $bt, $key);
    if ($res['ok'] && $b->onRoad()) { for ($i = 0; $i < 60 && $b->onRoad(); $i++) { $ok = yield from gvb_act_road_step($b, []); if (!$ok) break; } }
    return $res['ok'];
}
