<?php
declare(strict_types=1);
require_once __DIR__ . '/place_ui.php';
/**
 * Local life in the small places. v1.0.0 wave 1 rebuilt this: a village is a rest stop with a TYPE (stops.php), named villagers
 * and errands (stop_folk.php), a stamp for your passport (stop_pass.php) and an adopter (stop_adopt.php). This file is the page
 * the Town tab shows for a village, and the one POST entry point (town.php?do=local).
 */

require_once __DIR__ . '/stops.php';
require_once __DIR__ . '/stop_mark_flags.php';   // lasting marks: what the A5 info flags add to a page
require_once __DIR__ . '/stop_folk.php';
require_once __DIR__ . '/stop_pass.php';
require_once __DIR__ . '/stop_adopt.php';

/** Everything the POST can do at a stop. $kind is an activity slug, or _chat _errand _deliver _drop _adopt _give _perk _release _job_bring _job_work _job_search _job_deliver _rest _inn. */
function local_do(array $u, array $loc, string $kind, array $in): array
{
    if (!stop_is_place($loc)) return [false, 'There’s nothing like that here.'];
    switch ($kind) {
        case '_chat': return stop_chat($u, $loc, (int)($in['folk'] ?? 0));
        case '_errand': return stop_errand_accept($u, $loc, (int)($in['folk'] ?? 0));
        case '_deliver': return stop_errand_deliver($u, $loc, (int)($in['errand'] ?? 0));
        case '_drop': return stop_errand_drop($u, (int)($in['errand'] ?? 0));
        case '_adopt': return stop_adopt($u, $loc);
        case '_release': return stop_release($u, $loc);
        case '_give': return stop_contribute($u, $loc, (string)($in['need'] ?? ''), (int)($in['qty'] ?? 0));
        case '_perk': return stop_adopter_perk($u, $loc);
        case '_upkeep': return stop_upkeep_give($u, $loc, (string)($in['need'] ?? ''), (int)($in['qty'] ?? 0));   // v2.5.57
        case '_job_bring': case '_job_work': case '_job_search': case '_job_deliver': case '_rest': case '_inn':   // stop jobs (stop_jobs.php, stop_jobs2.php): a hand-over, a work session, a search (job = repairs / larder / cheer), carrying a thing to its stop, a nap, a bed at the inn
            require_once __DIR__ . '/adventure.php';
            if (active_expedition((int)$u['id'])) return [false, 'Finish your trip first.'];   // as game/crate.php: no job step at the stop a walk set out from while the walk is on
            $jb = (string)($in['job'] ?? 'repairs');
            if ($kind === '_rest') return stop_job2_rest($u, $loc);
            if ($kind === '_inn') return stop_job2_inn($u, $loc);
            if ($kind === '_job_deliver') return stop_job2_deliver($u, $loc, (int)($in['src'] ?? 0));
            if ($kind === '_job_search') return stop_job2_search($u, $loc, (int)($in['opt'] ?? -1));
            if (isset(STOP_JOBS2_PFX[$jb])) return $kind === '_job_bring' ? stop_job2_bring($u, $loc, $jb) : stop_job2_work($u, $loc, $jb, (int)($in['opt'] ?? -1));
            return $kind === '_job_bring' ? stop_job_bring($u, $loc) : stop_job_work($u, $loc, (int)($in['opt'] ?? -1));
    }
    return stop_do($u, $loc, $kind, $in);
}

/** For the Today card: [headline, button text]. */
function local_card(array $u, array $loc): array
{
    $types = stop_types();
    $t = $types[stop_type_of($loc)] ?? null;
    // 2.8.64: each activity once a game day here, so the card says how many are still open today
    $offer = stop_pool($loc, null, (int)$u['id'])['offer'];
    $done = stop_done_today((int)$u['id'], (int)$loc['id']);
    $left = count(array_filter($offer, fn($a) => !in_array((string)$a['slug'], $done, true)));
    foreach (local_jobs($u, $loc) as $js) if (local_job_todo($js)) $left++;   // stop jobs: a step of one of the three jobs that can be done now
    $folkN = count(stop_folk_of($loc));
    if ($offer && $left === 0) return [($t['icon'] ?? '🪧') . ' ' . ($t['name'] ?? 'Rest stop') . ': you’ve done everything here today. Come back tomorrow, and meet the ' . $folkN . ' villagers meanwhile.', 'See the stop →'];
    return [($t['icon'] ?? '🪧') . ' ' . ($t['name'] ?? 'Rest stop') . ': ' . $left . ' thing' . ($left === 1 ? '' : 's') . ' to do today, and ' . $folkN . ' villagers to meet.', 'Stay a while →'];
}

// ---------------------------------------------------------------- the page

/** A form that posts to town.php (do=local). */
function local_form(string $kind, string $inner, string $class = 'inline'): string
{
    $t = $GLOBALS['st_tab'] ?? 'do';   // v1.3.0: come back to the same tab
    return '<form method="post" class="' . $class . '">' . csrf_field() . ($t !== 'do' ? '<input type="hidden" name="t" value="' . e($t) . '">' : '') . '<input type="hidden" name="do" value="local"><input type="hidden" name="kind" value="' . e($kind) . '">' . $inner . '</form>';
}

/** The buttons for one activity tile. */
function local_act_buttons(array $u, array $loc, array $a, bool $locked): string
{
    $kind = (string)$a['kind'];
    $spec = (string)$a['spec'];
    $slug = (string)$a['slug'];
    $f = fn(string $inner) => local_form($slug, $inner);
    $cost = gclock_on() ? ' <span class="cost">' . e(trim(gclock_cost_tag(current_user(), (int)$a['energy'], gclock_stop_key($a)), ' ·')) . '</span>'
        : ((int)$a['energy'] > 0 ? ' <span class="cost">⚡' . (int)$a['energy'] . '</span>' : '');   // sleep-days: energy (with the tired surcharge) and game time (2.9.90: the act's own minutes, gclock_stop_key)
    $dis = $locked ? ' disabled' : '';
    $folk = stop_folk_of($loc)[0] ?? null;
    switch ($kind) {
        case 'check':   // v1.6.3: each approach is a .choice row (chance on the right); the % chance sits in the badge, the easy/fair/hard word is its tooltip
            $h = '';
            $en = gclock_on() ? gclock_cost_tag(current_user(), (int)$a['energy'], gclock_stop_key($a)) : ((int)$a['energy'] > 0 ? ' · ⚡' . (int)$a['energy'] : '');
            foreach (explode(';', $spec) as $i => $o) {
                $pp = array_map('trim', explode(':', $o, 3));
                if (count($pp) !== 3 || !isset(GNOME_STATS[$pp[0]])) continue;
                [$stat, $dc, $label] = [$pp[0], (int)$pp[1], stop_say($pp[2], $loc, $folk)];
                $chance = $dc <= 0 ? 100 : max(5, min(95, (21 - ($dc - eff_mod($u, $stat))) * 5));
                $mkTx = $dc > 0 ? mark_flag_fx((int)$u['id'], 'stop_check', ['u' => $u, 'stat' => $stat, 'dc' => $dc, 'mod' => eff_mod($u, $stat)])['text'] : [];   // lasting marks: Measured Twice (the die number), Rehung Echo Bell (your bonus)
                $h .= choice_row(GNOME_STATS[$stat][1], $label, $dc > 0 ? GNOME_STATS[$stat][0] . ' check · ' . stop_chance_word($chance) . $en . ($mkTx ? ' · ' . implode(' · ', $mkTx) : '') : ltrim($en, ' ·'), $dc > 0 ? [$chance . '%', choice_odds_class($chance)] : '', '', 'name="opt" value="' . $i . '"' . $dis);
            }
            return local_form($slug, $h, 'choiceform');
        case 'pick':
            $p = stop_spec_params($spec);
            $n = max(2, min(6, (int)($p['n'] ?? 3)));
            $h = '<span class="st-picks">';
            for ($i = 1; $i <= $n; $i++) $h .= '<button class="btn small alt" name="pick" value="' . $i . '"' . $dis . '>' . e($p['ico'] ?? '🎲') . ' ' . $i . '</button> ';
            return $f($h . '</span>');
        case 'power':
            $p = stop_spec_params($spec);
            $n = max(3, min(7, (int)($p['n'] ?? 5)));
            $peg = stop_peg((int)$loc['id'], $slug, $n);
            $h = '<p class="help">The mark looks ' . ($peg <= intdiv($n, 2) ? 'close by' : 'farther off') . '.</p>';
            for ($i = 1; $i <= $n; $i++) $h .= '<button class="btn small alt" name="power" value="' . $i . '"' . $dis . '>' . '💪' . $i . '</button> ';   // v1.3.0: one 💪 and a number, so the row stays short
            return $f($h);
        case 'rest':
            $p = stop_spec_params($spec);
            $c = (int)($p['cost'] ?? 0);
            return local_form($slug, choice_row('🛏️', 'Rest', 'Sit a while and get your breath back', $c ? [money_txt($c), 'cost'] : ['free', 'free'], '', ltrim($dis)), 'choiceform');   // v1.6.3
        case 'buy':
            [$bs, $bq, $bp] = array_pad(explode(':', $spec), 3, '');
            $name = (string)q_val('SELECT name FROM items WHERE slug = ?', [$bs]);
            return local_form($slug, choice_row('🛒', 'Buy ' . (int)$bq . ' × ' . $name, 'You have ' . (int)q_val('SELECT ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [(int)$u['id'], $bs]), [money_txt((int)$bp), 'cost'], '', ltrim($dis)), 'choiceform');   // v1.6.3
        case 'swap':
            [$g, $r] = array_pad(explode('>', $spec), 2, '');
            [$gs, $gq] = array_pad(explode(':', $g), 2, '1');
            [$rs, $rq] = array_pad(explode(':', $r), 2, '1');
            $gn = (string)q_val('SELECT name FROM items WHERE slug = ?', [$gs]);
            $rn = (string)q_val('SELECT name FROM items WHERE slug = ?', [$rs]);
            $have = (int)q_val('SELECT qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [(int)$u['id'], $gs]);
            return local_form($slug, choice_row('🔁', 'Swap ' . (int)$gq . ' × ' . $gn, 'for ' . (int)$rq . ' × ' . $rn . ($have < (int)$gq ? ' · you have ' . $have : ''), '', '', ltrim($dis ?: ($have < (int)$gq ? ' disabled' : ''))), 'choiceform');   // v1.6.3
        case 'snack':
            $sn = stop_snack($loc);
            return $sn ? local_form($slug, choice_row('🥪', 'Buy 2 × ' . $sn[0]['name'], 'Fresh from today’s bake', [money_txt($sn[1]), 'cost'], '', ltrim($dis)), 'choiceform') : '<p class="muted">Nothing to buy here today.</p>';   // v1.6.3
        case 'seedswap':
            $seeds = q("SELECT i.id, i.name, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category = 'seed' ORDER BY i.name", [(int)$u['id']])->fetchAll();
            if (!$seeds) return '<p class="muted">You have no seeds to swap.</p>';
            $opt = '';
            foreach ($seeds as $s) $opt .= '<option value="' . (int)$s['id'] . '">' . e($s['name']) . ' (' . (int)$s['qty'] . ')</option>';
            return $f('<select name="item_id" aria-label="Seed to swap">' . $opt . '</select> <button class="btn small"' . $dis . '>Swap</button>');
        case 'craft':   // v2.0.78
            [$ins, [$os, $oq]] = stop_craft_parts($spec);
            $uid = (int)$u['id'];
            $lack = false; $bits = [];
            foreach ($ins as [$is, $iq]) {
                $have = (int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [$uid, $is]);
                if ($have < $iq) $lack = true;
                $bits[] = $iq . ' × ' . (string)(q_val('SELECT name FROM items WHERE slug = ?', [$is]) ?: $is) . ' (you have ' . $have . ')';
            }
            $on = (string)(q_val('SELECT name FROM items WHERE slug = ?', [$os]) ?: $os);
            return local_form($slug, choice_row('🛠️', 'Make ' . (int)$oq . ' × ' . $on, 'Uses ' . implode(', ', $bits), '', '', ltrim($dis ?: ($lack ? ' disabled' : ''))), 'choiceform');
        case 'collect':   // v2.0.78
            [$set, $label, $entries, $n] = stop_collect_parts($spec);
            [, $data] = stop_prog_get((int)$u['id'], 0, 'set:' . $set);
            $found = count(array_intersect((array)($data['found'] ?? []), $entries));
            $p = stop_spec_params($spec);
            $h = '<span class="st-picks">';
            for ($i = 1; $i <= $n; $i++) $h .= '<button class="btn small alt" name="pick" value="' . $i . '"' . $dis . '>' . e($p['ico'] ?? '🔍') . ' ' . $i . '</button> ';
            return $f($h . '</span>') . '<span class="help">' . $found . ' of ' . count($entries) . ' ' . e($label) . ' in your journal. Look in one place.</span>';
        case 'tend':   // v2.0.78
            $p = stop_spec_params($spec);
            $steps = max(2, min(6, (int)($p['steps'] ?? 3)));
            [$have] = stop_prog_get((int)$u['id'], (int)$loc['id'], 'tend:' . $slug);
            return local_form($slug, choice_row('🧑‍🌾', (string)($p['label'] ?? 'Lend a hand'), 'Step ' . ($have + 1) . ' of ' . $steps . ($have ? ' · you did ' . $have . ' on earlier visits' : ''), '', '', ltrim($dis)), 'choiceform');
        case 'contest':   // v2.0.78
            $p = stop_spec_params($spec);
            $moves = array_values(array_filter(array_map('trim', explode('/', (string)($p['moves'] ?? 'Quick/Steady/Clever')))));
            if (count($moves) !== 3) $moves = ['Quick', 'Steady', 'Clever'];
            $h = '<span class="st-picks">';
            foreach ($moves as $i => $mv) $h .= '<button class="btn small alt" name="move" value="' . $i . '"' . $dis . '>' . e($mv) . '</button> ';
            return $f($h . '</span>') . '<span class="help">Each move beats one of the others and loses to the third.</span>';
        case 'thread':   // v2.5.72
            return local_form($slug, choice_row('📜', 'Part ' . (int)($a['beat'] ?? 1) . ' of ' . (int)($a['beats'] ?? 1), 'One part of this story a day', '', '', ltrim($dis)), 'choiceform');
        case 'gossip':
            return $f('<button class="btn small"' . $dis . '>Sit and listen</button>') . '<span class="help">you might hear of a hidden place</span>';
        case 'lore':
            return $f('<button class="btn small"' . $dis . '>Listen</button>');
    }
    return '';
}

/** v2.0.17: a stall activity (buy / snack) as a picture tile + sheet. Same POST as before (do=local, kind=slug); nothing about price or limits changes. */
function local_buy_tile(array $u, array $loc, array $a, bool $isDone, bool $locked): string
{
    require_once __DIR__ . '/shop_tiles.php';
    require_once __DIR__ . '/landmarks.php';   // shop_oneform()
    $spec = (string)$a['spec'];
    if ((string)$a['kind'] === 'snack') {
        $sn = stop_snack($loc);
        if (!$sn) return '<p class="muted">Nothing to buy here today.</p>';
        $item = q_one('SELECT * FROM items WHERE id = ?', [(int)$sn[0]['id']]);
        [$qty, $price] = [2, (int)$sn[1]];
        $blurb = 'Fresh from today’s bake';
    } else {
        [$bs, $bq, $bp] = array_pad(explode(':', $spec), 3, '');
        $item = q_one('SELECT * FROM items WHERE slug = ?', [$bs]);
        [$qty, $price] = [max(1, (int)$bq), max(0, (int)$bp)];
        $blurb = (string)$a['name'];
    }
    if (!$item) return '';
    $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [(int)$u['id'], (int)$item['id']]);
    $off = $isDone || $locked;
    $t = $GLOBALS['st_tab'] ?? 'do';
    $fields = ($t !== 'do' ? ['t' => $t] : []) + ['do' => 'local', 'kind' => (string)$a['slug']];
    $info = '<p class="help">Buy ' . $qty . ' × ' . e((string)$item['name']) . '. You have ' . $have . '.</p>'
        . ($isDone ? '<p class="help">✔ Done today. Come back tomorrow!</p>' : ($locked ? '<p class="help">Come back later.</p>' : shop_oneform('', $fields, money($price) . ' for ' . $qty, 'Buy')));
    require_once __DIR__ . '/items_ever.php';
    return shop_tile(['id' => (int)$a['id'], 'item' => $item, 'price' => $price, 'max' => 1, 'priceHtml' => money($price), 'mini' => '×' . $qty,
        'dim' => $off, 'offNote' => $isDone ? 'Done' : ($locked ? 'Later' : ''), 'badge' => $isDone ? '✔' : ($have > 0 ? (string)$have : ''), 'badgeTitle' => $isDone ? 'Done today' : 'You have', 'info' => $info,
        'newLeaf' => known_stalls_leaf((int)$u['id'], (int)$item['id'])]);   // 2.9.89 Known at the Stalls: a stop's stall
}

/** v2.0.67: the short meta chunks under a Do card's sign (escaped HTML each). Never cut: the row wraps between chunks. */
function local_act_meta(array $u, array $loc, array $a, ?array $folk): array
{
    $kind = (string)$a['kind'];
    $spec = (string)$a['spec'];
    $m = gclock_on() ? array_values(array_filter(array_map('trim', explode('·', gclock_cost_tag(current_user(), (int)$a['energy'], gclock_stop_key($a)))))) : ((int)$a['energy'] > 0 ? ['⚡' . (int)$a['energy']] : []);
    switch ($kind) {
        case 'check':
            $best = null; $ways = 0; $stat = '';
            foreach (explode(';', $spec) as $o) {
                $pp = array_map('trim', explode(':', $o, 3));
                if (count($pp) !== 3 || !isset(GNOME_STATS[$pp[0]])) continue;
                $ways++;
                $dc = (int)$pp[1];
                $ch = $dc <= 0 ? 100 : max(5, min(95, (21 - ($dc - eff_mod($u, $pp[0]))) * 5));
                if ($best === null || $ch > $best) { $best = $ch; $stat = $dc > 0 ? (string)GNOME_STATS[$pp[0]][0] : ''; }
            }
            if ($best !== null && $best < 100) $m[] = '<span class="gcard__odds">' . $best . '% · ' . stop_chance_word($best) . '</span>';
            $m[] = $ways > 1 ? $ways . ' ways' : ($stat !== '' ? e($stat) . ' check' : 'Always works');
            break;
        case 'rest':
            $c = (int)(stop_spec_params($spec)['cost'] ?? 0);
            $m[] = '🛏️ Rest';
            $m[] = $c ? e(money_txt($c)) : 'free';
            break;
        case 'pick':
            $m[] = 'Pick 1 of ' . max(2, min(6, (int)(stop_spec_params($spec)['n'] ?? 3)));
            break;
        case 'power':
            $m[] = 'How hard? 1 to ' . max(3, min(7, (int)(stop_spec_params($spec)['n'] ?? 5)));
            break;
        case 'swap':
            [$g, $r] = array_pad(explode('>', $spec), 2, '');
            [$gs, $gq] = array_pad(explode(':', $g), 2, '1');
            [, $rq] = array_pad(explode(':', $r), 2, '1');
            $have = (int)q_val('SELECT qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [(int)$u['id'], $gs]);
            $m[] = 'Give ' . (int)$gq . ' · get ' . (int)$rq;
            if ($have < (int)$gq) $m[] = 'you have ' . $have;
            break;
        case 'seedswap':
            $m[] = (int)q_val("SELECT COUNT(*) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category = 'seed'", [(int)$u['id']]) ? 'A seed for a seed' : 'No seeds to swap';
            break;
        case 'craft':   // v2.0.78
            [$ins, [$os, $oq]] = stop_craft_parts($spec);
            $m[] = 'Make ' . (int)$oq . ' × ' . e((string)(q_val('SELECT name FROM items WHERE slug = ?', [$os]) ?: $os));
            foreach ($ins as [$is, $iq]) if ((int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [(int)$u['id'], $is]) < $iq) { $m[] = 'need more'; break; }
            break;
        case 'collect':
            [$set, $label, $entries, $n] = stop_collect_parts($spec);
            [, $data] = stop_prog_get((int)$u['id'], 0, 'set:' . $set);
            $m[] = count(array_intersect((array)($data['found'] ?? []), $entries)) . '/' . count($entries) . ' ' . e($label);
            break;
        case 'tend':
            $steps = max(2, min(6, (int)(stop_spec_params($spec)['steps'] ?? 3)));
            [$have] = stop_prog_get((int)$u['id'], (int)$loc['id'], 'tend:' . (string)$a['slug']);
            $m[] = 'Step ' . ($have + 1) . ' of ' . $steps;
            break;
        case 'contest':
            $m[] = 'Pick your move';
            break;
        case 'gossip':
            $m[] = 'Sit and listen';
            break;
        case 'lore':
            $m[] = 'Listen to a tale';
            break;
    }
    return $m;
}

/**
 * v2.0.67: one felt Do card (mockup2): picture, the name on a hanging sign, short meta. Tapping it opens a sheet with the blurb and the
 * same forms as before (local_act_buttons: do=local, kind=slug, CSRF, the seed select). States: idle; picked = its sheet is open (CSS);
 * done = disabled with a tick; locked = aria-disabled (still focusable, says why). $why = the locked reason ('' = not locked).
 */
function local_act_card(array $u, array $loc, array $a, bool $isDone, string $why, ?array $folk): string
{
    $slug = (string)$a['slug'];
    $art = stop_act_art((string)$a['kind'], $slug);
    $img = $art !== '' ? '<img class="pix" src="' . e(url($art)) . '" width="144" height="108" alt="" loading="lazy" decoding="async">' : '';
    $anim = $art !== '' ? stop_act_anim((string)$a['kind'], $slug) : '';   // v2.0.82: popover only; the card keeps $img
    $pimg = $art !== '' ? '<img class="pix doart-img" src="' . e(url($art)) . '" width="144" height="108" alt="" decoding="async"' . ($anim !== '' ? anim_strip_attrs($anim, 144) : '') . '>' : '';
    $name = e((string)$a['name']);
    $flag = !empty($a['now']) ? '<span class="gcard__flag">Right now</span>' : ((int)$a['tier'] > 0 && ($isDone || $why === '') ? '<span class="gcard__flag">Built here</span>' : '');
    $id = 'dowhy-' . preg_replace('/[^a-z0-9_-]/i', '', $slug);
    $mkFx = ['tag' => [], 'line' => []];
    if ($isDone) {
        $meta = ['✔ Done today'];
        $attr = ' disabled';
    } elseif ($why !== '') {
        $meta = ['<span id="' . $id . '">' . e($why) . '</span>'];
        $attr = ' aria-disabled="true" aria-describedby="' . $id . '"';
    } else {
        $meta = local_act_meta($u, $loc, $a, $folk);
        $mkFx = mark_flag_fx((int)$u['id'], 'stop_act', ['u' => $u, 'loc' => $loc, 'a' => $a]);   // lasting marks: dot, web, points, best act, rest preview
        $meta = array_merge($meta, $mkFx['tag']);
        $attr = ' data-sheet aria-haspopup="dialog"';
    }
    $h = '<div class="gcell"><button type="button" class="gcard docard"' . $attr . '>' . $flag
        . '<span class="gcard__art">' . $img . '</span>'
        . '<span class="gcard__ribbon"><span class="gcard__label">' . $name . '</span></span>'
        . '<span class="gcard__meta">' . implode('', array_map(fn($c) => str_starts_with($c, '<span') ? $c : '<span>' . $c . '</span>', $meta)) . '</span></button>';
    if (!$isDone && $why === '') {
        $blurb = stop_say((string)$a['blurb'], $loc, $folk);
        $h .= '<dialog class="isheet dosheet" aria-label="' . $name . '"><button type="button" class="sheetx" data-sheetx aria-label="Close">✕</button>'
            . '<div class="shead"><span class="sico doart" aria-hidden="true">' . $pimg . '</span><b class="sname">' . e((string)$a['icon']) . ' ' . $name . '</b></div>'
            . ($blurb !== '' ? '<p class="st-blurb">' . e($blurb) . '</p>' : '')
            . implode('', $mkFx['line'] ?? [])
            . '<div class="doacts">' . local_act_buttons($u, $loc, $a, false) . '</div></dialog>';
    }
    return $h . '</div>';
}

// ---------------------------------------------------------------- stop jobs: the repair job on screen (claude/plan-stop-jobs.md section 8)

/** What the repair job is, for the "What is this?" fold of the stop page's panel (the crate row's REPAIR_WHAT_IS stays for stops without a job). */
const STOP_JOB_WHAT_IS = 'Every village and haven has one thing to mend, in three stages. For each stage, bring the materials and hand them over, then put in days of work. Only this job fills the Repairs bar. Finish stage 3 and the stop is mended for good.';

/** The one short paragraph under "Do here" at a job place. */
const STOP_JOB_GUIDE = 'Every stop has three jobs, one for each bar: Repairs, Larder and Cheer. Each has three stages. Bring what is asked, then put in a day of work (a job gets one work day each game day). You can also take a nap here once a day, and sleep at an inn.';
const STOP_JOB_GUIDE5 = 'A village is mended in four steps: Clear, Build, Stock, and Bring them home. Three work blocks a day are plenty. You can nap here once a day, too.';

/** Is there a step of this state (a job, the nap, a bed, a thing to hand over) the gnome can do now, for the "still to do today" count? Rest and a bed do not count. */
function local_job_todo(array $s): bool
{
    if (isset($s['svc'])) return $s['svc'] === 'deliver' && $s['svc_key'] === 'work';
    return local_job_key($s) === 'work' || !empty($s['can_bring']) || !empty($s['search']['can']);
}

/** The cards of "Do here" on the stop page: one box per state of local_jobs(), each a .doblock that posts in place (assets/hubscene.js). */
function local_jobs_html(array $u, array $loc, array $jobs): string
{
    $h = '<div class="jobcards">';
    foreach ($jobs as $s) {
        $isSvc = isset($s['svc']);
        $h .= '<div class="jobpanel box" ' . (($s['job'] ?? '') === 'repairs' ? 'id="repairjob" ' : '') . 'data-jobname="' . e((string)($isSvc ? $s['name'] : $s['name'] ?? 'Repair job')) . '" data-jobicon="' . e((string)($s['icon'] ?? '🔨')) . '" data-job="' . local_job_key($s) . '">'
            . '<div class="doblock jobblock" data-slug="' . e($isSvc ? (string)$s['job'] : '_job_' . $s['job']) . '" data-post="' . e(url('town.php')) . '">' . local_any_block($u, $loc, $s) . '</div></div>';
    }
    return $h . '</div>';
}

/** The repair job of this stop for the screen: stop_job_state() at a job place, else null (a market town, the hub, stop_jobs_on 0: nothing changes). */
function local_job(array $u, array $loc): ?array
{
    static $notes = [];   // the lines of a lazy step (Wren pays a bring, kept old-world work finishes a stage) come back from one read only; a page reads the job several times (tab badge, card, picture), so they are kept for the request and the card can show them
    if (!function_exists('stop_job_place') || !stop_job_place($loc)) return null;
    $s = stop_job_state($u, $loc);
    if ($s === null) return null;
    $k = (int)($u['id'] ?? 0) . '|' . (int)$loc['id'];
    if ($s['notes']) $notes[$k] = $s['notes'];
    elseif (isset($notes[$k])) $s['notes'] = $notes[$k];
    return $s;
}

/**
 * Where the job stands, as one word: bring (materials still to hand over), work (a session can start now), worked (done for today), wait (brought,
 * but not now: closed, too late, no energy, a long job), done (finished), rebuild (a ruined haven: its rebuild is the job).
 */
function local_job_key(array $s): string
{
    if (isset($s['svc'])) return (string)$s['svc_key'];   // the Rest card, the inn, a thing to hand over here (stop_jobs2.php): work = can be done now, worked = done today, wait = not now
    if ($s['done']) return 'done';
    if (!empty($s['carry'])) return 'carry';
    if ($s['landmark']) return 'rebuild';
    if (!$s['brought']) return 'bring';
    if ($s['worked_today']) return 'worked';
    return $s['why_not'] === null ? 'work' : 'wait';
}

/** "Stage 2 of 3" (the stage being worked on), "Mended" when finished, "Rebuild" at a ruined haven. */
function local_job_stage_text(array $s): string
{
    return $s['done'] ? (($s['job'] ?? 'repairs') === 'repairs' ? 'Mended' : 'Done') : ($s['landmark'] ? 'Rebuild' : 'Stage ' . min(3, (int)$s['stage'] + 1) . ' of 3');
}

/** The cost of one work session the way an activity shows it: "⚡2 · 🕐1 h 30 min" (energy with the tired surcharge; game time only with the game clock on). */
function local_job_cost(array $u, array $s): string
{
    if (!gclock_on()) return (int)$s['energy'] > 0 ? '⚡' . (int)$s['energy'] : '';
    return trim(gclock_cost_tag($u, (int)$s['energy']), ' ·') . ' · 🕐' . gclock_span_text((int)$s['minutes']);
}

/** One line for a card or a list: what the job is and what it waits for. Plain text. */
function local_job_line(array $s, array $loc): string
{
    $thing = ucfirst((string)$s['thing']);
    switch (local_job_key($s)) {
        case 'done': return $thing . ': mended for good.';
        case 'rebuild': return 'Rebuilding ' . (string)$loc['name'] . ' is the repair job here.';
        case 'bring':
            $miss = local_job_missing($s);
            return $thing . ', ' . strtolower(local_job_stage_text($s)) . ': ' . ($miss ? 'still missing ' . implode(', ', $miss) . '.' : 'the materials are ready to hand over.');
        case 'worked': return $thing . ', ' . strtolower(local_job_stage_text($s)) . ': worked on today. Come back tomorrow.';
        case 'work': return $thing . ', ' . strtolower(local_job_stage_text($s)) . ': ready for a day of work.';
    }
    return $thing . ', ' . strtolower(local_job_stage_text($s)) . ': ' . lcfirst((string)$s['why_not']);
}

/** What the hand-over still lacks: ["1 Rope", "2 Timber Plank"]. */
function local_job_missing(array $s): array
{
    $out = [];
    foreach ($s['needs'] as $n) if ((int)$n['have'] < (int)$n['need']) $out[] = ((int)$n['need'] - (int)$n['have']) . ' ' . (string)$n['label'];
    return $out;
}

/**
 * The inside of the repair job's card (the stop page's panel, a Do here popover, the dock's hidden card): the thing and its stage, the bring list with
 * have / need and Hand over (greyed until all is there, saying what is missing), the task with its approaches as .choice rows (chance, easy / fair / hard),
 * the cost of a session and Start work; or the done line; or, at a ruined haven, the way to the rebuild. Both forms post to town.php (do=local, kind
 * _job_bring / _job_work with opt); inside a .doblock assets/hubscene.js posts them in place (card=do) and here_do_reply() sends this block back.
 * $back = 'here.php' when the no-script post should come back to the picture. $msg = the result of the step just made.
 */
function local_job_block(array $u, array $loc, array $s, string $back = '', string $msg = '', bool $ok = true): string
{
    $key = local_job_key($s);
    if (mend_stop($loc)) return local_mend_block($u, $loc, $msg, $ok);
    $form = fn(string $kind, string $inner, string $cls): string => '<form method="post" action="' . e(url('town.php')) . '" class="' . $cls . '">' . csrf_field()
        . ($back !== '' ? '<input type="hidden" name="back" value="' . e($back) . '">' : '') . '<input type="hidden" name="do" value="local"><input type="hidden" name="kind" value="' . $kind . '"><input type="hidden" name="job" value="' . e((string)($s['job'] ?? 'repairs')) . '">' . $inner . '</form>';
    $pips = '';
    for ($i = 0; $i < 3; $i++) $pips .= '<i class="' . ($s['done'] || $i < (int)$s['stage'] ? 'on' : ($i === (int)$s['stage'] && !$s['landmark'] ? 'now' : '')) . '"></i>';
    $h = '<div class="jobp jobp--' . $key . '" data-job="' . $key . '" data-job-stage="' . (int)$s['stage'] . '">'
        . '<p class="jobp-head"><b class="jobp-thing">' . e(($s['icon'] ?? '🔨') . ' ' . (($s['job'] ?? 'repairs') === 'repairs' ? ucfirst((string)$s['thing']) : (string)$s['name'])) . '</b> <span class="chip jobp-stage">' . e(local_job_stage_text($s)) . '</span>'
        . ($s['landmark'] && !$s['done'] ? '' : ' <span class="jobp-pips" aria-hidden="true">' . $pips . '</span>') . '</p>'
        . (($s['story'] ?? '') !== '' ? '<p class="help jobp-story">' . e((string)$s['story']) . '</p>' : '')
        . (($s['job'] ?? '') === 'cheer' && ($web = mark_flag_fx((int)$u['id'], 'job_card', ['u' => $u, 'loc' => $loc, 'job' => 'cheer'])['tag']) ? '<p class="help mkf-tags">' . implode(' ', $web) . '</p>' : '')   // a_story_from_the_spider
        . ($msg !== '' ? '<p class="vmsg ' . ($ok ? 'ok' : 'err') . ' doresult" role="status">' . e($msg) . '</p>' : '');
    foreach ($s['notes'] as $n) if ($msg === '' || !str_contains($msg, (string)$n)) $h .= '<p class="help jobp-note">' . e((string)$n) . '</p>';
    if ($key === 'done') return $h . '<p class="jobp-done dodone">✔ ' . e((string)$s['done_line']) . '</p></div>';
    if ($key === 'carry') {   // Cheer, stage 3: the thing is carried to the named stop, where a card hands it over
        return $h . '<p class="jobp-carry">📦 ' . e((string)$s['carry']['text']) . '. Hand it over there: the card is in Do here at ' . e((string)$s['carry']['to']) . '.</p></div>';
    }
    if ($key === 'rebuild') {
        return $h . '<p class="jobp-ruin">🏚️ ' . e((string)$loc['name']) . ' is in ruins. Rebuilding it is the repair job here: finish the rebuild and Repairs is mended for good.</p>'
            . '<p><a class="btn small" href="' . e(url('world.php')) . '">Open the rebuild ›</a></p></div>';
    }
    // 1. bring
    if ($key === 'bring') {
        $rows = '';
        foreach ($s['needs'] as $n) {
            $has = (int)$n['have'] >= (int)$n['need'];
            $rows .= '<li class="' . ($has ? 'has' : 'short') . '"><span class="jobp-item">' . ($has ? '✔' : '•') . ' ' . e((string)$n['label']) . '</span> <b class="jobp-n">' . min((int)$n['have'], 999) . '/' . (int)$n['need'] . '</b></li>';
        }
        $miss = local_job_missing($s);
        $h .= '<div class="jobp-step jobp-bring"><p class="jobp-h"><b>' . (($s['job'] ?? '') === 'cheer' ? '1. Find' : '1. Bring') . '</b> <span class="muted">' . (($s['job'] ?? '') === 'cheer' ? e((string)$s['task']) : 'from your Satchel') . '</span></p><ul class="jobp-needs">' . $rows . '</ul>'
            . $form('_job_bring', '<button class="btn small jobp-btn"' . ($s['can_bring'] ? '' : ' disabled') . '>📦 Hand over</button>', 'jobp-form doacts')
            . ($s['can_bring'] ? ((string)$s['take'] !== '' ? '<p class="help jobp-why">It takes: ' . e((string)$s['take']) . '. No energy, no time.</p>' : '')
                : '<p class="help jobp-why">Still missing: ' . e($miss ? implode(', ', $miss) : 'the materials') . '.</p>') . '</div>';
        if (!empty($s['search'])) return $h . local_job_search_html($s, $form) . '</div>';   // Cheer: or search nearby for it
    } else {
        $h .= '<p class="jobp-brought">✔ The materials for this stage are here.</p>';
    }
    // 2. work
    $cost = local_job_cost($u, $s);
    $days = (int)$s['sessions_left'];
    $h .= '<div class="jobp-step jobp-work"><p class="jobp-h"><b>' . ($key === 'bring' ? '2. Then work' : 'Work') . ':</b> ' . e((string)$s['task']) . ($cost !== '' ? ' <span class="cost">' . e($cost) . '</span>' : '') . '</p>';
    if ((int)$s['units_need'] > 2) $h .= '<p class="jobp-prog"><progress max="' . (int)$s['units_need'] . '" value="' . (int)$s['units'] . '" aria-label="Work done on this stage"></progress> <small class="muted">' . ($days === 1 ? 'about 1 more day of work' : 'about ' . $days . ' more days of work') . '</small></p>';
    if ($key === 'worked') return $h . '<p class="muted dodone">✔ ' . e(STOP_JOB_WORKED_MSG) . '</p></div></div>';
    $can = $key === 'work';
    $best = 0;
    foreach ($s['approaches'] as $i => $ap) if ((int)$ap['pct'] > (int)$s['approaches'][$best]['pct']) $best = $i;
    $rows = '';
    foreach ($s['approaches'] as $i => $ap) {
        $stat = GNOME_STATS[(string)$ap['stat']] ?? [(string)$ap['stat'], '🎲'];
        $pct = (int)$ap['pct'];
        $rows .= '<label class="choice jobp-way' . ($can ? '' : ' is-disabled') . '"><input type="radio" class="vh" name="opt" value="' . (int)$i . '"' . ($can && $i === $best ? ' checked' : '') . ($can ? ' required' : ' disabled') . '>'
            . '<span class="choice-ico" aria-hidden="true">' . e((string)$stat[1]) . '</span><span class="choice-body"><b class="choice-title">' . e((string)$ap['label']) . '</b>'
            . '<small class="choice-sub">' . e((string)$stat[0]) . ' check · ' . stop_chance_word($pct) . '</small></span><b class="choice-badge' . (choice_odds_class($pct) !== '' ? ' ' . choice_odds_class($pct) : '') . '">' . $pct . '%</b></label>';
    }
    $h .= $form('_job_work', '<fieldset class="jobp-ways"><legend class="vh">How will you go about it?</legend>' . $rows . '</fieldset><button class="btn jobp-btn"' . ($can ? '' : ' disabled') . '>🔨 Start work</button>', 'choiceform jobp-form doacts');
    if (!$can) $h .= '<p class="help jobp-why">' . e((string)$s['why_not']) . '</p>';
    else $h .= '<p class="help jobp-why">A good day finishes more of the stage. A slow day still counts. One work day here each game day.</p>';
    return $h . '</div></div>';
}

/** The rework: the steps of a village or haven live in the mend sheet; here is the way to it. */
function local_mend_block(array $u, array $loc, string $msg = '', bool $ok = true): string
{
    $m = mend_state((int)$u['id'], (int)$loc['id']);
    $said = $msg !== '' ? '<p class="vmsg ' . ($ok ? 'ok' : 'err') . ' doresult" role="status">' . e($msg) . '</p>' : '';
    if ($m['finished']) return '<div class="jobp jobp--done" data-job="done">' . $said . '<p class="jobp-done dodone">✔ ' . e((string)$loc['name']) . ' is mended, for good.</p></div>';
    return '<div class="jobp" data-job="' . ($m['open'] ? 'work' : 'wait') . '">' . $said . '<p class="jobp-head"><b class="jobp-thing">🔨 ' . e($m['next'] ? stop_say((string)$m['next']['title'], $loc, null) : (string)$loc['name']) . '</b> <span class="chip jobp-stage">Step ' . min($m['of'], $m['done'] + 1) . ' of ' . $m['of'] . '</span></p>'
        . ($m['open'] ? '<p><a class="btn" href="' . e(url('here.php?mend=1')) . '">Mend ›</a></p>' : '<p class="help">' . e($m['why']) . '</p>') . '</div>';
}

/** Cheer, find stage: the "search nearby" half of the card: the approaches as .choice rows, its cost, and why not when it cannot be done now. */
function local_job_search_html(array $s, callable $form): string
{
    $sr = $s['search'];
    $can = (bool)$sr['can'];
    $best = 0;
    foreach ($s['approaches'] as $i => $ap) if ((int)$ap['pct'] > (int)$s['approaches'][$best]['pct']) $best = $i;
    $rows = '';
    foreach ($s['approaches'] as $i => $ap) {
        $stat = GNOME_STATS[(string)$ap['stat']] ?? [(string)$ap['stat'], '🎲'];
        $pct = (int)$ap['pct'];
        $rows .= '<label class="choice jobp-way' . ($can ? '' : ' is-disabled') . '"><input type="radio" class="vh" name="opt" value="' . (int)$i . '"' . ($can && $i === $best ? ' checked' : '') . ($can ? ' required' : ' disabled') . '>'
            . '<span class="choice-ico" aria-hidden="true">' . e((string)$stat[1]) . '</span><span class="choice-body"><b class="choice-title">' . e((string)$ap['label']) . '</b>'
            . '<small class="choice-sub">' . e((string)$stat[0]) . ' check · ' . stop_chance_word($pct) . '</small></span><b class="choice-badge' . (choice_odds_class($pct) !== '' ? ' ' . choice_odds_class($pct) : '') . '">' . $pct . '%</b></label>';
    }
    $cost = '⚡' . (int)$sr['energy'] . ' · 🕐' . gclock_span_text((int)$sr['minutes']);
    return '<div class="jobp-step jobp-search"><p class="jobp-h"><b>Or search nearby</b> <span class="cost">' . e($cost) . '</span></p>'
        . $form('_job_search', '<fieldset class="jobp-ways"><legend class="vh">How will you look?</legend>' . $rows . '</fieldset><button class="btn jobp-btn"' . ($can ? '' : ' disabled') . '>🔎 Search</button>', 'choiceform jobp-form doacts')
        . ($can ? '<p class="help jobp-why">Once a game day. Keep looking and you will find it.</p>' : '<p class="help jobp-why">' . e((string)$sr['why_not']) . '</p>') . '</div>';
}

/**
 * A card of the services of a job place: the Rest nap, a bed at the inn, a thing to hand over here (state of stop_jobs2.php, key svc). One button; the line says what it does
 * and the cost, and why not when it cannot be done now.
 */
function local_svc_block(array $s, string $back = '', string $msg = '', bool $ok = true): string
{
    $kind = $s['svc'] === 'deliver' ? '_job_deliver' : ($s['svc'] === 'rest' ? '_rest' : '_inn');
    $key = (string)$s['svc_key'];
    $form = '<form method="post" action="' . e(url('town.php')) . '" class="jobp-form doacts">' . csrf_field() . ($back !== '' ? '<input type="hidden" name="back" value="' . e($back) . '">' : '')
        . '<input type="hidden" name="do" value="local"><input type="hidden" name="kind" value="' . $kind . '">' . ($s['svc'] === 'deliver' ? '<input type="hidden" name="src" value="' . (int)$s['src'] . '">' : '')
        . '<button class="btn small jobp-btn"' . ($key === 'work' ? '' : ' disabled') . '>' . e((string)$s['icon']) . ' ' . e($s['svc'] === 'deliver' ? 'Hand it over' : ($s['svc'] === 'rest' ? 'Take a nap' : 'Sleep here')) . '</button></form>';
    return '<div class="jobp jobp--' . $key . ' jobp--svc" data-job="' . $key . '" data-svc="' . e((string)$s['svc']) . '">'
        . '<p class="jobp-head"><b class="jobp-thing">' . e((string)$s['icon'] . ' ' . (string)$s['name']) . '</b></p>'
        . ($msg !== '' ? '<p class="vmsg ' . ($ok ? 'ok' : 'err') . ' doresult" role="status">' . e($msg) . '</p>' : '')
        . '<p class="help">' . e((string)$s['line']) . '</p>'
        . ($key === 'worked' ? '<p class="muted dodone">✔ ' . e((string)$s['why_not']) . '</p>' : $form . ($key === 'wait' && (string)$s['why_not'] !== '' ? '<p class="help jobp-why">' . e((string)$s['why_not']) . '</p>' : ''))
        . '</div>';
}

/**
 * Everything "Do here" shows at a job place, in order, as states: Repairs, Larder, Cheer (the three jobs), the Rest nap, a bed at the inn (inn stops), and a thing to hand
 * over here for a Cheer job begun elsewhere. [] at a market town, the hub, or where stop jobs are off. Each state has 'job' (repairs / larder / cheer / _rest / _inn / _deliver).
 */
function local_jobs(array $u, array $loc): array
{
    if (!function_exists('stop_job_place') || !stop_job_place($loc)) return [];
    $out = [];
    if ($r = local_job($u, $loc)) $out[] = $r;
    foreach (['larder', 'cheer'] as $bar) if ($s = stop_job2_state($u, $loc, $bar)) $out[] = $s;
    $fresh = q_one('SELECT * FROM users WHERE id = ?', [(int)$u['id']]) ?: $u;
    foreach (stop_job2_deliver_states($u, $loc) as $d) $out[] = $d;
    $out[] = stop_job2_rest_state($fresh, $loc);
    if ($inn = stop_job2_inn_state($fresh, $loc)) $out[] = $inn;
    return $out;
}

/** The card of any state of local_jobs(): a job's block or a service's. */
function local_any_block(array $u, array $loc, array $s, string $back = '', string $msg = '', bool $ok = true): string
{
    return isset($s['svc']) ? local_svc_block($s, $back, $msg, $ok) : local_job_block($u, $loc, $s, $back, $msg, $ok);
}

/**
 * The job as one line for a card (the stop-state card under the Here picture, where the crate row was; the Rest stop popover): what it is, what it waits
 * for, and a way to it. The link goes to the stop page's panel; on a page that holds the job's card assets/hubscene.js opens that instead (data-jobopen).
 * '' when this stop has no job.
 */
function local_job_line_html(array $u, array $loc): string
{
    $s = local_job($u, $loc);
    if (!$s) return '';
    $k = local_job_key($s);
    if (mend_stop($loc)) {
        $m = mend_state((int)$u['id'], (int)$loc['id']);
        return $m['open'] ? '<p class="jobline" data-job="work"><span class="jobline-t">🔨 <b>Mend</b> · step ' . ($m['done'] + 1) . ' of ' . $m['of'] . '</span><a class="btn small" href="' . e(url('here.php?mend=1')) . '">Mend ›</a></p>' : '';
    }
    $go = $k === 'done' ? '' : ($k === 'rebuild' ? '<a class="btn small" href="' . e(url('world.php')) . '">Open the rebuild ›</a>'
        : '<a class="btn small" href="' . e(url('town.php#repairjob')) . '" data-jobopen>' . ($k === 'bring' && $s['can_bring'] ? 'Hand over ›' : ($k === 'work' ? 'Start work ›' : 'See the job ›')) . '</a>');
    return '<p class="jobline jobline--' . $k . '" data-job="' . $k . '"><span class="jobline-t">🔨 <b>Repair job</b> · ' . e(local_job_line($s, $loc)) . '</span>' . $go . '</p>';
}

/** The "Repair job" panel of the stop page: the card above in a .doblock, so it posts in place (assets/hubscene.js) and still works without script. '' when this stop has no job. */
function local_job_panel(array $u, array $loc): string
{
    $s = local_job($u, $loc);
    if (!$s) return '';
    return '<div class="jobpanel box" id="repairjob" data-jobname="Repair job" data-job="' . local_job_key($s) . '"><h3 class="st-h gx-h">🔨 Repair job</h3>'
        . '<div class="doblock jobblock" data-slug="_job" data-post="' . e(url('town.php')) . '">' . local_job_block($u, $loc, $s) . '</div>'
        . '<details class="stb-more jobp-more"><summary>What is this?</summary><p class="help">' . e(STOP_JOB_WHAT_IS) . '</p></details></div>';
}

/** v2.0.77: the errand parts for one villager (parcels to hand over, a favour on offer). $form(kind, inner) builds a form: the page's own or the overlay's. */
function local_folk_errands(array $u, array $loc, array $folk, array $deliver, callable $form): string
{
    $uid = (int)$u['id'];
    $h = '';
    foreach ($deliver as $e) {
        if ((int)$e['target_folk_id'] === (int)$folk['id']) {
            $h .= $form('_deliver', '<input type="hidden" name="errand" value="' . (int)$e['id'] . '"><button class="btn small">' . ($e['kind'] === 'escort' ? '🐾 Hand over your charge' : '📦 Deliver the parcel') . ' from ' . e($e['giver']) . '</button>');
        }
    }
    $o = stop_errand_offer($u, $loc, $folk);
    if ($o && isset($o['taken'])) {
        $h .= '<p class="help">✔ You helped ' . e($folk['name']) . ' today.</p>';
    } elseif ($o) {
        if ($o['kind'] === 'fetch') {
            $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$o['item']['id']]);
            $h .= '<p class="st-errand">📌 “Could you bring me ' . (int)$o['qty'] . ' × ' . e($o['item']['name']) . '?” <small class="muted">+' . (int)$o['coins'] . ' ' . e(setting('currency_name')) . ' · you have ' . $have . '</small></p>'
                . $form('_errand', '<input type="hidden" name="folk" value="' . (int)$folk['id'] . '"><button class="btn small"' . ($have < (int)$o['qty'] ? ' disabled' : '') . '>Hand over</button>');
        } else {
            $h .= '<p class="st-errand">📌 “' . ($o['kind'] === 'escort' ? 'Would you walk ' . e($o['thing']) . ' to ' : 'Could you carry ' . e($o['thing']) . ' to ') . '<b>' . e($o['target']['name']) . '</b> at ' . e($o['target_place']) . '?” <small class="muted">+' . (int)$o['coins'] . ' ' . e(setting('currency_name')) . '</small></p>'
                . $form('_errand', '<input type="hidden" name="folk" value="' . (int)$folk['id'] . '"><button class="btn small">' . ($o['kind'] === 'escort' ? 'Take them along' : 'Take it') . '</button>');
        }
    }
    return $h;
}

/** One villager card with friendship, chat and the errand. */
function local_folk_card(array $u, array $loc, array $folk, array $deliver): string
{
    $uid = (int)$u['id'];
    $pts = stop_friend_points($uid, (int)$folk['id']);
    $lvl = stop_friend_level($pts);
    $talked = (string)q_val('SELECT last_talk FROM stop_friend WHERE user_id = ? AND folk_id = ?', [$uid, (int)$folk['id']]) === gclock_my_date();
    require_once __DIR__ . '/friends.php';
    $hearts = rw_on() ? hearts_html(friend_hearts($pts, STOP_FRIEND_HEARTS)) : str_repeat('💛', $lvl['index']) . str_repeat('🤍', 3 - $lvl['index']);
    // v2.0.77: the button opens the overlay (chat, gift, errand without a reload); without JavaScript it is still the old chat form
    $act = local_form('_chat', '<input type="hidden" name="folk" value="' . (int)$folk['id'] . '"><button class="fbtn" data-folk-stop="' . (int)$folk['id'] . '">💬 ' . ($talked ? 'Chat again' : 'Say hello') . '</button>');
    $h = local_folk_errands($u, $loc, $folk, $deliver, fn(string $k, string $inner) => local_form($k, $inner));   // errand parts: folded under the shared villager row (v2.0.65)
    return villager_row_html(npc_icon($folk['species']), e($folk['name']),
        [e($folk['role']) . ' · ' . e($folk['species']) . ' · ' . e($folk['personality']),
         '<span title="' . e($lvl['name']) . '">' . $hearts . ' ' . e($lvl['name']) . ($lvl['next'] !== null && !rw_on() ? ' <span class="muted">(' . $pts . '/' . $lvl['next'] . ')</span>' : '') . '</span>'],
        $act, $h, '📜 Errand', $h !== '');
}

/**
 * v2.0.77: the picture of a rest-stop villager by species: our own pixel icon where one is drawn (assets/img/ico), else a PLACEHOLDER square
 * (assets/img/folk/<species>.png, red border: real art in claude/todo-art-variety.md), else the species emoji.
 */
function stop_folk_img(array $folk): string
{
    if (($art = stop_folk_art($folk, 'portrait')) !== '') return '<img class="portrait folkimg pix" src="' . e(url($art)) . '" alt="' . e((string)$folk['species']) . '" width="80" height="100">';   // v2.5.37: v3 art
    $sp = strtolower((string)$folk['species']);
    foreach (['mouse', 'bee', 'hedgehog', 'snail', 'frog', 'beetle', 'butterfly', 'cricket', 'ladybird'] as $k) {
        if (str_contains($sp, $k) && pixel_has('assets/img/ico/ico-' . $k . '.png')) return '<img class="portrait folkimg pix" src="' . e(url('assets/img/ico/ico-' . $k . '.png')) . '" alt="' . e((string)$folk['species']) . '" width="72" height="72">';
    }
    foreach (['hare', 'wren', 'mole', 'tortoise', 'moth', 'shrew', 'gecko', 'dragonfly', 'toad', 'grasshopper', 'firefly'] as $k) {
        if (str_contains($sp, $k) && pixel_has('assets/img/folk/' . $k . '.png')) return '<img class="portrait folkimg pix" src="' . e(url('assets/img/folk/' . $k . '.png')) . '" alt="' . e((string)$folk['species']) . '" width="72" height="72">';
    }
    return '<div class="portrait folkimg">' . npc_icon((string)$folk['species']) . '</div>';
}

/**
 * v2.0.77: a villager of the stop you are standing in, as the overlay panel: face, hearts, bio, chat, a gift, and the errand.
 * Every form posts to stopfolk.php (data-sform) and gets the panel back. Returns '' if they are not here.
 */
function stop_folk_panel(array $u, array $loc, int $folkId, string $msg = '', bool $ok = true): string
{
    $uid = (int)$u['id'];
    $folk = q_one('SELECT * FROM stop_folk WHERE id = ? AND location_id = ? AND active = 1', [$folkId, (int)$loc['id']]);
    if (!$folk || gclock_npc_away('s' . $folkId)) return '';   // 2.6.28: away today: nobody to talk to
    $pts = stop_friend_points($uid, $folkId);
    $lvl = stop_friend_level($pts);
    require_once __DIR__ . '/friends.php';
    $today = gclock_my_date();
    $row = q_one('SELECT last_talk, last_gift FROM stop_friend WHERE user_id = ? AND folk_id = ?', [$uid, $folkId]) ?: ['last_talk' => null, 'last_gift' => null];
    $hearts = rw_on() ? hearts_html(friend_hearts($pts, STOP_FRIEND_HEARTS)) : str_repeat('💛', $lvl['index']) . str_repeat('🤍', 3 - $lvl['index']);
    $f = fn(string $k, string $inner) => '<form method="post" action="' . e(url('stopfolk.php')) . '" class="vact" data-sform="1">' . csrf_field() . '<input type="hidden" name="folk" value="' . $folkId . '"><input type="hidden" name="do" value="' . e($k) . '">' . $inner . '</form>';
    $h = '<div class="vpanel box" data-folk="' . $folkId . '">';
    if ($msg !== '') $h .= '<p class="vmsg ' . ($ok ? 'ok' : 'err') . '" role="status">' . e($msg) . '</p>';
    $h .= '<div class="npchead"><div class="npcpic">' . stop_folk_img($folk) . '</div><div class="npcid"><h2>' . e($folk['name']) . '</h2>'
        . '<p class="muted">' . e($folk['role']) . ' · ' . e($folk['species']) . ' · ' . e($folk['personality']) . '</p>'
        . '<p>' . $hearts . ' ' . e($lvl['name']) . ($lvl['next'] !== null && !rw_on() ? ' <span class="muted">(' . $pts . '/' . $lvl['next'] . ')</span>' : '') . '</p>'
        . '<p>📍 ' . e($loc['name']) . '</p></div></div>';
    if (!empty($folk['bio'])) $h .= '<p>' . e((string)$folk['bio']) . '</p>';
    $h .= $f('chat', '<button class="btn"' . ($row['last_talk'] === $today ? ' disabled' : '') . '>💬 ' . ($row['last_talk'] === $today ? 'Chatted today' : 'Say hello') . '</button>');
    if ($row['last_gift'] === $today) {
        $h .= '<p class="help">🎁 Gift given today.</p>';
    } elseif (!($giftable = stop_giftable($uid))) {
        $h .= '<p class="help">🎁 Nothing in your Satchel to give.</p>';
    } else {
        require_once __DIR__ . '/friends.php';
        $fake = ['slug' => 'stop-' . $folkId, 'name' => $folk['name']];   // (no id: npc_tastes would try to store a favourite on the npcs table)
        $sel = '<select name="item_id" aria-label="Gift">';
        foreach ($giftable as $g) $sel .= '<option value="' . (int)$g['id'] . '">' . e($g['name']) . ' ×' . (int)$g['qty'] . '</option>';
        $sel .= '</select>';
        $h .= '<p class="vact"><button type="button" class="btn alt" data-giftopen="1">🎁 Give a gift</button></p><noscript>' . $f('gift', $sel . ' <button class="btn alt">🎁 Give</button>') . '</noscript>'
            . gift_picker_html($fake, [], $giftable, false, url('stopfolk.php'), '<input type="hidden" name="folk" value="' . $folkId . '">', ' data-sform="1"');
    }
    $deliver = array_filter(stop_errands_active($uid), fn($e) => (int)$e['target_loc'] === (int)$loc['id']);
    $h .= local_folk_errands($u, $loc, $folk, $deliver, $f);
    return $h . '</div>';
}

/** v2.0.77: the overlay's mount point and script, once per page (assets/folkoverlay.js). Buttons with data-folk-npc / data-folk-stop open it. */
function folk_overlay_html(): string
{
    static $done = false;
    if ($done) return '';
    $done = true;
    return '<div id="folkov" hidden data-csrf="' . e(csrf_token()) . '" data-npc="' . e(url('villagers.php')) . '" data-page="' . e(url('villagers.php')) . '" data-stop="' . e(url('stopfolk.php')) . '"></div>'
        . '<script src="' . e(url('assets/folkoverlay.js?v=' . APP_VERSION)) . '" defer></script>';
}

/** The local page for a village (shown on the Town tab when you're not in a town). */
function local_panel(array $u, array $loc): string
{
    $uid = (int)$u['id'];
    $types = stop_types();
    $type = stop_type_of($loc);
    $t = $types[$type] ?? ['icon' => '🪧', 'name' => 'Rest stop', 'hue' => 100, 'ambience' => '', 'intro' => ''];
    [$isNew, $stampMsgs] = stop_stamp($uid, $loc);
    $now = stop_now($loc);
    $rc = stop_region_code($loc);
    $wi = hollow_weather_info($now['we'], $now['dp']);
    $amb = array_map('trim', explode(';;', (string)$t['ambience']));
    $ambLine = $amb[array_search($now['dp'], ['dawn', 'day', 'dusk', 'night'], true)] ?? ($amb[0] ?? '');
    // 2.8.60: no slots per visit, no daily cap, no "tired" halving. 2.8.64: each activity once a game day here (stop_done_today)
    $pool = stop_pool($loc, $now, $uid);
    $doneToday = stop_done_today($uid, (int)$loc['id']);
    $leftToday = count(array_filter($pool['offer'], fn($a) => !in_array((string)$a['slug'], $doneToday, true)));
    $jobs = local_jobs($u, $loc);   // stop jobs: the three jobs, the nap and the inn of a village or haven ([] at a market town, the hub, and with stop_jobs_on 0)
    $job = $jobs ? $jobs[0] : null;
    foreach ($jobs as $js) if (local_job_todo($js)) $leftToday++;   // a job step that can be done now counts as a thing to do
    $adoption = stop_adoption((int)$loc['id']);
    $tier = $adoption ? (int)$adoption['tier'] : 0;

    $h = '<section class="st" data-sh="' . (int)$t['hue'] . '" data-stop-type="' . e($type) . '" data-dp="' . e($now['dp']) . '">';
    $h .= '<header class="st-head"><div class="st-art">' . stop_svg($type, 'icon', 'st-ico-lg') . '</div><div class="st-headtxt"><h2>' . e($t['name']) . '</h2><p class="st-amb">' . e($ambLine) . '</p>' . (($hp = $pool['happening'] ?? null) ? '<p class="st-hap"><b>' . e($hp['icon'] . ' ' . $hp['name']) . '</b> · ' . e(str_replace('{place}', (string)$loc['name'], $hp['headline'])) . '</p>' : '')
        . '<p class="st-chips"><span class="chip">' . HOLLOW_DAYPARTS[$now['dp']][0] . ' ' . HOLLOW_DAYPARTS[$now['dp']][1] . '</span><span class="chip">' . $wi['emoji'] . ' ' . e($wi['label']) . '</span><span class="chip">' . HOLLOW_SEASONS[$now['se']][0] . ' ' . HOLLOW_SEASONS[$now['se']][1] . '</span>'
        . ($tier ? '<span class="chip">★ Tier ' . $tier . '</span>' : '') . '</p></div></header>';
    if (stop_marks_active($uid)) $h .= mark_plaque_html($u, $loc);   // lasting marks: one plaque line per full bar
    if ($isNew || $stampMsgs) {
        $h .= '<div class="box notice st-newstamp"><div class="st-stamp has" data-sh="' . (int)$t['hue'] . '">' . stop_svg($type, 'stamp', 'st-stamp-art') . '<b>' . e($loc['name']) . '</b></div><div>';
        foreach ($stampMsgs as $m) $h .= '<p>' . e($m) . '</p>';
        $h .= '<p class="help"><a href="' . e(url('town.php?view=passport')) . '">Open your passport →</a></p></div></div>';
    }
    // v1.3.0: tabs. Do (things to do), Folk (villagers and errands), Stop (plaque, passport, adopting)
    $tab = (string)($_GET['t'] ?? 'do');
    if (!in_array($tab, ['do', 'folk', 'stop'], true)) $tab = 'do';
    $GLOBALS['st_tab'] = $tab;
    $deliver = array_filter(stop_errands_active($uid), fn($e) => (int)$e['target_loc'] === (int)$loc['id']);
    $folk = stop_folk_of($loc, true);   // 2.6.28: villagers who are away today are not listed
    $ready = count($deliver);
    foreach ($folk as $f) {
        $o = stop_errand_offer($u, $loc, $f);
        if ($o && !isset($o['taken']) && $o['kind'] === 'fetch' && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$o['item']['id']]) >= (int)$o['qty']) $ready++;
    }
    $tabs = ['do' => '🧭 Do', 'folk' => '👥 Villagers', 'stop' => '🏡 Stop'];
    $h .= '<nav class="tabs st-tabs" aria-label="Rest stop sections">';
    foreach ($tabs as $k => $lab) {
        $h .= '<a class="' . ($tab === $k ? 'on' : '') . '" href="' . e(url(($loc['kind'] === 'market' ? 'town.php?view=reststop' : 'town.php') . ($k === 'do' ? '' : ($loc['kind'] === 'market' ? '&' : '?') . 't=' . $k))) . '">' . $lab . ($k === 'folk' && $ready ? ' <span class="st-tabbadge" title="Ready to hand in" aria-label="' . $ready . ' ready to hand in">' . $ready . '</span>' : '') . ($k === 'do' && $leftToday > 0 ? ' <span class="st-tabbadge soft" title="Still to do today" aria-label="' . $leftToday . ' still to do today">' . $leftToday . '</span>' : '') . '</a>';
    }
    $h .= '</nav>';

    if ($tab === 'stop') {
        $h .= '<p class="st-intro muted">' . e((string)$t['intro']) . '</p>' . stop_board_html($u, $loc) . stop_plaque($loc);
        if (!$job && $pool['tiers'] && stop_adopt_limit() > 0) {   // 3.0.05: a job place offers no tier acts, so there is nothing to list there
            $h .= '<details class="st-later"><summary>🏡 Unlocked by an adopter (' . count($pool['tiers']) . ')</summary><ul>';
            foreach ($pool['tiers'] as $a) $h .= '<li>' . e((string)$a['icon']) . ' <b>' . e((string)$a['name']) . '</b> <small class="muted">needs tier ' . (int)$a['tier'] . '</small></li>';
            $h .= '</ul></details>';
        }
        $h .= '<p class="help">📖 <a href="' . e(url('town.php?view=passport')) . '">Your stamp passport</a> · ' . count(stop_stamps_of($uid)) . ' stamps</p>';
        if ($loc['kind'] === 'village') $h .= stop_adopt_panel($u, $loc, fn(string $k, string $inner) => local_form($k, $inner));   // a town or haven as a stop (lasting marks) is not adopted and has no land
        $h .= season_fold_html($u) . ($loc['kind'] !== 'village' ? '' : land_card_html($u, $loc, !empty($loc['region_id']) ? q_one('SELECT * FROM regions WHERE id = ?', [$loc['region_id']]) : null));   // v2.0.61: Seasons and Land live on the Stop tab
        return $h . '</section>';
    }
    if ($tab === 'folk') {
        $act = stop_errands_active($uid);
        if ($act) {
            $h .= '<h3 class="st-h">📦 Errands you’re carrying</h3><ul class="st-errlist">';
            foreach ($act as $e) {
                $h .= '<li>' . ($e['kind'] === 'escort' ? '🐾' : '📦') . ' From <b>' . e($e['giver']) . '</b> (' . e($e['giver_place']) . ') to <b>' . e((string)$e['target']) . '</b> at ' . e((string)$e['target_place'])
                    . ' <small class="muted">by ' . e((string)$e['expires_day']) . ' · +' . (int)$e['coins'] . ' ' . e(setting('currency_name')) . '</small>'
                    . local_form('_drop', '<input type="hidden" name="errand" value="' . (int)$e['id'] . '"><button class="btn small alt" data-confirm="Hand this errand back?">Give up</button>') . '</li>';
            }
            $h .= '</ul>';
        }
        $h .= '<h3 class="st-h gx-h">👥 Who’s about</h3><ul class="vlcards st-folks">';   // v2.0.67: felt villager rows
        foreach ($folk as $f) $h .= local_folk_card($u, $loc, $f, $deliver);
        $h .= '</ul>';
        require_once __DIR__ . '/npc_clockwork.php';   // 2.7.01: what the villagers are up to this week (strolls, errands, visits to Trail Sights)
        $up = '';
        foreach (stop_folk_of($loc) as $f) {
            if (gclock_npc_away('s' . (int)$f['id'])) continue;
            $t = npc_cw_doing_text('s' . (int)$f['id']);
            if ($t !== '') $up .= '<li>' . (npc_cw_out('s' . (int)$f['id']) ? '🧭' : '🚶') . ' <b>' . e((string)$f['name']) . '</b> ' . (npc_cw_out('s' . (int)$f['id']) ? 'is out: ' : '') . e(lcfirst($t)) . '</li>';
        }
        if ($up !== '') $h .= '<h3 class="st-h">🕰️ Right now</h3><ul class="st-now">' . $up . '</ul>';
        return $h . folk_overlay_html() . '</section>';
    }

    // activities
    // v2.0.67: felt scene cards (mockup2); each opens a sheet with the blurb and the same forms as before
    $h .= $job ? '<div class="jobbars">' . stop_meters_html($uid, (int)$loc['id']) . '</div>' : stop_meters_html($uid, (int)$loc['id']);   // v2.5.72 (stop jobs: in a box the job's in-place reply refreshes)
    $head = $job ? '<h3 class="st-h gx-h">🧭 Do here <span class="gx-h__sub">' . (rw_on() ? 'mending, and a sit down' : 'three jobs, one for each bar') . '</span></h3><p class="help jobguide">' . e(rw_on() ? STOP_JOB_GUIDE5 : STOP_JOB_GUIDE) . '</p>' . local_jobs_html($u, $loc, $jobs) . '<div class="gcards docards">'
        : '<h3 class="st-h gx-h">🧭 Things to do <span class="gx-h__sub">' . ($pool['offer'] && $leftToday === 0 ? 'all done today: come back tomorrow' : $leftToday . ' left today · each once a day') . '</span></h3><div class="gcards docards">';
    $locked = false;   // 2.8.64: only the activities done today are greyed ($isDone); nothing locks the rest
    $why = '';
    $folk0 = $folk[0] ?? null;
    $shelf = '';
    $acts = '';   // v2.0.80: the stall goes above the activity cards, so the cards are collected first
    $serv = '';   // stop jobs: the services that are not stalls (a rest, a swap), listed with For sale
    foreach ($pool['offer'] as $a) {
        $isDone = in_array((string)$a['slug'], $doneToday, true);   // 2.8.64: done here today
        if (in_array((string)$a['kind'], ['buy', 'snack'], true)) { $shelf .= local_buy_tile($u, $loc, $a, $isDone, $locked); continue; }   // v2.0.17: stalls are picture tiles
        $acts .= local_act_card($u, $loc, $a, $isDone, $why, $folk0);
    }
    if ($pool['tiers'] && stop_adopt_limit() > 0) {   // the next adopter tier's activities, locked, saying the tier they need (the Stop tab lists every tier)
        $nextTier = min(array_map(fn($a) => (int)$a['tier'], $pool['tiers']));
        foreach ($pool['tiers'] as $a) if ((int)$a['tier'] === $nextTier && !in_array((string)$a['kind'], ['buy', 'snack'], true)) $acts .= local_act_card($u, $loc, $a, false, 'Needs tier ' . $nextTier, $folk0);
    }
    $acts .= '</div>';
    $sale = $shelf !== '' ? '<div class="mkstall"><h3 class="st-h">🛒 For sale</h3><div class="shopwrap">' . item_grid($shelf) . '</div></div>' : '';
    if ($job) {   // stop jobs: Do here = the three jobs, the nap and the inn, then the special when its time is on
        $h .= implode('', mark_flag_fx($uid, 'stop_page', ['u' => $u, 'loc' => $loc])['line']) . $head . $acts;
    } else {
        $h .= $sale . implode('', mark_flag_fx($uid, 'stop_page', ['u' => $u, 'loc' => $loc])['line']) . $head . $acts;   // lasting marks: The Parrot Repeats It
    }
    if ($pool['later']) {
        $h .= '<details class="st-later"><summary>🕰️ Other times here (' . count($pool['later']) . ')</summary><ul>';
        foreach ($pool['later'] as $a) $h .= '<li>' . e((string)$a['icon']) . ' <b>' . e((string)$a['name']) . '</b> <small class="muted">' . e(stop_cond_text((string)$a['cond'])) . '</small></li>';
        $h .= '</ul></details>';
    }
    return $h . '</section>';
}
