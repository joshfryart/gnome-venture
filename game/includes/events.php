<?php
declare(strict_types=1);
/**
 * The pop-up box (event_box) and the effect language ("coins:10-30+xp:5", apply_event_effect) used by Sights, finds, folk and the like.
 * 3.0.08 (Josh, 2026-12-18): the random page-view events (v0.7.19, about 1 in 150 page views) are gone: no roll, no click/choice events,
 * no event.php form. The random_events table stays in old databases, unused.
 */

function ensure_events(): int
{
    require_once __DIR__ . '/catalog.php';
    if (!q_val("SELECT 1 FROM items WHERE slug = 'puddle-hat'")) {
        db_insert('items', ['name' => 'Puddle Hat', 'slug' => 'puddle-hat', 'category' => 'part', 'rarity' => 40, 'base_price' => 30,
            'description' => 'A very fine hat, found in a puddle. Still a bit soggy. Collectors love them.']);
    }
    if (!q_val("SELECT 1 FROM items WHERE slug = 'pretty-feather'")) {
        db_insert('items', ['name' => 'Pretty Feather', 'slug' => 'pretty-feather', 'category' => 'part', 'rarity' => 10, 'base_price' => 12,
            'description' => 'A soft, striped feather that drifted down from somewhere. Crafters like them.']);
    }
    return 0;   // 3.0.08: the random events are gone; the two items stay (old gnomes may hold them)
}

/** A random item of a kind, for rand:… effects. */
function event_random_item(string $kind): ?array
{
    $sql = match ($kind) {
        'seed' => "SELECT i.id, i.name FROM plants p JOIN items i ON i.id = p.seed_item_id WHERE p.common = 1 AND p.kind NOT IN ('cover', 'flower')",
        'flowerseed' => "SELECT i.id, i.name FROM plants p JOIN items i ON i.id = p.seed_item_id WHERE p.kind = 'flower'",
        'treeseed' => "SELECT i.id, i.name FROM plants p JOIN items i ON i.id = p.seed_item_id WHERE p.kind IN ('tree', 'nut', 'fruit')",
        'forage' => "SELECT i.id, i.name FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.rarity = 'common' AND g.active = 1",
        'uncommon' => "SELECT i.id, i.name FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.rarity = 'uncommon' AND g.active = 1",
        'rare' => "SELECT i.id, i.name FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.rarity = 'rare' AND g.active = 1",   // v1.2.2: Reef Garden rand:rare had no arm
        'food' => "SELECT id, name FROM items WHERE category = 'food'",
        'soil' => "SELECT id, name FROM items WHERE category IN ('soil', 'mulch')",
        default => null,
    };
    return $sql ? (q_one($sql . ' ORDER BY ' . sql_random() . ' LIMIT 1') ?: null) : null;
}

/** Apply effects like "coins:10-30+xp:5". Returns what happened, as short lines for the box. */
function apply_event_effect(array $u, string $effect): array
{
    $uid = (int)$u['id'];
    $lines = [];
    foreach (explode('+', $effect) as $fx) {
        $p = explode(':', trim($fx));
        switch ($p[0]) {
            case 'coins':
                [$lo, $hi] = array_map('intval', explode('-', ($p[1] ?? '10') . '-')) + [1 => 0];
                $n = random_int($lo, max($lo, $hi ?: $lo));
                q('UPDATE users SET coins = coins + ? WHERE id = ?', [$n, $uid]);
                $lines[] = '+' . money($n);
                break;
            case 'item':
                $id = item_id_by_slug($p[1] ?? '');
                if ($id) { give_item($uid, $id, max(1, (int)($p[2] ?? 1))); $lines[] = '+' . max(1, (int)($p[2] ?? 1)) . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$id]); }
                break;
            case 'rand':
                $it = event_random_item($p[1] ?? '');
                if ($it) { give_item($uid, (int)$it['id'], 1); $lines[] = '+1 × ' . $it['name']; }
                break;
            case 'energy':
                $n = (int)($p[1] ?? 5);
                if (rw_on()) {   // energy only comes from sleep, naps, food and a new level: a warm fire or a kind word mends health instead
                    require_once __DIR__ . '/health.php';
                    $got = hp_heal_pct($u, 5 * $n);
                    if ($got > 0) $lines[] = '❤️ +' . $got . ' health';
                    break;
                }
                $cap = max_energy($u);   // CASE works on both MySQL and SQLite (no scalar MIN in MySQL)
                // whole numbers written into the SQL (both are ints), so the comparison is numeric on every database
                q('UPDATE users SET energy = CASE WHEN energy + ' . (int)$n . ' > ' . (int)$cap . ' THEN ' . (int)$cap . ' ELSE energy + ' . (int)$n . ' END WHERE id = ? AND energy < ' . (int)$cap, [$uid]);
                $lines[] = '+' . $n . ' energy';
                break;
            case 'xp':
                add_xp($uid, (int)($p[1] ?? 5));
                $lines[] = '+' . (int)($p[1] ?? 5) . ' XP';
                break;
            case 'buff':
                if (isset(GNOME_STATS[$p[1] ?? '']) || ($p[1] ?? '') === 'all') {   // 2.7.08: buff=all:N = +N to every stat (one lucky moment)
                    $bl = ($p[1] ?? '') === 'all' ? ['every stat', '✨'] : GNOME_STATS[$p[1]];
                    if (($p[3] ?? '') === 'section' && function_exists('gnome_walk_section') && ($wk = gnome_walk_section($uid)) !== null) {   // 2.7.06: lasts until the walk crosses into the next Trail section
                        q('UPDATE users SET ev_stat = ?, ev_amt = ?, ev_until = ?, ev_day = ?, ev_scope = ? WHERE id = ?', [$p[1], (int)($p[2] ?? 1), gmdate('Y-m-d H:i:s', time() + 30 * 86400), $wk, 'section', $uid]);
                        $lines[] = $bl[1] . ' +' . (int)($p[2] ?? 1) . ' ' . $bl[0] . ' until the next section';
                        break;
                    }
                    if (($p[3] ?? '') === 'delve') {   // 2.7.06: only counts while a delve or lair run is active (30 real days at most)
                        q('UPDATE users SET ev_stat = ?, ev_amt = ?, ev_until = ?, ev_day = NULL, ev_scope = ? WHERE id = ?', [$p[1], (int)($p[2] ?? 1), gmdate('Y-m-d H:i:s', time() + 30 * 86400), 'delve', $uid]);
                        $lines[] = $bl[1] . ' +' . (int)($p[2] ?? 1) . ' ' . $bl[0] . ' in delves and lairs';
                        break;
                    }
                    if (($p[3] ?? '') === 'sleep' && function_exists('gclock_on') && gclock_on()) {   // 2.7.06: lasts until the next sleep
                        q('UPDATE users SET ev_stat = ?, ev_amt = ?, ev_until = ?, ev_day = game_day, ev_scope = NULL WHERE id = ?', [$p[1], (int)($p[2] ?? 1), gmdate('Y-m-d H:i:s', time() + 30 * 86400), $uid]);
                        $lines[] = $bl[1] . ' +' . (int)($p[2] ?? 1) . ' ' . $bl[0] . ' until you sleep';
                        break;
                    }
                    q('UPDATE users SET ev_stat = ?, ev_amt = ?, ev_until = ?, ev_day = NULL, ev_scope = NULL WHERE id = ?', [$p[1], (int)($p[2] ?? 1), gclock_boost_until((int)($p[3] ?? 60)), $uid]);
                    $lines[] = $bl[1] . ' +' . (int)($p[2] ?? 1) . ' ' . $bl[0] . ' ' . gclock_boost_text((int)($p[3] ?? 60));
                }
                break;
            case 'buff2':   // 2.7.08 third pass A: a SECOND lucky moment (users.ev2_*), so two buffs can run at once
                require_once __DIR__ . '/trail_sights_3a.php';
                $lines = array_merge($lines, sights3a_buff2_apply($uid, $p));
                break;
            // v0.7.31 boons
            case 'fairyring':
                q('UPDATE users SET ev_harvest_bonus = 2 WHERE id = ?', [$uid]);
                $lines[] = '🍄 Your next harvest: +2';
                break;
            case 'bee':
                require_once __DIR__ . '/garden_logic.php';
                $tile = q_one('SELECT id, plant_id FROM plot_tiles WHERE plot_id = ? AND plant_id IS NOT NULL ORDER BY ' . sql_random() . ' LIMIT 1', [active_plot_id($uid)]);
                if ($tile) {
                    q('UPDATE plot_tiles SET bonus_yield = bonus_yield + 1 WHERE id = ?', [$tile['id']]);
                    $lines[] = '🐝 Your ' . q_val('SELECT name FROM plants WHERE id = ?', [$tile['plant_id']]) . ' will give +1';
                } else {
                    $lines[] = 'Nothing’s growing, so it buzzes off. Plant something!';
                }
                break;
            case 'fireflies':
                q('UPDATE users SET ev_quickwalk = 1 WHERE id = ?', [$uid]);
                $lines[] = '✨ Your next walk: no energy and no waiting';
                break;
            case 'moonlit':
                require_once __DIR__ . '/garden_logic.php';
                load_plot($uid);
                $n = 0;
                foreach (q('SELECT t.id, t.growth_seconds, p.grow_minutes FROM plot_tiles t JOIN plants p ON p.id = t.plant_id WHERE t.plot_id = ?', [active_plot_id($uid)])->fetchAll() as $t) {
                    if ((int)$t['growth_seconds'] >= (int)$t['grow_minutes'] * 60) continue;
                    q('UPDATE plot_tiles SET growth_seconds = ? WHERE id = ?', [min((int)$t['grow_minutes'] * 60, (int)$t['growth_seconds'] + 900), $t['id']]);
                    $n++;
                }
                $lines[] = $n ? '🌙 ' . $n . ' plant' . ($n === 1 ? '' : 's') . ' grew 15 minutes' : 'Nothing was growing, but it was a lovely moon';
                break;
            case 'rainbow':
                q('UPDATE users SET ev_gather_until = ? WHERE id = ?', [gclock_boost_until(60), $uid]);
                $lines[] = '🌈 Double gathering ' . (rw_on() ? gclock_boost_text(60) : 'for an hour');
                break;
            case 'sale':
                q('UPDATE users SET ev_sale_until = ? WHERE id = ?', [gclock_boost_until(30), $uid]);
                $lines[] = '🐓 20% off in every shop ' . gclock_boost_text(30);
                break;
            case 'caterpillar':
                require_once __DIR__ . '/garden_logic.php';
                $n = q('UPDATE plot_tiles SET weeds = CASE WHEN weeds > 30 THEN weeds - 30 ELSE 0 END WHERE plot_id = ? AND weeds > 0', [active_plot_id($uid)])->rowCount();
                $lines[] = $n ? '🐛 Weeds munched in ' . $n . ' bed' . ($n === 1 ? '' : 's') : 'There were no weeds, so it just had a nap';
                break;
            case 'tbuff':   // a town outing's boost: its own slot, so it doesn't replace a random event's
                if (isset(GNOME_STATS[$p[1] ?? ''])) {
                    q('UPDATE users SET town_stat = ?, town_amt = ?, town_until = ? WHERE id = ?', [$p[1], (int)($p[2] ?? 1), gclock_boost_until((int)($p[3] ?? 60)), $uid]);
                    $lines[] = GNOME_STATS[$p[1]][1] . ' +' . (int)($p[2] ?? 1) . ' ' . GNOME_STATS[$p[1]][0] . ' ' . gclock_boost_text((int)($p[3] ?? 60));
                }
                break;
            case 'water':
                require_once __DIR__ . '/garden_logic.php';
                load_plot($uid);   // bring growth up to date first, so thirsty time isn't counted as growing
                $n = q("UPDATE plot_tiles SET last_watered = ?, growth_updated_at = ?, water_day = " . GCLOCK_WATER_DAY_SQL . " WHERE plot_id = ? AND plant_id IS NOT NULL",
                    [now(), now(), active_plot_id($uid)])->rowCount();
                $lines[] = $n ? '💧 ' . $n . ' plant' . ($n === 1 ? '' : 's') . ' watered' : 'Nothing was planted, but the soil enjoyed it';
                break;
            case 'tip':
                require_once __DIR__ . '/friends.php';
                $lines[] = '“' . ucfirst((string)preg_replace('/^Tip: /', '', TALK_TIPS[array_rand(TALK_TIPS)])) . '”';
                break;
            case 'landmark':
                // v1.2.2: actually reveal a hidden place (was only a name that unlocked nothing)
                require_once __DIR__ . '/adventure.php';
                require_once __DIR__ . '/stops.php';
                $lines[] = stop_reveal_hidden($uid, player_node($u));
                add_xp($uid, 5);
                $lines[] = '+5 XP';
                break;
            case 'swapseed':
                // v1.2.2: only common seeds get swapped, never treasure ones
                $have = q_one("SELECT ui.item_id, i.name FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.category = 'seed' AND ui.qty > 0
                    AND EXISTS (SELECT 1 FROM plants p WHERE p.seed_item_id = ui.item_id AND p.common = 1) ORDER BY " . sql_random() . ' LIMIT 1', [$uid]);
                $new = event_random_item('seed');
                if ($have && $new && (int)$new['id'] !== (int)$have['item_id'] && give_item($uid, (int)$have['item_id'], -1)) {
                    give_item($uid, (int)$new['id'], 1);
                    $lines[] = '−1 × ' . $have['name'];
                    $lines[] = '+1 × ' . $new['name'];
                } else {
                    $lines[] = 'It couldn’t find anything to swap, so it left you a worm instead.';
                    $w = (int)q_val("SELECT id FROM items WHERE slug = 'earthworm'");
                    if ($w) give_item($uid, $w, 1);
                }
                break;
            case 'friendmail':
                $f = q_one('SELECT n.name, n.id FROM npc_friends f JOIN npcs n ON n.id = f.npc_id WHERE f.user_id = ? AND f.points >= 20 ORDER BY ' . sql_random() . ' LIMIT 1', [$uid]);
                $it = event_random_item('food') ?? event_random_item('seed');
                if ($it) give_item($uid, (int)$it['id'], 1);
                $lines[] = ($f ? 'From ' . $f['name'] . ': ' : 'No name on it: ') . '+1 × ' . ($it['name'] ?? 'something nice');
                break;
            case 'community':
                $n = (int)($p[2] ?? 5);
                if (rw_on()) { $lines = array_merge($lines, apply_event_effect($u, 'energy:' . $n)); break; }   // one gnome, no energy from thin air
                $cap = '(' . (int)setting('max_energy') . ' + ' . (int)setting('energy_per_level') . ' * (level - 1))';   // each gnome's own max (before Hardiness)
                q('UPDATE users SET energy = CASE WHEN energy + ' . (int)$n . ' > ' . $cap . ' THEN ' . $cap . ' ELSE energy + ' . (int)$n . ' END WHERE last_seen > ? AND banned = 0 AND energy < ' . $cap,
                    [gmdate('Y-m-d H:i:s', time() - 900)]);
                $lines[] = '+' . $n . ' energy for you and every gnome online';
                break;
        }
    }
    return $lines;
}

/** The pop-up box for the current page (a find, a Sight's prize, a pal hello). */
/** v1.4.6: the delve chest's hidden treat block (assets/chest.js) rides in front of the event box on every page. */
function event_box_html(): string
{
    require_once __DIR__ . '/chest.php';
    require_once __DIR__ . '/harvest_show.php';
    return chest_stage() . hv_stage() . event_box_html_core();
}

function event_box_html_core(): string
{
    if (!empty($_SESSION['event_box'])) {
        $b = $_SESSION['event_box'];
        unset($_SESSION['event_box']);
        if (!empty($b['ppal'])) require_once __DIR__ . '/puzzle_pals.php';   // v2.0.88: ppal_img() (the map's Say hello box, world.php)
        return '<div class="eventbox' . (!empty($b['ppal']) ? ' ppalgot' : '') . '" role="status">' . (!empty($b['ppal']) ? '<div class="ppalst">' . ppal_img((string)$b['ppal'], '') . '</div>' : '<div class="evicon">' . e($b['icon']) . '</div>') . '<div class="evbody">'
            . '<div class="evkicker">✨ Something has happened!</div><div class="evtitle">' . e($b['title']) . '</div>'
            . ($b['text'] !== '' ? '<p>' . e($b['text']) . '</p>' : '')
            . ($b['lines'] ? '<ul>' . implode('', array_map(fn($l) => '<li>' . e($l) . '</li>', $b['lines'])) . '</ul>' : '')
            . '</div></div>';
    }
    unset($_SESSION['event_pending']);   // 3.0.08: a click event left in a session from before the update is dropped
    return '';
}
