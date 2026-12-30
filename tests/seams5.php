<?php
// What mending promises, asked at the place where the player would use it: php tests/seams5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
mend_load();
foreach (['roads', 'world', 'market100', 'town', 'destination', 'here_view', 'stop_jobs2', 'folk5_view', 'morning', 'closed_roads'] as $f) require_once APP_ROOT . "/includes/$f.php";
$loc = fn(string $slug): array => q_one('SELECT * FROM locations WHERE slug = ?', [$slug]);
$stand = function (array $l) use ($uid): array { q('UPDATE users SET location = ?, location_id = ?, energy = 31 WHERE id = ?', [$l['region'], $l['id'], $uid]); return rw_app_user($uid); };
$pop = $loc('v-na-1-1'); $aco = $loc('v-na-2-1'); $hon = $loc('v-na-1-2');
$steps = function (array $l, int $n) use ($uid): void {   // finish the first $n steps of one place
    $p = mend_place($l);
    while (count(mend_done($uid, $l, $p)) < $n) mend_after($uid, $l, $p, db_tx(fn(): array => mend_finish(rw_app_user($uid), $l, $p, mend_open_keys(mend_done($uid, $l, $p), $p)[0], mend_result())));
};

require_once APP_ROOT . '/includes/repair_leads.php';
echo "== a chapter's lead has a first word\n";
[$b, $t] = lead_beat($uid, (int)$pop['region_id'], 'maplewold-1-first-lamp');
ok('the lead of the first chapter says the opening line', $b === 1 && $t !== '', "$b $t");

echo "== the way on\n";
ok('Acornby is not on the map at the start', !place_known($uid, $aco));
$steps($pop, 1); closed_roads_flush();
$plan = dest_plan($stand($pop), (int)$aco['id']);
ok('Poppyburrow cleared: there is a way to Acornby', $plan && $plan['stops'] && $plan['closed_at'] === null, json_encode($plan['closed_at'] ?? 'no plan'));

echo "== behind the picture\n";
$fronts = function (array $l) use ($stand): string { $u = $stand($l); return json_encode(here_do_fronts($u, $l, 'here.php', 9), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); };
ok('no shelf in Poppyburrow before its Build', !str_contains($fronts($pop), 'The Poppyburrow Shelf'));
$steps($pop, 2);
ok('...and the shelf after it', str_contains($fronts($pop), 'The Poppyburrow Shelf'), $fronts($pop));
ok('no cart in Honeybrook before its Build', !str_contains($fronts($hon), 'Climb on') && place_travel_list($stand($hon)) === []);
$steps($hon, 2);
ok('...and the inn’s cart after it', str_contains($fronts($hon), 'Climb on'), $fronts($hon));
$inn = stop_job2_inn_state($stand($hon), $hon);
ok('...with a bed', $inn !== null);
ok('...and a hearth', inn_hearth($uid));
$c0 = (int)rw_app_user($uid)['coins'];
[$ok, $msg] = place_travel_to($stand($hon), (int)$loc('market-na')['id']);
ok('...it takes the gnome to the Market for nothing', $ok && (int)rw_app_user($uid)['location_id'] === (int)$loc('market-na')['id'] && (int)rw_app_user($uid)['coins'] === $c0, $msg);
$gone = [];
for ($d = 0; $d < 30; $d++) { q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); rw_app_user($uid); if (!staff_on_duty((int)q_val('SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id WHERE l.slug = ? AND s.open = 1', ['v-na-1-1']))) $gone[] = $d; }
ok('its counter is minded every day of a month', !$gone, json_encode($gone));

echo "== what a region opens\n";
$na = $loc('market-na'); $rid = (int)$na['region_id']; $pct = fn(): int => mend_region_pct($uid, 'NA');
ok('at ' . $pct() . '%: no back room, no market day in the town', $pct() < 50 && !town_backroom_open($uid, $rid) && !market_day_in((string)$na['region']));
mend_debug_set($uid, 'NA', 13);
ok('at ' . $pct() . '%: the back room is open', $pct() >= 50 && $pct() < 75 && town_backroom_open($uid, $rid));
mend_debug_set($uid, 'NA', 26, true);
$days = 0;
for ($d = 0; $d < 7; $d++) { q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); rw_app_user($uid); $days += (int)market_day_in((string)$na['region']); }
ok('at ' . $pct() . '%: one market day in seven', $pct() >= 75 && $days === 1, "$days");
ok('Mossbottom asks no such thing', town_backroom_open($uid, 0));

echo "== orders\n";
$no = [];
foreach (R5 as $code) foreach (orders_board((string)$loc('market-' . strtolower($code))['region']) as $o) if (!goods_open($uid, (int)$o['o']['item_id'])) $no[] = $o['o']['item_id'];
ok('nobody orders what cannot be had', !$no, json_encode($no));

echo "== the last supper\n";
ok('chairs are empty before it', long_table_count($uid) < 35);
require_once APP_ROOT . '/includes/journey_story.php'; journey_chapters();
$c = (int)q_val("SELECT id FROM quest_chapters WHERE slug = 'the-long-table'");
q('DELETE FROM user_quests WHERE user_id = ? AND chapter_id = ?', [$uid, $c]); db_insert('user_quests', ['user_id' => $uid, 'chapter_id' => $c, 'done_at' => now()]);
ok('nobody is missing after it', $c > 0 && long_table($uid) == long_table($uid, true));
rw_app_end();
