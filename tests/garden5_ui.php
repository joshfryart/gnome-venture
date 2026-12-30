<?php
// Sets up a garden for tests/garden5_ui.mjs in the save of a running gvserve copy:  php -c <run>/php.ini tests/garden5_ui.php <run folder> <state> [argument]
// Prints one line of JSON. Never run it on a save somebody plays.
declare(strict_types=1);
[, $run, $what] = $argv;
$arg = $argv[3] ?? '';
$game = realpath($run) . '/app/game';
chdir($game);
session_save_path(sys_get_temp_dir()); session_start();
$_SERVER += ['HTTP_HOST' => '127.0.0.1']; $_SERVER['SCRIPT_NAME'] = '/tour.php'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $game . '/includes/bootstrap.php';
while (ob_get_level()) ob_end_clean();
foreach (['onboard', 'garden_logic', 'gardens', 'tour', 'mend'] as $f) require_once $game . '/includes/' . $f . '.php';
g5_boot();
$uid = (int)setting('app_player_id');
$pid = (int)active_plot_id($uid);
$seed = fn(string $s): int => (int)q_val('SELECT seed_item_id FROM plants WHERE slug = ?', [$s]);
$have = function (int $item, int $n) use ($uid): void { q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item]); if ($n) give_item($uid, $item, $n); };
$beds = fn(string $where): array => q("SELECT * FROM plot_tiles WHERE plot_id = ? AND $where ORDER BY y, x", [$pid])->fetchAll();
$grow = function (string $slug, array $t, bool $ripe, bool $wet) use ($uid, $pid): void {
    q('UPDATE plot_tiles SET plant_id = (SELECT id FROM plants WHERE slug = ?), planted_at = ?, owed_days = ?, growth_seconds = 0, grow_day = ?, water_day = ?, pest = NULL, harvests = 0, checkpoint = 0 WHERE id = ?',
        [$slug, gclock_maint_now($pid), $ripe ? 99 : 0, gclock_plot_day($pid), $wet ? gclock_plot_day($pid) : null, $t['id']]);
};
set_setting('weather_force', 'sun'); setting('__reload__');   // rain would water the dry beds
switch ($what) {
    case 'new':   // a gnome with a garden and no tour
        $home = q_one("SELECT id, region_id FROM locations WHERE slug = 'v-na-1-1'");
        onboard_create($uid, 'Moss Tester', (string)array_key_first(HAT_COLORS), (string)array_key_first(BEARD_COLORS), (int)$home['region_id'], (int)$home['id'], $arg ?: 'Fern Thistledown Garden', 0);
        q('UPDATE users SET tour_step = 0, tour_ask = 0 WHERE id = ?', [$uid]);
        break;
    case 'calm': q("UPDATE expeditions SET encounter = NULL, hp = max_hp WHERE user_id = ? AND status = 'active'", [$uid]); break;   // whatever met them on the way is gone
    case 'seeds':   // "radish:6,pea:3", all other seeds gone
        foreach (q("SELECT i.id FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.category IN ('seed', 'sapling')", [$uid])->fetchAll(PDO::FETCH_COLUMN) as $id) $have((int)$id, 0);
        foreach (array_filter(explode(',', $arg)) as $s) { [$slug, $n] = explode(':', $s); $have($seed($slug), (int)$n); }
        break;
    case 'item': [$slug, $n] = explode(':', $arg); $have((int)item_id_by_slug($slug), (int)$n); break;
    case 'petals': q('UPDATE users SET coins = ? WHERE id = ?', [(int)$arg, $uid]); break;
    case 'level': q('UPDATE plots SET garden_level = ?, garden_xp = ? WHERE id = ?', [(int)$arg, garden_xp_for_level((int)$arg), $pid]); break;
    case 'clear': q("UPDATE plot_tiles SET tilled = 1, method = 'till' WHERE plot_id = ?", [$pid]); break;
    case 'empty': q('UPDATE plot_tiles SET plant_id = NULL, pest = NULL, fertility = 80, soil_life = 80, soil_quality = 0, neglect_hours = 0 WHERE plot_id = ?', [$pid]); break;
    case 'soil': q('UPDATE plot_tiles SET fertility = ?, soil_life = ? WHERE plot_id = ?', [(int)$arg, (int)$arg, $pid]); break;
    case 'ripe': case 'dry': case 'wet': foreach ($beds('tilled = 1') as $t) $grow($arg ?: 'radish', $t, $what === 'ripe', $what === 'wet'); break;
    case 'half': foreach ($beds('tilled = 1') as $i => $t) if ($i % 2) $grow($arg, $t, true, false); break;   // every second bed another crop, ripe
    case 'gold': q("DELETE FROM garden_visitors WHERE plot_id = ? AND kind = 'gold'", [$pid]); g5_forget(); g5_dawn($pid, gclock_plot_day($pid)); break;
    case 'pest': $t = $beds('plant_id IS NOT NULL')[0]; q('UPDATE plot_tiles SET owed_days = 0, pest = ?, pest_at = ? WHERE id = ?', [array_key_first(pest_defs()), now(), $t['id']]); break;
    case 'mend': [$c, $n, $l] = explode(':', $arg . ':0'); mend_debug_set($uid, $c, (int)$n, (bool)(int)$l); break;
    case 'lamps': foreach (explode(',', $arg) as $c) mend_debug_set($uid, $c, 26, true); break;
    case 'clock': q('UPDATE users SET game_minute = ? WHERE id = ?', [(int)$arg, $uid]); break;
    case 'sleep': game_sleep($uid); break;
    case 'fill':   // no free cell left on the open plots
        foreach (range(0, (int)q_val('SELECT width FROM plots WHERE id = ?', [$pid]) - 1) as $x) for ($y = 0; $y < G5_CELLS; $y++) {
            g5_forget();
            if (g5_fits(g5_garden($pid), $x, $y, 1, 1, 'fence')) g5_insert_obj($pid, 'decor', null, (int)item_id_by_slug('box-hedge'), $x, $y, 1, 1, 0, null);
        }
        break;
    case 'reset':   // only what a new garden has, beds where they were
        q("DELETE FROM garden_objects WHERE plot_id = ?", [$pid]); q('DELETE FROM garden_buildings WHERE plot_id = ?', [$pid]); q('DELETE FROM yard_history WHERE plot_id = ?', [$pid]);
        q('DELETE FROM plot_tiles WHERE plot_id = ?', [$pid]);
        foreach (R5 as $c) mend_debug_set($uid, $c, 0, false);
        foreach (g5_bed_cells(0, 3) as [$x, $y, $r]) g5_lay_bed($pid, $uid, $x, $y, $r);
        q('UPDATE plots SET width = ? WHERE id = ?', [G5_CELLS, $pid]); g5_forget(); g5_lay_home($pid); break;
    case 'one': $grow($arg, $beds('tilled = 1')[0], false, true); break;
    case 'drop': q('DELETE FROM garden_objects WHERE plot_id = ? AND item_id = ?', [$pid, (int)item_id_by_slug($arg)]); break;
    case 'state': break;
    default: fwrite(STDERR, "unknown state $what\n"); exit(2);
}
setting('__reload__');
g5_forget();
$st = g5_state($uid);
echo json_encode(['tiles' => $st['tiles'], 'objs' => $st['objs'], 'seeds' => $st['seeds'], 'petals' => $st['petals'], 'glevel' => $st['glevel'], 'charm' => $st['charm'], 'wants' => $st['wants'], 'day' => (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]),
    'radish' => (int)q_val("SELECT ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = 'radish'", [$uid])]) . "\n";
