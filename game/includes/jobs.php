<?php
declare(strict_types=1);
/**
 * The Job Board (v0.7.8). Daily, weekly and monthly jobs from NPCs.
 * - Each player sees 3 daily, 3 weekly and 2 monthly offers, picked by a seeded random per player and period,
 *   so offers are never stored. Taking one copies it into user_jobs.
 * - One job per period at a time; once a period's job is finished, the next comes after the reset.
 * - Progress comes from job_event() calls in the game (harvest, water, gather, cook, craft, defeat, grade);
 *   delivery jobs are handed in on the board.
 * - Player-posted jobs share the same table and slots.
 * - Rework: the three dailies come from a village that is being mended: its next crop, its road, its materials (job_mend_offers).
 */

require_once __DIR__ . '/player_jobs.php';
require_once __DIR__ . '/calling_quests.php';   // v0.9.4: job_event() forwards to calling_event()

const JOB_PERIODS = ['daily' => ['Daily', '☀️', 3], 'weekly' => ['Weekly', '📅', 3], 'monthly' => ['Monthly', '🌕', 2]];   // [label, icon, offers shown]; T2.2: 3/3/2 (was 5/5/3)
const JOB_XP_SHARE = ['daily' => 0.10, 'weekly' => 0.50];   // rework: of the level the gnome is in
const JOB_REWARD_RW = ['kelp-meal' => 'rich-loam', 'rock-dust' => 'rich-loam', 'worm-castings' => 'rich-loam', '@guide' => '@treasure-seed'];   // rework: things the garden no longer uses
const JOB_KINDS = ['harvest', 'harvest_crop', 'deliver_crop', 'deliver_gather', 'deliver_part', 'deliver_dish', 'water', 'gather', 'cook', 'craft', 'defeat', 'grade', 'rebuild'];
// 'gather_item' (find n of one thing, and keep it) and 'plant_crop' (plant n beds of a crop today) are made by job_mend_offers() alone: they have no template of their own

/** Period key for now. v1.2.2: the day turns over at midnight Hollow time (game_timezone), not a fixed UTC hour. Same key formats as before. */
function job_period_key(string $period, ?int $at = null): string
{
    return match ($period) {
        'daily' => hollow_date('Y-m-d', $at),
        'weekly' => hollow_date('o-\WW', $at),
        default => hollow_date('Y-m', $at),
    };
}

/**
 * Sleep-days: the Job Board's own period key. With game_clock_on the board follows the gnome's sleeps: a day is one game_day, a week 7 sleeps,
 * a month job_month_days sleeps (default 28). Keys start with 'g' so they never match a real-time key. Everything else that shares
 * job_period_key (contests, fair, games, catfish) stays on the real clock.
 */
function job_board_key(string $period, int $uid): string
{
    if (!gclock_on()) return job_period_key($period);
    $day = (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]);
    $month = max(7, gclock_setting_int('job_month_days', 28));
    return match ($period) {
        'daily' => 'g' . $day,
        'weekly' => 'gw' . intdiv($day, 7),
        default => 'gm' . intdiv($day, $month),
    };
}

/** v1.2.2: [start, next reset] timestamps of the period we are in; boundaries are local (Hollow) midnights. */
function job_period_span(string $period, ?int $at = null): array
{
    $d = (new DateTimeImmutable('@' . ($at ?? time())))->setTimezone(hollow_tz())->setTime(0, 0);
    $start = match ($period) {
        'daily' => $d,
        'weekly' => $d->modify('monday this week'),
        default => $d->modify('first day of this month'),
    };
    $end = match ($period) {
        'daily' => $start->modify('+1 day'),
        'weekly' => $start->modify('+7 days'),
        default => $start->modify('+1 month'),
    };
    return [$start->getTimestamp(), $end->getTimestamp()];
}

/** Seconds until the period resets. */
function job_period_left(string $period): int
{
    return max(0, job_period_span($period)[1] - time());
}

/** "in 3 sleeps" / "when you sleep" until a period ends: the app has no real clock. The website: "in 21h 5m". */
function job_period_text(string $period): string
{
    if (!rw_one_clock()) return 'in ' . nice_time(job_period_left($period));
    $n = $period === 'daily' ? 1 : ($period === 'weekly' ? 8 - (int)hollow_date('N') : (int)hollow_date('t') - (int)hollow_date('j') + 1);
    return $n <= 1 ? 'when you sleep' : 'in ' . $n . ' sleeps';
}

/** 2.7.58: a deliver_part row's token must be an any-/rare- family key (parts.php). */
function job_part_token_ok(string $token): bool
{
    require_once __DIR__ . '/parts.php';
    return part_key($token) !== null;
}

/**
 * 2.7.58: what a gnome holds for a delivery job. A normal delivery counts the one item; a deliver_part job (target = any-/rare- token, no item id) counts the family:
 * ['have' => n, 'stock' => part_stock() entry or null].
 */
function job_deliver_stock(int $uid, array $job): array
{
    if (($job['kind'] ?? '') === 'deliver_part') {
        require_once __DIR__ . '/parts.php';
        $st = part_stock($uid, (string)$job['target'], max(1, (int)$job['qty']));
        return ['have' => (int)($st['have'] ?? 0), 'stock' => $st];
    }
    return ['have' => (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$job['target_item_id']]), 'stock' => null];
}

function ensure_jobs(): int
{
    require_once __DIR__ . '/catalog.php';
    $added = 0;
    foreach (catalog_lines('jobs.txt') as $r) {
        if (count($r) < 10) continue;
        [$period, $kind, $title, $text, $min, $max, $stages, $coins, $xp, $reward] = $r;
        $token = $r[10] ?? '';   // 2.7.58: optional 11th column, a deliver_part row's family token (any-hide, rare-plate)
        if (!isset(JOB_PERIODS[$period]) || !in_array($kind, JOB_KINDS, true)) continue;
        if ($kind === 'deliver_part' && !job_part_token_ok($token)) continue;
        if ($kind === 'grade' && rw_on()) continue;   // soil has hearts now, and no letters
        if (q_val('SELECT 1 FROM job_templates WHERE period = ? AND title = ?', [$period, $title])) continue;
        db_insert('job_templates', ['period' => $period, 'kind' => $kind, 'title' => $title, 'text' => $text,
            'qty_min' => (int)$min, 'qty_max' => max((int)$min, (int)$max), 'stages' => max(1, (int)$stages),
            'reward_coins' => (int)$coins, 'reward_xp' => (int)$xp, 'reward_item' => $reward === '-' ? null : $reward, 'part_token' => $kind === 'deliver_part' ? $token : null, 'active' => 1]);
        $added++;
    }
    if (!q_val("SELECT 1 FROM encyclopedia_entries WHERE title = 'The Job Board' AND chapter = 'General'")) {
        $n = fn(string $p): string => [1 => 'one', 'two', 'three', 'four', 'five', 'six'][JOB_PERIODS[$p][2]] ?? (string)JOB_PERIODS[$p][2];   // the offers shown, in words, so the page cannot drift from JOB_PERIODS
        $eid = db_insert('encyclopedia_entries', ['chapter' => 'General', 'category' => 'Getting started', 'title' => 'The Job Board',
            'body' => "Gnomes all over the Hollow need a hand. The [b]Job Board[/b] has fresh work every day.\n\n"
                . "☀️ [b]Daily:[/b] pick one of " . $n('daily') . " small jobs. A new one after each sleep.\n"
                . "📅 [b]Weekly:[/b] one of " . $n('weekly') . " bigger jobs a week, with better rewards.\n"
                . (rw_on() ? "\n" : "🌕 [b]Monthly:[/b] one of " . $n('monthly') . " big projects a month. They pay at every stage, with something rare at the end.\n\n")
                . "You can hold one of each at a time. Don’t like the offers? Re-roll the daily and weekly offers once each period. "
                . "Every " . (int)setting('job_streak_every') . " dailies you finish earn a bonus, and missing a day never resets the count.",
            'unlock_key' => 'start', 'hint' => '', 'sort_order' => 4]);
        foreach (q("SELECT DISTINCT ue.user_id FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id WHERE e.unlock_key = 'start'")->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            db_insert('user_encyclopedia', ['user_id' => $uid, 'entry_id' => $eid, 'unlocked_at' => now()]);
        }
    }
    return $added;
}

/** A small seeded random generator, so a player's offers are the same all day. */
final class JobRng
{
    private int $s;
    public function __construct(string $seed) { $this->s = crc32($seed) ?: 1; }
    public function int(int $min, int $max): int
    {
        $this->s = ($this->s * 1103515245 + 12345) & 0x7fffffff;
        return $max <= $min ? $min : $min + $this->s % ($max - $min + 1);
    }
    public function pick(array $a) { return $a ? $a[array_keys($a)[$this->int(0, count($a) - 1)]] : null; }
}

/** What this player could be asked for: crops they can grow, gathers they've found, dishes they know, and so on. */
function job_context(array $u): array
{
    static $cache = [];
    $uid = (int)$u['id'];
    if (isset($cache[$uid])) return $cache[$uid];
    require_once __DIR__ . '/world.php';
    $known = array_keys(known_plants($u));
    // v0.7.48: only crops you could actually grow or hand in now (you hold their seeds or the crop itself)
    $crops = $known ? q('SELECT p.slug, p.name, i.id AS item_id, i.name AS item_name FROM plants p JOIN items i ON i.id = p.produce_item_id
                         WHERE p.id IN (' . implode(',', array_map('intval', $known)) . ") AND p.kind NOT IN ('cover', 'flower') AND p.perennial = 0
                         AND EXISTS (SELECT 1 FROM user_items ui WHERE ui.user_id = ? AND ui.qty > 0 AND ui.item_id IN (p.seed_item_id, p.produce_item_id))", [$uid])->fetchAll() : [];
    $gathers = q("SELECT i.id AS item_id, i.slug, i.name AS item_name FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id
                  JOIN items i ON i.slug = SUBSTR(e.unlock_key, 8) WHERE ue.user_id = ? AND e.unlock_key LIKE 'gather:%'", [$uid])->fetchAll();
    $dishes = q("SELECT i.id AS item_id, i.slug, i.name AS item_name FROM user_recipes ur JOIN recipes r ON r.id = ur.recipe_id
                 JOIN items i ON i.id = r.output_item_id WHERE ur.user_id = ? AND r.category = 'cooking'", [$uid])->fetchAll();
    $kitchen = (bool)q_val("SELECT 1 FROM garden_buildings gb JOIN plots p ON p.id = gb.plot_id WHERE p.user_id = ? AND gb.building = 'kitchen'", [$uid]);
    $tiles = (int)q_val('SELECT COUNT(*) FROM plot_tiles WHERE user_id = ?', [$uid]);
    $npcs = (rw_on() ? job_askers($u) : []) ?: (q('SELECT name FROM npcs WHERE active = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) ?: ['Wren']);
    require_once __DIR__ . '/rebuild.php';
    require_once __DIR__ . '/crafting.php';
    return $cache[$uid] = [
        'uid' => $uid, 'level' => (int)$u['level'],
        'seen' => collected_slugs($uid),   // 2.7.58: the part families a gnome has met (deliver_part)
        'ruins' => [],   // v0.7.77 repairs replaced the monthly rebuild job: no new offers (an empty pool skips the template)
        'crops' => $crops, 'gathers' => $gathers, 'dishes' => $dishes, 'kitchen' => $kitchen || inn_hearths($uid), 'npcs' => $npcs,
        'notill' => !rw_on() && (int)$u['level'] >= (int)setting('notill_level'),
        'gather_tool' => (bool)array_filter(['forage', 'pick', 'net', 'bucket', 'axe', 'rod'], fn($t) => tool_tier($uid, $t) > 0),   // axe, rod: v0.7.81
        'scale' => rw_on() ? max(0.5, min(1.0, job_beds($uid) / 24)) : min(2.5, max(1.0, sqrt(max(16, $tiles) / 16))),
        'early' => (int)$u['level'] < 4,   // v0.7.48: smaller jobs for a gnome's first days
    ];
}

/** Rework: what a job pays at a gnome's level. The list was written for level 6; at 100 a job pays about eight times that. */
function job_petals(int $listed, int $level): int
{
    return 5 * (int)round($listed * (40 + 5 * max(1, $level)) / 70 / 5);
}

/** Rework: the region whose villages ask today: where the gnome stands, else the newest one with work left. '' = everything is mended. */
function job_mend_code(array $u): string
{
    if (!rw_fn('mend_on') || !mend_on()) return '';
    require_once __DIR__ . '/adventure.php';
    $uid = (int)$u['id'];
    $here = mend_code((int)(player_node($u)['region_id'] ?? 0));
    foreach (array_unique([$here, ...array_reverse(R5)]) as $code) {
        if ($code !== '' && mend_region_open($uid, $code) && mend_region_pct($uid, $code) < 100) return $code;
    }
    return '';
}

/** Rework: the villages of a region that still have steps left, the ones in work first: [[locations row, finished steps, place], ...]. */
function job_mend_villages(int $uid, string $code): array
{
    $out = [];
    foreach (mend_places_of($code) as $loc) {
        $p = mend_place($loc);
        $done = mend_done($uid, $loc, $p);
        if ($p['kind'] === 'village' && count($done) < $p['steps']) $out[] = [$loc, $done, $p];
    }
    usort($out, fn(array $a, array $b): int => count($b[1]) <=> count($a[1]));   // stable: the region's own order among equals
    return $out;
}

/** Rework: who asks for the other jobs: the menders of the region. */
function job_askers(array $u): array
{
    if (($code = job_mend_code($u)) === '') return [];
    require_once __DIR__ . '/stop_jobs.php';
    return array_values(array_filter(array_map(fn(array $l): string => (string)(stop_job_mender((int)$l['id'])['name'] ?? ''), mend_places_of($code))));
}

/**
 * Rework: the dailies that help a mend. One is always "calm a creature"; the others are the next crop of a village's shelves and a find it needs,
 * as far as they are open and not in the satchel yet. What is grown or found stays with the gnome, for the mend itself. A re-roll asks the next village.
 */
function job_mend_offers(array $u, array $tpls): array
{
    if (($code = job_mend_code($u)) === '' || !($villages = job_mend_villages((int)$u['id'], $code))) return [];
    mend_load();
    $uid = (int)$u['id'];
    if (job_rerolled($uid, 'daily')) $villages[] = array_shift($villages);
    $tpl = array_column($tpls, null, 'kind');
    $offer = function (string $kind, string $as, array $loc, int $qty, string $title, string $text, string $slug = '') use ($tpl, $u): ?array {
        if (!$t = $tpl[$as] ?? null) return null;
        $item = $slug === '' ? null : q_one('SELECT id, name FROM items WHERE slug = ?', [$slug]);
        $who = (string)(stop_job_mender((int)$loc['id'])['name'] ?? '') ?: 'Wren';
        $say = ['{npc}' => $who, '{place}' => (string)$loc['name'], '{item}' => (string)($item['name'] ?? ''), '{qty}' => (string)$qty];
        return ['template_id' => (int)$t['id'], 'period' => 'daily', 'kind' => $kind, 'title' => mb_substr(strtr($title, $say), 0, 80), 'text' => strtr($text, $say), 'npc' => $who,
            'target' => $slug, 'target_item_id' => (int)($item['id'] ?? 0), 'target_name' => (string)($item['name'] ?? ''), 'qty' => $qty, 'stages' => 1,
            'reward_coins' => job_petals((int)$t['reward_coins'], (int)$u['level']), 'reward_xp' => 0, 'reward_item' => ''];
    };
    $out = [];
    foreach ($villages as [$loc, $done, $p]) {
        if (!isset($out['crop']) && !in_array('stock', $done, true)) foreach (mend_stock_needs($uid, $loc, $p) as [$slug, $n]) {
            if (!job_can_grow($uid, $slug) || ($need = $n - job_has($uid, $slug)) < 1) continue;
            $g = job_garden($uid);   // a daily ends with the day, so it asks for what can be done today: pick what is ripe, else plant what is missing
            if ($ripe = $g['ripe'][$slug] ?? 0) {
                $out['crop'] = $offer('harvest_crop', 'harvest_crop', $loc, min($need, $ripe), '{item} for {place}', '{npc} has dusted a shelf in {place}, and your {item} is ripe. Pick {qty}, and hold on to it. The shelf will ask.', $slug);
                break;
            }
            $beds = min($g['free'], (int)ceil($need / 2) - ($g['growing'][$slug] ?? 0));   // a bed gives two or more
            if ($beds < 1) continue;
            $out['crop'] = $offer('plant_crop', 'harvest_crop', $loc, $beds, '{item} for {place}', '{npc} has dusted a shelf in {place}, and then stood looking at it. Plant {qty} ' . ($beds === 1 ? 'bed' : 'beds') . ' of {item} today.', $slug);
            break;
        }
        if (!isset($out['find'])) foreach (job_mend_finds($uid, $loc, $done, $p) as [$slug, $n]) {
            if (!job_can_find($uid, $slug) || job_has($uid, $slug) >= $n) continue;
            $out['find'] = $offer('gather_item', 'gather', $loc, $n, '{item} for {place}', '{npc} is {qty} × {item} short in {place}. Look about on a walk, and keep what you find till you mend there.', $slug);
            break;
        }
    }
    $out['calm'] = $offer('defeat', 'defeat', $villages[0][0], 1, 'The road to {place}', 'The carts won’t go to {place}. Something looked at them. Calm one creature for {npc}, or see it off. Any one will do.');
    return array_values(array_filter($out));
}

/** Rework: the finds a village will ask for next: the materials of its Build, then what brings its neighbour home. */
function job_mend_finds(int $uid, array $loc, array $done, array $p): array
{
    if (in_array('home', $done, true)) return [];
    if (in_array('build', $done, true)) return mend_home($loc)['find'];
    $local = repair_locals((string)$p['code']);
    return array_map(fn(array $n): array => [(string)($local[$n[0]] ?? $n[0]), (int)$n[1]], mend_build_needs($uid, $loc, $p)[0]);
}

function job_has(int $uid, string $slug): int
{
    return (int)q_val('SELECT ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [$uid, $slug]);
}

/** A crop whose seed is open. */
function job_can_grow(int $uid, string $slug): bool
{
    return crop5($slug) !== null && crop5_open($uid, $slug);
}

/** Something the gnome's tools can gather. */
function job_can_find(int $uid, string $slug): bool
{
    require_once __DIR__ . '/gathering.php';
    require_once __DIR__ . '/tools.php';
    $g = q_one('SELECT g.tool, g.rarity FROM gatherables g JOIN items i ON i.id = g.item_id WHERE i.slug = ? AND g.active = 1', [$slug]);
    return $g && tool_tier($uid, (string)$g['tool']) >= (GATHER_RARITY[$g['rarity']][0] ?? 1);
}

/** Rework: the beds as they are now: ['ripe' => [produce slug => crops they give], 'beds' => ripe beds, 'growing' => [produce slug => beds], 'dry' => beds to water, 'free' => empty ready beds]. */
function job_garden(int $uid): array
{
    $out = ['ripe' => [], 'beds' => 0, 'growing' => [], 'dry' => 0, 'free' => 0];
    if (!rw_fn('g5_on') || !g5_on()) return $out;
    foreach (q('SELECT id FROM plots WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN) as $plot) {
        $g = g5_garden((int)$plot);
        foreach ($g['beds'] as $t) {
            if (!$p = g5_bed_plant($g, $t)) { $out['free'] += (int)$t['tilled'] ? 1 : 0; continue; }
            $i = g5_info($t, $p);
            if ($i['ready'] && $p['produce_item_id']) {
                $out['beds']++;
                $out['ripe'][$p['slug']] = ($out['ripe'][$p['slug']] ?? 0) + array_sum(array_column(g5_yield($t), 1));
            } elseif (!$i['ready']) $out['growing'][$p['slug']] = ($out['growing'][$p['slug']] ?? 0) + 1;
            if ($i['thirsty']) $out['dry']++;
        }
    }
    return $out;
}

/** Beds the gnome can plant. */
function job_beds(int $uid): int
{
    return max(6, (int)q_val('SELECT COUNT(*) FROM plot_tiles WHERE user_id = ? AND tilled = 1', [$uid]));
}

/** Build one concrete offer from a template, or null if this player can't do it yet. */
function job_from_template(array $tpl, array $ctx, JobRng $rng): ?array
{
    $item = null;
    $most = null;   // rework, a daily: no more than the garden can give today
    if (rw_on() && $tpl['period'] === 'daily' && in_array($tpl['kind'], ['harvest', 'harvest_crop', 'deliver_crop', 'water'], true)) {
        $g = job_garden((int)$ctx['uid']);
        $give = fn(array $c): int => ($g['ripe'][$c['slug']] ?? 0) + ($tpl['kind'] === 'deliver_crop' ? job_has((int)$ctx['uid'], (string)$c['slug']) : 0);
        $ctx['crops'] = array_values(array_filter($ctx['crops'], fn(array $c): bool => $give($c) >= 2));
        $most = $tpl['kind'] === 'harvest' ? $g['beds'] : ($tpl['kind'] === 'water' ? $g['dry'] : null);
        if ($most === 0) return null;
    }
    switch ($tpl['kind']) {
        case 'harvest_crop':
        case 'deliver_crop':
            $item = $rng->pick($ctx['crops']);
            if (!$item) return null;
            if (isset($give)) $most = $give($item);
            break;
        case 'deliver_gather':
            $item = $rng->pick($ctx['gathers']);
            if (!$item) return null;
            break;
        case 'deliver_part':   // 2.7.58: a part family (any-hide, rare-plate), not one item; offered once the gnome has met a part of the family
            require_once __DIR__ . '/parts.php';
            $k = part_key((string)($tpl['part_token'] ?? ''));
            if (!$k || !part_family_seen($k, $ctx['seen'])) return null;
            $item = ['slug' => (string)$tpl['part_token'], 'item_id' => 0, 'item_name' => (string)part_ingredient_label((string)$tpl['part_token'])];
            break;
        case 'deliver_dish':
            $item = $rng->pick($ctx['dishes']);
            if (!$item) return null;
            break;
        case 'cook':
            if (!$ctx['kitchen']) return null;
            break;
        case 'gather':
            if (!$ctx['gather_tool']) return null;
            break;
        case 'grade':
            if (!$ctx['notill']) return null;
            break;
        case 'rebuild':   // v0.7.29: a ruined landmark in the home region
            $item = $rng->pick($ctx['ruins']);
            if (!$item) return null;
            $item['slug'] = 'lm:' . $item['id'];
            $item['item_id'] = 0;
            break;
    }
    $qty = $rng->int((int)$tpl['qty_min'], (int)$tpl['qty_max']);
    if (in_array($tpl['kind'], ['harvest', 'harvest_crop', 'deliver_crop'], true)) $qty = (int)round($qty * $ctx['scale']);
    if (!empty($ctx['early']) && in_array($tpl['kind'], ['harvest', 'harvest_crop', 'deliver_crop', 'water', 'gather', 'deliver_gather', 'deliver_part', 'defeat'], true)) $qty = max(1, (int)ceil($qty / 2));
    if (rw_on() && $tpl['kind'] === 'water') $qty = min($qty, job_beds((int)$ctx['uid']));   // once round the garden is enough
    if ($most !== null) $qty = min($qty, $most);
    $coins = rw_on() ? job_petals((int)$tpl['reward_coins'], (int)$ctx['level']) : (int)$tpl['reward_coins'];
    if (rw_on() && in_array($tpl['kind'], ['deliver_crop', 'deliver_dish', 'deliver_gather'], true)) $coins = max($coins, (int)round(1.2 * $qty * (int)q_val('SELECT base_price FROM items WHERE id = ?', [$item['item_id']])));   // never less than a shop would give
    $npc = (string)$rng->pick($ctx['npcs']);
    $name = $item['item_name'] ?? '';
    $text = str_replace('{qty} {item}', '{qty} × {item}', (string)$tpl['text']);
    $text = strtr($text, ['{qty}' => (string)$qty, '{item}' => $name, '{npc}' => $npc]);
    if ($qty === 1) $text = preg_replace('/\b1 (thing|meal|crop|creature)s\b/', '1 $1', $text);
    if ($tpl['kind'] === 'grade') $text = strtr($text, ['{qty}' => grade_name($qty)]);
    if ($tpl['kind'] === 'rebuild') $qty = 4;   // the four building stages
    return ['template_id' => (int)$tpl['id'], 'period' => $tpl['period'], 'kind' => $tpl['kind'], 'title' => mb_substr(strtr((string)$tpl['title'], ['{item}' => $name]), 0, 80),
        'text' => $text, 'npc' => $npc, 'target' => $item['slug'] ?? '', 'target_item_id' => (int)($item['item_id'] ?? 0),
        'target_name' => $name, 'qty' => max(1, $qty), 'stages' => max(1, (int)$tpl['stages']),
        'reward_coins' => $coins, 'reward_xp' => (int)$tpl['reward_xp'], 'reward_item' => (string)($tpl['reward_item'] ?? '')];
}

/** Rerolls used this period (0 or 1). */
function job_rerolled(int $uid, string $period): bool
{
    return (bool)q_val('SELECT 1 FROM job_rerolls WHERE user_id = ? AND period = ? AND period_key = ?', [$uid, $period, job_board_key($period, $uid)]);
}

/** The periods the board has: in the rework there are no monthly jobs. */
function job_periods(): array
{
    return rw_on() ? array_diff_key(JOB_PERIODS, ['monthly' => 1]) : JOB_PERIODS;
}

/** The offers for this player and period: 3 / 3 / 2 (JOB_PERIODS), all different templates. */
function job_offers(array $u, string $period): array
{
    $uid = (int)$u['id'];
    if (!isset(job_periods()[$period])) return [];
    $ctx = job_context($u);
    $rng = new JobRng($uid . '|' . $period . '|' . job_board_key($period, (int)$u['id']) . '|' . (job_rerolled($uid, $period) ? 'r' : ''));
    $tpls = q('SELECT * FROM job_templates WHERE period = ? AND active = 1 ORDER BY id', [$period])->fetchAll();
    // shuffle with the seeded random
    for ($i = count($tpls) - 1; $i > 0; $i--) {
        $j = $rng->int(0, $i);
        [$tpls[$i], $tpls[$j]] = [$tpls[$j], $tpls[$i]];
    }
    $out = rw_on() && $period === 'daily' ? job_mend_offers($u, $tpls) : [];
    $used = array_column($out, 'template_id');
    foreach ($tpls as $tpl) {
        if (count($out) >= JOB_PERIODS[$period][2]) break;
        if (in_array((int)$tpl['id'], $used, true)) continue;
        $job = job_from_template($tpl, $ctx, $rng);
        if ($job) $out[] = $job;
    }
    return $out;
}

/** The player's job for this period (active or finished), or null. Old unfinished jobs expire. */
function current_job(int $uid, string $period): ?array
{
    // NPC jobs end at the reset; player jobs run to their own deadline (settled in player_jobs.php)
    q("UPDATE user_jobs SET status = 'expired' WHERE user_id = ? AND period = ? AND status = 'active' AND period_key <> ? AND player_job_id IS NULL",
        [$uid, $period, job_board_key($period, $uid)]);
    $job = q_one("SELECT * FROM user_jobs WHERE user_id = ? AND period = ?
                  AND ((period_key = ? AND status IN ('active', 'done')) OR (player_job_id IS NOT NULL AND status = 'active'))
                  ORDER BY id DESC LIMIT 1", [$uid, $period, job_board_key($period, $uid)]) ?: null;
    if (($job['kind'] ?? '') === 'plant_crop' && $job['status'] === 'active' && ($n = job_planted($uid, (string)$job['target'])) > (int)$job['progress']) {   // read off the beds: planting sends no job event
        $job['progress'] = min((int)$job['qty'], $n);
        q('UPDATE user_jobs SET progress = ? WHERE id = ?', [$job['progress'], $job['id']]);
        job_pay($uid, $job);
        $job = q_one('SELECT * FROM user_jobs WHERE id = ?', [$job['id']]);
    }
    return $job;
}

/** Beds of a crop that were planted since the morning of this game day (null = today). */
function job_planted(int $uid, string $slug, ?int $day = null): int
{
    $day ??= (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]);
    $from = gmdate('Y-m-d H:i:s', (int)strtotime(hollow_season_epoch() . ' 00:00:00 UTC') + $day * 86400 + GAME_WAKE_MINUTE * 60);   // as gclock_plot_vnow()
    return (int)q_val('SELECT COUNT(*) FROM plot_tiles t JOIN plants p ON p.id = t.plant_id WHERE t.user_id = ? AND p.slug = ? AND t.planted_at >= ?', [$uid, $slug, $from]);
}

/** After a sleep: a planting job that was done, but not looked at before bed, still pays. */
function job_slept(int $uid, int $day): void
{
    foreach (q("SELECT * FROM user_jobs WHERE user_id = ? AND kind = 'plant_crop' AND status = 'active' AND period_key = ?", [$uid, 'g' . ($day - 1)])->fetchAll() as $job) {
        if (job_planted($uid, (string)$job['target'], $day - 1) < (int)$job['qty']) continue;
        q('UPDATE user_jobs SET progress = qty WHERE id = ?', [$job['id']]);
        job_pay($uid, ['progress' => (int)$job['qty']] + $job);
    }
}

/**
 * Take an offer from the board. The offer is named by its template id and target slug (v0.7.85), not by its position:
 * the board reshuffles with what you hold, so a stale tab must not take a different job from the one it showed.
 */
function take_job(array $u, string $period, int $templateId, string $target = ''): array
{
    $uid = (int)$u['id'];
    if (!isset(job_periods()[$period])) return [false, 'Unknown job.'];
    if (current_job($uid, $period)) return [false, 'You already have a ' . strtolower(JOB_PERIODS[$period][0]) . ' job ' . job_period_phrase($period) . '.'];
    $job = null;
    foreach (job_offers($u, $period) as $o) {
        if ((int)$o['template_id'] === $templateId && (string)$o['target'] === $target) { $job = $o; break; }
    }
    if (!$job) return [false, 'That job board changed. Here’s the new one.'];
    // v0.7.85: giving a job up keeps its row, so taking the same job again in the same period resumes it.
    // Progress and the stages already paid are carried over: a stage is never paid twice.
    $prev = q_one("SELECT progress, stages_paid FROM user_jobs WHERE user_id = ? AND template_id = ? AND target = ? AND period_key = ?
                   AND status = 'abandoned' AND player_job_id IS NULL ORDER BY id DESC LIMIT 1", [$uid, $templateId, $target, job_board_key($period, (int)$u['id'])]);
    $progress = $prev ? (int)$prev['progress'] : ($job['kind'] === 'grade' ? -1 : 0);
    $paid = $prev ? (int)$prev['stages_paid'] : 0;
    [$rewardItemId, $rewardQty] = resolve_job_reward($job['reward_item'], $uid . '|' . job_board_key($period, (int)$u['id']));
    // v1.2.2: lock this gnome, re-check the slot, then insert (two logins could both pass the check above)
    db()->beginTransaction();
    q('UPDATE users SET id = id WHERE id = ?', [$uid]);
    if (current_job($uid, $period)) {
        db()->rollBack();
        return [false, 'You already have a ' . strtolower(JOB_PERIODS[$period][0]) . ' job ' . job_period_phrase($period) . '.'];
    }
    db_insert('user_jobs', ['user_id' => $uid, 'period' => $period, 'period_key' => job_board_key($period, (int)$u['id']), 'template_id' => $job['template_id'],
        'kind' => $job['kind'], 'title' => $job['title'], 'text' => $job['text'], 'npc' => $job['npc'],
        'target' => $job['target'], 'target_item_id' => $job['target_item_id'] ?: null, 'target_name' => $job['target_name'],
        'qty' => $job['qty'], 'progress' => $progress, 'stages' => $job['stages'], 'stages_paid' => $paid,
        'reward_coins' => $job['reward_coins'], 'reward_xp' => $job['reward_xp'], 'reward_item_id' => $rewardItemId ?: null,
        'reward_qty' => $rewardQty, 'status' => 'active', 'taken_at' => now()]);
    db()->commit();
    if ($job['kind'] === 'grade') job_event($uid, 'grade', '', best_bed_grade($uid));   // may already be done
    if ($prev) return [true, '📋 You pick the job back up: ' . $job['title'] . ', where you left it.'];
    return [true, '📋 You take the job: ' . $job['title'] . '.'];
}

function job_period_phrase(string $period): string
{
    return ['daily' => 'today', 'weekly' => 'this week', 'monthly' => 'this month'][$period] ?? 'now';
}

function job_period_word(string $period): string
{
    return ['daily' => 'day', 'weekly' => 'week', 'monthly' => 'month'][$period] ?? 'period';
}

/** Rework: the dearest seeds this gnome may plant by now: the upper third of the open crops. */
function job_seed_pool(int $uid): array
{
    $rows = array_filter(q('SELECT s.id, p.slug FROM plants p JOIN items s ON s.id = p.seed_item_id ORDER BY s.base_price DESC, s.id')->fetchAll(), fn($r) => crop5((string)$r['slug']) && crop5_open($uid, (string)$r['slug']));
    return array_column(array_slice(array_values($rows), 0, max(3, intdiv(count($rows), 3))), 'id');
}

/** "@treasure-seed:2" style rewards become a real item now, so the board can show it. */
function resolve_job_reward(string $spec, string $seed): array
{
    if ($spec === '') return [0, 0];
    [$slug, $qty] = array_map('trim', explode(':', $spec) + [1 => 1]);
    if (rw_on()) $slug = JOB_REWARD_RW[$slug] ?? $slug;
    $rng = new JobRng($seed . $slug);
    $pool = match ($slug) {
        '@treasure-seed' => q("SELECT DISTINCT p.seed_item_id FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id WHERE pr.tier = 'treasure' AND p.seed_item_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN),
        '@guide' => q("SELECT id FROM items WHERE category = 'guide'")->fetchAll(PDO::FETCH_COLUMN),
        '@rare-gather' => q("SELECT item_id FROM gatherables WHERE rarity = 'rare' AND active = 1")->fetchAll(PDO::FETCH_COLUMN),
        '@rare-material' => q("SELECT g.item_id FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.rarity IN ('uncommon', 'rare') AND i.edible = 0 AND g.active = 1")->fetchAll(PDO::FETCH_COLUMN),
        default => [q_val('SELECT id FROM items WHERE slug = ?', [$slug])],
    };
    $pool = array_values(array_filter($pool));
    if ($slug === '@treasure-seed' && ($uid = mk_uid())) $pool = job_seed_pool($uid);
    elseif ($uid = mk_uid()) $pool = array_values(array_filter($pool, fn($id) => goods_open($uid, (int)$id)));
    return $pool ? [(int)$rng->pick($pool), max(1, (int)$qty)] : [0, 0];
}

function abandon_job(int $uid, string $period): array
{
    $job = current_job($uid, $period);
    if (!$job || $job['status'] !== 'active') return [false, 'No job to give up.'];
    if ($job['player_job_id']) {
        $pj = q_one('SELECT * FROM player_jobs WHERE id = ?', [$job['player_job_id']]);
        if ($pj) pjob_close($pj, 'abandoned');   // the unearned wage goes back to the poster
    }
    q("UPDATE user_jobs SET status = 'abandoned' WHERE id = ?", [$job['id']]);
    return [true, 'You give up “' . $job['title'] . '”. You can take another ' . strtolower(JOB_PERIODS[$period][0]) . ' job.'];
}

function reroll_jobs(int $uid, string $period): array
{
    if ($period === 'monthly' || !isset(JOB_PERIODS[$period])) return [false, 'Monthly offers can’t be re-rolled.'];
    if (job_rerolled($uid, $period)) return [false, 'You’ve already re-rolled the offers ' . job_period_phrase($period) . '.'];
    db_insert('job_rerolls', ['user_id' => $uid, 'period' => $period, 'period_key' => job_board_key($period, $uid)]);
    return [true, '🎲 New ' . strtolower(JOB_PERIODS[$period][0]) . ' offers are pinned to the board.'];
}

/** Best soil grade among the player's no-till beds (-1 if none). */
function best_bed_grade(int $uid): int
{
    $score = q_val("SELECT MAX(bed_score) FROM plot_tiles WHERE user_id = ? AND method = 'notill'", [$uid]);
    return $score === null || $score === false ? -1 : grade_index(['method' => 'notill', 'bed_score' => (int)$score]);
}

/**
 * Something happened in the game. $kind: harvest (target = crop slug), water, gather (target = item slug),
 * cook, craft, defeat, grade ($n = the best grade reached, not a count).
 */
function job_event(int $uid, string $kind, string $target, int $n, array $ctx = []): void   // v0.9.4: $ctx (eat: homecooked, tier; cook: tier)
{
    if ($kind === 'eat' && !empty($ctx['homecooked'])) { require_once __DIR__ . '/pantry.php'; pantry_supper_eaten($uid); }
    calling_event($uid, $kind, $target, $n, $ctx);   // v0.9.4: the calling questline listens to every job event too
    if ($kind === 'cook' && ($ctx['tier'] ?? '') !== 'preserve') unlock_entries($uid, 'pots');   // v0.9.5: the Almanac's Pots page opens when you collect your first pot (one 'cook' event per pot)
    if ($n <= 0 && $kind !== 'grade') return;
    $kinds = match ($kind) {
        'harvest' => ['harvest', 'harvest_crop'],
        'gather' => ['gather', 'gather_item'],
        'cook' => in_array($ctx['tier'] ?? 'meal', ['snack', 'preserve'], true) ? ['craft'] : ['cook', 'craft'],   // v0.9.4: "cook N meals" counts Meal and Feast makes only; a snack or a Pantry preserve is still a craft
        default => [$kind],
    };
    $in = implode(',', array_fill(0, count($kinds), '?'));
    $jobs = q("SELECT * FROM user_jobs WHERE user_id = ? AND status = 'active' AND kind IN ($in)", array_merge([$uid], $kinds))->fetchAll();
    foreach ($jobs as $job) {
        if ($job['period_key'] !== job_board_key($job['period'], $uid)) continue;   // expired; tidied up on the board
        if (in_array($job['kind'], ['harvest_crop', 'gather_item'], true) && $job['target'] !== $target) continue;
        $add = $job['kind'] === 'harvest' ? 1 : $n;   // "harvest N crops" counts plants, not produce
        $progress = $job['kind'] === 'grade' ? max((int)$job['progress'], $n) : min((int)$job['qty'], (int)$job['progress'] + $add);
        if ($progress === (int)$job['progress']) continue;
        q('UPDATE user_jobs SET progress = ? WHERE id = ?', [$progress, $job['id']]);
        $job['progress'] = $progress;
        job_pay($uid, $job);
    }
}

/** Hand in items for a delivery job. */
function deliver_job(int $uid, string $period): array
{
    require_once __DIR__ . '/crafting.php';   // craft_take (2.8.82: /jobs.php did not load it, handing in a part family died with "Call to undefined function craft_take()")
    $job = current_job($uid, $period);
    if ($job && $job['status'] === 'active' && $job['kind'] === 'p_deliver') {
        return pjob_deliver(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $job);
    }
    if (!$job || $job['status'] !== 'active' || !str_starts_with((string)$job['kind'], 'deliver')) return [false, 'Nothing to deliver.'];
    $need = (int)$job['qty'] - (int)$job['progress'];
    $ds = job_deliver_stock($uid, $job);
    $have = $ds['have'];
    $give = min($need, $have);
    if ($give <= 0) return [false, 'You don’t have any ' . $job['target_name'] . ' to hand in.'];
    db()->beginTransaction();
    $took = $ds['stock'] ? craft_take($uid, $ds['stock'], $give) : give_item($uid, (int)$job['target_item_id'], -$give);   // a part family: cheapest first, a rare part last
    if (!$took) {
        db()->rollBack();
        return [false, 'You don’t have that many.'];
    }
    // v1.2.2: if the progress didn't move (a second login got there first), roll back so the items aren't spent
    if (q('UPDATE user_jobs SET progress = progress + ? WHERE id = ? AND progress = ? AND progress + ? <= qty AND status = \'active\'', [$give, $job['id'], $job['progress'], $give])->rowCount() !== 1) {
        db()->rollBack();
        return [false, 'That job changed. Have another look.'];
    }
    $job['progress'] = (int)$job['progress'] + $give;
    job_pay($uid, $job);
    db()->commit();
    return [true, '📦 You hand ' . $give . ' × ' . $job['target_name'] . ' to ' . $job['npc'] . '.'];
}

/** v0.9.1: the XP a job pays. Monthly jobs pay job_xp_monthly_percent of the listed XP; daily and weekly pay in full. */
function job_xp_paid(array $job): int
{
    $xp = (int)($job['reward_xp'] ?? 0);
    if (rw_on() && empty($job['player_job_id'])) return share_xp(JOB_XP_SHARE[$job['period'] ?? ''] ?? 0, (int)(q_val('SELECT level FROM users WHERE id = ?', [(int)($job['user_id'] ?? $GLOBALS['CURRENT_USER']['id'] ?? 0)]) ?: 1));
    return ($job['period'] ?? '') === 'monthly' ? (int)round($xp * (int)setting('job_xp_monthly_percent') / 100) : $xp;
}

/**
 * Pay any stages reached. Each stage before the last pays half the coins split evenly;
 * finishing pays the rest, the XP and the item. Uses an atomic update so nothing pays twice.
 */
function job_pay(int $uid, array $job): void
{
    $stages = max(1, (int)$job['stages']);
    $grade = $job['kind'] === 'grade';
    $reached = $grade ? ((int)$job['progress'] >= (int)$job['qty'] ? $stages : 0)
                      : min($stages, intdiv((int)$job['progress'] * $stages, max(1, (int)$job['qty'])));
    $paid = (int)$job['stages_paid'];
    if ($reached <= $paid) return;
    $done = $reached >= $stages;
    if (q('UPDATE user_jobs SET stages_paid = ?, status = ?, done_at = ? WHERE id = ? AND stages_paid = ?',
            [$reached, $done ? 'done' : 'active', $done ? now() : null, $job['id'], $paid])->rowCount() !== 1) return;
    $stageCoins = $stages > 1 ? intdiv((int)$job['reward_coins'], 2 * $stages) : 0;
    $coins = 0;
    for ($s = $paid + 1; $s <= $reached; $s++) {
        $coins += $s < $stages ? $stageCoins : (int)$job['reward_coins'] - $stageCoins * ($stages - 1);
    }
    if ($coins) give_petals((int)$uid, (int)$coins);
    if (!$done) {
        flash('📋 ' . $job['title'] . ': stage ' . $reached . ' of ' . $stages . ' done! ' . $job['npc'] . ' pays you ' . money($coins) . '.');
        return;
    }
    $bits = [money($coins)];
    $jxp = job_xp_paid($job);   // v0.9.1: monthly jobs pay a share of the listed XP
    if ($jxp > 0) {
        add_xp($uid, $jxp, 'Jobs');
        $bits[] = $jxp . ' XP';
    }
    if ((int)$job['reward_item_id'] && (int)$job['reward_qty']) {
        give_item($uid, (int)$job['reward_item_id'], (int)$job['reward_qty']);
        $bits[] = (int)$job['reward_qty'] . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$job['reward_item_id']]);
    }
    prize('📋', 'Job done: ' . $job['title'] . '!', '', array_merge([$job['npc'] . ' says thank you!'], $bits));
    if ($job['period'] === 'daily') {
        q('UPDATE users SET job_dailies = job_dailies + 1 WHERE id = ?', [$uid]);
        $count = (int)q_val('SELECT job_dailies FROM users WHERE id = ?', [$uid]);
        $every = max(1, (int)setting('job_streak_every'));
        if ($count % $every === 0) {
            $bonus = (int)setting('job_streak_bonus_coins');
            q('UPDATE users SET coins = coins + ? WHERE id = ?', [$bonus, $uid]);
            flash('🌟 That’s ' . $count . ' daily jobs done! Bonus: ' . money($bonus) . '.');
        }
    }
}

/** Short progress text for a job card. */
function job_progress_text(array $job): string
{
    if ($job['kind'] === 'rebuild') return 'Stage ' . min(4, (int)$job['progress'] + ($job['status'] === 'done' ? 0 : 1)) . ' of 4 · ' . (int)$job['progress'] . ' done';
    if ($job['kind'] === 'grade') {
        return 'Best bed: ' . ((int)$job['progress'] >= 0 ? grade_name((int)$job['progress']) : 'none yet') . ' · goal ' . grade_name((int)$job['qty']);
    }
    return (int)$job['progress'] . ' / ' . (int)$job['qty'] . ((int)$job['stages'] > 1 ? ' · stage ' . min((int)$job['stages'], (int)$job['stages_paid'] + 1) . ' of ' . (int)$job['stages'] : '');
}

/** Where to get what a job asks for (v0.7.48), shown under each offer. */
function job_hint(array $job): string
{
    return match ((string)$job['kind']) {
        'harvest', 'harvest_crop' => '🌱 Grow it in your garden. ' . (rw_on() ? 'What you pick is yours to keep.' : 'Seeds are sold at the seed market in town.'),
        'plant_crop' => '🌱 Plant it in your garden before you sleep. The seeds are on the seed shelves.',
        'deliver_crop' => rw_solo() ? '🌱 Grow it.' : '🌱 Grow it, or buy it at the Trading Post.',
        'deliver_part' => '🦴 Creature parts drop from creatures on the roads and in the wilds. Any part of the family counts, cheapest first.',
        'gather_item' => rw_fn('mend_where') ? '🔍 ' . ucfirst(mend_where((string)$job['target'])) . '.' : '',
        'deliver_gather', 'gather' => '🔍 Found while wandering off the road (a foraging tool helps).',
        'deliver_dish' => '🍳 Cook it in Crafting → Cooking (needs a Kitchen in your garden' . (rw_on() ? ', or the hearth of a mended inn' : '') . ').',
        'cook' => '🍳 Cook meals or feasts in Crafting → Cooking (snacks don’t count). A dish counts when you collect it from the pot.',   // v0.9.4
        'craft' => '🔨 Anything from the Crafting page counts.',
        'water' => '💧 Every square you water counts, in any of your gardens.',
        'defeat' => '⚔️ Creatures wait on the roads and in the wilds.' . (rw_on() ? ' Charm counts as much as a win.' : ''),
        'grade' => '🍂 Raise a no-till bed’s soil grade.',
        'rebuild' => '🧱 Building materials come from Crafting → Building.',
        default => '',
    };
}

