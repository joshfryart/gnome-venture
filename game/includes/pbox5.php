<?php
declare(strict_types=1);
/**
 * The Puzzle box page of the five regions (puzzlebox.php while pfd_rw()): Box, Collection, Jeff's Piece Stall, Creatures (the Codex) and Help on one screen that never scrolls as a whole.
 * The server sends the shell and one JSON state (pb5_state); assets/pbox5.js draws it and posts to puzzlebox.php, which answers with the new state. Rules: pfdeck.php, piece_stall.php.
 */
require_once __DIR__ . '/pfdeck_view.php';
require_once __DIR__ . '/piece_stall.php';

/** Where pieces come from, in the order of the Collection: group => [label, icon (assets/img/...), how to get them]. */
const PB5_SRC = [
    'start' => ['Knacks', 'ico/ico-gnome-hat.png', 'You learn these as you level up.'],
    'crop' => ['Crops', 'ico/ico-sprout.png', 'Harvest one of a kind and its piece is yours. More harvests, higher rank.'],
    'place' => ['Villages', 'ico/ico-home.png', 'Bring everyone home to a village and it gives you a piece.'],
    'trophy' => ['Creatures', 'ico/ico-paw.png', 'Calm creatures and they show you their moves.'],
    'tool' => ['Tools', 'ico/ico-shears.png', 'Any tool you own can hang on your fight belt.'],
    'craft' => ['Workshop', 'ico/ico-hammer.png', 'Make one thing of each sort. Make many, higher rank.'],
    'region' => ['Great Repairs', 'ico/ico-lantern.png', 'Finish a region’s Great Repair for its two pieces.'],
    'legend' => ['Rare crops', 'ico/ico-crown.png', 'Harvest a rare crop three times.'],
    'call' => ['Calling', 'ico/ico-staff.png', 'A gift from your calling, and one more much later.'],
    'wear' => ['Clothes', 'ico/ico-gloves.png', 'Some clothes bring a piece while you wear them.'],
    'pal' => ['Pals', 'ico/ico-bird.png', 'A pal that walks with you brings its own piece.'],
];

/** Where to go for a piece that is still to find: group => [button, page]. */
const PB5_GO = ['crop' => ['To the garden', 'garden.php'], 'legend' => ['To the garden', 'garden.php'], 'craft' => ['To the workshop', 'crafting.php'], 'tool' => ['To the shops', 'world.php?tab=markets'],
    'place' => ['To the map', 'world.php'], 'region' => ['To the map', 'world.php'], 'trophy' => ['To the map', 'world.php'], 'call' => ['To your calling', 'gnome.php?tab=calling']];

function pb5_group(string $src): string
{
    return ['basic' => 'start', 'knack' => 'start', 'calling' => 'call', 'stat' => 'place', 'friend' => 'wear', 'gourmand' => 'wear'][$src] ?? $src;
}

/** What the gnome has done towards the pieces: counts per source, read once. */
function pb5_counts(array $u): array
{
    $uid = (int)$u['id']; $n = ['crop' => [], 'legend' => [], 'craft' => []]; $kinds = pfd_crop_kinds();
    foreach (q('SELECT i.slug, m.grown AS g FROM user_food_mastery m JOIN items i ON i.id = m.item_id WHERE m.user_id = ? AND m.grown > 0', [$uid])->fetchAll() as $r) {
        if ($k = $kinds[(string)$r['slug']] ?? '') $n['crop'][$k] = ($n['crop'][$k] ?? 0) + (int)$r['g'];
        $n['legend'][(string)$r['slug']] = (int)$r['g'];
    }
    foreach (q('SELECT r.category AS c, SUM(ur.made) AS n FROM user_recipes ur JOIN recipes r ON r.id = ur.recipe_id WHERE ur.user_id = ? GROUP BY r.category', [$uid])->fetchAll() as $r) $n['craft'][(string)$r['c']] = (int)$r['n'];
    return $n;
}

/** How far a piece is: [done, needed, line] towards getting it (not owned) or towards its next rank (owned); null when there is nothing to count. $p = deck entry, $c = pb5_counts, $mended = region code => %. */
function pb5_progress(array $u, array $p, bool $own, array $c, array $mended): ?array
{
    $ref = (string)$p['ref']; $rank = (int)($p['held'] ?? $p['rank']); $lvl = (int)$u['level'];
    $next = fn(array $marks, int $n): ?int => array_values(array_filter($marks, fn($m) => $m > $n))[0] ?? null;
    switch ($p['src']) {
        case 'basic': case 'knack':
            if (!$own) return [$lvl, (int)$ref, 'You are level ' . $lvl . '.'];
            $at = level_of('knack2:' . $p['k'])[0] ?? (in_array($p['k'], array_merge(PFD_CORE, PFD_STARTER_FIXED), true) ? level_of('knack2:all')[0] : 0);
            return $rank < 2 && $at > $lvl ? [$lvl, $at, 'Rank II at level ' . $at . ', or have it polished.'] : null;
        case 'crop': case 'legend':
            $n = $c[$p['src']][$ref] ?? 0;
            if (!$own) return $p['src'] === 'legend' ? [$n, PFD_LEGEND_HARVESTS, $n . ' of ' . PFD_LEGEND_HARVESTS . ' harvests.'] : null;
            return ($m = $next(PFD_HARVEST_MARKS, $n)) ? [$n, $m, $n . ' harvested. Rank ' . PFD_ROMAN[pfd_harvest_rank($m)] . ' at ' . $m . '.'] : null;
        case 'craft':
            $n = $c['craft'][$ref] ?? 0; $marks = craft_mastery_list('category_mastery_tiers', [100, 500, 2000]);
            return $own && ($m = $next($marks, $n)) ? [$n, $m, $n . ' made. Rank ' . PFD_ROMAN[min(4, 2 + (int)array_search($m, $marks, true))] . ' at ' . $m . '.'] : null;
        case 'stat': case 'region':
            $code = $p['src'] === 'region' ? $ref : (pfd_place_pieces()[$p['key']]['code'] ?? 'NA'); $n = $mended[$code] ?? 0;
            if (!$own) return $p['src'] === 'region' ? [$n, 100, pb5_region($code) . ': ' . $n . '% mended.'] : null;
            return ($m = $next([50, 75, 100], $n)) ? [$n, $m, pb5_region($code) . ' is ' . $n . '% mended. Rank ' . PFD_ROMAN[pfd_mend_rank($m)] . ' at ' . $m . '%.'] : null;
        case 'trophy':
            [$kind, $step] = explode(':', $ref);
            if ($own || $kind === 'boss') return null;
            $n = pfd_calmed((int)$u['id'], $kind); $need = pfd_trophy_need($kind, (int)$step);
            return [min($n, $need), $need, min($n, $need) . ' of ' . $need . ' calmed.'];
    }
    return null;
}

function pb5_region(string $code): string
{
    static $N = null;
    $N ??= array_column(q('SELECT code, gnomish_name FROM regions')->fetchAll(), 'gnomish_name', 'code');
    return (string)($N[$code] ?? $code);
}

/** A deck entry for a piece the gnome does not have (rank I, or the rank it comes with). */
function pb5_locked(string $key, array $p): array
{
    $e = $p['src'] === 'stat' ? ['ref' => $p['ref']] + pfd_stat_entry($p, 10) : $p;
    return ['key' => $key, 'k' => $p['k'], 'rank' => max(1, (int)(($p['rar'] ?? 0) === 'src' ? 1 : ($p['rar'] ?? 1))), 'life' => 3, 'gear' => false, 'tool' => '', 'on' => false, 'out' => ''] + $e + ['blurb' => '', 'ref' => ''];
}

/** Everything the page draws. */
function pb5_state(array $u): array
{
    $uid = (int)$u['id']; $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $d = pfd_deck($u); $src = pfd_sources($u); $c = $d['counts']; $mods = pfight_mods($uid); $grants = pfd_grants($uid);
    foreach (['craft_mastery', 'crafting', 'tools'] as $f) require_once __DIR__ . '/' . $f . '.php';
    $cnt = pb5_counts($u); $out = []; $cal = (string)($u['calling'] ?? '');
    $own = array_column($d['pieces'], null, 'key'); $list = $d['pieces'];
    foreach (pfd_all_pieces() as $key => $p) {
        if (isset($own[$key])) continue;
        if ($p['src'] === 'calling' && ($cal === '' ? str_contains((string)$p['ref'], ':') : explode(':', (string)$p['ref'])[0] !== $cal)) continue;   // the gifts of the other callings are not waiting for this gnome
        $e = pb5_locked($key, $p);
        if ($p['src'] === 'tool' && isset($src['tools'][$p['ref']])) { $e['rank'] = (int)$src['tools'][$p['ref']]; $e['have'] = true; }
        $list[] = $e;
    }
    $beltAt = array_column($d['belt'], null, 'type');
    foreach (pfv_entries($u, $list) as $p) {
        $key = (string)$p['key']; $has = isset($own[$key]) || !empty($p['have']); $g = pb5_group((string)$p['src']);
        $why = '';
        if ($has && !$p['on'] && empty($p['gear'])) {
            if (in_array($p['src'], PFD_LARDER_SRC, true) && $c['larder'] >= $c['larder_max']) $why = 'larder';
            elseif (in_array($p['src'], PFD_KEEP_SRC, true) && $c['keeps'] >= $c['keeps_max']) $why = 'keeps';
        }
        $tag = (string)($p['tag'] ?? ''); $tx = pfv_tag_text($p); $rk = (int)$p['rank']; $held = (int)($p['held'] ?? $rk); $m = (string)($mods[$p['k']] ?? '');
        $row = ['n' => $p['n'], 't' => $p['t'], 'v' => (int)$p['v'], 'e' => $p['e'], 'tag' => isset(PF_TAGS[$tag]) ? $tag : '', 'tt' => $tx ? $tx[1] : '', 'tx' => pf_type_text((string)$p['t'], (int)$p['v']), 'bl' => (string)($p['blurb'] ?? ''), 'g' => $g, 'rk' => $rk,
            'own' => $has, 'w' => pb5_where($p, $has)];
        foreach (['ik', 'st'] as $f) if (!empty($p[$f])) $row[$f] = (string)$p[$f];
        if ($held !== $rk) $row['held'] = $held;
        if (!empty($p['on'])) $row['on'] = true;
        if (($p['out'] ?? '') !== '') $row['out'] = $p['out'];
        if ($why !== '') $row['why'] = $why;
        if ($m !== '' && isset(PFD_FINISH[$m]) && pfight_mod_fits($m, (string)$p['t'])) { $row['m'] = $m; $row['mr'] = PF_MODS[$m][3]; }
        if (isset($src['cuts'][$p['k']])) $row['cut'] = true;
        if ($has && pfd_can_polish($p)) { $row['pol'] = true; if (pfd_takes_token($p) && $held < 4) $row['tok'] = true; }
        if ($pr = pb5_progress($u, $p, $has, $cnt, $src['mended'])) $row['p'] = $pr;
        if ($p['src'] === 'tool') { $row['tool'] = (string)$p['ref']; }
        if ($p['src'] === 'stat') $row['sub'] = pfd_place_pieces()[$key]['code'];
        if ($p['src'] === 'region') $row['sub'] = (string)$p['ref'];
        if ($p['src'] === 'trophy') $row['sub'] = explode(':', (string)$p['ref'])[0];
        if ($p['src'] === 'pal' && preg_match('/^[a-z0-9-]+$/', (string)$p['ref']) && is_file(__DIR__ . '/../assets/img/pals/perch/' . $p['ref'] . '.png')) $row['pic'] = 'pals/perch/' . $p['ref'] . '.png';
        $out[$key] = $row;
    }
    $wear = pfd_wear($u); $belt = $tools = [];
    foreach ($d['belt'] as $b) $belt[] = ['tool' => $b['type'], 'left' => $b['left'], 'max' => $b['max'], 'st' => $b['state'], 'out' => $own['t:' . $b['type']]['out'] ?? ''];
    foreach ($src['tools'] as $type => $tier) if (!isset($beltAt[$type])) $tools[] = ['tool' => $type, 'left' => (int)($wear[$type]['left'] ?? 0), 'max' => (int)($wear[$type]['max'] ?? 1)];
    $kit = item_id_by_slug(PFD_REPAIR);
    [$today] = pfight_offer_today($uid); $offers = pfight_offers($uid); $cuts = [];
    if ($offers) foreach ($d['pieces'] as $p) if ($x = pfd_polish_cuts($p, (int)$offers[0]['id'], (int)$offers[0]['rarity'], $mods[$p['k']] ?? '')) $cuts[$p['key']] = $x;
    return ['level' => (int)$u['level'], 'petals' => (int)$u['coins'], 'max' => $c['max'], 'c' => array_intersect_key($c, array_flip(['n', 'kit', 'belt', 'pals', 'hurt', 'larder', 'larder_max', 'keeps', 'keeps_max'])), 'slots' => $d['slots'], 'nextDeck' => pb5_next_deck($u),
        'notes' => $d['notes'], 'locked' => $d['locked'], 'auto' => $d['auto'], 'quick' => pfd_quick_on($u), 'P' => $out, 'belt' => $belt, 'tools' => $tools, 'kits' => $kit ? (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $kit]) : 0,
        'fresh' => pfd_fresh($uid, $d['pieces']), 'soon' => pb5_soon($out), 'fam' => pb5_families($uid, $grants),
        'pol' => ['n' => count($offers), 'bank' => PF_OFFER_BANK, 'id' => (int)($offers[0]['id'] ?? 0), 'cuts' => (object)$cuts, 'price' => stall_price($u), 'why' => stall_why($u), 'sold' => stall_sold($uid), 'today' => min($today, pfd_offer_cap($u)), 'cap' => pfd_offer_cap($u),
            'tok' => pfd_tokens_left($u), 'tokAt' => pb5_next_token($u)]];
}

/** Where a piece comes from: how to get it, or for a piece the gnome has, how it came. */
function pb5_where(array $p, bool $own): string
{
    if ($p['src'] === 'wear') return 'You are wearing it: My Gnome, Wearing.';
    if ($p['src'] === 'pal') return $p['n'] . ' walks with you.';
    $how = pfd_where((string)$p['key']); $ref = (string)$p['ref'];
    if (!$own) return $how;
    switch ($p['src']) {
        case 'knack': return (int)$ref <= 1 ? $how : 'Learned at level ' . (int)$ref . '.';
        case 'stat': return 'A thank you from ' . (q_val('SELECT name FROM locations WHERE slug = ?', [pfd_place_pieces()[$p['key']]['place']]) ?: 'its village') . '.';
        case 'crop': return 'From your garden. It takes a place in the Larder.';
        case 'legend': return 'From your ' . strtolower((string)(q_val('SELECT name FROM items WHERE slug = ?', [$ref]) ?: $ref)) . '. It takes a place in the Larder.';
        case 'craft': return 'From your work at the bench: ' . strtolower(CRAFT_CATEGORIES[$ref][0]) . '.';
        case 'region': return 'Given at the Great Repair: ' . R5_GREAT[$ref] . '.';
        case 'trophy': return explode(':', $ref)[0] === 'boss' ? 'Learned in its lair, from the ' . q_val('SELECT name FROM creatures WHERE slug = ?', [R5_BOSS[explode(':', $ref)[1]]]) . '.' : 'Learned from the ' . pfd_family_name(explode(':', $ref)[0]) . ' creatures you calmed.';
        case 'tool': return 'From your ' . strtolower(TOOL_TYPES[$ref][0]) . ' tool.';
    }
    return $how;
}

/** The next level that gives a bigger deck, or 0. */
function pb5_next_deck(array $u): int { return array_values(array_filter(level_of('deck'), fn($l) => $l > (int)$u['level']))[0] ?? 0; }
function pb5_next_token(array $u): int { return array_values(array_filter(level_of('rank_token'), fn($l) => $l > (int)$u['level']))[0] ?? 0; }

/** Pieces that are closest: the next knack, two trophies, two villages, two crops, a craft. */
function pb5_soon(array $P): array
{
    $by = [];
    foreach ($P as $key => $r) if (!$r['own']) $by[$r['g']][$key] = isset($r['p']) && $r['p'][1] > 0 ? $r['p'][1] - $r['p'][0] : 50;
    $out = [];
    foreach (['start' => 1, 'trophy' => 2, 'place' => 2, 'crop' => 2, 'craft' => 1] as $g => $n) { $q = $by[$g] ?? []; if ($g !== 'place') asort($q); $out = array_merge($out, array_slice(array_keys($q), 0, $n)); }
    return $out;
}

/** The six families of wild creatures: kind => ['n' name, 'c' => [[picture, calmed], ...]], and the five guardians under 'boss'. */
function pb5_families(int $uid, array $grants): array
{
    $F = [];
    foreach (pfd_roster() as $slug => $x) {
        if (($k = pfd_trophy_kind($x)) === '' || in_array($slug, R5_BOSS, true)) continue;
        $F[$k]['n'] ??= pfd_family_name($k);
        $F[$k]['c'][] = [($img = creature_image($slug, true)) ? url($img) : '', isset($grants['calm:' . $slug]) ? 1 : 0];
    }
    $F['boss']['n'] = 'Guardians';
    foreach (R5_BOSS as $code => $slug) $F['boss']['c'][] = [($img = creature_image($slug, true)) ? url($img) : '', isset($grants['y:boss:' . $code]) ? 1 : 0];
    return $F;
}

/** The POST actions of the page. Returns [ok, message]. */
function pb5_post(array $u, string $do, array $in): array
{
    $key = (string)($in['key'] ?? '');
    switch ($do) {
        case 'pb_look':
            foreach (array_intersect(pfd_fresh((int)$u['id'], pfd_build(pfd_sources($u))['pieces']), array_map('strval', (array)($in['keys'] ?? []))) as $k) pfd_mark((int)$u['id'], 'look:' . $k);
            return [true, ''];
        case 'pb_buy': return stall_buy($u);
        case 'pb_polish':
            $why = pfd_polish_apply($u, (int)($in['offer'] ?? 0), $key, $cut = (string)($in['cut'] ?? ''));
            return $why ? [false, $why] : [true, $cut === 'cut' ? 'A finer cut. It plays at rank II now.' : PFD_FINISH[$cut][0] . ' it is.'];
        case 'pb_token':
            $why = pfd_token_use($u, $key);
            return $why ? [false, $why] : [true, 'One rank up.'];
    }
    return pfv_post($u, $do, $in);
}

/** The page. $tab: box | all | stall | codex | how. */
function pb5_page(array $u, string $tab): void
{
    $tab = ['kit' => 'box', 'belt' => 'box', 'pals' => 'box'][$tab] ?? $tab;
    if (!in_array($tab, ['box', 'all', 'stall', 'codex', 'how'], true)) $tab = 'box';
    page_header('Puzzle box');
    $v = '?v=' . APP_VERSION;
    echo '<link rel="stylesheet" href="' . e(url('assets/pbox5.css' . $v)) . '">'
        . '<div class="pb5" id="pb5" data-tab="' . $tab . '"><header class="ptop"><h1>' . pfv_img('ico/ico-jigsaw-box.png', 32) . '<span>Puzzle box</span></h1><nav class="ptabs" aria-label="Puzzle box">';
    foreach (['box' => 'Box', 'all' => 'Collection', 'stall' => 'Jeff’s stall', 'codex' => 'Creatures', 'how' => 'Help'] as $k => $l)
        echo '<a href="' . e(url('puzzlebox.php' . ($k === 'box' ? '' : '?t=' . $k))) . '" data-tab="' . $k . '"' . ($k === $tab ? ' class="on" aria-current="page"' : '') . '>' . $l . '<b class="n" hidden></b></a>';
    echo '</nav></header>';
    if ($tab === 'how') { require_once __DIR__ . '/pfintro.php'; echo '<div class="ppage pfv">' . pfi_tab_html() . '</div>'; }
    elseif ($tab === 'codex') { require_once __DIR__ . '/pfcodex.php'; $z = (string)($_GET['z'] ?? 'all'); echo '<div class="ppage pfv pbx">' . pfcx_html($u, (string)($_GET['c'] ?? ''), in_array($z, ['small', 'medium', 'large', 'boss'], true) ? $z : 'all') . '</div>'; }
    else echo '<div class="body"></div>';
    echo '<div class="says" role="status" aria-live="polite"></div></div>' . str_replace(e(url('assets/pfv1box.js' . $v)), e(url('assets/pbox5.js' . $v)), str_replace('"mods":{}', '"mods":' . json_encode(array_map(fn($m) => 1, PFD_FINISH)), pfv_assets()));
    if (!in_array($tab, ['how', 'codex'], true)) echo '<script type="application/json" id="pb5data">' . json_encode(pb5_static() + ['S' => pb5_state($u)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
    page_footer();
}

/** What never changes while the page is open. */
function pb5_static(): array
{
    require_once __DIR__ . '/tools.php';
    $reg = []; foreach (R5 as $c) $reg[$c] = pb5_region($c);
    return ['csrf' => csrf_token(), 'api' => url('puzzlebox.php'), 'img' => url('assets/img/'), 'src' => PB5_SRC, 'types' => PFV_TYPE, 'fin' => array_map(fn($k) => array_merge(PFD_FINISH[$k], [PF_MODS[$k][4]]), array_combine(array_keys(PFD_FINISH), array_keys(PFD_FINISH))), 'go' => array_map(fn($g) => [$g[0], url($g[1])], PB5_GO), 'reg' => $reg, 'tools' => array_map(fn($t) => $t[0], TOOL_TYPES), 'cur' => (string)setting('currency_name')];
}
