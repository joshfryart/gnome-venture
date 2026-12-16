<?php
declare(strict_types=1);
/**
 * Lasting marks: the info flags (class F, family A5) that put something real on a page, not only the chip under the header
 * (claude/perk-plans/s6a-flags-shops-stop-today.md; claude/perk-audit.md top problem 1). Model: Known at the Stalls (items_ever.php).
 *
 * MARK_FLAG_FX: perk key => [slot, renderer]. A page asks for its slot with mark_flag_fx($uid, $slot, $ctx) and gets
 * ['tag' => [html...], 'line' => [html...], 'text' => [plain...]]: what each held flag of that slot has to say. Exact keys only: a family
 * gate would unlock all 60 A5 flags at once (stop_mark_flag() never takes a family). Everything is behind mark_hooks_on(): with lasting marks off
 * every call returns at once, without a query, and no page changes.
 * Slots: shop_item (a shelf tile), stop_check (the sub line of a check's way), stop_act (a Do card), stop_page (a stop's page),
 * stop_board (its notice board), today (the Today header), own (built elsewhere: Known at the Stalls).
 * Renderers (mkf_*) read with a per-request cache (mkf_cache_reset() for tests) and return [] when their data is missing.
 */
require_once __DIR__ . '/stop_mark_charges.php';

const MARK_FLAG_FX = [
    'known_at_the_stalls' => ['own', ''],
    'knows_every_alley' => ['shop_item', 'mkf_carry_count'],
    'no_bargain_without_tea' => ['shop_item', 'mkf_last_paid'],
    'stallholders_wink' => ['shop_item', 'mkf_native_here'],
    'steel_pans_on_the_quay' => ['shop_item', 'mkf_usual_price'],
    'measured_twice' => ['stop_check', 'mkf_roll_needed'],
    'rehung_echo_bell' => ['stop_check', 'mkf_stat_bonus'],
    'seen_through_clear_glass' => ['stop_act', 'mkf_never_done'],
    'a_story_from_the_spider' => ['stop_act|job_card', 'mkf_lore_unheard'],
    'sees_itself_in_obsidian' => ['stop_act', 'mkf_bar_points'],
    'reads_the_leaves' => ['stop_act', 'mkf_best_for_lowest'],
    'the_hollow_tells_you_twice' => ['stop_act', 'mkf_rest_gives'],
    'the_parrot_repeats_it' => ['stop_page', 'mkf_folk_unchatted'],
    'news_from_three_roads' => ['stop_board', 'mkf_three_roads'],
    'an_opinion_on_every_fish' => ['today', 'mkf_day_after_tomorrow'],
    'brass_on_the_bandstand' => ['today', 'mkf_festival_today'],
    'conch_telegraph' => ['today', 'mkf_isles_sea'],
    'lantern_set_on_the_river' => ['today', 'mkf_season_days_left'],
    'reads_the_tide_table' => ['today', 'mkf_next_low_tide'],
    'smells_rain_coming' => ['today', 'mkf_weather_change'],
    'smudge_pot' => ['today', 'mkf_pest_warning'],
    'town_criers_second_wind' => ['today', 'mkf_unvisited_stops'],
    'wave_watchers_almanac' => ['today', 'mkf_moon_phase'],
];

/** Does this gnome hold this exact flag perk, with lasting marks on? (An exact key, never a family.) */
function stop_mark_flag(int $uid, string $key): bool
{
    if ($uid < 1 || !mark_hooks_on()) return false;
    require_once __DIR__ . '/stops.php';
    foreach (mark_held($uid) as $p) if ($p['class'] === 'F' && $p['key'] === $key) return true;
    return false;
}

function &mkf_cache(): array
{
    static $c = [];
    return $c;
}

/** Forget what the renderers read (tests, and after a write in the same request). */
function mkf_cache_reset(): void
{
    $c = &mkf_cache();
    $c = [];
}

/**
 * What every held flag of $slot adds to a page: ['tag' => [html], 'line' => [html], 'text' => [plain]].
 * tag and line come wrapped (span.mkf / p.help.mkf with data-mkf = the perk key and the perk's name as its title); text is plain, for a caller that escapes.
 * Empty at once (no query) for a guest or with lasting marks off.
 */
function mark_flag_fx(int $uid, string $slot, array $ctx = []): array
{
    $out = ['tag' => [], 'line' => [], 'text' => []];
    if ($uid < 1 || !mark_hooks_on()) return $out;
    require_once __DIR__ . '/stops.php';
    $seen = [];
    $table = MARK_FLAG_FX + MARK_FLAG_FX_B;
    foreach (mark_held($uid) as $p) {
        $k = (string)$p['key'];
        if ($p['class'] !== 'F' || isset($seen[$k]) || !in_array($slot, explode('|', (string)($table[$k][0] ?? '')), true)) continue;
        $seen[$k] = true;
        $fn = $table[$k][1];
        if ($fn === '' || !function_exists($fn)) continue;
        try {
            $r = $fn($uid, $p, $ctx);
        } catch (Throwable $e) {
            error_log('mark_flag_fx ' . $k . ': ' . $e->getMessage());   // a flag never breaks a page
            continue;
        }
        if (!is_array($r)) continue;
        $name = e((string)$p['name']);
        if (($r['tag'] ?? '') !== '') $out['tag'][] = '<span class="mkf" data-mkf="' . e($k) . '" title="' . $name . '">' . $r['tag'] . '</span>';
        if (($r['line'] ?? '') !== '') $out['line'][] = '<p class="help mkf" data-mkf="' . e($k) . '">' . $r['line'] . '</p>';
        if (($r['text'] ?? '') !== '') $out['text'][] = (string)$r['text'];
    }
    return $out;
}

/** The Today flags as one line (p.todayfx.mkf-today), '' when none: the greeting header (today_head_html) and the slim Today tab (home_slim_today_html) both draw it. */
function mark_today_flags_html(array $u, ?array $fc = null): string
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || !mark_hooks_on()) return '';
    $tags = mark_flag_fx($uid, 'today', ['u' => $u, 'fc' => $fc ?? hollow_forecast(hollow_user_region($u), 3)])['tag'];
    return $tags ? '<p class="todayfx tline mkf-today">' . implode(' ', $tags) . '</p>' : '';
}

// ---------------------------------------------------------------- shops: the last price paid (the one flag with a history of its own)

function mark_last_buy_schema(string $ID, string $END): array
{
    return ["CREATE TABLE IF NOT EXISTS mark_last_buy (
        user_id $ID NOT NULL,
        item_id $ID NOT NULL,
        total INT NOT NULL DEFAULT 0,
        qty INT NOT NULL DEFAULT 1,
        day VARCHAR(10) NOT NULL,
        PRIMARY KEY (user_id, item_id)
    )$END"];
}

/** The table on an install that upgraded before it existed. Once per request, never inside a transaction (MySQL DDL ends one). */
function mark_last_buy_table(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try { q('SELECT 1 FROM mark_last_buy LIMIT 1'); return $ok = true; } catch (Throwable $e) { /* make it */ }
    $sqlite = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    foreach (mark_last_buy_schema($sqlite ? 'INTEGER' : 'INT UNSIGNED', $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci') as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { error_log('mark_last_buy: ' . $e->getMessage()); return $ok = false; }
    }
    return $ok = true;
}

/** A shop or stall buy went through: remember what this gnome paid. Only while lasting marks are on, for every gnome (so a perk earned later has its history). */
function mark_last_buy_note(int $uid, int $itemId, int $total, int $qty): void
{
    if (!mark_hooks_on() || $qty < 1 || $uid < 1 || $itemId < 1) return;
    try {
        if (!mark_last_buy_table()) return;
        q('REPLACE INTO mark_last_buy (user_id, item_id, total, qty, day) VALUES (?, ?, ?, ?, ?)', [$uid, $itemId, max(0, $total), $qty, gclock_my_date()]);
        $c = &mkf_cache();
        unset($c['lastbuy'][$uid]);
    } catch (Throwable $e) {
        error_log('mark_last_buy_note: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------- small helpers

function mkf_signed(int $n): string
{
    return $n < 0 ? '−' . abs($n) : '+' . $n;
}

function mkf_plain_time(float $hour): string
{
    $h = (int)floor($hour);
    $m = (int)round(($hour - $h) * 60);
    if ($m >= 60) { $h++; $m = 0; }
    return sprintf('%02d:%02d', $h % 24, $m);
}

/** [region code => [id, gnomish name]] */
function mkf_regions(): array
{
    $c = &mkf_cache();
    if (!isset($c['regions'])) {
        $c['regions'] = [];
        foreach (q('SELECT id, code, gnomish_name FROM regions')->fetchAll() as $r) $c['regions'][(string)$r['code']] = [(int)$r['id'], (string)$r['gnomish_name']];
    }
    return $c['regions'];
}

/** The region code of the place the gnome stands in ('' at the hub or anywhere with no region): the "standing in" of the shelf perks. */
function mkf_here_region(array $u): string
{
    $n = player_node($u);
    return empty($n['region_id']) ? '' : stop_region_code($n);
}

// ---------------------------------------------------------------- shop_item renderers
// ctx: u, shop (shops row or null), stock (shop_stock row or null), item_id, owned (int), region (code where the gnome stands, '' = none)

function mkf_carry_count(int $uid, array $p, array $ctx): array
{
    $n = max(0, (int)($ctx['owned'] ?? 0));
    return ['tag' => '👜 ' . $n, 'line' => $n >= 1 ? 'You carry ' . $n . '.' : ''];
}

/** @return array<int,array> item id => last buy row */
function mkf_last_buys(int $uid): array
{
    $c = &mkf_cache();
    if (!isset($c['lastbuy'][$uid])) {
        $c['lastbuy'][$uid] = [];
        try {
            if (mark_last_buy_table()) foreach (q('SELECT item_id, total, qty, day FROM mark_last_buy WHERE user_id = ?', [$uid])->fetchAll() as $r) $c['lastbuy'][$uid][(int)$r['item_id']] = $r;
        } catch (Throwable $e) { /* no table: no history */ }
    }
    return $c['lastbuy'][$uid];
}

function mkf_last_paid(int $uid, array $p, array $ctx): array
{
    $r = mkf_last_buys($uid)[(int)($ctx['item_id'] ?? 0)] ?? null;
    if (!$r) return [];
    $qty = max(1, (int)$r['qty']);
    $total = (int)$r['total'];
    $each = intdiv($total + intdiv($qty, 2), $qty);
    $day = (string)$r['day'];
    require_once __DIR__ . '/items.php';
    return ['tag' => ico_drop('tea-price', '🫖') . ' last ' . number_format($each) . ' each',   // 2.9.90: the drawn tea-cup price tag when there is one (s6a A4)
        'line' => 'Last time you paid ' . number_format($total) . ' for ' . $qty . ' (' . number_format($each) . ' each)' . ($day !== '' ? ', game day ' . e(date('j M', (int)strtotime($day . ' 12:00:00 UTC'))) : '') . '.'];
}

/** @return array<int,true> the seed and crop items of the plants of a region (all tiers) */
function mkf_native_items(int $regionId): array
{
    $c = &mkf_cache();
    if (!isset($c['native'][$regionId])) {
        $c['native'][$regionId] = [];
        foreach (q('SELECT p.seed_item_id, p.produce_item_id FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id WHERE pr.region_id = ?', [$regionId])->fetchAll() as $r) {
            if ((int)$r['seed_item_id'] > 0) $c['native'][$regionId][(int)$r['seed_item_id']] = true;
            if ((int)$r['produce_item_id'] > 0) $c['native'][$regionId][(int)$r['produce_item_id']] = true;
        }
    }
    return $c['native'][$regionId];
}

function mkf_native_here(int $uid, array $p, array $ctx): array
{
    $code = (string)($ctx['region'] ?? '');
    $reg = $code !== '' ? (mkf_regions()[$code] ?? null) : null;
    if (!$reg || empty(mkf_native_items($reg[0])[(int)($ctx['item_id'] ?? 0)])) return [];
    require_once __DIR__ . '/items.php';
    return ['tag' => '<span role="img" aria-label="Native here">' . ico_drop('olive-badge', '🫒') . '</span>',   // 2.9.90: the drawn olive badge (s6a A1)
        'line' => 'Native to ' . e($reg[1]) . '.'];
}

/** The % a shelf price sits above (+) or under (−) the stall's usual price: usual = the middle of the restock range plus the shop's markup. Null without a range. */
function mkf_usual_pct(int $shelf, int $min, int $max, int $markup): ?int
{
    $usual = (int)round(($min + $max) / 2 * (100 + $markup) / 100);
    if ($usual < 1) return null;
    return (int)round(($shelf - $usual) * 100 / $usual);
}

function mkf_usual_price(int $uid, array $p, array $ctx): array
{
    $shop = $ctx['shop'] ?? null;
    $st = $ctx['stock'] ?? null;
    if (!$shop || !$st || (int)$st['price_max'] < 1 || (int)$st['current_stock'] < 1) return [];   // no range, or a back-room-only row (not the stall's price)
    $c = &mkf_cache();
    $sid = (int)$shop['id'];
    $c['shopregion'][$sid] ??= (string)q_val('SELECT r.code FROM locations l JOIN regions r ON r.id = l.region_id WHERE l.id = ?', [(int)($shop['location_id'] ?? 0)]);
    if ($c['shopregion'][$sid] !== 'CB') return [];
    if (!function_exists('market_buy_mult')) require_once __DIR__ . '/market100.php';
    $shelf = (int)round((int)$st['current_price'] * market_buy_mult((int)$st['item_id']));
    $pct = mkf_usual_pct($shelf, (int)$st['price_min'], (int)$st['price_max'], (int)($shop['markup_percent'] ?? 0));
    if ($pct === null) return [];
    $word = abs($pct) < 3 ? 'usual price' : ($pct > 0 ? '+' . $pct . '% over usual' : '−' . abs($pct) . '% under usual');
    return ['tag' => '🥁 ' . $word];
}

// ---------------------------------------------------------------- stop_check renderers (plain text for choice_row)
// ctx: u, stat, dc (> 0), mod (eff_mod of the stat)

function mkf_roll_needed(int $uid, array $p, array $ctx): array
{
    $need = (int)($ctx['dc'] ?? 0) - (int)($ctx['mod'] ?? 0);
    if ((int)($ctx['dc'] ?? 0) < 1) return [];
    return ['text' => $need <= 1 ? 'any roll does it' : ($need > 20 ? 'needs more than 20: out of reach' : 'needs ' . $need . '+ on the die')];
}

function mkf_stat_bonus(int $uid, array $p, array $ctx): array
{
    $stat = (string)($ctx['stat'] ?? '');
    if (!isset(GNOME_STATS[$stat])) return [];
    return ['text' => 'your ' . GNOME_STATS[$stat][0] . ' ' . mkf_signed((int)($ctx['mod'] ?? 0))];
}

// ---------------------------------------------------------------- stop_act renderers
// ctx: u, loc, a (the act row), offer (optional: the stop's offered acts)

/** @return array<string,true> every act slug this gnome has ever done anywhere (stop_log) */
function mkf_acts_done(int $uid): array
{
    $c = &mkf_cache();
    if (!isset($c['acts'][$uid])) $c['acts'][$uid] = array_fill_keys(array_map('strval', q('SELECT DISTINCT act FROM stop_log WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN)), true);
    return $c['acts'][$uid];
}

function mkf_never_done(int $uid, array $p, array $ctx): array
{
    $slug = (string)($ctx['a']['slug'] ?? '');
    if ($slug === '' || isset(mkf_acts_done($uid)[$slug])) return [];
    require_once __DIR__ . '/items.php';
    return ['tag' => (art_drop_img('assets/img/ico/ico-never-done.png', 10, 10, 'mkf-ico') ?: '<i class="mkf-dot" aria-hidden="true"></i>') . '<span class="vh">Never done</span>'];   // 2.9.90: a drawn sparkle (s6a A3), else the CSS dot
}

function mkf_lore_unheard(int $uid, array $p, array $ctx): array
{
    if (($ctx['job'] ?? '') === 'cheer') {   // 3.0.05 stop jobs v2: the web sits on the Help a local card of a stop until a help step was done there
        $loc = (int)($ctx['loc']['id'] ?? 0);
        if ($loc < 1 || q_val("SELECT 1 FROM stop_log WHERE user_id = ? AND location_id = ? AND act IN ('jobc_bring', 'jobc_search', 'jobc_work', 'jobc_deliver') LIMIT 1", [$uid, $loc])) return [];
        require_once __DIR__ . '/items.php';
        return ['tag' => ico_drop('spider-web', '🕸️') . ' not tried yet'];
    }
    $a = $ctx['a'] ?? [];
    $slug = (string)($a['slug'] ?? '');
    $sig = ($a['job_slot'] ?? '') === 'signature';   // stop jobs: a job place's own act (stop_job_pool marks it; never set with stop_jobs_on 0, at a market town or the hub)
    if ($slug === '' || ((string)($a['kind'] ?? '') !== 'lore' && !$sig) || isset(mkf_acts_done($uid)[$slug])) return [];
    require_once __DIR__ . '/items.php';
    return ['tag' => ico_drop('spider-web', '🕸️') . ((string)($a['kind'] ?? '') === 'lore' ? ' not heard yet' : ' not tried yet')];   // 2.9.90: the drawn web (s6a A2)
}

function mkf_fest(array $loc): bool
{
    return stop_fest_today($loc);
}

/** @return array<string,int> bar => points this act would add (only bars that are not latched yet), assuming it goes well */
function mkf_points_of(int $uid, array $loc, array $a): array
{
    if (!stop_marks_active($uid)) return [];
    $latched = mark_latched($uid, (int)$loc['id']);
    $pts = mark_points($uid, $loc, $a, '', mkf_fest($loc));
    foreach ($pts as $bar => $n) if (isset($latched[$bar]) || !isset(STOP_METERS[$bar]) || $n < 1) unset($pts[$bar]);
    return $pts;
}

function mkf_bar_points(int $uid, array $p, array $ctx): array
{
    $loc = $ctx['loc'] ?? null;
    $a = $ctx['a'] ?? null;
    if (!$loc || !$a) return [];
    $pts = mkf_points_of($uid, $loc, $a);
    if (!$pts) return [];
    $bits = [];
    foreach ($pts as $bar => $n) $bits[] = '+' . $n . ' ' . STOP_METERS[$bar][0] . ' ' . e(STOP_METERS[$bar][1]);
    $iff = in_array((string)$a['kind'], ['check', 'contest', 'pick', 'power'], true);
    return ['tag' => implode(' · ', $bits), 'line' => $iff ? 'It adds ' . implode(' and ', $bits) . ' if it goes well.' : ''];
}

/** The slug of the act that adds most to the lowest unfilled bar here today ('' = none): cached per gnome, stop and game day. */
function mkf_best_slug(int $uid, array $loc, ?array $offer): array
{
    $c = &mkf_cache();
    $k = $uid . '|' . (int)$loc['id'] . '|' . gclock_my_date();
    if (isset($c['best'][$k])) return $c['best'][$k];
    $c['best'][$k] = ['', ''];
    if (!stop_marks_active($uid)) return $c['best'][$k];
    $lid = (int)$loc['id'];
    $latched = mark_latched($uid, $lid);
    $lowest = null;
    require_once __DIR__ . '/stop_jobs.php';
    $jobPlace = stop_job_place($loc);   // stop jobs: only the repair job moves Repairs there, so no act can be the best one for it
    foreach (array_keys(MARK_BARS) as $bar) {
        if (isset($latched[$bar]) || ($jobPlace && $bar === 'repairs')) continue;
        $v = mark_bar_get($uid, $lid, $bar);
        if ($lowest === null || $v < $lowest[1]) $lowest = [$bar, $v];
    }
    if ($lowest === null) return $c['best'][$k];
    $offer ??= stop_pool($loc, null, $uid)['offer'];
    $done = stop_done_today($uid, $lid);
    $best = ['', 0];
    foreach ($offer as $a) {
        if (in_array((string)$a['slug'], $done, true) || in_array((string)$a['kind'], ['buy', 'snack'], true)) continue;
        $n = mark_points($uid, $loc, $a, '', mkf_fest($loc))[$lowest[0]] ?? 0;
        if ($n > $best[1]) $best = [(string)$a['slug'], $n];
    }
    if ($best[0] !== '') $c['best'][$k] = [$best[0], $lowest[0]];
    return $c['best'][$k];
}

function mkf_best_for_lowest(int $uid, array $p, array $ctx): array
{
    $loc = $ctx['loc'] ?? null;
    $a = $ctx['a'] ?? null;
    if (!$loc || !$a) return [];
    [$slug, $bar] = mkf_best_slug($uid, $loc, $ctx['offer'] ?? null);
    if ($slug === '' || $slug !== (string)$a['slug'] || !isset(STOP_METERS[$bar])) return [];
    return ['tag' => '🍃 best for ' . e(STOP_METERS[$bar][1])];
}

/** What a rest act would give right now: ['energy' => sure, 'maybe' => chance energy, 'heal' => health]. */
function mkf_rest_numbers(int $uid, array $u, array $loc, array $a): array
{
    $sure = $maybe = 0;
    foreach (array_filter(array_map('trim', explode(',', (string)$a['win']))) as $tok) {
        $chance = 100;
        if (str_contains($tok, '@')) { [$tok, $ch] = explode('@', $tok, 2); $chance = (int)$ch; }
        if (!preg_match('/^en=(\d+)/', $tok, $m) || (int)$m[1] < 1) continue;
        if ($chance >= 100) $sure += (int)$m[1]; elseif ($chance > 0) $maybe += (int)$m[1];
    }
    $ctx = mark_ctx_act($loc, $a, (int)$a['energy']);
    $ctx['slug'] = (string)$a['slug'];
    $sure += mark_fx($uid, 'restenergy', $ctx);
    $prm = stop_spec_params((string)$a['spec']);
    $pct = (int)($prm['heal'] ?? (preg_match('/soak|room_rest|spring/', (string)$a['slug']) ? 100 : hp_pct('hp_rest_percent', 50)));
    $pct += mark_more($pct, mark_fx($uid, 'heal', $ctx + ['heal' => 'rest']));   // at least 1 point when it fires (as the rest act gives)
    return ['energy' => $sure, 'maybe' => $maybe, 'heal' => hp_heal_preview($u, $pct)];
}

function mkf_rest_gives(int $uid, array $p, array $ctx): array
{
    $a = $ctx['a'] ?? null;
    $loc = $ctx['loc'] ?? null;
    $u = $ctx['u'] ?? null;
    if (!$a || !$loc || !$u || (string)$a['kind'] !== 'rest') return [];
    $n = mkf_rest_numbers($uid, $u, $loc, $a);
    [$en, $enMax] = current_energy($u);
    $gain = max(0, min($n['energy'], $enMax - $en));
    $bits = [];
    if ($gain > 0) $bits[] = '+' . $gain . ' ⚡';
    if ($n['maybe'] > 0 && $en + $gain < $enMax) $bits[] = 'maybe +' . $n['maybe'] . ' ⚡';
    if ($n['heal'] > 0) $bits[] = '+' . $n['heal'] . ' ❤️';
    return ['tag' => $bits ? implode(' ', $bits) : 'you’re already full'];
}

// ---------------------------------------------------------------- stop page and notice board
// ctx: u, loc

function mkf_folk_unchatted(int $uid, array $p, array $ctx): array
{
    $loc = $ctx['loc'] ?? null;
    if (!$loc) return [];
    $folk = stop_folk_of($loc, true);
    if (!$folk) return [];
    $ids = array_map(fn($f) => (int)$f['id'], $folk);
    $talked = array_map('intval', q('SELECT folk_id FROM stop_friend WHERE user_id = ? AND last_talk = ? AND folk_id IN (' . implode(',', $ids) . ')', [$uid, gclock_my_date()])->fetchAll(PDO::FETCH_COLUMN));
    $left = array_values(array_filter($folk, fn($f) => !in_array((int)$f['id'], $talked, true)));
    return ['line' => $left ? '💬 Not chatted with today: ' . implode(', ', array_map(fn($f) => e((string)$f['name']), $left)) : '💬 You have chatted with everyone here today'];
}

function mkf_three_roads(int $uid, array $p, array $ctx): array
{
    $loc = $ctx['loc'] ?? null;
    if (!$loc || (int)$p['loc_id'] < 1 || (int)$loc['id'] !== (int)$p['loc_id']) return [];
    $bits = [];
    foreach (['MENA' => 'The Dunewhisper', 'EE' => 'Birchbramble Steppe'] as $code => $name) {
        $wi = hollow_weather_info(gclock_my_weather($code), 'day');
        $bits[] = e($name) . ' ' . $wi['emoji'] . ' ' . e($wi['label']);
    }
    return ['line' => '📜 News from three roads: ' . implode(' · ', $bits)];
}

// ---------------------------------------------------------------- today
// ctx: u, fc (hollow_forecast(region, 3))

function mkf_day_after_tomorrow(int $uid, array $p, array $ctx): array
{
    $fc = $ctx['fc'] ?? [];
    if (count($fc) < 3) return [];
    return ['tag' => '🎣 ' . e((string)$fc[2]['label']) . ': ' . $fc[2]['emoji'] . ' ' . e((string)$fc[2]['wlabel'])];
}

/** The stops of a region where lasting marks put a rest stop: [location rows] */
function mkf_region_stops(string $code): array
{
    $c = &mkf_cache();
    if (!isset($c['stops'][$code])) {
        $c['stops'][$code] = [];
        foreach (q("SELECT l.* FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = ? AND l.kind IN ('village', 'market', 'haven') ORDER BY l.sort_order, l.name", [$code])->fetchAll() as $l) {
            if (stop_is_place($l)) $c['stops'][$code][] = $l;
        }
    }
    return $c['stops'][$code];
}

function mkf_festival_today(int $uid, array $p, array $ctx): array
{
    $bits = [];
    if (!defined('GV_TEST_NO_CALENDAR')) {
        foreach (mkf_region_stops('CA') as $l) if ($ev = stop_cal_event($l, gclock_my_date())) $bits[] = e((string)$l['name']) . ' (' . e($ev['icon'] . ' ' . $ev['name']) . ')';
    }
    return ['tag' => $bits ? '🎺 Festival at ' . implode(', ', $bits) : '🎺 No Maizehollow festival today'];
}

function mkf_isles_sea(int $uid, array $p, array $ctx): array
{
    $w = gclock_my_weather('CB');
    return ['tag' => '🐚 Isles sea: ' . ($w === 'storm' ? 'rough' : (in_array($w, ['wind', 'rain'], true) ? 'choppy' : 'calm'))];
}

function mkf_season_days_left(int $uid, array $p, array $ctx): array
{
    $d = gclock_my_date();
    $left = max(0, hollow_season_days_total($d) - hollow_season_day($d));
    $s = HOLLOW_SEASONS[hollow_season($d)][1] ?? hollow_season($d);
    return ['tag' => $left === 0 ? '🪔 Last day of ' . e((string)$s) : '🪔 ' . $left . ' game day' . ($left === 1 ? '' : 's') . ' left of ' . e((string)$s)];
}

function mkf_next_low_tide(int $uid, array $p, array $ctx): array
{
    require_once __DIR__ . '/moon.php';
    require_once __DIR__ . '/npc_clockwork.php';
    try { [, $h, $di] = npc_cw_clock(); } catch (Throwable $e) { return []; }
    $h = (float)$h; $di = (int)$di;
    foreach (moon_tide($h, $di)['lows'] as $low) if ((float)$low > $h) return ['tag' => '🌊 Next low tide ' . mkf_plain_time((float)$low)];
    $next = moon_tide(0.0, $di + 1)['lows'][0] ?? null;
    return $next === null ? [] : ['tag' => '🌊 Next low tide ' . mkf_plain_time((float)$next) . ' tomorrow'];
}

function mkf_weather_change(int $uid, array $p, array $ctx): array
{
    $fc = hollow_forecast(hollow_user_region($ctx['u']), 14);
    if (!$fc) return [];
    for ($i = 1; $i < count($fc); $i++) {
        if ($fc[$i]['weather'] !== $fc[0]['weather']) return ['tag' => '🌧️ Weather changes in ' . $i . ' game day' . ($i === 1 ? '' : 's') . ', to ' . $fc[$i]['emoji'] . ' ' . e((string)$fc[$i]['wlabel'])];
    }
    return ['tag' => '🌧️ Same weather for ' . (count($fc) - 1) . '+ game days'];
}

function mkf_pest_warning(int $uid, array $p, array $ctx): array
{
    if ((int)setting('pest_chance') <= 0) return [];
    require_once __DIR__ . '/garden_fx.php';
    $u = $ctx['u'];
    $plot = (int)q_val('SELECT id FROM plots WHERE user_id = ?', [$uid]);
    $w = $plot > 0 ? garden_weather_on($plot) : gclock_my_weather(hollow_user_region($u));
    $season = array_search(hollow_season(gclock_my_date()), array_keys(HOLLOW_SEASONS), true);
    $names = [];
    foreach (pest_defs() as $d) if (($d['sw'][$season === false ? 0 : $season] ?? 0) > 0 && ($d['ww'][$w] ?? 1.0) > 1.0) $names[] = e((string)$d['name']);
    return $names ? ['tag' => '🦟 Pests likelier today: ' . implode(', ', $names)] : [];
}

function mkf_unvisited_stops(int $uid, array $p, array $ctx): array
{
    $did = array_flip(array_map('intval', q('SELECT DISTINCT location_id FROM stop_log WHERE user_id = ? AND day = ?', [$uid, gclock_my_date()])->fetchAll(PDO::FETCH_COLUMN)));
    $left = array_values(array_filter(mkf_region_stops('NWE'), fn($l) => !isset($did[(int)$l['id']])));
    return ['tag' => $left ? '📯 Not yet today: ' . implode(', ', array_map(fn($l) => e((string)$l['name']), $left)) : '📯 Busy at every Mistmoor stop today'];
}

function mkf_moon_phase(int $uid, array $p, array $ctx): array
{
    require_once __DIR__ . '/moon.php';
    require_once __DIR__ . '/npc_clockwork.php';
    try { [, , $di] = npc_cw_clock(); } catch (Throwable $e) { return []; }
    $ph = moon_phase((int)$di);
    return ['tag' => '🌙 ' . $ph['icon'] . ' ' . e((string)$ph['name'])];
}

require_once __DIR__ . '/stop_mark_flags_b.php';   // s6b: the route menu, satchel, World map and other pages (MARK_FLAG_FX_B)
