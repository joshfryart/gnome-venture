<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '3.1.0');

if (!is_file(APP_ROOT . '/config.php')) {
    http_response_code(503);
    exit('This site is not installed yet. Open install.php to set it up.');
}

// A form sent in the background that lands on ANOTHER page: site.js opens that page for real a moment later. Drawing it here too would use up its messages, prizes and level-up card unseen.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_SERVER['HTTP_X_PAGE'] ?? '') !== '' && $_SERVER['HTTP_X_PAGE'] !== strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?')) exit;

$CONFIG = require APP_ROOT . '/config.php';
date_default_timezone_set('UTC');
error_reporting(E_ALL);
ini_set('display_errors', !empty($CONFIG['debug']) ? '1' : '0');
ini_set('log_errors', '1');

// v1.6.8: data/ (error log, backups, caches, locks) must never be readable from the web
if (is_dir(APP_ROOT . '/data') && !is_file(APP_ROOT . '/data/.htaccess')) @file_put_contents(APP_ROOT . '/data/.htaccess', "Require all denied\nDeny from all\n");

// v0.7.37: when something breaks, write it to data/error-log.txt (readable in Admin → Tools) and show a friendly page,
// so a blank "doesn't load" screen on a web host can be tracked down without digging through the host's logs.
function game_error_log(string $what): void
{
    $path = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '?') ?: '(cli)';
    $what = str_replace(APP_ROOT, '', $what);
    require_once __DIR__ . '/logrotate.php';   // v1.6.8: the log rolls over to error-log.txt.1 at 1 MB
    log_rotate_if_big(APP_ROOT . '/data/error-log.txt');
    @file_put_contents(APP_ROOT . '/data/error-log.txt', '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . $path . "\n" . $what . "\n\n", FILE_APPEND | LOCK_EX);
}
function game_error_page(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) return;
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Oops</title><body>'
        . '<h1>🍄 Oops, something went wrong</h1><p>The gnomes have written it down. Please try again in a moment, or go back to the <a href="/">home page</a>.</p>'
        . '<p>If you run this game: the details are in Admin → Tools → Error log.</p></body>';
}
set_exception_handler(function (Throwable $e) {
    try { if (function_exists('db') && isset($GLOBALS['CONFIG']) && db()->inTransaction()) db()->rollBack(); } catch (Throwable $e2) {}   // v1.0.0: never leave a half-done transaction behind
    // A UserError nobody caught (a plain refusal such as "still busy with a long job") is not a crash: say it and go back.
    if ($e instanceof UserError && PHP_SAPI !== 'cli' && !headers_sent()) {
        $ajax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== '') || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
        if ($ajax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && session_status() === PHP_SESSION_ACTIVE && function_exists('flash')) {
            flash($e->getMessage(), 'err');
            header('Location: ' . (string)($_SERVER['REQUEST_URI'] ?? '/'));   // back to the same page as a GET (no resubmit)
            return;
        }
        echo '<!doctype html><meta charset="utf-8"><title>Not now</title><body><p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p><p><a href="javascript:history.back()">Back</a></p></body>';
        return;
    }
    game_error_log(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
    game_error_page();
});
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        game_error_log('Fatal: ' . $e['message'] . ' in ' . $e['file'] . ':' . $e['line']);
    }
});

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/inventory.php';   // inventory domain (give_item, unlock_entries, starter/home seeds)
require_once __DIR__ . '/here_schema.php';   // graphical navigation flag helpers (gnav_on, gnav_start_here)
require_once __DIR__ . '/game_clock.php';   // sleep-days: personal game clock
require_once __DIR__ . '/upgrade100.php';   // v1.0.0: guarded upgrade steps
require_once __DIR__ . '/social.php';   // v1.0.0 wave 3: settings, tables, the welcome-back note
require_once __DIR__ . '/market100.php';   // v1.0.0 wave 2b: orders, market day, price drift
require_once __DIR__ . '/trade3004.php';   // 3.0.04: far orders, trader rank, far buy-back
require_once __DIR__ . '/pixel_art.php';   // v2.0.31: pixel art helpers
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/progression.php';   // region levels and where you've been (v0.7.43)
require_once __DIR__ . '/calling_quests.php';   // v0.9.4: calling_event() is called from the hooks on every page
require_once __DIR__ . '/sinks.php';   // v0.9.7: Petal sinks (dyes are read wherever a gnome is drawn)
require_once __DIR__ . '/rewards.php';   // give_petals / take_petals / give_xp wrapper
require_once __DIR__ . '/moderation.php';   // report buttons and the word filter, on every page (v0.7.28)

/**
 * v1.2.2: run one auto-upgrade step on its own. If it throws, log it, remember its name in the boot_failed_steps setting
 * (shown on the admin dashboard) and carry on, so one broken step can't keep the whole chain re-running on every page load.
 */
function boot_step(string $name, callable $fn): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        try { if (db()->inTransaction()) db()->rollBack(); } catch (Throwable $e2) {}
        $GLOBALS['gv_boot_failed'][] = $name;
        error_log('Auto-upgrade step ' . $name . ' failed: ' . $e->getMessage());
        game_error_log('Auto-upgrade step "' . $name . '" failed: ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
    }
}

// New version uploaded? Add any new tables/columns before anything reads them.
// (Same as pressing "Upgrade database"; never removes or changes existing data.)
// v1.0.0: one request upgrades at a time (a lock file); the others wait a little, then find it done and carry on.
// boot_retry_after: after an upgrade that could not finish, the chain waits a minute before the next try instead of re-running on every page load.
if (setting('db_version') !== APP_VERSION && (int)setting('boot_retry_after') <= time() && upgrade_lock(25000) && setting('__reload__') === '' && setting('db_version') !== APP_VERSION) {
    @set_time_limit(600);
    @ignore_user_abort(true);
    try {
        db_migrate(db(), (string)($CONFIG['db']['driver'] ?? 'mysql'));
        boot_step('energy_rescale_world', function () {
            energy_rescale_world();  // v0.7.23: older worlds' energy numbers (before new content is added in the new scale)
        });
        boot_step('kitchen_pots_2467', function () {   // v2.4.67: new default pots 3,4,5, only if the row still holds the old default
            if (q_val("SELECT value FROM settings WHERE name = 'kitchen_pots'") === '2,3,4') set_setting('kitchen_pots', '3,4,5');
        });
        boot_step('cherry_2x2_2467', function () {   // v2.4.67: the Blossom Cherry grows to 2 x 2 like the oak and willow (placed ones stay 1 x 1 until placed again)
            $it = q_one("SELECT id, effects, description FROM items WHERE slug = 'blossom-cherry'");
            $fx = $it ? json_decode((string)$it['effects'], true) : null;
            if (is_array($fx) && (int)($fx['decor']['w'] ?? 0) === 1 && (int)($fx['decor']['h'] ?? 0) === 1) {
                $fx['decor']['w'] = 2; $fx['decor']['h'] = 2;
                q('UPDATE items SET effects = ?, description = ? WHERE id = ?', [json_encode($fx, JSON_UNESCAPED_UNICODE), str_replace('Clouds of pink petals.', 'Clouds of pink petals, 2 × 2.', (string)$it['description']), (int)$it['id']]);
            }
        });
        boot_step('xp_curve_2467', function () {   // v2.4.67: gentler climb, only where the row still holds the old default
            if (q_val("SELECT value FROM settings WHERE name = 'xp_steep_percent'") === '20') set_setting('xp_steep_percent', '15');
            if (q_val("SELECT value FROM settings WHERE name = 'xp_action_scale_percent'") === '5') set_setting('xp_action_scale_percent', '9');
        });
        boot_step('ensure_tools', function () {
            require_once __DIR__ . '/tools.php';
            require_once __DIR__ . '/gathering.php';
            ensure_tools();
        });
        boot_step('ensure_gatherables', function () {
            ensure_gatherables();   // new content that ships with a version (adds only what's missing)
        });
        boot_step('ensure_nutrients', function () {
            require_once __DIR__ . '/nutrients.php';
            ensure_nutrients();     // before crafting: some recipes make NPK items
        });
        boot_step('tea_crops_ensure', function () {
            require_once __DIR__ . '/catalog.php';
            tea_crops_ensure();     // ensures the tea crops: lemon balm, peppermint, lemon verbena, garden sage, tulsi, star anise (crop, seed, plant, shop stock, Almanac page); adds only what is missing
        });
        boot_step('rope_stock_ensure', function () {
            require_once __DIR__ . '/trail_sights_5.php';
            sights6a_rope_stock_ensure();   // sixth pass A: rope on the shelf of Twigg's (the smuggler's half-price rope needs a shop that sells it); adds only what is missing
        });
        boot_step('ensure_games', function () {
            require_once __DIR__ . '/games.php';
            ensure_games();
        });
        boot_step('ensure_friends', function () {
            require_once __DIR__ . '/friends.php';
            ensure_friends();
        });
        boot_step('ensure_community', function () {
            require_once __DIR__ . '/community.php';
            ensure_community();
        });
        boot_step('ensure_contests', function () {
            require_once __DIR__ . '/contests.php';
            ensure_contests();
        });
        boot_step('ensure_launch', function () {
            require_once __DIR__ . '/account.php';
            ensure_launch();
        });
        boot_step('ensure_events', function () {
            require_once __DIR__ . '/events.php';
            ensure_events();         // before crafting: the worm bin recipe gets its Almanac page there
        });
        boot_step('ensure_crafts', function () {
            require_once __DIR__ . '/crafting.php';
            ensure_crafts();
        });
        boot_step('ensure_helpers', function () {
            require_once __DIR__ . '/hired_help.php';
            ensure_helpers();
        });
        boot_step('ensure_jobs', function () {
            require_once __DIR__ . '/jobs.php';
            ensure_jobs();
        });
        boot_step('ensure_trade_content', function () {
            require_once __DIR__ . '/trade.php';
            ensure_trade_content();
        });
        boot_step('ensure_towns', function () {
            require_once __DIR__ . '/town.php';
            ensure_towns();          // town squares (v0.7.20)
        });
        boot_step('ensure_yards', function () {
            require_once __DIR__ . '/yard.php';
            ensure_yards();          // yards, decor, the Hedge & Hearth (v0.7.32), before NPC routines (it adds staff)
        });
        boot_step('pj_content', function () {
            require_once __DIR__ . '/pal_jobs.php'; pj_ensure_content();   // v2.3.0: Healing Potion + shelf (after the shops exist)
        });
        boot_step('upgrade_097_sinks', function () {
            if (version_compare((string)setting('db_version'), '0.9.7', '<')) upgrade_097_sinks();   // v0.9.7 part B: Curio Cabinet, Dye Pot, Almanac page (the feasts come with ensure_crafts)
        });
        boot_step('upgrade_098_pantry', function () {
            if (version_compare((string)setting('db_version'), '0.9.8', '<')) { require_once __DIR__ . '/pantry.php'; upgrade_098_pantry(); }   // v0.9.8 part A: the Pantry (preserve recipes and Almanac pages; tables and columns come from schema.php)
        });
        boot_step('pantry_reprice', function () {
            require_once __DIR__ . '/pantry.php'; pantry_reprice_run();   // after ensure_crafts: the preserves exist
        });
        boot_step('upgrade_099_flowers', function () {
            if (version_compare((string)setting('db_version'), '0.9.9', '<')) { require_once __DIR__ . '/flowers.php'; upgrade_099_flowers(); }   // v0.9.9 part A: florists (shops, staff, stock) and the flower Almanac pages; tables come from schema.php
        });
        // v1.0.0: each step has its own done-flag and try/catch (upgrade100.php): a failing step is logged and shown in Admin with a Retry button, the site keeps working
        upgrade_100_run_step('clock');    // v1.0.0 backbone: season calendar starts now, Almanac page
        upgrade_100_run_step('garden');   // v1.0.0 wave 2a: crop seasons, pests, companions, garden animals, Almanac pages
        boot_step('ensure_npc_lives', function () {
            require_once __DIR__ . '/npc_life.php';
            ensure_npc_lives();      // NPC routines and travellers (v0.7.21)
        });
        upgrade_100_run_step('market');   // v1.0.0 wave 2b: Almanac page, old favours carried over (tables come from schema.php)
        upgrade_100_run_step('social');   // v1.0.0 wave 3: Almanac pages, Opening Day dates, festival decor (tables come from schema.php)
        boot_step('ensure_town_social', function () {
            require_once __DIR__ . '/town_social.php';
            ensure_town_social();    // meeting other gnomes, favours (v0.7.22)
        });
        boot_step('ensure_roads', function () {
            require_once __DIR__ . '/roads.php';
            ensure_roads();          // roads between towns, side paths to hidden places (v0.7.24)
        });
        upgrade_100_run_step('stops');    // v1.0.0 wave 1: rest stop types, activities, villagers, passport sets (tables come from schema.php)
        require_once __DIR__ . '/upgrade110.php';
        upgrade_110_run();                // v1.1.0: cook_energy_percent 150 -> 115, egg dishes (each step runs once; upgrade110.php)
        require_once __DIR__ . '/upgrade120.php';
        upgrade_120_run();                // v1.2.0: more garden animals, player mentors (upgrade120.php)
        require_once __DIR__ . '/upgrade140.php';
        upgrade_140_run();                // v1.4.0: Butterfly Bush, Snail Jar, soil craft amounts (upgrade140.php)
        require_once __DIR__ . '/upgrade163.php';
        upgrade_163_run();                // v1.6.3: adopt-a-stop limit 3, worm colony 12 hours (upgrade163.php)
        require_once __DIR__ . '/upgrade170.php'; upgrade_170_run();   // v1.7.0: garden reactions become guestbook stamps
        require_once __DIR__ . '/upgrade193.php'; upgrade_193_run();   // v1.9.3: road life: weather problems, cond tags on problems, creatures, gatherables
        require_once __DIR__ . '/upgrade249.php'; upgrade_249_run();   // after 2.4.89: bed growth 20%, Guess the Weight jackpot cap and growth (only old defaults)
        boot_step('ensure_lair_bosses', function () {
            require_once __DIR__ . '/landmarks.php';
            ensure_lair_bosses();    // each lair's own legendary creature (v0.7.26)
        });
        boot_step('ensure_progression', function () {
            ensure_progression();    // everyone starts in the Maplewold; region levels (v0.7.43)
        });
        boot_step('ensure_journey', function () {
            require_once __DIR__ . '/journey.php';
            ensure_journey();        // Wren's Journey: a questline per region (v0.7.65)
        });
        boot_step('ensure_guide_price', function () {
            ensure_guide_price();    // gardening guides cost the guide_price setting (v0.7.65)
        });
        boot_step('ensure_calling_quests', function () {
            require_once __DIR__ . '/calling_quests.php';
            ensure_calling_quests(); // v0.9.4: calling chapters (Journeyman and Master), from includes/data/calling_quests.txt
        });
        boot_step('market176_almanac', function () {
            require_once __DIR__ . '/market100.php';
            market176_almanac();   // v1.7.6: Orders page wording (food quality off)
        });
        boot_step('creatures_2701', function () {
            require_once __DIR__ . '/catalog.php';
            require_once __DIR__ . '/adventure_data.php';
            $stats = ['items' => 0, 'pages' => 0];
            import_pf_creatures($stats);   // 2.7.01: the creature pass: variants and extra drops from includes/data/pf_creatures.txt (adds only what is missing)
        });
        boot_step('ensure_treks', function () {
            require_once __DIR__ . '/trek_data.php';
            trek_import();   // v1.8.0: trek items, creatures, story text slots and Almanac pages (adds only what is missing)
        });
        boot_step('trek_chapters', function () {
            require_once __DIR__ . '/trek_data.php';
            trek_ch_ensure();    // v1.9.1: per-chapter runs: the users columns, the new unique index on trek_runs
            trek_pet_migrate();  // v1.9.1: today's trek Petal count moves from the run state to the player
        });
        boot_step('trek_bodies_200', function () {
            if ((int)setting('trek_text_pass') < 2) {   // v2.0.8: numeric and never lowers the pass (the setting is cached for the request, so a !== test re-ran steps and left the flag one behind). v2.0.0: final Treks text (Chapter I and II), once; a row Joshua wrote keeps his words
                require_once __DIR__ . '/trek_data.php';
                if (trek_apply_final_texts() > 0) set_setting('trek_text_pass', '2');   // only once the final file is there: an empty file must not close the pass
            }
        });
        boot_step('trek_bodies_204', function () {
            if ((int)setting('trek_text_pass') < 3) {   // v2.0.4: reworked Treks text, once; a row Joshua wrote keeps his words
                require_once __DIR__ . '/trek_data.php';
                trek_import_texts();                    // the new slots first (they ship their briefs in trek_texts*.txt)
                if (trek_apply_text_204() > 0) set_setting('trek_text_pass', '3');
            }
        });
        boot_step('trek_bodies_207', function () {
            if ((int)setting('trek_text_pass') < 4) {   // v2.0.7: small Treks text fixes, once; a row Joshua wrote keeps his words
                require_once __DIR__ . '/trek_data.php';
                trek_import_texts();                    // the new slot first (it ships its brief in trek_texts_ch2.txt)
                if (trek_apply_text_207() > 0) set_setting('trek_text_pass', '4');
            }
        });
        boot_step('trek_bodies_2012', function () {
            if ((int)setting('trek_text_pass') < 5) {   // v2.0.12: Treks text fixes, once; a row Joshua wrote keeps his words
                require_once __DIR__ . '/trek_data.php';
                trek_import_texts();                    // the four new Zinnia/Bracken banter slots first
                if (trek_apply_text_2012() > 0) set_setting('trek_text_pass', '5');
            }
        });
        boot_step('trek_bodies_2015', function () {
            if ((int)setting('trek_text_pass') < 6) {   // v2.0.15: Tumble's lines match his easier way, once; a row Joshua wrote keeps his words
                require_once __DIR__ . '/trek_data.php';
                if (trek_apply_text_2015() > 0) set_setting('trek_text_pass', '6');
            }
        });
        boot_step('trek_bodies_2020', function () {
            if ((int)setting('trek_text_pass') < 7) {   // v2.0.20: sluice lines name the water level and the clay layer, once; a row Joshua wrote keeps his words
                require_once __DIR__ . '/trek_textpass.php';
                trek_apply_text_2020();                 // sets trek_text_pass = 7
            }
        });
        boot_step('trek_bodies_2021', function () {
            if ((int)setting('trek_text_pass') < 8) {   // v2.0.20: camp rests heal fully; the kit, old campsite and rest spot lines say rested and whole, once; a row Joshua wrote keeps his words
                require_once __DIR__ . '/trek_textpass.php';
                trek_apply_text_2021();                 // sets trek_text_pass = 8
            }
        });
        boot_step('trek_bodies_2022', function () {
            if ((int)setting('trek_text_pass') < 9) {   // v2.0.22: Chapter III-b; the Still Gate opens, so ch3a_end no longer says it stays shut, once; a row Joshua wrote keeps his words
                require_once __DIR__ . '/trek_textpass.php';
                trek_apply_text_2022();                 // sets trek_text_pass = 9
            }
        });
        boot_step('sight_item_effects_2719', function () {   // 2026-11-19: Trail Sight decor / buff items made before the effects column: fill a NULL effects once (an edited row stays)
            require_once __DIR__ . '/trail_sights.php';
            trail_sights_ensure_items();
            trail_sights_backfill_effects();
        });
        boot_step('trek_item_desc_2012', function () {   // v2.0.12: the Lanternroot Seed showed a TODO in the Satchel; only a row that still holds the old words is changed
            db_update('items', ['description' => 'A small seed with a faint glow inside, like a coal that forgot to go out.'], 'slug = ? AND description = ?', ['lanternroot-seed', 'A seed that glows faintly. TODO: the Lanternroot crop is not built yet.']);
        });
        boot_step('upgrade_094_callings', function () {
            if (version_compare((string)setting('db_version'), '0.9.4', '<')) upgrade_094_callings();   // v0.9.4: tiers II/III now need the chapter
        });
        boot_step('ensure_almanac_howto', function () {
            require_once __DIR__ . '/almanac_notes.php';
            ensure_almanac_howto(version_compare((string)setting('db_version'), '0.7.72', '<'));   // v0.7.72: new How-to-play pages; outdated ones rewritten once
        });
        boot_step('almanac_exploring_075', function () {
            if (version_compare((string)setting('db_version'), '0.7.75', '<') && isset(ALMANAC_HOWTO['Exploring & fighting'])) {   // v0.7.75: deep wilds and outgrown areas explained (v0.7.74 gentler exploring is in this text too)
                q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Exploring & fighting'", [ALMANAC_HOWTO['Exploring & fighting'][2]]);
            }
        });
        boot_step('almanac_exploring_081', function () {
            if (version_compare((string)setting('db_version'), '0.7.81', '<') && isset(ALMANAC_HOWTO['Exploring & fighting'])) {   // v0.7.81: axe and fishing rod lines (v0.7.77: ruins and repairs)
                q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Exploring & fighting'", [ALMANAC_HOWTO['Exploring & fighting'][2]]);
            }
        });
        boot_step('almanac_exploring_088', function () {
            if (version_compare((string)setting('db_version'), '0.7.88', '<') && isset(ALMANAC_HOWTO['Exploring & fighting'])) {   // v0.7.86 tool wear, v0.7.87 ruins are closed until repaired, v0.7.88 ruins are per gnome
                q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Exploring & fighting'", [ALMANAC_HOWTO['Exploring & fighting'][2]]);
            }
        });
        boot_step('almanac_perennials_086', function () {
            if (version_compare((string)setting('db_version'), '0.7.86', '<') && isset(ALMANAC_HOWTO['Perennials & lifespans'])) {   // v0.7.86: harvests cost energy by how rare the crop is
                q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Perennials & lifespans'", [ALMANAC_HOWTO['Perennials & lifespans'][2]]);
            }
        });
        boot_step('remove_old_pages', function () {
            foreach (['npc.php', 'mod.php'] as $gone) {   // v0.7.50: pages renamed in v0.7.44 (folk.php, modtools.php)
                if (is_file(APP_ROOT . '/' . $gone) && is_file(APP_ROOT . '/folk.php')) @unlink(APP_ROOT . '/' . $gone);
            }
        });
        boot_step('ensure_staple_stock', function () {
            if (setting('staple_stock_v') !== '1') { require_once __DIR__ . '/catalog.php'; ensure_staple_stock(); set_setting('staple_stock_v', '1'); }   // v2.0.99: staple seeds in regional markets (once, even on a site already on 2.0.99)
        });
        boot_step('trade_area_goods', function () {
            if (setting('trade_area_goods_v') !== '1') { require_once __DIR__ . '/catalog.php'; trade_area_goods_ensure(); set_setting('trade_area_goods_v', '1'); }   // 3.0.04: 5 goods per area that only its market sells (once; an admin's stock is kept)
        });
        boot_step('upgrade_2065_seed_shop_names', function () {
            if (version_compare((string)setting('db_version'), '2.0.65', '<')) { require_once __DIR__ . '/catalog.php'; upgrade_2065_seed_shop_names(); }   // v2.0.65: unique seed shop names
        });
        boot_step('upgrade_2067_drop_gather_games', function () {
            if (version_compare((string)setting('db_version'), '2.0.67', '<')) q('DELETE FROM settings WHERE name = ?', ['gather_games_on']);   // v2.0.67: the gathering mini-games are gone (Gather tab satchel instead)
        });
        boot_step('ensure_shop_food', function () {
            ensure_shop_food();      // shops sell "shop-bought" food worth less than home cooking (v0.7.27)
        });
        boot_step('strip_raw_food_energy', function () {
            if (version_compare((string)setting('db_version'), '0.7.86', '<')) {   // v0.7.86: only cooked food gives energy (raw crops, finds and bought copies lose it); repair pay
                require_once __DIR__ . '/catalog.php';
                strip_raw_food_energy();
                q('DELETE FROM settings WHERE name = ? AND value = ?', ['repair_stage_coins', '500']);   // the old default, unchanged by an admin: take the new one (300)
            }
        });
        boot_step('repair_coins_088', function () {
            if (version_compare((string)setting('db_version'), '0.7.88', '<')) {   // v0.7.88: stage pay is 200 (+10 a level); the old 300 default, unchanged by an admin, is taken
                q('DELETE FROM settings WHERE name = ? AND value = ?', ['repair_stage_coins', '300']);
            }
        });
        boot_step('region_medals_089', function () {
            if (version_compare((string)setting('db_version'), '0.7.89', '<')) {   // v0.7.89: region medals pay less (titles and loam stay); rows an admin changed are left alone
                foreach ([':bronze' => [500, 200], ':silver' => [1500, 500], ':gold' => [4000, 1500]] as $tier => [$old, $new]) {
                    q("UPDATE almanac_milestones SET reward_coins = ? WHERE kind = 'key' AND unlock_key LIKE ? AND reward_coins = ?", [$new, 'region:%' . $tier, $old]);
                }
            }
        });
        boot_step('xp_retune_091', function () {
            if (version_compare((string)setting('db_version'), '0.9.1', '<')) {   // v0.9.1: XP retune; old defaults left alone only if an admin changed them
                q('DELETE FROM settings WHERE name = ? AND value = ?', ['xp_steep_percent', '10']);
                q('DELETE FROM settings WHERE name = ? AND value = ?', ['repair_stage_xp', '120']);
                q('DELETE FROM settings WHERE name = ?', ['calling_change_cost']);   // gone: callings are locked now
                q("UPDATE users SET calling_free_change = 2 WHERE calling IS NOT NULL AND calling <> ''");   // gnomes who already had a calling keep one free change at any level
                setting('__reload__');
            }
        });
        boot_step('upgrade_shop_food_energy', function () {
            if (version_compare((string)setting('db_version'), '0.9.1.1', '<')) {   // v0.9.1a: shop-bought food gives 1-2 energy
                upgrade_shop_food_energy();
                foreach (q("SELECT id, label FROM town_actions WHERE slug LIKE '%-drink'")->fetchAll() as $ta) {   // "Order a acorn coffee" -> "Order an acorn coffee"
                    if (preg_match('/^Order a ([aeiou])/i', (string)$ta['label'])) q('UPDATE town_actions SET label = ? WHERE id = ?', [preg_replace('/^Order a /', 'Order an ', (string)$ta['label']), $ta['id']]);
                }
            }
        });
        boot_step('almanac_admire_090', function () {
            if (version_compare((string)setting('db_version'), '0.9.0', '<')) {   // v0.9.0: admiring is once per garden
                q("UPDATE encyclopedia_entries SET body = REPLACE(body, ?, ?) WHERE chapter = 'General'", ['and admire them once a day.', 'and admire each garden once.']);
            }
        });
        boot_step('almanac_games_089', function () {
            if (version_compare((string)setting('db_version'), '0.8.9', '<')) {   // v0.8.8: the Games page lists all seven games (only if it still has the old text)
                require_once __DIR__ . '/games.php';
                q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Games' AND body LIKE 'When the garden is growing on its own%' AND body NOT LIKE '%Mushroom%'", [GAMES_PAGE]);
            }
        });
        boot_step('almanac_till_087', function () {
            if (version_compare((string)setting('db_version'), '0.8.7', '<')) {   // v0.8.7: the till page mentions soil care stars
                q("UPDATE encyclopedia_entries SET body = REPLACE(body, ?, ?) WHERE chapter = 'General' AND title = 'Soil: till or no-till?'",
                    ['and you must till again after every harvest.', 'and you must till again after every harvest. Look after a tilled square and it earns soil care stars.']);
            }
        });
        boot_step('town_actions_090', function () {
            if (version_compare((string)setting('db_version'), '0.7.90', '<')) {   // v0.7.90: wishing wells, the koi and the pub quiz cost 1 energy
                q("UPDATE town_actions SET energy = 1 WHERE energy = 0 AND slug IN ('mm-wish', 'mm-quiz', 'dw-wish', 'br-feed')");
            }
        });
        boot_step('upgrade_094_cooking', function () {
            // ---- v0.9.4 cooking (chunks A, B, E): tiers, raw food energy, food scraps, compost heap outputs (see upgrade_094_cooking in catalog.php)
            if (version_compare((string)setting('db_version'), '0.9.4', '<')) {
                require_once __DIR__ . '/catalog.php';
                upgrade_094_cooking();
                upgrade_094_pots();   // v0.9.4 part 2: pots (cook_pots table is in schema.php), dead settings removed
            }
        });
        boot_step('upgrade_095_beds', function () {
            if (version_compare((string)setting('db_version'), '0.9.5', '<')) { require_once __DIR__ . '/garden_logic.php'; upgrade_095_beds(); }   // v0.9.5: Add 4 beds replaces expanding by row/column
        });
        boot_step('upgrade_095_yard', function () {
            if (version_compare((string)setting('db_version'), '0.9.5', '<')) upgrade_095_yard();   // v0.9.5: garden gate on sale, new Almanac lines on yard design
        });
        boot_step('upgrade_097_roads', function () {
            if ((string)setting('db_version') !== '' && version_compare((string)setting('db_version'), '0.9.7', '<')) upgrade_097_roads();   // v0.9.7 part A: easy roads switch, new creatures for regions 23-35 (roads.php is loaded above)
        });
        boot_step('stop_themes', function () {   // v2.0.77 themed upgrades, v2.0.78 regional activities: the 1.0.0 stops step only runs once, so new data is added here
            if (version_compare((string)setting('db_version'), '2.0.78', '<') && (string)setting('db_version') !== '' && setting('upg100_stops') === '1') {
                require_once __DIR__ . '/stops.php';
                stops_import_themes();
                stops_import_regional();
            }
        });
        boot_step('ensure_ruins', function () {
            require_once __DIR__ . '/rebuild.php';
            ensure_ruins();          // v0.7.87: about 1 in 3 havens, wonders and delves start in ruins (once)
        });
        boot_step('ensure_climates', function () {
            require_once __DIR__ . '/climate.php';
            ensure_climates();       // v0.8.9: region climates with real effects
        });
        boot_step('energy_regen_seconds', function () {
            if (($oldRegen = q_val("SELECT value FROM settings WHERE name = 'energy_regen_minutes'")) !== false && $oldRegen !== null) {
                // v0.9.0: "minutes per energy" became "N energy every so many seconds"; keep the old pace (nearest choice)
                $sec = max(30, (int)$oldRegen * 60);
                $opts = [30, 60, 90, 120, 150, 180, 300];
                usort($opts, fn($a, $b) => abs($a - $sec) <=> abs($b - $sec));
                // (v0.8.9: a site still on the old default of 2 before 0.8.9 goes to Joshua's 1 a minute, the new default)
                if ($oldRegen !== '2' || version_compare((string)setting('db_version'), '0.8.9', '>=')) set_setting('energy_regen_seconds', (string)$opts[0]);
                q("DELETE FROM settings WHERE name = 'energy_regen_minutes'");
                setting('__reload__');
            }
        });
        boot_step('ensure_grow_times', function () {
            ensure_grow_times();     // shorter grow times, by rarity (v0.7.27)
        });
        boot_step('site_name', function () {
            if (setting('site_name') === 'Sproutling Hollow') set_setting('site_name', 'Gnome Venture');   // v0.7.36: the game's new name
        });
        boot_step('amend_hours', function () {
            q('DELETE FROM settings WHERE name = ?', ['amend_hours']);  // v0.7.51: renamed to amend_minutes (now minutes, not hours)
        });
        boot_step('amend_minutes_054', function () {
            if (version_compare((string)setting('db_version'), '0.7.54', '<')) q('DELETE FROM settings WHERE name = ?', ['amend_minutes']);   // v0.7.54: new default (10)
        });
        boot_step('ensure_amend_minutes', function () {
            ensure_amend_minutes();  // v0.7.54: every amendment 3–15 minutes
        });
        boot_step('npc_met_069', function () {
            if (version_compare((string)setting('db_version'), '0.7.69', '<')) {   // v0.7.69: everyone you've chatted with or given a gift to counts as met
                q('INSERT INTO user_npc_met (user_id, npc_id, first_at) SELECT f.user_id, f.npc_id, ? FROM npc_friends f
                   WHERE NOT EXISTS (SELECT 1 FROM user_npc_met m WHERE m.user_id = f.user_id AND m.npc_id = f.npc_id)', [now()]);
            }
        });
        boot_step('sell_mult_064', function () {
            if (version_compare((string)setting('db_version'), '0.7.64', '<')) {   // v0.7.64 balance pass
                foreach (['sell_mult_uncommon' => '140', 'sell_mult_rare' => '220', 'sell_mult_legendary' => '450'] as $k => $old) {
                    q('DELETE FROM settings WHERE name = ? AND value = ?', [$k, $old]);   // unchanged by the admin: take the new default
                }
            }
        });
        boot_step('smooth_creatures', function () {
            require_once __DIR__ . '/adventure_data.php';
            smooth_creatures();
        });
        boot_step('perennial_age_061', function () {
            if (version_compare((string)setting('db_version'), '0.7.61', '<')) {   // v0.7.61: perennials age from now, not from when they were first planted
                q('UPDATE plot_tiles SET planted_at = ? WHERE plant_id IN (SELECT id FROM plants WHERE perennial = 1)', [now()]);
            }
        });
        boot_step('roads_almanac_057', function () {
            require_once __DIR__ . '/roads.php';
            q("UPDATE encyclopedia_entries SET body = ? WHERE title = 'Roads and the wilds'", [ROADS_ALMANAC]);   // v0.7.57: roads stay at the region's level
        });
        boot_step('catfish_open_210', function () {
            if (version_compare((string)setting('db_version'), '2.1.00', '<')) set_setting('catfish_open', '1');   // v2.1.00: Cat Fish opens for everyone once; a later admin Off is kept
            require_once __DIR__ . '/catfish.php';
            catfish_ensure();   // tables made at upgrade too (a fresh install makes them on first page view, now that the game is open)
        });
        boot_step('nav_dock_launch_280', function () {
            if (version_compare((string)setting('db_version'), '2.8.24', '<')) set_setting('nav_dock', '1');   // v2.8.23: the landscape dock launches for everyone once; an admin can set it back to 0 or admin later and it is kept
        });
        boot_step('open_tea_yard_2849', function () {
            if (version_compare((string)setting('db_version'), '2.8.49', '<')) { set_setting('tea_open', 'everyone'); set_setting('gnav_garden', '1'); }   // v2.8.49 (Josh): the tea kettle is open for everyone and the Garden Yard picture flag is on (it still needs gnav_on); an admin can set either back
        });
        boot_step('flags_on_2877', function () {
            if (version_compare((string)setting('db_version'), '2.8.77', '<')) { foreach (['sights_shared_on', 'gnav_on', 'gnav_tree', 'gnav_tiles', 'home_slim', 'gnav_craft'] as $f) set_setting($f, '1'); }   // v2.8.77 (Josh): Shared Sights, picture navigation (Here, Treehouse, tile walks, the Crafting workshop) and the slim Home launch for everyone once; an admin can set any back to 0 and it is kept
        });
        boot_step('hollow_jar_2850', function () {
            if (version_compare((string)setting('db_version'), '2.8.50', '<') && setting('goal_tier_coins') === '100,200,300,500') set_setting('goal_tier_coins', '150,300,450,700');   // v2.8.50 (Josh): the new default, only where nobody changed the old one
        });
        boot_step('petshops_220', function () {
            require_once __DIR__ . '/catfish.php';
            catfish_ensure();   // the catfish_items table (2.2.x room things)
            petshops_ensure();  // the 11 pet shops beside the regional markets (idempotent; the flag petshops220 is set once all 11 exist)
        });
        boot_step('haven_text_2571', function () {   // 2.5.71: haven text no longer promises specific goods; the seeder only inserts, so refresh the wording of the rows that already exist
            require_once __DIR__ . '/catalog.php';
            foreach (catalog_lines('landmarks.txt') as $row) {
                if (count($row) < 5 || $row[2] !== 'haven') continue;
                q('UPDATE landmarks SET description = ? WHERE kind = ? AND name = ? AND description <> ?', [$row[4], 'haven', $row[3], $row[4]]);
                q("UPDATE locations SET description = ? WHERE kind = 'haven' AND name = ? AND description <> ?", [$row[4], $row[3], $row[4]]);
            }
        });
        boot_step('living_stops_2572', function () {   // 2.5.72: the living-stops acts (thread, meter answers) join existing installs
            require_once __DIR__ . '/stops.php';
            stops_import_regional();
        });
        boot_step('news_kinds_2619', function () {   // v2.6.19: version posts are release notes, the rest stay news
            if (setting('news_kinds_done') !== '') return;
            require_once __DIR__ . '/update_news.php';
            foreach (UPDATE_NEWS as $post) q("UPDATE news SET kind = 'notes' WHERE title = ?", [$post[0]]);
            set_setting('news_kinds_done', '1');
        });
        boot_step('news_all_to_notes_2622', function () {   // v2.6.22: every post that exists at upgrade moves to Release notes, once
            if (setting('news_all_notes_done') !== '') return;
            q("UPDATE news SET kind = 'notes'");
            set_setting('news_all_notes_done', '1');
        });
        boot_step('den_owl_route_level_2675', function () {   // v2.6.75: the Den of the Great White Owl (Maplewold, tundra) sat on a hard-zone route of Lv 28-32 next to a Lv 3 village; it is now Lv 8-12 (a fresh world gets the same Lv 8-12 where the side routes are laid, `link_hidden_places()` in `includes/roads.php`). Only a side route still at the old 28-32 is changed
            $den = (int)q_val('SELECT id FROM locations WHERE name = ?', ['Den of the Great White Owl']);
            if ($den > 0) q("UPDATE routes SET level = 10, min_level = 8, max_level = 12 WHERE kind = 'side' AND (a_id = ? OR b_id = ?) AND min_level > 12", [$den, $den]);
        });
        boot_step('silverback_lair_level_1114', function () {   // 2026-11-14 (Josh): the Hollow of the Silverback Spider is at its zone's level, Lv 20 (route 18-22), not the hard-zone lair top 30 (a fresh world: link_hidden_places() in includes/roads.php). Only the old values are changed
            $loc = q_one('SELECT id, slug FROM locations WHERE name = ?', ['Hollow of the Silverback Spider']);
            if (!$loc) return;
            q('UPDATE routes SET level = 20, min_level = 18, max_level = 22 WHERE (a_id = ? OR b_id = ?) AND min_level > 22', [$loc['id'], $loc['id']]);
            $slug = 'boss-' . $loc['slug']; $lv = 20;
            if ((int)q_val('SELECT level FROM creatures WHERE slug = ?', [$slug]) === 30) {   // same build as ensure_lair_bosses() at Lv 20
                q('UPDATE creatures SET level = ?, hp = ?, attack = ?, defense = ?, dmg_bonus = ?, xp = ? WHERE slug = ?',
                  [$lv, (int)round((5 + $lv * 3) * 2.4), 3 + intdiv($lv, 3), 12 + intdiv($lv, 3), intdiv($lv, 4), (int)round($lv * 6 * 2.4), $slug]);
                q("UPDATE encyclopedia_entries SET body = REPLACE(body, '[b]Level:[/b] 30', '[b]Level:[/b] 20'), sort_order = 20 WHERE unlock_key = ?", ['creature:' . $slug]);
                q("UPDATE encyclopedia_entries SET body = REPLACE(body, 'Silverback Spider, level 30.', 'Silverback Spider, level 20.') WHERE unlock_key = ?", ['landmark:' . $loc['slug']]);
            }
        });
        boot_step('medium_lair_levels_1115', function () {   // 2026-11-15 (Josh): every lair at region level + 4 (LAIR_LEVEL_1115 in includes/roads.php; a fresh world: link_hidden_places()). Whatever level the lair has now (16 medium, 30 hard) becomes the new one, fought or charmed or not
            require_once __DIR__ . '/roads.php';
            foreach (LAIR_LEVEL_1115 as $name => $lv) {
                $loc = q_one('SELECT id, slug FROM locations WHERE name = ?', [$name]);
                if (!$loc) continue;
                $old = (int)q_val("SELECT MAX(level) FROM routes WHERE kind = 'side' AND (a_id = ? OR b_id = ?)", [$loc['id'], $loc['id']]);
                q('UPDATE routes SET level = ?, min_level = ?, max_level = ? WHERE (a_id = ? OR b_id = ?) AND level = ?', [$lv, $lv - 2, $lv + 2, $loc['id'], $loc['id'], $old]);
                $slug = 'boss-' . $loc['slug'];
                $c = q_one('SELECT name, level FROM creatures WHERE slug = ?', [$slug]);
                if (!$c || (int)$c['level'] === $lv) continue;
                $was = (int)$c['level'];   // same build as ensure_lair_bosses() at the new level
                q('UPDATE creatures SET level = ?, hp = ?, attack = ?, defense = ?, dmg_bonus = ?, xp = ? WHERE slug = ?',
                  [$lv, (int)round((5 + $lv * 3) * 2.4), 3 + intdiv($lv, 3), 12 + intdiv($lv, 3), intdiv($lv, 4), (int)round($lv * 6 * 2.4), $slug]);
                q("UPDATE encyclopedia_entries SET body = REPLACE(body, ?, ?), sort_order = ? WHERE unlock_key = ?", ['[b]Level:[/b] ' . $was, '[b]Level:[/b] ' . $lv, $lv, 'creature:' . $slug]);
                q('UPDATE encyclopedia_entries SET body = REPLACE(body, ?, ?) WHERE unlock_key = ?', [$c['name'] . ', level ' . $was . '.', $c['name'] . ', level ' . $lv . '.', 'landmark:' . $loc['slug']]);
            }
        });
        boot_step('creature_windows_2708', function () {   // 2.7.08: the 8 base creatures with no region window get a new level / an added land (CREATURE_WINDOWS_2708 in includes/adventure_data.php; a fresh world: includes/data/creatures.txt). Only a creature still at the old value is changed
            require_once __DIR__ . '/adventure_data.php';
            creature_windows_2708();
        });
        boot_step('creature_window_drops_1119', function () {   // 2026-11-19: the regional drop of arctic-fox, desert-tortoise, glacier-bear and lichen-reindeer was gated to regions outside their 2.7.08 window; its gate moves into the window (CREATURE_WINDOW_DROPS_1119 in includes/adventure_data.php; a fresh world: includes/data/pf_creatures.txt). Only a drop still at the old gate is changed
            require_once __DIR__ . '/adventure_data.php';
            creature_window_drops_1119();
        });
        boot_step('wearables_2700', function () {   // 2.7.00 wearables: the 33 wearable items, the Tailor's Thread, the Hat and the Pack on sale at Twigg's (includes/wearables.php)
            require_once __DIR__ . '/wearables.php';
            wear_ensure_items();
        });
        boot_step('wear_slots_2714', function () {   // 2.7.14: wearables are worn in 7 slots; every wearable piece switched on in a Puzzle box becomes worn (once: setting wear_slots_2714)
            require_once __DIR__ . '/wearables.php';
            wear_slots_migrate();
        });
        boot_step('road_kind_items_2700', function () {   // 2.7.00 road kinds: Flood Boots (on sale in the Home & curios shops) and the Toll Receipt (includes/road_kinds.php)
            require_once __DIR__ . '/road_kinds.php';
            rk_ensure_items();
        });
        boot_step('sleep_days_start_2609', function () {   // v2.6.09: sleep-days goes live; every gnome starts on today's game day, once
            if (setting('gclock_started') === '') {
                require_once __DIR__ . '/game_clock.php';
                gclock_start_all();
                set_setting('game_clock_on', '1');
                set_setting('gclock_started', gmdate('Y-m-d H:i:s'));
            }
        });
        boot_step('perk_old_retire_2989', function () {   // 2.9.89: the old 7-day perks are retired by default (perk_old_retired): settle every gnome who still has one, once (player_perks_retire_pay)
            require_once __DIR__ . '/player_perks.php';
            player_perks_retire_all();
        });
        boot_step('pfight_live_2757', function () {   // 2.7.57 (Josh): puzzle combat with the v1 rules goes live for everyone, once. Only on a world upgraded from before 2.7.57 (a fresh install has the defaults on);
            if (setting('pfight_live_2757') !== '') return;   // marker: a later admin Off is kept on every later upgrade
            if (version_compare((string)setting('db_version'), '2.7.57', '<')) {
                set_setting('pfight_open', '1');
                set_setting('pfight_v1', '1');
                setting('__reload__');
                require_once __DIR__ . '/pfdeck.php';
                pfd_content_once();   // the fight belts on Twigg's shelf and the Tool Repair Kit (+ recipe), made now instead of on the first fight
            }
            set_setting('pfight_live_2757', '1');
        });
        boot_step('item_review_names_2758', function () {   // 2.7.58 item review R1/R2: produce no longer shares a display name with its seed; the two lotus seeds are told apart (names only, slugs unchanged, once)
            if (setting('item_review_names_2758') !== '') return;
            foreach (['sunflower' => 'Sunflower Kernels', 'sesame' => 'Sesame Grains', 'cumin' => 'Cumin Spice'] as $slug => $name) q("UPDATE items SET name = ? WHERE slug = ? AND category = 'produce'", [$name, $slug]);
            q("UPDATE items SET name = ? WHERE slug = 'sacred-lotus-seed'", ['Sacred Lotus Tuber']);
            set_setting('item_review_names_2758', '1');
        });
        boot_step('item_review_data_2758', function () {   // 2.7.58 item review group A: weak dish buffs raised and the Dewdrop Kitchen soup at 1.0x base, on worlds that still have the old numbers (once; new recipes and keepsakes are added by ensure_crafts / trail_sight_b_ensure)
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_data();
        });
        boot_step('broken_untradable_2758', function () {   // 2.7.58 item review EC6: Broken tool copies cannot be traded or gifted (UPDATE is idempotent)
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_broken();
            upgrade_2758_kit_text();
        });
        boot_step('drop_twins_2758', function () {   // 2.7.58 item review uA-1 / uA-2: flower and crop drop twins merged into the cut flower / produce (drops and satchel stock moved, once)
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_drop_twins();
        });
        boot_step('stop_acts_2758', function () {   // 2.7.58 item review R4: three rest-stop crafts make their dedicated dish (a row still at the old spec, once)
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_stop_acts();
        });
        boot_step('tool_prices_2758', function () {   // 2.7.58 item review E2: Twigg's tier 2-4 tool prices cut (a row still at the old price, once)
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_tool_prices();
        });
        boot_step('merge_items_2758', function () {   // 2.7.58 item review group C, R8 + R15: six drop-only parts merged into the existing item (drops, satchel stacks), three rest-stop crafts re-pointed (once)
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_merge_items();
        });
        boot_step('kettle_keys_2758', function () {   // 2.7.58 item review group C, R14: three kettle journal keys no longer reuse a kitchen recipe slug (rows moved, once)
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_kettle_keys();
        });
        boot_step('stop_tune_2758', function () {   // 2.7.58 item review group C, R5 + R16: cheap rest-stop crafts take more of their main ingredient, three rope acts (a row still at the old spec, once)
            if (setting('stop_tune_2758') !== '') return;
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_stop_tune();
        });
        boot_step('plank_rope_2758', function () {   // 2.7.58 item review group C, R16: plank and rope recipes normalised (a row still at the old numbers, once)
            if (setting('plank_rope_2758') !== '') return;
            require_once __DIR__ . '/upgrade2758.php';
            upgrade_2758_plank_rope();
        });
        boot_step('almanac_mending_2758', function () {   // 2.7.58: the Exploring & fighting page tells how mending works (kits, augments; once)
            if (setting('almanac_mending_2758') !== '' || !isset(ALMANAC_HOWTO['Exploring & fighting'])) return;
            q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Exploring & fighting'", [ALMANAC_HOWTO['Exploring & fighting'][2]]);
            set_setting('almanac_mending_2758', '1');
        });
        boot_step('stop_tier_text_2860', function () {   // 2.8.60: no limits at rest stops, so the tier-4 hall no longer says "once a day" or "one more thing on every visit" (text only; REPLACE is idempotent)
            foreach (['stop_tiers', 'stop_tier_themes'] as $tbl) q("UPDATE $tbl SET gives = REPLACE(gives, ?, ?) WHERE gives LIKE ?", [' (+6 energy, once a day) and one more thing to do on every visit.', ' (+6 energy).', '%one more thing to do on every visit%']);
        });
        boot_step('post_update_news', function () {
            require_once __DIR__ . '/update_news.php';
            if ((string)setting('db_version') !== '') post_update_news((string)setting('db_version'));   // v0.7.55: news post for players
        });
        // v1.2.2: steps that failed are listed for the admin (Dashboard); the version still moves on so pages don't re-run the chain
        $bootFailed = array_values(array_unique($GLOBALS['gv_boot_failed'] ?? []));
        if ($bootFailed) set_setting('boot_failed_steps', APP_VERSION . ': ' . implode(', ', $bootFailed));
        elseif (setting('boot_failed_steps') !== '') q('DELETE FROM settings WHERE name = ?', ['boot_failed_steps']);
        if (empty($GLOBALS['gv_migrate_errors'])) {
            set_setting('db_version', APP_VERSION);
            if (setting('boot_retry_after') !== '') q('DELETE FROM settings WHERE name = ?', ['boot_retry_after']);
        } else {
            set_setting('boot_retry_after', (string)(time() + 60));   // a table/column that would not be made (see the error log) keeps the upgrade coming back until it is fixed, once a minute
        }
        setting('__reload__');
    } catch (Throwable $e) {
        try { if (db()->inTransaction()) db()->rollBack(); } catch (Throwable $e2) {}
        error_log('Auto-upgrade: ' . $e->getMessage());   // tried again in a minute; db_version only moves when everything else went through
        try { set_setting('boot_retry_after', (string)(time() + 60)); } catch (Throwable $e2) {}
        if (function_exists('game_error_log')) game_error_log('Auto-upgrade failed: ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
    }
}

if (setting('petshops220') !== '1') { require_once __DIR__ . '/catfish_pets.php'; petshops_boot(); }   // 2.2.x: the pet shops exist even where the version is not bumped yet (a dev copy, a fresh install)
if (setting('upg_pantry_reprice') !== '1') { require_once __DIR__ . '/pantry.php'; pantry_reprice_boot(); }   // preserves priced from a stale rarity cache get their right price once (pantry.php); a world on the same version still gets it
if (setting('upg_meal_tiers2') !== '1') { require_once __DIR__ . '/catalog.php'; meal_tiers_boot(); }   // 2.7.03: hearty snacks (smoked trout...) become Meals, once
if (setting('world_v2_open') === '1' && setting('world_v2_done') !== '1') { require_once __DIR__ . '/world_v2.php'; boot_step('world_v2', 'world_v2_boot'); }   // 2026-11-28: the world v2 changes, once, when the setting is switched on
if (setting('world_v2_open') === '1' && setting('creatures_v2_done') !== '1') { require_once __DIR__ . '/creatures_v2.php'; boot_step('creatures_v2', 'creatures_v2_boot'); }   // 2026-11-28: the Lv 38-55 creatures and the tier 4-5 lair guardians, once, when world v2 is switched on
if (rw_on() && setting('world5_done') !== '1') boot_step('world5', function () { rw_load_modules(); world5_prune(); rw_hook('roster', null); setting('__reload__'); });   // safety net: first_run.php has done both on a fresh save
if (rw_on()) boot_step('rw_boot', fn() => rw_hook('boot', null));   // small self-healing checks of the rework modules, on every page
if (setting('stop_art_states_open') === '1' && setting('stop_marks_open') === '1' && setting('stop_art_types_done') !== '1') { require_once __DIR__ . '/stop_art.php'; boot_step('stop_art_types', 'stop_art_types_sync'); }   // 2.8.101 stop art states: the catalogue type draws the picture (owner's decision 1), once, when both are on
if (setting('route_steps_authored_2989') !== '1') boot_step('route_steps_authored', function () { require_once __DIR__ . '/trail_art.php'; trail_steps_match_authored(); set_setting('route_steps_authored_2989', '1'); });   // 2.9.89 (g3#20): a route's steps match its authored stretches, once, on every site (fresh or upgraded, whatever the version)
if (setting('almanac3001fix') !== '1') boot_step('almanac_3001', function () { require_once __DIR__ . '/almanac_3001.php'; ensure_almanac_fixes_3001(); });   // Almanac review 2026-12-10: corrected and nicer page texts reach a world that already holds the old ones
if (setting('nap_cols_3001') !== '1') boot_step('nap_cols_3001', 'gclock_nap_columns');   // 3.0.01 shrinking naps: the two users columns of the nap count, also where the version is not bumped (game_clock.php)
if (setting('almanac_sleep_3001') !== '1') boot_step('almanac_sleep_3001', function () { require_once __DIR__ . '/almanac_pages.php'; ensure_almanac_sleep_3001(); });   // 3.0.01 sleep rules (shrinking naps, a short night gives less): the two rest pages of the Almanac say so in a world that already holds the old sentences
if (setting('lair_drops_3004') !== '1') boot_step('lair_drops_3004', function () { require_once __DIR__ . '/landmarks.php'; lair_drops_3004(); set_setting('lair_drops_3004', '1'); });   // 3.0.04 (Josh, 2026-12-16): six lair keepers drop what fits the animal (data/landmarks.txt 7th column), only where the copied table is untouched; Smokecap's keeper is the Smokecap Salamander (claude/proposal-lair-drops.md)
if (setting('dock_port_3003') !== '1') boot_step('dock_port_3003', function () { require_once __DIR__ . '/dock.php'; dock_port_column(); });   // 3.0.03 (Josh): users.dock_port, the player's switch for the portrait phone dock (Account); default 1 = on
if (setting('pfight_table_3008') !== '1') boot_step('pfight_table_3008', function () { set_setting('pfight_table', '1'); set_setting('pfight_table_3008', '1'); setting('__reload__'); });   // 3.0.08 (Josh, 2026-12-18): the puzzle table look is on for everyone, once (an admin can switch it back off after this)
if (rw_on() && setting('voice_saves_v') !== '2') boot_step('voice_saves', function () { require_once __DIR__ . '/voice_saves.php'; voice_saves_boot(); });   // 2026-12-30: the text in Josh's style reaches a save that holds the old words
if (setting('level_cap_v') !== (string)gnome_max_level()) boot_step('level_cap_3002', 'gnome_level_cap_boot');   // 3.0.02 (Josh): the top gnome level (setting max_level, 101): gnomes above it come down to it, XP to what it needs (gnome.php); runs again when max_level changes
if (setting('upg100_stops') === '1' && setting('stop_jobs_sig_v') !== '1') boot_step('stop_jobs_sig', function () { require_once __DIR__ . '/stops.php'; stops_import_regional(); set_setting('stop_jobs_sig_v', '1'); setting('__reload__'); });   // stop jobs: the signature and special acts (data/stop_acts_sig.txt) reach a world whose version is not bumped; an upgrade adds them in living_stops_2572
if (setting('upg100_stops') === '1' && setting('stop_jobs_serv_v') !== '1') boot_step('stop_jobs_serv', function () { require_once __DIR__ . '/stops.php'; stop_job_services_import(); set_setting('stop_jobs_serv_v', '1'); setting('__reload__'); });   // stop jobs: the two services added to data/stop_acts.txt (rope_yard, chowder_pot) reach a world that already holds its stop_acts rows, so every workshop and jetty has a service
if (setting('upg100_stops') === '1' && setting('stop_jobs_almanac_v') !== (setting('stop_jobs_on') === '1' && setting('stop_marks_open') === '1' ? '2' : '0')) boot_step('stop_jobs_almanac', function () { require_once __DIR__ . '/stops.php'; stops_almanac_jobs_sync(); });   // stop jobs: the 'Rest stops' Almanac page follows the switch (its old text with stop_jobs_on 0)
if (setting('upg100_stops') === '1' && setting('stop_contest_blurbs_v') !== '1') boot_step('stop_contest_blurbs', function () { require_once __DIR__ . '/stops.php'; stop_contest_blurbs_fix(); set_setting('stop_contest_blurbs_v', '1'); setting('__reload__'); });   // nine regional contests listed their moves the wrong way round: the corrected blurbs reach a world that already holds the old ones (only a row still at the old text)
market_boot();   // v1.0.0 wave 2b: the market Almanac page exists even where db_version was set by hand (a dev copy)

send_security_headers();
start_secure_session();

$CURRENT_USER = load_current_user();
if ($CURRENT_USER && gclock_crew_mornings($CURRENT_USER)) $CURRENT_USER = load_current_user();   // the garden crew works a 06:00 the gnome stayed up past (pal_crew.php pcrew_mornings)
if (!empty($CONFIG['lockdown'])) { require_once __DIR__ . '/lockdown.php'; lockdown_gate(); }   // private test site (config.php 'lockdown'): only its admin gets in, never on the command line (includes/lockdown.php)
require_once __DIR__ . '/action_log.php';
action_log_boot();   // 2.6.27: last 100 actions per player (admin-only view)

require_once __DIR__ . '/emoji_icons.php';
ico_start();   // v2.0.23: one output pass swaps emoji for our icons in every HTML page (JSON, downloads, redirects are skipped inside it)

if (setting('maintenance_mode') === '1' && !is_admin() && !defined('ALLOW_DURING_MAINTENANCE')) {
    http_response_code(503);
    page_header('Closed for tending');
    echo '<div class="box"><h2>Closed for tending</h2><p>' . e(setting('maintenance_message')) . '</p></div>';
    page_footer();
    exit;
}
