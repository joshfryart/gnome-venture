<?php
// Activities: each is a generator on a bot that does one small piece of play through the pages and returns true when it did something.
require_once __DIR__ . '/bot.php';
require_once __DIR__ . '/fight.php';
require_once __DIR__ . '/observe.php';

const GVB_FIGHT_BOT = ['fighter' => 'look', 'explorer' => 'chain', 'generalist' => 'greedy', 'mender' => 'defensive', 'townsfolk' => 'charm', 'trader' => 'chain', 'gardener' => 'newbie', 'cook' => 'newbie', 'palkeeper' => 'newbie', 'homebody' => 'random'];

function gvb_act_rest(GvbBot $b, bool $nap = false): Generator
{
    if ($nap && !gvb_nap_ok($b)) return false;
    $loc = (int)($b->st['location_id'] ?? 0);
    // at home the two buttons are always on the page; elsewhere the option that worked at this place before: sent without loading the page first
    $k0 = $b->atHome() ? ($nap ? 'home_nap' : 'home_sleep') : (string)($b->mem['rest_key'][$loc][$nap ? 1 : 0] ?? '');
    if ($k0 !== '' && !($k0 === 'inn_pay' && $b->coins() < 60)) {
        if (yield from gvb_rest_post($b, $k0, $nap, null, $b->atHome())) return true;
        if ($nap && !gvb_nap_ok($b)) return false;
        unset($b->mem['rest_key'][$loc][$nap ? 1 : 0]);
    }
    $r = yield from $b->get('gnome.php?tab=today');
    $forms = gvb_forms($r, 'hovel.php');
    if (!$forms) { $r = yield from $b->get('hovel.php?t=sleep'); $forms = gvb_forms($r, 'hovel.php'); }
    $have = [];   // key => form
    foreach ($forms as $f) foreach ($f['b'] as $bt) if ($bt[0] === 'do' && !$bt[3]) $have[$bt[1]] ??= [$f, $bt];
    $order = $nap ? ['home_nap', 'bench_nap', 'camp_nap'] : ['home_sleep', 'villager', 'inn_pay', 'camp_sleep', 'inn_chores', 'bench'];
    if (!$nap && $b->coins() < 60) $order = ['home_sleep', 'villager', 'camp_sleep', 'inn_chores', 'inn_pay', 'bench'];
    foreach ($order as $k) {
        if (!isset($have[$k]) || $k === $k0) continue;
        if (yield from gvb_rest_post($b, $k, $nap, $have[$k], true)) {
            if (count($b->mem['rest_key'] ?? []) > 60) $b->mem['rest_key'] = array_slice($b->mem['rest_key'], -30, null, true);
            $b->mem['rest_key'][$loc][$nap ? 1 : 0] = $k;
            return true;
        }
        if ($nap && !gvb_nap_ok($b)) return false;
    }
    return false;
}


/** The fight policy of the role; inside a delve or a lair every role plays its most careful game (the policy that looks ahead), as a person would at a boss. */
function gvb_fight_policy(GvbBot $b): string
{
    if (in_array((string)($b->st['exp']['kind'] ?? ''), ['delve', 'lair'], true)) return 'look';
    return GVB_FIGHT_BOT[$b->role] ?? 'chain';
}
function gvb_act_fight(GvbBot $b): Generator
{
    $policy = gvb_fight_policy($b);
    $b->rec?->first($b, 'first_fight');
    $next = null;   // the board as the last request saw it afterwards
    $noBoard = 0;
    for ($i = 0; $i < 120; $i++) {
        $exp = $b->st['exp'] ?? null;
        if (!$exp || $exp['enc'] !== 'creature') break;
        $ev = $next; $next = null;
        if (!$ev && !empty($exp['pf'])) { $ev = yield from $b->evalReq('gvb_eval_fight', ['bot' => $policy]); if (!is_array($ev) || empty($ev['posts'])) $ev = null; }
        if (!$ev) {
            // no board yet: the pre-fight screen's "Let's fight" (sent as its button sends it), then the page itself deals the board
            if ($noBoard === 0 && empty($exp['pf']) && !empty($b->mem['pfi_seen'])) yield from $b->post('adventure.php', ['do' => 'pfv_go'], 'fight:pfv_go');
            // the board is dealt by the first request that reaches the fight (pfight_state): a move sent with no fight number, as from a stale page, is answered with
            // "That page is from another fight" and the fresh board is stored. A fifth of the cost of loading the page; the page load stays as the fallback.
            if ($noBoard === 0 && !empty($b->mem['pfi_seen']) && !getenv('GVB_FIGHT_VIEW')) {
                $r = yield from $b->post('adventure.php', ['do' => 'pfb_pass', 'nonce' => '', 'turn' => ''], 'fight:deal', ['fight_next' => $policy, 'norec' => 1]);
                $noBoard++;
                if (is_array($r['fight'] ?? null) && !empty($r['fight']['posts'])) { $next = $r['fight']; continue; }
            }
            $r = yield from $b->get('adventure.php', ['fight_next' => $policy]);
            if (is_array($r['fight'] ?? null) && !empty($r['fight']['posts'])) { $next = $r['fight']; continue; }
            if (++$noBoard > 8) return 'stuck';
            if (empty($b->mem['pfi_seen']) && ($fs = gvb_forms($r, 'puzzlebox.php', ['do' => 'pfi_seen']))) { $b->mem['pfi_seen'] = 1; yield from $b->submit($fs[0], null, 'ui:fight_intro_seen'); continue; }
            if (($b->st['exp']['enc'] ?? '') !== 'creature') break;
            $done = false;
            foreach (['pfv_go', 'pf_finish', 'fighton', 'attack', 'auto', 'flee', 'pf_run'] as $do) { $fs = gvb_forms($r, 'adventure.php', ['do' => $do]); if ($fs) { yield from $b->submit($fs[0], gvb_btns($fs[0])[0] ?? null, 'fight:' . $do); $done = true; break; } }
            if (!$done) return 'stuck';
            continue;
        }
        foreach ($ev['posts'] as $p) {
            $res = yield from $b->post('adventure.php', $p, 'fight:' . $p['do'], ['fight_next' => $policy]);
            $next = $res['ok'] && is_array($res['fight'] ?? null) && !empty($res['fight']['posts']) ? $res['fight'] : null;
            if (!$res['ok']) { if ($p['do'] === 'pfb_play' || $p['do'] === 'pfb_flip') { $pass = yield from $b->post('adventure.php', ['do' => 'pfb_pass', 'nonce' => $p['nonce'], 'turn' => $p['turn']], 'fight:pfb_pass'); if (!$pass['ok']) { $run = yield from $b->post('adventure.php', ['do' => 'pf_run', 'nonce' => $p['nonce']], 'fight:pf_run'); if (!$run['ok']) return 'stuck'; } } break; }
        }
        $now = $b->st['exp'] ?? null;
        if (($ev['info']['over'] ?? '') !== '' || !$now || $now['enc'] !== 'creature') {
            $over = (string)($ev['info']['over'] ?? '');
            if ($over === '') continue;
            $won = in_array($over, ['seen_off', 'charmed'], true);
            $b->rec?->count($b, $won ? 'fw' : 'fl');
            $fd = $b->mem['fday'] ?? [-1, 0, 0]; if ($fd[0] !== $b->dayIndex()) $fd = [$b->dayIndex(), 0, 0]; $fd[$won ? 1 : 2]++; $b->mem['fday'] = $fd;   // today's fights won and lost
            if ($won) $b->rec?->first($b, 'first_fight_won', (string)($ev['info']['creature'] ?? ''));
            if ($won && ($exp['kind'] ?? '') === 'lair') $b->rec?->first($b, 'lair_boss_beaten', (string)($ev['info']['creature'] ?? ''));
            return $won ? 'won' : 'lost';
        }
    }
    if (($b->st['exp']['enc'] ?? '') === 'creature') return 'stuck';
    return 'won';
}


function gvb_act_road_step(GvbBot $b, array $want = []): Generator
{
    $exp = $b->st['exp'] ?? null; if (!$exp) return false;
    if ($exp['enc'] === 'creature') { $o = yield from gvb_act_fight($b); return $o !== 'stuck'; }
    $sig = fn() => json_encode($b->st['exp'] ?? null) . '|' . (int)($b->st['location_id'] ?? 0) . '|' . $b->tick() . '|' . $b->energy() . '|' . (int)($b->st['items'] ?? 0) . '|' . (int)($b->st['found'] ?? 0);
    $spot = $exp['id'] . ':' . $exp['step'] . ':' . $exp['depth'] . ':' . $exp['enc'] . ':' . ($exp['sec'] ?? '') . ($exp['ph'] ?? '') . ($exp['toll'] ?? '');
    if (($b->mem['blind_no'] ?? '') === $spot) return yield from gvb_act_road_look($b, $want);
    $s0 = $sig();
    // something met on the way: a problem, a choice, a traveller (answers are numbered 0..n-1, as the page's buttons are)
    if (in_array($exp['enc'], ['problem', 'choice', 'meet'], true) && (int)($exp['enc_n'] ?? 0) > 0) {
        $do = ['problem' => 'solve', 'choice' => 'choose', 'meet' => 'meet'][$exp['enc']];
        $opt = $exp['enc'] === 'meet' ? ($b->rnd(4) === 0 ? 1 : 0) : $b->rnd((int)$exp['enc_n']);
        yield from gvb_adv($b, ['do' => $do, 'option' => (string)$opt], 'road:' . $exp['enc']);
        if ($sig() !== $s0) return true;
        $b->mem['blind_no'] = $spot; return yield from gvb_act_road_look($b, $want);
    }
    if ($exp['enc'] !== '') return yield from gvb_act_road_look($b, $want);
    if ($exp['kind'] === 'walk') {
        if (!empty($b->mem['sight_force'])) { $b->mem['sight_force'] = 0; return yield from gvb_act_road_look($b, $want); }   // it walked up to a Sight (or used one): look again
        // Sights: the bot looks at the page on some stretches (the first of a walk, then about one in three); gathering and walking on need no look
        if (!empty($want['sights']) && $b->energy() >= 1 && ($b->mem['sight_at'] ?? '') !== $exp['id'] . ':' . $exp['step'] . ':' . ($exp['sec'] ?? 0)) {
            $first = ($b->mem['sight_walk'] ?? 0) !== $exp['id'];
            $b->mem['sight_walk'] = $exp['id'];
            $b->mem['sight_at'] = $exp['id'] . ':' . $exp['step'] . ':' . ($exp['sec'] ?? 0);
            if ($first || $b->rnd(3) === 0) return yield from gvb_act_road_look($b, $want);
        }
        if (!empty($want['gather']) && $b->energy() >= 2 && ($b->mem['gathered'] ?? '') !== $exp['id'] . ':' . $exp['step'] . ':' . ($exp['sec'] ?? 0)) {
            $b->mem['gathered'] = $exp['id'] . ':' . $exp['step'] . ':' . ($exp['sec'] ?? 0);
            yield from gvb_gather($b, 'gather:trail');
            if ($sig() !== $s0) return true;
        }
        if (!empty($exp['toll'])) return yield from gvb_act_road_look($b, $want);   // the toll question: the page says what it costs
        $ph = (string)($exp['ph'] ?? 'section');
        if ($ph === 'confirm') {   // the end of a stretch: on to the next one, or into the place after the last
            $last = (int)($exp['sec'] ?? 0) + 1 >= (int)($exp['S'] ?? 0);
            yield from gvb_adv($b, ['do' => $last ? 'trail_arrive' : 'trail_next'], $last ? 'road:arrive' : 'road:trail_next');
            if ($sig() !== $s0) return true;
        } elseif ($ph === 'section' && empty(gvb_trail_no($b, $exp)['trail_walkon'])) {   // not again on a spot where the game said no (gvb_trail_no)
            $res = yield from gvb_adv($b, ['do' => 'trail_walkon'], 'road:walkon_unseen');
            if ($sig() !== $s0) return true;
            if (!($res['ok'] ?? false)) gvb_trail_no_add($b, $exp, 'trail_walkon');
        }
        $b->mem['blind_no'] = $spot; return yield from gvb_act_road_look($b, $want);
    }
    if ($exp['kind'] === 'explore') {
        $w = $b->mem['wander'] ?? ['depth' => (int)($want['depth'] ?? 2), 'g' => 1, 'visit' => 1];
        $found = (int)($b->st['found'] ?? 0);
        if ($found && !empty($w['visit'])) {   // the wander found a place: go there (the page's "push through" button)
            $res = yield from gvb_adv($b, ['do' => 'visit', 'place' => (string)$found], 'explore:visit');
            if (!$b->onRoad()) { $b->rec?->first($b, 'place_found', (string)($b->st['loc_name'] ?? '') . ' (' . ($b->st['loc_kind'] ?? '') . ')'); return true; }
        }
        if ($exp['depth'] >= 1 && (int)$w['g'] > 0 && $b->energy() >= 2) {
            $w['g']--; $b->mem['wander'] = $w;
            yield from gvb_gather($b, 'explore:gather');
            if ($sig() !== $s0) return true;
        }
        if ($exp['depth'] < (int)$w['depth'] && $b->energy() >= 2) {
            yield from gvb_adv($b, ['do' => 'deeper'], 'explore:deeper');
            if ($sig() !== $s0) return true;
        }
        yield from gvb_adv($b, ['do' => 'return'], 'explore:return');
        if ($sig() !== $s0) return true;
        $b->mem['blind_no'] = $spot;
    }
    return yield from gvb_act_road_look($b, $want);
}


/** 3.0.02: what the game refused on this exact spot of a trail walk (walk id, stretch, position and tokens: the exp 'sc' change mark): [do => 1]. One spot is kept. */
function gvb_trail_no(GvbBot $b, array $exp): array
{
    $k = $exp['id'] . ':' . (int)($exp['sec'] ?? 0) . ':' . ($exp['ph'] ?? '') . ':' . ($exp['sc'] ?? 0);
    return ($b->mem['trail_no']['k'] ?? '') === $k ? (array)$b->mem['trail_no']['do'] : [];
}
function gvb_trail_no_add(GvbBot $b, array $exp, string $do): void
{
    $k = $exp['id'] . ':' . (int)($exp['sec'] ?? 0) . ':' . ($exp['ph'] ?? '') . ':' . ($exp['sc'] ?? 0);
    if (($b->mem['trail_no']['k'] ?? '') !== $k) $b->mem['trail_no'] = ['k' => $k, 'do' => []];
    $b->mem['trail_no']['do'][$do] = 1;
}

/** Look at the road page and use what it shows: an encounter's buttons, the toll, a Sight, gathering, the walk-on buttons, the map; in the wilds, a delve or a lair the way on or out. Returns false when nothing could be done. */
function gvb_act_road_look(GvbBot $b, array $want = []): Generator
{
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
                if ($cands) { [$f, $bt] = $b->pick($cands); $b->mem['sight_tried'][$exp['id'] . ':' . ($f['f']['slug'] ?? '') . ':' . $bt[1]] = 1; if (count($b->mem['sight_tried']) > 60) $b->mem['sight_tried'] = array_slice($b->mem['sight_tried'], -30, null, true); $extra = []; foreach ($f['sel'] as $sn => $vals) if (!isset($f['f'][$sn]) && $vals) $extra[$sn] = $b->pick($vals); $res = yield from $b->submit($f, $bt, 'sight:use', $extra); if ($res['ok']) $b->rec?->first($b, 'first_sight', (string)($f['f']['slug'] ?? '')); $b->mem['sight_force'] = 1; return true; } }
            foreach ($by['trail_go'] ?? [] as $f) foreach ($f['b'] as $bt) if ($bt[0] === 'gosg' && !$bt[3] && empty($b->mem['sg_tried'][$exp['id'] . ':' . $bt[1]])) { $b->mem['sg_tried'] = array_slice($b->mem['sg_tried'] ?? [], -40, null, true); $b->mem['sg_tried'][$exp['id'] . ':' . $bt[1]] = 1; $res = yield from $b->submit($f, $bt, 'sight:walk_to'); $b->mem['sight_force'] = 1; return true; }
        }
        if (!empty($want['gather']) && $b->energy() >= 2 && !empty($by['gather']) && ($b->mem['gathered'] ?? '') !== $exp['id'] . ':' . $exp['step'] . ':' . ($exp['sec'] ?? 0)) {
            $f = $by['gather'][0]; $bt = gvb_btns($f)[0] ?? null;
            if ($bt) { $b->mem['gathered'] = $exp['id'] . ':' . $exp['step'] . ':' . ($exp['sec'] ?? 0); $res = yield from $b->submit($f, $bt, 'gather:trail'); return true; }
        }
        // 3.0.02: a button the game refused on this exact spot (walk, stretch, position and tokens) is not pressed again there (deepB bot 25 pressed a dead
        // "Walk to the way on" 29,778 times); trail_next / trail_arrive are sent without a button only when the walk waits for "continue" (they were refused every time on a stretch)
        $ph = (string)($exp['ph'] ?? 'section');
        $no = gvb_trail_no($b, $exp);
        foreach (['trail_walkon', 'trail_next', 'continue'] as $do) if (!empty($by[$do]) && empty($no[$do])) { $bt = gvb_btns($by[$do][0])[0] ?? null; if ($bt) { $t0 = $b->tick(); $s0 = json_encode($b->st['exp']); $res = yield from $b->submit($by[$do][0], $bt, 'road:' . $do); if ($res['ok'] && (json_encode($b->st['exp']) !== $s0 || $b->tick() !== $t0)) return true; if (!$res['ok']) gvb_trail_no_add($b, $exp, $do); } }
        if ($ph === 'confirm') { $last = (int)($exp['sec'] ?? 0) + 1 >= (int)($exp['S'] ?? 0); $do = $last ? 'trail_arrive' : 'trail_next';
            if (empty($no[$do])) { $t0 = $b->tick(); $s0 = json_encode($b->st['exp']); $res = yield from $b->post('adventure.php', ['do' => $do], 'road:' . $do); if ($res['ok'] && (json_encode($b->st['exp'] ?? null) !== $s0 || $b->tick() !== $t0)) return true; if (!$res['ok']) gvb_trail_no_add($b, $exp, $do); } }
        // the way on cannot be reached from here (the game refused the walk-on, or the page shows no walk-on button on a stretch): a few seeded steps elsewhere on the map,
        // then turn back and leave this road alone for a few days (it picks another target). Before, it walked to the furthest lit cell and back for ever.
        $dead = $ph === 'section' && (!empty(gvb_trail_no($b, $exp)['trail_walkon']) || empty($by['trail_walkon']));
        $sk = $exp['id'] . ':' . (int)($exp['sec'] ?? 0);
        if ($dead) { if (($b->mem['trail_dead']['k'] ?? '') !== $sk) $b->mem['trail_dead'] = ['k' => $sk, 'n' => 0]; $b->mem['trail_dead']['n']++; }
        // walk by the map: any lit cell (the furthest listed; on a dead stretch a seeded one, at most 3 times)
        if (!$dead || $b->mem['trail_dead']['n'] <= 3) foreach ($by['trail_go'] ?? [] as $f) { $go = array_values(array_filter($f['b'], fn($bt) => $bt[0] === 'go' && !$bt[3])); if ($go) { $res = yield from $b->submit($f, $dead ? $go[$b->rnd(count($go))] : $go[count($go) - 1], 'road:trail_go'); if ($res['ok']) return true; } }
        if (!empty($by['trail_back'])) { $res = yield from $b->submit($by['trail_back'][0], gvb_btns($by['trail_back'][0])[0] ?? null, 'road:turn_back'); if ($res['ok'] && $dead && (int)($exp['route'] ?? 0) > 0) $b->mem['unknown'][(int)$exp['route']] = $b->dayIndex(); return $res['ok']; }
        return false;
    }
    // off the path, a delve, a lair: prefer going on, then leaving
    $prefs = match ($kind) {
        'explore' => ['visit', 'gather', 'deeper', 'roam', 'return', 'back'],
        'delve' => ['chest', 'route', 'quick', 'next', 'go', 'leave'],
        'lair' => ['lair_engage', 'go', 'leave'],
        default => ['continue', 'next', 'leave', 'return'],
    };
    $depthCap = (int)($b->mem['wander']['depth'] ?? $want['depth'] ?? 3);
    if ($kind === 'explore' && ($exp['depth'] >= $depthCap || $b->energy() < 2)) $prefs = ['return', 'back'];
    if ($kind === 'delve' && ($exp['hp'] * 3 < $exp['max_hp'] || $b->energy() < 2)) $prefs = ['chest', 'leave', 'next', 'go'];
    if ($kind === 'lair' && $exp['hp'] * 3 < $exp['max_hp']) $prefs = ['leave', 'lair_engage', 'go'];
    foreach ($prefs as $do) if (!empty($by[$do])) {
        $cands = []; foreach ($by[$do] as $f) foreach (gvb_btns($f) as $bt) $cands[] = [$f, $bt];
        if (!$cands) continue;
        if ($do === 'go') {
            // the map of a delve floor or a lair: squares it can walk to. Marked squares first (a chest, the way on, a creature while it is fit), then a square it has not stood on, the furthest listed; 200 moves at most
            $dvk = $exp['id'] . ':' . $exp['depth'] . ':' . $exp['step']; if (($b->mem['dv']['id'] ?? '') !== $dvk) $b->mem['dv'] = ['id' => $dvk, 'v' => [], 'n' => (int)($b->mem['dv']['n'] ?? 0) * (int)str_starts_with((string)($b->mem['dv']['id'] ?? ''), $exp['id'] . ':')];
            if (++$b->mem['dv']['n'] > 200) continue;
            $v = $b->mem['dv']['v']; $fit = $exp['hp'] * 2 >= $exp['max_hp'];
            $new = array_values(array_filter($cands, fn($c) => empty($v[$c[1][1]])));
            $marked = array_values(array_filter($new, fn($c) => !in_array($c[1][2], ['', 'Walk here'], true) && ($fit || !preg_match('~creature|boss|beast~i', $c[1][2]))));
            usort($marked, fn($x, $y) => (int)preg_match('~creature|boss|beast~i', $x[1][2]) <=> (int)preg_match('~creature|boss|beast~i', $y[1][2]));
            [$f, $bt] = $marked ? $marked[0] : ($new ? $new[count($new) - 1 - $b->rnd(min(2, count($new)))] : $b->pick($cands));
            $b->mem['dv']['v'][$bt[1]] = 1;
        } else [$f, $bt] = $b->pick($cands);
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
    public array $locs = []; public array $routes = []; public array $regions = []; public array $shops = []; public array $adj = []; public array $lms = []; public array $tpl = [];
    public static function from(array $m): self
    {
        $o = new self; $o->locs = $m['locs']; $o->routes = $m['routes']; $o->regions = $m['regions']; $o->shops = $m['shops']; $o->lms = $m['lms'] ?? []; $o->tpl = $m['tpl'] ?? []; ksort($o->lms); ksort($o->tpl);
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

/** Test switch (never set in a real run): GVB_TEST_TRAP=delve,lair,explore makes the bot stand still on such a trip as if its moves went round in circles
 *  without the clock moving (what stopped a bot on day 45 of the 60-day world), to prove that gvb_play_day gets it out. */
function gvb_test_trap(GvbBot $b): bool
{
    $t = getenv('GVB_TEST_TRAP');
    if ($t === 'walkcreature') return $b->onRoad() && ($b->st['exp']['kind'] ?? '') === 'walk' && ($b->st['exp']['enc'] ?? '') === 'creature' && $b->dayIndex() % 2 === 1;   // on odd days: stand in front of a creature on the road and do nothing (a creature in the way holds the doors shut)
    return $t && $b->onRoad() && in_array($b->st['exp']['kind'] ?? '', explode(',', $t), true) && ($b->st['exp']['enc'] ?? '') !== 'creature';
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
    $from = (int)($b->st['location_id'] ?? 0); $lost0 = (($b->mem['fday'][0] ?? -1) === $b->dayIndex()) ? (int)$b->mem['fday'][2] : 0;
    for ($i = 0; $i < $maxSteps && $b->onRoad(); $i++) {
        if (!empty($want['until']) && $b->minute() >= $want['until']) return 'paused';
        if (gvb_test_trap($b)) return 'stuck';
        $ok = yield from gvb_act_road_step($b, $want);
        if (!$ok) { $b->mem['road_stuck'] = ($b->mem['road_stuck'] ?? 0) + 1; if ($b->mem['road_stuck'] >= 3) { $b->mem['road_stuck'] = 0; return 'stuck'; } } else $b->mem['road_stuck'] = 0;
    }
    if ($b->onRoad()) return 'stuck';
    if ((int)($b->st['location_id'] ?? 0) !== $from) return 'arrived';
    // beaten on this road and sent back: after the second time in a day the bot leaves this road alone for three days (it would only be beaten again)
    $lost1 = (($b->mem['fday'][0] ?? -1) === $b->dayIndex()) ? (int)$b->mem['fday'][2] : 0;
    if ($lost1 > $lost0) { $k = $b->mem['beaten'][$routeId] ?? [-1, 0]; $k = $k[0] === $b->dayIndex() ? [$k[0], $k[1] + 1] : [$b->dayIndex(), 1]; $b->mem['beaten'] = [$routeId => $k];
        if ($k[1] >= 2) { $b->mem['unknown'][$routeId] = $b->dayIndex() - 2; $b->rec?->count($b, 'rb'); } }
    return 'back';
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
            if ($do === 'eat' && !empty($b->mem['plan_meals'][(int)($f['f']['item_id'] ?? 0)])) continue;   // a Meal the plan is keeping for one of Wren's stages is not eaten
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
    $did = false;
    $sq = fn(array $ts) => array_map(fn($t) => $t[0] . '-' . $t[1], $ts);
    if ($g['ready'] > 0 && $b->energy() >= 1) {
        $r = yield from $b->post('garden.php', ['do' => 'harvest_all'], 'garden:harvest_all'); $did = $did || $r['ok'];
        $g2 = yield from $b->evalReq('gvb_eval_garden'); if (is_array($g2) && !empty($g2['tiles'])) $g = $g2;
        if ((int)($g['hybrids'] ?? 0) > (int)($b->mem['hybrids'] ?? 0)) { $b->rec?->first($b, 'hybrid_seed_found', 'hybrid seeds so far: ' . $g['hybrids']); $b->rec?->count($b, 'hy', (int)$g['hybrids'] - (int)($b->mem['hybrids'] ?? 0)); }
        $b->mem['hybrids'] = (int)($g['hybrids'] ?? 0);
    }
    $unt = array_values(array_filter($g['tiles'], fn($t) => $t[2] === 'untilled')); $emp = array_values(array_filter($g['tiles'], fn($t) => $t[2] === 'empty'));
    $seedN = array_sum(array_column($g['seeds'], 1));
    $b->mem['garden'] = ['ready' => $g['ready'], 'growing' => $g['growing'], 'seeds' => $seedN];
    $b->mem['gb'] = ['buildable' => $g['buildable'] ?? [], 'bld' => $g['bld'] ?? [], 'pantry_cost' => (int)($g['pantry_cost'] ?? 0), 'day' => $b->dayIndex()];
    $b->mem['want_items'] = $g['want'] ?? [];
    if ($unt && $seedN > 0 && $b->energy() >= 2) {
        $n = min(count($unt), intdiv($b->energy(), 2), max(1, $seedN - count($emp)));
        if ($n > 0) { $r = yield from $b->post('garden.php', ['do' => 'batch', 'act' => 'till', 'sq' => $sq(array_slice($unt, 0, $n))], 'garden:till'); $did = $did || $r['ok']; if ($r['ok']) $emp = array_merge($emp, array_slice($unt, 0, $n)); }
    }
    // breeding: two parents of a hybrid side by side (a checkerboard of the two seeds), mastered pairs first
    if (!empty($g['pairs']) && count($emp) >= 2 && $b->energy() >= 2) {
        [$sa, $sb, $mastered] = $g['pairs'][0];
        $qa = 0; $qb = 0; foreach ($g['seeds'] as [$sid, $q]) { if ($sid === $sa) $qa = $q; if ($sid === $sb) $qb = $q; }
        $ea = array_values(array_filter($emp, fn($t) => ($t[0] + $t[1]) % 2 === 0)); $eb = array_values(array_filter($emp, fn($t) => ($t[0] + $t[1]) % 2 === 1));
        $na = min(count($ea), $qa, 3, intdiv($b->energy(), 2)); $nb = min(count($eb), $qb, 3, $b->energy() - $na);
        if ($na > 0 && $nb > 0) {
            $r1 = yield from $b->post('garden.php', ['do' => 'batch', 'act' => 'plant', 'sq' => $sq(array_slice($ea, 0, $na)), 'seed' => [$sa => (string)$na]], 'breeding:plant_pair');
            $r2 = yield from $b->post('garden.php', ['do' => 'batch', 'act' => 'plant', 'sq' => $sq(array_slice($eb, 0, $nb)), 'seed' => [$sb => (string)$nb]], 'breeding:plant_pair');
            if ($r1['ok'] && $r2['ok']) { $did = true; $b->rec?->first($b, 'breeding_pair_planted', $mastered ? 'both parents mastered' : 'parents not mastered yet'); }
            $used = array_merge(array_slice($ea, 0, $na), array_slice($eb, 0, $nb));
            $emp = array_values(array_filter($emp, fn($t) => !in_array($t, $used, true)));
            $seedN -= $na + $nb;
        }
    }
    if ($emp && $seedN > 0 && $b->energy() >= 1) {
        $poor = $b->mem['poor_seed'] ?? []; $day = $b->dayIndex();   // seeds the soil was too poor for: other seeds first for 10 days
        $seeds = $g['seeds']; usort($seeds, fn($x, $y) => ((($poor[$x[0]] ?? -99) > $day - 10) <=> (($poor[$y[0]] ?? -99) > $day - 10)) ?: $x[0] <=> $y[0]);
        [$sid1, $q1] = $seeds[0]; $n = min(count($emp), $b->energy(), $q1); $seed = [$sid1 => (string)$n];
        $ps = array_flip($b->mem['plan_seeds'] ?? []);   // the Seal plan: the area's crops and flowers not grown yet, two squares of each, before anything else
        $mine = array_values(array_filter($seeds, fn($x) => isset($ps[$x[0]]) && (($poor[$x[0]] ?? -99) <= $day - 10)));
        if ($mine) { $seed = []; $n = 0; $room = min(count($emp), $b->energy()); foreach ($mine as [$sid, $q]) { $k = min(2, $q, $room - $n); if ($k < 1) break; $seed[$sid] = (string)$k; $n += $k; } $sid1 = (int)array_key_first($seed); }
        $r = yield from $b->post('garden.php', ['do' => 'batch', 'act' => 'plant', 'sq' => $sq(array_slice($emp, 0, $n)), 'seed' => $seed], 'garden:plant'); $did = $did || $r['ok'];
        if ($r['ok']) $b->rec?->first($b, 'first_planting');
        elseif (str_contains((string)$r['msg'], 'richer soil')) $b->mem['poor_seed'][$sid1] = $day;
    }
    if ($g['thirsty'] > 0 && $b->energy() >= 1) { $r = yield from $b->post('garden.php', ['do' => 'water_all'], 'garden:water_all'); $did = $did || $r['ok']; }
    if ($g['weedy'] > 0 && $b->energy() >= 1) { $r = yield from $b->post('garden.php', ['do' => 'weed_all'], 'garden:weed_all'); $did = $did || $r['ok']; }
    // soil care: an improver on the poorest squares that can take one, mulch on bare beds, food scraps onto the compost heap
    $day = $b->dayIndex(); $no = $b->mem['soil_no'] ?? [];
    if (!empty($g['soil']) && !empty($g['feedable']) && $b->energy() >= 1 && ($no['soil'] ?? -9) !== $day) {
        [$iid, $q] = $b->pick($g['soil']); $n = min($q, count($g['feedable']), 6, max(1, $b->energy()));
        $r = yield from $b->post('garden.php', ['do' => 'batch', 'act' => 'soil', 'sq' => $sq(array_slice($g['feedable'], 0, $n)), 'item_id' => (string)$iid], 'soil:improve');
        if ($r['ok']) { $did = true; $b->rec?->first($b, 'soil_improved'); } else $b->mem['soil_no']['soil'] = $day;
    }
    if (!empty($g['mulch']) && !empty($g['mulchable']) && $b->energy() >= 1 && ($no['mulch'] ?? -9) !== $day) {
        [$iid, $q] = $b->pick($g['mulch']); $n = min($q, count($g['mulchable']), 6, max(1, $b->energy()));
        $r = yield from $b->post('garden.php', ['do' => 'batch', 'act' => 'mulch', 'sq' => $sq(array_slice($g['mulchable'], 0, $n)), 'item_id' => (string)$iid], 'soil:mulch');
        if ($r['ok']) { $did = true; $b->rec?->first($b, 'mulched'); } else $b->mem['soil_no']['mulch'] = $day;
    }
    if ((int)($g['scraps'] ?? 0) > 0 && isset($g['bld']['compost_bin']) && ($no['scraps'] ?? -9) !== $day) {
        $r = yield from $b->post('garden.php', ['do' => 'add_scraps'], 'compost:add_scraps');
        if ($r['ok']) { $did = true; $b->rec?->first($b, 'compost_heap_fed'); } else $b->mem['soil_no']['scraps'] = $day;
    }
    if ((isset($g['bld']['compost_bin']) || isset($g['bld']['beehive'])) && ($no['collect'] ?? -9) !== $day) {
        $r = yield from $b->post('garden.php', ['do' => 'collect_all'], 'compost:collect_all');
        $b->mem['soil_no']['collect'] = $day; $did = $did || $r['ok'];
    }
    return $did;
}
function gvb_a_garden_more(GvbBot $b): Generator
{
    $gb = $b->mem['gb'] ?? null; $day = $b->dayIndex(); $no = $b->mem['build_no'] ?? [];
    if ($gb && $b->atHome()) {
        $can = []; foreach ($gb['buildable'] as [$k, $cost]) $can[$k] = $cost;
        foreach (GVB_BUILD_PLAN[$b->role] ?? ['kitchen'] as $k) {
            if (!isset($can[$k]) || $can[$k] > $b->coins() - 30 || ($no[$k] ?? -99) > $day - 3) continue;
            $r = yield from $b->post('garden.php', ['do' => 'build', 'building' => $k], 'build:' . $k);
            if ($r['ok']) { $b->rec?->first($b, 'built_' . $k); $b->mem['gb']['buildable'] = array_values(array_filter($gb['buildable'], fn($x) => $x[0] !== $k)); $b->mem['gb']['bld'][$k] = [1, 0]; unset($b->mem['no_cat']); return true; }
            $b->mem['build_no'][$k] = $day;
            break;
        }
        // the Pantry: a Kitchen add-on (Petals and planks; the cook, the gardener and the stay-at-homes want it)
        if (isset($gb['bld']['kitchen']) && empty($gb['bld']['kitchen'][1]) && in_array($b->role, ['cook', 'gardener', 'homebody', 'generalist'], true) && $b->coins() >= $gb['pantry_cost'] + 30 && ($no['pantry'] ?? -99) < $day - 2) {
            $r = yield from $b->post('garden.php', ['do' => 'pantry_buy'], 'pantry:add_pantry');
            if ($r['ok']) { $b->rec?->first($b, 'pantry_added'); $b->mem['gb']['bld']['kitchen'][1] = 1; unset($b->mem['want_slugs']['timber-plank'], $b->mem['no_cat']); return true; }
            $b->mem['build_no']['pantry'] = $day;
            if (preg_match('~plank|timber~i', (string)$r['msg'])) $b->mem['want_slugs']['timber-plank'] = $day;   // it lacks the planks: make them at the workbench
        }
    }
    if (!empty($b->mem['no_cat']) && $b->rnd(2) === 0) return yield from gvb_crawl($b, 'garden.php?t=bld', 'garden_more', ['only' => ['build'], 'keep_petals' => 20]);   // a missing Kitchen or workbench: build it when the page offers it
    $page = $b->pick(['garden.php', 'garden.php?t=bld', 'garden.php?t=an', 'garden.php?t=help', 'garden.php?t=grow', 'yard.php', 'tend.php', 'residential.php', 'gnomebeds.php', 'rainbarrel.php', 'hollow.php']);
    return yield from gvb_crawl($b, $page, 'garden_more', ['deny' => ['water_all', 'harvest_all', 'batch', 'weed_all', 'replant_all', 'build', 'pantry_buy', 'add_scraps'], 'keep_petals' => 150]);
}
function gvb_a_stop(GvbBot $b, bool $jobsFirst = false, int $n = 2): Generator
{
    if ($b->onRoad()) return false;
    $r = yield from gvb_here($b);
    if ($b->onRoad()) return false;
    $c = gvb_cands($b, $r, 'stop', ['only' => ['local'], 'keep_petals' => 40]);
    // 3.0.05: a bed at the inn ends the day: the bot takes it only when its sleep profile says it is bedtime, has Petals to spare, and then one time in three
    $inn = array_values(array_filter($c, fn($x) => ($x[0]['f']['kind'] ?? '') === '_inn'));
    $c = array_values(array_filter($c, fn($x) => ($x[0]['f']['kind'] ?? '') !== '_inn'));
    if ($inn && $b->coins() >= 90 && gvb_sleep_call($b) === 'sleep' && $b->rnd(3) === 0) {
        [$f, $bt] = $b->pick($inn);
        if (strtok($f['a'], '?') === 'here.php') $f['a'] = 'town.php';
        $res = yield from gvb_submit_filled($b, $f, $bt, 'stopjob:inn');
        if ($res['ok']) { $b->rec?->count($b, 'sinn'); $b->rec?->first($b, 'first_inn_bed', 'at ' . ($b->st['loc_name'] ?? '')); unset($b->mem['herec']); return true; }
    }
    if ($b->energy() >= $b->emax()) $c = array_values(array_filter($c, fn($x) => !preg_match('~room_rest|woodstove_mitts~', (string)($x[0]['f']['kind'] ?? ''))));   // rest acts refuse a rested gnome
    $jobs = array_values(array_filter($c, fn($x) => str_starts_with((string)($x[0]['f']['kind'] ?? ''), '_job')));
    $acts = array_values(array_filter($c, fn($x) => !str_starts_with((string)($x[0]['f']['kind'] ?? ''), '_job')));
    if ($b->mem['job_missing'] ?? []) $b->rec?->first($b, 'job_goods_missing', mb_substr(implode(' | ', $b->mem['job_missing']), 0, 120) . ' at ' . ($b->st['loc_name'] ?? ''));
    $b->mem['here'] = ['loc' => (int)($b->st['location_id'] ?? 0), 'day' => $b->dayIndex(), 'jobs' => count($jobs), 'acts' => count($acts)];
    $did = false; $doneKinds = [];
    if ($jobsFirst) $n = max($n, 4);   // 3.0.05: three jobs at a stop (a hand-over or a work day each), so a job visit tries up to four steps
    for ($i = 0; $i < $n; $i++) {
        $pool = ($jobsFirst && $jobs) ? $jobs : ($acts ?: $jobs);
        if (!$jobsFirst && $jobs && $b->rnd(4) === 0) $pool = $jobs;
        $pool = array_values(array_filter($pool, fn($x) => empty($doneKinds[($x[0]['f']['kind'] ?? '') . ':' . ($x[0]['f']['job'] ?? '')])));   // one step per kind and per job (Repairs, Larder, Cheer each get their own)
        if (!$pool) { if ($jobsFirst && $acts) { $jobsFirst = false; continue; } break; }
        [$f, $bt] = $b->pick($pool); $kind = (string)($f['f']['kind'] ?? ''); $doneKinds[$kind . ':' . ($f['f']['job'] ?? '')] = 1;
        $isJob = str_starts_with($kind, '_job');
        $jobOf = (string)($f['f']['job'] ?? '');   // 3.0.05 stop jobs v2: repairs / larder / cheer ('' for _job_deliver, a thing carried here)
        $key = $isJob ? 'stopjob:' . substr($kind, 5) . ($jobOf !== '' ? ':' . $jobOf : '') : 'stop:act:' . $kind;
        if (strtok($f['a'], '?') === 'here.php') $f['a'] = 'town.php';   // the stop's act forms carry no action; the page script posts them to data-post = town.php
        $res = yield from gvb_submit_filled($b, $f, $bt, $key);
        if ($res['ok']) {
            $did = true;
            if ($isJob) {
                // gather / bring / work / find (search) / deliver, per job: jb jw js jd, and jl* for Larder and jc* for Cheer (coverage: tools/bots/COVERAGE.md "Stop jobs v2")
                $step = ['_job_bring' => 'jb', '_job_work' => 'jw', '_job_search' => 'js', '_job_deliver' => 'jd'][$kind] ?? 'jw';
                $b->rec?->count($b, $step);
                if (in_array($jobOf, ['larder', 'cheer'], true)) $b->rec?->count($b, $step . ($jobOf === 'larder' ? 'L' : 'C'));
                $b->rec?->first($b, 'first_stop_job', $kind . ($jobOf !== '' ? ' ' . $jobOf : '') . ' at ' . ($b->st['loc_name'] ?? ''));
                if ($kind === '_job_bring' && $jobOf === 'cheer') $b->rec?->first($b, 'first_cheer_found', 'at ' . ($b->st['loc_name'] ?? ''));
                if ($kind === '_job_deliver') { $b->rec?->first($b, 'first_cheer_delivered', 'at ' . ($b->st['loc_name'] ?? '')); unset($b->mem['carry_to']); }
            } elseif ($kind === '_rest') {
                $b->rec?->count($b, 'srest');   // the stop's nap (once a game day, counts toward nap_max_per_day)
            }
        }
        // the remembered page is used up for this act (most acts are once a visit); a refusal or a job step means the page has changed: look again next time
        if (!$res['ok'] || $isJob) unset($b->mem['herec']);
        elseif (isset($b->mem['herec'])) $b->mem['herec'][2] = array_values(array_filter($b->mem['herec'][2], fn($x) => ($x['f']['kind'] ?? '') !== $kind));
        if ($b->onRoad() || $b->energy() <= 0) break;
    }
    return $did;
}
function gvb_a_folk(GvbBot $b): Generator
{
    if ($b->onRoad() || ($b->st['loc_kind'] ?? '') !== 'village') return false;
    $h = yield from gvb_here($b);
    $ids = $h['folk'];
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
/**
 * The trader's orders: what a sensible trading gnome does with the townsfolk orders on the boards it can reach (Mossbottom's from anywhere, its own town's in a market town).
 * Orders pay orders_pay_percent (150%) of the goods' base price and more for harder ones, where a shop pays 45-80% of it and sells for about 100-140%: so goods an order
 * asks for are kept back from the shop, a filled order is delivered, dried flowers on the rack are taken down, and an order's goods (or the cut flowers a dried-flower order
 * needs) are bought off a reachable shelf only when the order pays at least 1.4 times what they cost. Returns ['did', 'hold' => [item => qty], 'buy' => [] or [shop, stock row, item, qty, qty to hang to dry]].
 */
function gvb_trader_orders(GvbBot $b, GvbMap $map): Generator
{
    $out = ['did' => false, 'hold' => [], 'buy' => []];
    $o = yield from $b->evalReq('gvb_eval_orders', ['far' => implode(',', array_keys($b->mem['far_orders'] ?? []))]);
    if (!is_array($o) || !isset($o['orders'])) return $out;
    foreach ($o['orders'] as $or) if ($or[3] === 'far' && $or[4] > 0 && !$or[7]) $b->mem['far_orders'][$or[4]] = max((int)($b->mem['far_orders'][$or[4]] ?? 0), (int)$or[5]);   // 3.0.04: goods only another area sells: remembered, bought at that area's shop, delivered on the way back
    if (($o['rack'][1] ?? 0) > 0) {   // dry bundles ready: take them down (the order check below then sees them)
        $r = yield from $b->post('inventory.php?tab=arrange&t=dry', ['do' => 'dry_all'], 'arrange:dry_all');
        if ($r['ok']) { $out['did'] = true; $o = yield from $b->evalReq('gvb_eval_orders'); if (!is_array($o) || !isset($o['orders'])) return $out; }
    }
    $racksFree = max(0, (int)($o['rack'][2] ?? 0) - (int)($o['rack'][0] ?? 0)); $perRack = max(1, (int)($o['rack'][3] ?? 1));
    $src = []; foreach ($o['src'] ?? [] as [$shop, $stock, $iid, $price, $left]) if (isset($map->shops[$shop]) && (!isset($src[$iid]) || $price < $src[$iid][2])) $src[$iid] = [$shop, $stock, $price, $left];   // cheapest reachable shelf per item
    $coins = $b->coins();
    foreach ($o['orders'] as [$town, $hub, $npc, $kind, $iid, $qty, $have, $enough, $pay, $daysLeft, $cut, $cutHave]) {
        if ($enough) {
            $res = yield from $b->post('town.php' . ($hub ? '?hub=1' : ''), ['do' => 'order', 'npc' => (string)$npc] + ($hub ? ['hub' => '1'] : []), 'town:order');
            if ($res['ok']) { $out['did'] = true; $b->rec?->first($b, 'trader_order_' . $kind); unset($b->mem['far_orders'][$iid]); continue; }
        }
        if (!$cut) {   // crops, preserves, dishes: kept back from the shop; bought only off a shelf
            if ($iid <= 0) continue;
            $out['hold'][$iid] = ($out['hold'][$iid] ?? 0) + $qty;
            $need = $qty - $have;
            if ($out['buy'] || !isset($src[$iid])) continue;
            [$shop, $stock, $price, $left] = $src[$iid];
            if ($need < 1 || $need > $left || $price * $need * 10 > $pay * 7 || $price * $need > $coins - 60) continue;   // worth it: the order pays at least 1.4x the goods
            $out['buy'] = [$shop, $stock, $iid, $need, 0];
            continue;
        }
        // dried flowers: cut flowers hang one sleep on the rack (dry_hours); what is drying or held already counts
        $need = max(0, $qty - $have - (int)($o['drying'][$cut] ?? 0));
        $useCut = min($cutHave, $need); $buyN = $need - $useCut;
        if ($useCut > 0) $out['hold'][$cut] = ($out['hold'][$cut] ?? 0) + $useCut;
        if ($need < 1 || $racksFree < 1 || $daysLeft < 3 || $need > $perRack) continue;   // a free rack and the time to dry and come back
        if ($buyN < 1) {   // all held: hang them now
            $res = yield from $b->post('inventory.php?tab=arrange&t=dry', ['do' => 'dry', 'item_id' => (string)$cut, 'qty' => (string)$need], 'arrange:dry');
            if ($res['ok']) { $out['did'] = true; $racksFree--; $b->rec?->first($b, 'trader_dry_for_order'); }
            continue;
        }
        if ($out['buy'] || !isset($src[$cut])) continue;
        [$shop, $stock, $price, $left] = $src[$cut];
        if ($buyN > $left || $price * $buyN * 10 > $pay * 7 || $price * $buyN > $coins - 60) continue;
        $out['buy'] = [$shop, $stock, $cut, $buyN, $need];
    }
    if (!$out['buy']) foreach ($b->mem['far_orders'] ?? [] as $iid => $qty) {   // standing at the shop of a far order's goods: buy them for the trip back
        if (!isset($src[$iid])) continue;
        [$shop, $stock, $price, $left] = $src[$iid];
        if ($qty > $left || $price * $qty > $coins - 60) continue;
        $out['buy'] = [$shop, $stock, $iid, $qty, 0]; $out['hold'][$iid] = ($out['hold'][$iid] ?? 0) + $qty; break;
    }
    return $out;
}
function gvb_a_shop(GvbBot $b, GvbMap $map, string $mode = 'both'): Generator
{
    if ($b->onRoad()) return false;
    $here = (int)($b->st['location_id'] ?? 0);
    $ids = []; foreach ($map->shops as $id => [$loc, $type]) if ($loc === $here) $ids[] = $id;
    if (!$ids || $b->rnd(5) === 0) foreach ($map->shops as $id => [$loc, $type]) if (($map->locs[$loc]['k'] ?? '') === 'hub') $ids[] = $id;   // Mossbottom's shops can be used from anywhere (the place bar's Mossbottom tab)
    if (!$ids) return false;
    $sid = $b->pick($ids); $did = false;
    $tr = ['hold' => [], 'buy' => []];
    if ($b->role === 'trader') { $tr = yield from gvb_trader_orders($b, $map); $did = $tr['did']; if ($tr['buy']) $sid = $tr['buy'][0]; }   // an order's goods on a reachable shelf: that shop
    $type = $map->shops[$sid][1];
    yield from $b->get('shop.php?id=' . $sid);   // walking in: the page itself restocks the shelves when the shop's timer has run out (shop_restock is called by the page view only)
    $s = yield from $b->evalReq('gvb_eval_shop', ['shop' => $sid]);
    if (!is_array($s) || empty($s['open'])) return false;
    $day = $b->dayIndex();
    if ($mode !== 'buy' && !empty($s['sell'])) {
        $keep = ['produce' => in_array($b->role, ['cook', 'homebody'], true) ? 6 : 2, 'forage' => in_array($b->role, ['cook', 'mender'], true) ? 8 : 3, 'part' => in_array($b->role, ['mender', 'fighter'], true) ? 6 : 2, 'flower' => 1, 'food' => 4];
        $qty = []; $n = 0;
        $planKeep = isset(GVB_PLAN_ROLES[$b->role]) ? GVB_PLAN_KEEP : (!empty($b->mem['want_slugs']['timber-plank']) ? ['pine-log', 'birch-log', 'oak-log', 'driftwood', 'timber-plank'] : []);
        foreach ($s['sell'] as $srow) {
            [$iid, $have, $each, $base, $cat] = $srow;
            if (in_array($srow[5] ?? '', $planKeep, true) || !empty($b->mem['plan_meals'][(int)$iid])) continue;   // what a plan of the bot's own needs is not sold
            $spare = $have - max($keep[$cat] ?? 99, (int)($tr['hold'][(int)$iid] ?? 0));   // the trader keeps what an open order on a board it can reach asks for
            if ($spare <= 0 || $each <= 0) continue;
            if ($b->role === 'trader' && $base > 0) {   // the trader sells a thing only when today's price is at least what it has usually seen for that kind of thing
                $pct = $each / $base; $avg = (float)($b->mem['pct'][$cat] ?? $pct);
                $b->mem['pct'][$cat] = round($avg * 0.9 + $pct * 0.1, 4);
                if ($pct < $avg * 0.98 && $have < 40) { $b->rec?->count($b, 'held'); continue; }
            }
            $qty[$iid] = (string)$spare; if (++$n >= 12) break;
        }
        if ($qty) { $res = yield from $b->post('shop.php?id=' . $sid . '&tab=sell', ['do' => 'sell', 'qty' => $qty], 'shop:sell'); $did = $did || $res['ok']; }
    }
    if ($tr['buy'] && $tr['buy'][0] === $sid) {   // the trader: an order's goods, bought only when the order pays well over what they cost
        [, $stockId, $iid, $n, $toDry] = $tr['buy'];
        $res = yield from $b->post('shop.php?id=' . $sid, ['do' => 'buy', 'qty' => [$stockId => (string)$n]], 'shop:buy:' . $type);
        $did = $did || $res['ok'];
        if ($res['ok'] && $toDry) { $r2 = yield from $b->post('inventory.php?tab=arrange&t=dry', ['do' => 'dry', 'item_id' => (string)$iid, 'qty' => (string)$toDry], 'arrange:dry'); if ($r2['ok']) $b->rec?->first($b, 'trader_dry_for_order'); }
        if ($res['ok']) $b->rec?->first($b, 'trader_buy_for_order');
        return $did;
    }
    if ($mode !== 'sell' && $b->coins() > 60 && !empty($s['stock']) && ($b->mem['shop_no'][$sid] ?? -9) !== $day) {
        $budget = intdiv($b->coins() * 3, 10); $want = array_flip(array_merge($b->mem['want_items'] ?? [], $b->mem['plan_seeds'] ?? []));
        $seedsLow = (int)($b->mem['garden']['seeds'] ?? 99) < 6;
        $pick = []; $needAxe = !empty($b->mem['want_slugs']['timber-plank']) && empty($b->mem['axe']);
        foreach ($s['stock'] as $row) { [$stock, $iid, $price, $left, $cat] = $row; if ($price > $budget || $left < 1) continue; $score = isset($want[$iid]) ? 0 : ($cat === 'seed' && $seedsLow ? 1 : 2);
            if ($needAxe && (str_contains((string)($row[5] ?? ''), 'axe') || ($row[5] ?? '') === 'hatchet') && $cat === 'tool') { $score = -1; $left = 1; }   // planks need logs, logs need an axe
            if ($score < 2 || $b->role !== 'trader') $pick[] = [$score, $price, $stock, $cat, $left]; }   // the trader buys only what it will use: shops sell dearer than they buy back (sell_price never beats shop_buy_floor), so a thing bought to sell again only loses
        if ($pick) {
            usort($pick, fn($x, $y) => $x[0] <=> $y[0] ?: $x[1] <=> $y[1] ?: $x[2] <=> $y[2]);
            $best = $pick[0][0] < 2 ? $pick[0] : $b->pick($pick);   // a wanted seed first; else anything affordable on the shelf (so every kind of shop gets used)
            $n = $best[0] < 2 ? max(1, min(3, $best[4], intdiv($budget, max(1, $best[1])))) : 1;
            $res = yield from $b->post('shop.php?id=' . $sid, ['do' => 'buy', 'qty' => [$best[2] => (string)$n]], 'shop:buy:' . $type);
            $did = $did || $res['ok'];
            if ($res['ok'] && $best[0] === -1) { $b->mem['axe'] = 1; $b->rec?->first($b, 'axe_bought'); }
            if (!$res['ok']) $b->mem['shop_no'] = [$sid => $day];
        }
    }
    return $did;
}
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
    $no = $b->mem['no_cat'] ?? []; $day = $b->dayIndex();
    $can = array_values(array_filter($can, fn($x) => ($no[$x[1]] ?? -99) < $day - 2));   // a table the game said this gnome has not got yet (no Kitchen...): try again in 3 days
    // planned: what the bot is short of for a plan of its own (planks for the Pantry) first; then the role's kind of recipe; then the dish that gives most for its energy
    $wantSlugs = $b->mem['want_slugs'] ?? [];
    $pref = array_values(array_filter($can, fn($x) => isset($wantSlugs[$x[2]])));
    if (!$pref && $cats) $pref = array_values(array_filter($can, fn($x) => in_array($x[1], $cats, true)));
    if ($pref) $can = $pref;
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
function gvb_a_jobs(GvbBot $b, ?GvbMap $map = null): Generator
{
    $page = $b->pick(['jobs.php', 'jobs.php', 'jobs.php?t=requests', 'jobs.php?t=journey', 'jobs.php?t=jobs&p=weekly']);
    $r = yield from $b->get($page);
    $c = gvb_cands($b, $r, 'jobs', ['deny' => ['reroll', 'abandon'], 'only_pages' => ['jobs.php', 'town.php', 'book.php', 'journey.php']]);
    $claim = array_values(array_filter($c, fn($x) => !in_array($x[0]['f']['do'] ?? '', ['take'], true)));
    $did = false;
    foreach (array_slice($claim, 0, 2) as [$f, $bt, $key]) { $res = yield from gvb_submit_filled($b, $f, $bt, $key); if ($res['ok']) { $did = true; $b->rec?->first($b, 'job_step_' . ($f['f']['do'] ?? 'claim')); } }
    if ($did) return true;
    $take = array_values(array_filter($c, fn($x) => ($x[0]['f']['do'] ?? '') === 'take'));
    $day = $b->dayIndex(); $taken = (($b->mem['jobs_taken'][0] ?? -1) === $day) ? (int)$b->mem['jobs_taken'][1] : 0;
    if (!$take || $taken >= 2) return false;
    $kinds = GVB_JOB_KINDS[$b->role] ?? []; $tpl = $map?->tpl ?? [];
    $good = array_values(array_filter($take, fn($x) => in_array($tpl[(int)($x[0]['f']['tpl'] ?? 0)] ?? '', $kinds, true)));
    usort($good, fn($x, $y) => array_search($tpl[(int)$x[0]['f']['tpl']] ?? '', $kinds, true) <=> array_search($tpl[(int)$y[0]['f']['tpl']] ?? '', $kinds, true));
    [$f, $bt, $key] = $good ? $good[0] : $b->pick($take);
    $res = yield from gvb_submit_filled($b, $f, $bt, $key);
    if ($res['ok']) { $b->mem['jobs_taken'] = [$day, $taken + 1]; $k = (string)($tpl[(int)($f['f']['tpl'] ?? 0)] ?? ''); if (isset(GVB_JOB_ACT[$k])) $b->mem['job_focus'] = [$day, GVB_JOB_ACT[$k], $k]; }
    return $res['ok'];
}
/** Jigsaw free play, through the endpoint the page's script calls (puzzles_api.php pstart / pfinish). The skill model is fixed: the bot always solves, in 5 to 10 real seconds a piece
 *  (the game refuses under 0.4 s a piece), with up to a fifth more drops than pieces; one go in ten is left unfinished. The time passes on the bot's fake real clock, not on the game clock. */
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
function gvb_a_wander(GvbBot $b, int $depth = 2, int $gathers = 1, string $tool = ''): Generator
{
    if ($b->onRoad() || $b->energy() < 2) return false;
    $res = yield from gvb_adv($b, ['do' => 'explore'], 'explore:start');
    if (!$res['ok'] && str_contains((string)$res['msg'], 'tending shift')) yield from gvb_end_shift($b);
    if (!$res['ok'] || !$b->onRoad()) return false;
    $b->rec?->first($b, 'first_wander');
    $b->mem['wander'] = ['depth' => $depth, 'g' => $gathers, 'visit' => $tool === '' ? 1 : 0, 'tool' => $tool];
    for ($i = 0; $i < 60 && $b->onRoad(); $i++) { if (gvb_test_trap($b)) return true; $ok = yield from gvb_act_road_step($b, ['depth' => $depth]); if (!$ok) break; }
    if ($b->onRoad() && ($b->st['exp']['kind'] ?? '') === 'explore' && ($b->st['exp']['enc'] ?? '') === '') { yield from gvb_adv($b, ['do' => 'return'], 'explore:return'); }
    if (!$b->onRoad() && !empty($b->st['back'])) yield from gvb_a_place($b);   // standing at the place it found: use it (and come back to the road)
    return true;
}
function gvb_a_place(GvbBot $b, ?array $only = null): Generator
{
    if ($b->onRoad()) return false;
    $h = yield from gvb_here($b, ($b->mem['herec'][3] ?? 1) > 0);   // a page just loaded and not used yet is fresh enough
    $c = gvb_cands($b, $h, 'place', ['pages' => ['adventure.php' => 1], 'deny' => ['local', 'trail_resume', 'repair_drop', 'explore_back', 'explore_road'], 'only_pages' => ['adventure.php', 'landmark.php']]);
    $order = match ($b->role) {
        'mender' => ['repair_hand', 'repair_work', 'repair_start', 'repair_vigil', 'wonder', 'rest', 'delve'],
        'fighter' => ['lair', 'delve', 'wonder', 'repair_work', 'repair_start', 'rest'],
        'explorer' => ['delve', 'wonder', 'lair', 'repair_start', 'repair_work', 'stay', 'rest'],
        'generalist' => $b->rnd(2) ? ['delve', 'lair', 'wonder', 'repair_work', 'repair_hand', 'repair_start', 'rest', 'buy', 'stay'] : ['repair_work', 'repair_hand', 'repair_start', 'wonder', 'delve', 'lair', 'buy', 'rest'],
        default => ['wonder', 'rest', 'buy', 'repair_start', 'repair_work', 'stay'],
    };
    if ($only) $order = $only;
    $hurt = ($b->st['hp_max'] ?? 0) > 0 && (int)$b->st['hp'] * 2 < (int)$b->st['hp_max'];
    $did = false; $no = $only ? [] : ($b->mem['place_no'] ?? []);
    foreach ($order as $do) {
        if ($hurt && in_array($do, ['lair', 'delve'], true)) continue;
        $pool = array_values(array_filter($c, fn($x) => (($x[1][0] === 'do' ? $x[1][1] : ($x[0]['f']['do'] ?? '')) === $do) && ($no[($b->st['location_id'] ?? 0) . ':' . $do] ?? -99) < $b->dayIndex() - 2));
        if (!$pool) continue;
        [$f, $bt] = $pool[0];
        $res = yield from gvb_submit_filled($b, $f, $bt, 'place:' . $do);
        if (!$res['ok']) { $b->mem['place_no'][($b->st['location_id'] ?? 0) . ':' . $do] = $b->dayIndex(); if (count($b->mem['place_no']) > 40) $b->mem['place_no'] = array_slice($b->mem['place_no'], -20, null, true); continue; }
        $did = true;
        if (str_starts_with($do, 'repair')) $b->rec?->first($b, 'landmark_' . $do, (string)($b->st['loc_name'] ?? ''));
        if ($b->onRoad()) {   // inside a delve or a lair: play it to its end
            $kind = (string)($b->st['exp']['kind'] ?? ''); $b->rec?->first($b, 'entered_' . $kind, (string)($b->st['loc_name'] ?? ''));
            for ($i = 0; $i < 120 && $b->onRoad(); $i++) { if (gvb_test_trap($b)) break; $ok = yield from gvb_act_road_step($b, []); if (!$ok) break; }
        }
        break;
    }
    unset($b->mem['herec']);
    // came here off the path: back to the road it left (the page's "back to the road" button)
    if (!$b->onRoad() && !empty($b->st['back']) && (int)$b->st['back'] === (int)($b->st['location_id'] ?? 0)) yield from gvb_adv($b, ['do' => 'explore_road'], 'explore:back_to_road');
    return $did;
}
/** POST to the road page. The reply also carries the fight board when a creature stands in the way (saves the separate look). */
/** Gather with one of the tools the gnome carries (hands, axe, pick, net...): the axe first when it is after planks, otherwise any. A tool the game says finds nothing on this trip is not tried there again. */
function gvb_gather(GvbBot $b, string $key): Generator
{
    $id = (int)($b->st['exp']['id'] ?? 0); if (($b->mem['tool_no'][0] ?? 0) !== $id) $b->mem['tool_no'] = [$id, []];
    $tools = array_values(array_diff($b->st['tools'] ?? ['forage'], $b->mem['tool_no'][1])) ?: ['forage'];
    if (in_array('axe', $b->st['tools'] ?? [], true)) $b->mem['axe'] = 1;
    $tool = in_array('axe', $tools, true) && !empty($b->mem['want_slugs']['timber-plank']) && $b->rnd(3) > 0 ? 'axe' : $b->pick($tools);
    if (!empty($b->mem['job_missing']) && in_array('forage', $tools, true) && $b->rnd(2) === 0) $tool = 'forage';   // 3.0.05: gather for the stop jobs' goods
    $forced = ($b->st['exp']['kind'] ?? '') === 'explore' ? (string)($b->mem['wander']['tool'] ?? '') : '';
    if ($forced !== '') { if (in_array($forced, $b->mem['tool_no'][1], true)) { $b->mem['wander']['g'] = 0; return ['ok' => false, 'msg' => 'nothing here for the ' . $forced]; } $tool = $forced; }   // a planned gathering trip: the tool the plan is after
    $r = yield from gvb_adv($b, ['do' => 'gather', 'tool' => $tool], $key . ($tool === 'forage' ? '' : ':' . $tool));
    if (!$r['ok'] && $tool !== 'forage') $b->mem['tool_no'][1][] = $tool;
    return $r;
}
function gvb_adv(GvbBot $b, array $fields, string $key): Generator
{
    return yield from $b->post('adventure.php', $fields, $key, ['fight_next' => gvb_fight_policy($b)]);
}
/** What the bot has learnt about rests from the game's own replies (no rule is assumed): the share of full energy the n-th nap of a game day gave, and what a sleep at a given hour gave. */
function gvb_rest_learn(GvbBot $b, bool $nap, int $e0, int $at, int $gd0): void
{
    $max = $b->emax(); $e1 = $b->energy(); $capped = $e1 >= $max;
    if ($nap) {
        $i = (($b->mem['naps'][0] ?? -1) === $gd0) ? (int)$b->mem['naps'][1] : 0;
        $b->mem['naps'] = [$gd0, $i + 1];
        $f = round(($e1 - $e0) / $max, 3); $k = min($i, 5);
        if (!$capped || $f > ($b->mem['nap_g'][$k] ?? 0)) $b->mem['nap_g'][$k] = $f;
    } else {
        $h = min(40, intdiv($at, 60));
        if ($e1 > $e0 || !$capped) $b->mem['sleep_g'][$h] = round($e1 / $max, 3);
        $b->mem['wake'] = $b->minute();
    }
}
/** One rest POST (a form of the page, or the same fields sent straight). True when the clock moved. A refused nap is remembered for the rest of the game day. */
function gvb_rest_post(GvbBot $b, string $k, bool $nap, ?array $fb, bool $offered): Generator
{
    $e0 = $b->energy(); $at = $b->minute(); $t0 = $b->tick(); $home0 = $b->atHome(); $gd0 = (int)($b->st['game_day'] ?? 0);
    $res = $fb ? yield from $b->submit($fb[0], $fb[1], 'sleep:' . $k) : yield from $b->post('hovel.php', ['back' => 'today', 'do' => $k], 'sleep:' . $k);
    if ($b->tick() !== $t0) {
        $b->rec?->sleep($b, $k, $nap, $e0, $b->energy(), $b->tick() - $t0, $at);
        if (!$nap) $b->rec?->sleepRow($b, $k, $at, $e0, $b->energy(), $b->emax(), trim(implode(' ', (array)($res['oks'] ?? [])) ?: (string)($res['msg'] ?? '')));
        gvb_rest_learn($b, $nap, $e0, $at, $gd0);
        if (!$nap && !$home0) $b->rec?->first($b, 'sleep_away_from_home', $k . ' at ' . ($b->st['loc_name'] ?? ''));
        if (!$nap) $b->rec?->first($b, 'first_sleep', $k);
        return true;
    }
    if ($nap && $offered && !$res['ok']) { $b->mem['nap_no'] = [$gd0, mb_substr((string)$res['msg'], 0, 80)]; $b->rec?->count($b, 'nr'); $b->rec?->first($b, 'nap_refused', (string)$res['msg']); }
    return false;
}
/** Can the bot still ask for a nap this game day? (No, once the game has refused one today.) */
function gvb_nap_ok(GvbBot $b): bool
{
    $gd = (int)($b->st['game_day'] ?? 0);
    if (($b->mem['nap_no'][0] ?? -1) === $gd) return false;
    // 3.0.04: the game allows 2 naps a game day; the bot reads its own count from the page state and stops asking (no loop on refusals)
    return !(isset($b->st['nap_day'], $b->st['nap_count']) && (int)$b->st['nap_day'] === $gd && (int)$b->st['nap_count'] >= 2);
}
/** Go to bed (or nap). Uses the rest options the game offers where the bot stands. Returns true when the clock moved. */
/** One fight, from the first board to the end. Returns 'won', 'lost', 'fled' or 'stuck'. */
/** Deal with whatever the road shows next: a fight, a choice, the trail. Most steps are sent without loading the page first (the game checks every move itself); when such a move changes nothing the bot looks at the page (gvb_act_road_look). */
/** Step off the trail and explore the wilds (the wander): gather, go deeper, visit a place it finds, come back. */
/** The page of the place the bot stands at, as far as it matters to the bot (act, landmark and road forms; the villagers' ids). Looked at once per visit and day, then remembered for a few uses. */
function gvb_here(GvbBot $b, bool $fresh = false): Generator
{
    $loc = (int)($b->st['location_id'] ?? 0); $day = $b->dayIndex(); $c = $b->mem['herec'] ?? null;
    if (!$fresh && $c && $c[0] === $loc && $c[1] === $day && $c[3] < 8) { $b->mem['herec'][3]++; return ['forms' => $c[2], 'folk' => $c[4], 'cached' => 1]; }
    $r = yield from $b->get('here.php', ['grep' => ['folk' => '~stopfolk\.php\?folk=(\d+)~', 'miss' => '~Still missing: ([^<]+)<~', 'carry' => '~Hand it over there: the card is in Do here at ([^<]+?)\.</p>~']]);
    $b->mem['job_missing'] = array_values(array_unique($r['grep']['miss'][1] ?? []));   // 3.0.05: what the Larder / Cheer / repair cards still lack ("2 Pineapple, 1 Sea Grapes"): the wander gathers forage while it is not empty
    if (!empty($r['grep']['carry'][1][0])) $b->mem['carry_to'] = [html_entity_decode((string)$r['grep']['carry'][1][0], ENT_QUOTES), $b->dayIndex()];   // 3.0.05: a Cheer thing waits to be carried to a named stop (plan.php steers there)
    $forms = [];
    foreach ($r['forms'] ?? [] as $f) { $pg = strtok($f['a'], '?'); if (in_array($pg, ['here.php', 'town.php', 'landmark.php', 'adventure.php', 'sidequest.php'], true) && ($pg === 'sidequest.php' || !in_array($f['f']['do'] ?? '', ['start', 'explore', 'travel'], true))) { unset($f['f']['csrf'], $f['f']['_n']); $forms[] = $f; } }
    $folk = array_values(array_unique($r['grep']['folk'][1] ?? []));
    if (!$b->onRoad()) $b->mem['herec'] = [(int)($b->st['location_id'] ?? 0), $day, $forms, 0, $folk];
    return ['forms' => $forms, 'folk' => $folk, 'cached' => 0];
}
/** A lair, a delve, a wonder, a haven or a ruin the bot stands at: the landmark's own actions (go in, try the wonder, rest, repair), by what the role is after. */
const GVB_BUILD_PLAN = [   // what each role builds in its garden, in this order, as soon as the garden level and the Petals allow it
    'cook' => ['kitchen', 'tool_shed', 'rain_barrel', 'compost_bin', 'beehive'],
    'gardener' => ['rain_barrel', 'compost_bin', 'worm_farm', 'kitchen', 'root_cellar', 'beehive', 'greenhouse'],
    'palkeeper' => ['snail_jar', 'kitchen', 'ladybird_lodge', 'frog_pond', 'quail_coop', 'butterfly_bush'],
    'homebody' => ['kitchen', 'snail_jar', 'rain_barrel', 'compost_bin', 'beehive'],
    'generalist' => ['kitchen', 'rain_barrel', 'tool_shed', 'compost_bin', 'snail_jar', 'worm_farm', 'root_cellar'],
    'mender' => ['tool_shed', 'kitchen'], 'trader' => ['kitchen', 'rain_barrel'], 'townsfolk' => ['kitchen'], 'fighter' => ['kitchen'], 'explorer' => ['kitchen'],
];
const GVB_JOB_KINDS = [   // the job kinds a role can finish by its own play (others are taken only when nothing else is offered)
    'gardener' => ['harvest', 'harvest_crop', 'water', 'deliver_crop', 'grade'], 'homebody' => ['harvest', 'water', 'harvest_crop', 'deliver_crop', 'craft'],
    'cook' => ['cook', 'deliver_dish', 'craft', 'harvest'], 'fighter' => ['defeat', 'deliver_part', 'gather'], 'explorer' => ['gather', 'defeat', 'deliver_gather', 'deliver_part'],
    'mender' => ['craft', 'gather', 'deliver_gather', 'rebuild'], 'trader' => ['deliver_crop', 'deliver_part', 'deliver_gather', 'deliver_dish', 'harvest'],
    'palkeeper' => ['harvest', 'water', 'gather'], 'townsfolk' => ['deliver_crop', 'gather', 'harvest', 'craft'], 'generalist' => ['harvest', 'gather', 'defeat', 'water', 'craft', 'cook', 'deliver_crop', 'deliver_part'],
];
const GVB_JOB_ACT = ['harvest' => 'garden', 'harvest_crop' => 'garden', 'water' => 'garden', 'grade' => 'garden', 'deliver_crop' => 'jobs', 'deliver_dish' => 'jobs', 'deliver_part' => 'jobs', 'deliver_gather' => 'jobs', 'cook' => 'craft', 'craft' => 'craft', 'gather' => 'wander', 'defeat' => 'wander', 'rebuild' => 'place'];
/** The other garden tabs: the role's next building (and the Kitchen's Pantry), else animals, helpers, expanding, the yard. */
/** The rest stop the bot stands in: its acts, or (with $jobs) its repair job first. */
/** Villagers of the village the bot stands in (the folk overlay): chat, gifts, errands, deliveries. */
/** A shop where the bot stands: it reads the shelf and its own satchel with today's prices (what the two tabs list), sells what the role has no use for, buys what it needs. */
/** Kitchen, pantry and the craft tables: collect what is done, then make something the stock allows. $cats = recipe categories to prefer. */
/** Tasks: hand in or claim what is done; take a job the role can finish (at most two a day) and lean the day toward it. */
function gvb_a_jigsaw(GvbBot $b): Generator
{
    $day = $b->dayIndex();
    if (($b->mem['jig_no'] ?? -9) === $day) return false;
    $r = yield from $b->get('jigsaw.php', ['grep' => ['pic' => '~"id":"([a-z0-9][a-z0-9_-]*)","title"~']]);
    $pics = array_values(array_unique($r['grep']['pic'][1] ?? []));
    if (!$pics) { $b->mem['jig_no'] = $day; return false; }
    $roll = $b->rnd(100); $tier = $roll < 45 ? 'easy' : ($roll < 85 ? 'advanced' : 'expert'); $pieces = ['easy' => 24, 'advanced' => 96, 'expert' => 216][$tier];
    $secs = $pieces * (5 + $b->rnd(6));
    $pic = $b->pick($pics);
    $o = ['ajax' => 'fetch', 'json' => 1];
    $res = yield from $b->post('puzzles_api.php', ['do' => 'pstart', 'pic' => $pic, 'tier' => $tier], 'jigsaw:start:' . $tier, $o);
    $token = (string)($res['json']['token'] ?? '');
    if (!$res['ok'] || $token === '') { $b->mem['jig_no'] = $day; return false; }
    if ($b->rnd(10) === 0) { $b->rec?->count($b, 'jig_left'); return true; }   // put down unfinished
    if (!$b->spend($secs + 40)) { $b->mem['jig_no'] = $day; return true; }       // no time left today for a puzzle this size
    $res = yield from $b->post('puzzles_api.php', ['do' => 'pfinish', 'token' => $token, 'drops' => (string)($pieces - 1 + $b->rnd(max(1, intdiv($pieces, 5))))], 'jigsaw:finish:' . $tier, $o);
    if ($res['ok']) { $b->rec?->first($b, 'jigsaw_solved_' . $tier, $pic . ' in ' . $secs . ' s'); if (!empty($res['json']['ppal'])) $b->rec?->first($b, 'puzzle_pal_released', $pic); }
    return $res['ok'];
}
/** Cat Fish through the endpoint its page script calls (catfish_api.php): a tick with a batch of taps, as the script sends every 30 seconds while the page is open.
 *  The model: 20 taps a batch, none on the rod's fish, none far. The page's own forms (adopt, buy, shows...) are used by the pals crawl. */
function gvb_a_catfish(GvbBot $b): Generator
{
    $day = $b->dayIndex();
    if (($b->mem['cf_no'] ?? -9) === $day) return false;
    $o = ['ajax' => 'fetch', 'json' => 1]; $did = false;
    for ($i = 0; $i < 2; $i++) {
        $seq = (int)($b->mem['cf_seq'] ?? 0) + 1; $b->mem['cf_seq'] = $seq;
        if (!$b->spend(30)) break;
        $res = yield from $b->post('catfish_api.php', ['do' => 'tick', 'play' => '20', 'seq' => (string)$seq, 'rod' => '0', 'far' => '0'], 'catfish:tick_play', $o);
        if (!$res['ok']) { $b->mem['cf_no'] = $day; break; }
        $did = true;
    }
    if ($did) $b->rec?->first($b, 'catfish_played');
    return $did;
}
