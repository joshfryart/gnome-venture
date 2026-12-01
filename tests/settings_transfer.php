<?php
// 2.9.89: settings export / import (includes/settings_transfer.php), PHP level on a walk.sh install.
//   php tests/settings_transfer.php GAME            the checks below (last line "ok" or "N FAILED")
//   php tests/settings_transfer.php GAME prep|get KEY   used by settings_transfer.js (prep: reset, then starting_coins = 777)
//   php tests/settings_transfer.php GAME reset      puts the settings the browser test touches back to their defaults (used by settings_transfer.js)
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/settings_transfer.php';
$fails = 0;
function ok(string $what, bool $cond, $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : '  (' . (is_string($extra) ? $extra : json_encode($extra)) . ')') . "\n"; if (!$cond) $fails++; }
$admin = q_one("SELECT * FROM users WHERE username = 'admin'");
$player = q_one("SELECT * FROM users WHERE username = 'sprout'");
$TOUCH = ['starting_coins', 'travel_cost', 'registration_open', 'season_mode', 'currency_name', 'sights_walk_cap', 'stop_core', 'site_name', 'mail_from', 'sso_secret', 'starting_plot_size', 'max_plot_size', 'site_tagline'];
$reset = function () use ($TOUCH): void { foreach ($TOUCH as $k) q('DELETE FROM settings WHERE name = ?', [$k]); setting('__reload__'); };
if (($argv[2] ?? '') === 'reset') { $reset(); echo "reset\n"; exit(0); }
if (($argv[2] ?? '') === 'prep') { $reset(); set_setting('starting_coins', '777'); echo "prep\n"; exit(0); }   // the browser test: one changed setting
if (($argv[2] ?? '') === 'get') { setting('__reload__'); echo setting((string)$argv[3]), "\n"; exit(0); }
$GLOBALS['CURRENT_USER'] = $admin;
$_SESSION = [];
$reset();
$schema = settings_schema();
$file = function (array $settings, array $hdr = []) { return json_encode($hdr + ['format' => 'gnome-venture-settings', 'format_version' => 1, 'app_version' => APP_VERSION, 'exported_at' => '2026-11-30T00:00:00Z', 'site_name' => 'Other site', 'settings' => $settings]); };
$st = function (array $p, string $k) { foreach ($p['rows'] as $r) if ($r[0] === $k) return $r[4]; return '(none)'; };

echo "== the exclude list\n";
foreach (['site_name', 'site_url', 'sso_secret', 'sso_targets', 'mail_from', 'mail_address', 'mail_mode', 'trusted_proxy', 'season_force', 'weather_force', 'season_epoch', 'google_site_verification'] as $k)
    ok("$k is excluded", settings_transfer_excluded($k, $schema[$k] ?? null) !== '');
foreach (['boot_x_done', 'gclock_started', 'api_key', 'smtp_host', 'webhook_url', 'db_version', 'foo_migrated', 'x_password', 'some_token', 'my_salt'] as $k)
    ok("pattern $k is excluded", settings_transfer_excluded($k) !== '');
foreach (['starting_coins', 'travel_cost', 'registration_open', 'season_mode', 'blocked_words', 'motd'] as $k) ok("$k may travel", settings_transfer_excluded($k, $schema[$k]) === '');
$secretTypes = array_keys(array_filter($schema, fn($d) => ($d['type'] ?? '') === 'secret'));
ok('every secret-type setting is excluded', $secretTypes && !array_filter($secretTypes, fn($k) => settings_transfer_excluded($k, $schema[$k]) === ''), $secretTypes);
$travel = array_filter(array_keys($schema), fn($k) => settings_transfer_excluded($k, $schema[$k]) === '');
ok('most settings may travel (' . count($travel) . ' of ' . count($schema) . ')', count($travel) > count($schema) * 0.9);

echo "== export\n";
set_setting('starting_coins', '777'); set_setting('currency_name', 'Acorns'); set_setting('site_name', 'Secret Garden Site');
set_setting('mail_from', 'boss@example.test'); set_setting('sso_secret', str_repeat('s', 40)); set_setting('travel_cost', '150');   // 150 = the default
setting('__reload__');
$ex = settings_export_array(true);
$s = (array)$ex['settings'];
ok('header: format, version 1, app version, date, site name', $ex['format'] === 'gnome-venture-settings' && $ex['format_version'] === 1 && $ex['app_version'] === APP_VERSION && preg_match('/^\d{4}-\d\d-\d\dT/', $ex['exported_at']) && $ex['site_name'] === 'Secret Garden Site', $ex);
ok('only changed: the changed settings are in it', ($s['starting_coins'] ?? '') === '777' && ($s['currency_name'] ?? '') === 'Acorns', $s);
ok('only changed: a setting stored at its default is not', !isset($s['travel_cost']) && !isset($s['registration_open']));
$all = (array)settings_export_array(false)['settings'];
ok('all: every travelling setting is in it, with its value', count($all) === count($travel) && $all['travel_cost'] === '150' && $all['starting_coins'] === '777');
$bad = array_filter(array_keys($all), fn($k) => settings_transfer_excluded($k, $schema[$k] ?? null) !== '' || !isset($schema[$k]));
ok('all: no excluded or unknown key', !$bad, $bad);
$json = settings_export_json(false);
$dj = json_decode($json, true);
ok('the JSON has none of the secret keys or values', !array_intersect(array_keys($dj['settings']), ['site_name', 'sso_secret', 'mail_from', 'sso_targets', 'site_url', 'mail_address', 'season_force']) && !str_contains($json, 'boss@example.test') && !str_contains($json, str_repeat('s', 40)));
ok('the JSON parses back', is_array(json_decode($json, true)));
ok('file name gv-settings-<site>-<date>.json', settings_export_filename() === 'gv-settings-secret-garden-site-' . gmdate('Y-m-d') . '.json', settings_export_filename());

echo "== import preview\n";
$cur = setting('stop_core');
$p = settings_import_preview($file([
    'starting_coins' => '900',          // valid change
    'currency_name' => 'Acorns',        // same
    'no_such_setting' => '1',           // unknown
    'site_name' => 'Hijacked',          // excluded
    'sso_secret' => str_repeat('x', 40),// excluded (secret)
    'mail_from' => 'evil@example.test', // excluded
    'travel_cost' => 'lots',            // bad type
    'stop_core' => '99',                // out of range (max 8)
    'season_mode' => 'moon',            // select: not an option
    'registration_open' => false,       // bool given as JSON false: valid, 0
    'sights_walk_cap' => 10,            // int given as a JSON number: valid
    'max_plot_size' => ['x'],           // not a scalar
]));
ok('preview ok', $p['ok'], $p['error']);
$want = ['starting_coins' => 'change', 'currency_name' => 'same', 'no_such_setting' => 'unknown', 'site_name' => 'excluded', 'sso_secret' => 'excluded', 'mail_from' => 'excluded',
    'travel_cost' => 'invalid', 'stop_core' => 'invalid', 'season_mode' => 'invalid', 'registration_open' => 'change', 'sights_walk_cap' => 'change', 'max_plot_size' => 'invalid'];
foreach ($want as $k => $w) ok("status $k = $w", $st($p, $k) === $w, $st($p, $k));
ok('changes = only the valid ones', $p['changes'] === ['registration_open' => '0', 'sights_walk_cap' => '10', 'starting_coins' => '900'] || ($p['changes'] == ['starting_coins' => '900', 'registration_open' => '0', 'sights_walk_cap' => '10']), $p['changes']);
ok('no warning for the same version', !$p['warnings'], $p['warnings']);
ok('preview wrote nothing', setting('starting_coins') === '777' && setting('site_name') === 'Secret Garden Site' && setting('stop_core') === $cur);
$excRow = array_values(array_filter($p['rows'], fn($r) => $r[0] === 'sso_secret'))[0];
ok('an excluded row does not show the file value', $excRow[3] === '' && $excRow[2] === '');
$pn = settings_import_preview($file(['starting_coins' => '901', 'brand_new_9' => '1'], ['app_version' => '9.9.9']));
ok('newer version: a warning, unknown keys skipped, known ones still offered', $pn['ok'] && count($pn['warnings']) === 1 && str_contains($pn['warnings'][0], 'newer') && $st($pn, 'brand_new_9') === 'unknown' && $pn['changes'] === ['starting_coins' => '901'], $pn);
$px = settings_import_preview($file(['starting_plot_size' => '25', 'max_plot_size' => '10']));
ok('cross check: start plot bigger than the biggest plot is invalid', $px['ok'] && !isset($px['changes']['starting_plot_size']) && $st($px, 'starting_plot_size') === 'invalid', $px['rows']);
foreach (['not json' => '{"format": ', 'empty' => '', 'other json' => '{"a":1}', 'list' => '[1,2]', 'no version' => json_encode(['format' => 'gnome-venture-settings', 'settings' => []]),
          'newer format' => $file([], ['format_version' => 2]), 'settings not an object' => $file([]) === '' ? '' : json_encode(['format' => 'gnome-venture-settings', 'format_version' => 1, 'settings' => 'x']),
          'too deep' => $file(['a' => [[[[[[[[1]]]]]]]]])] as $what => $j) {
    $r = settings_import_preview($j);
    ok("refused: $what", !$r['ok'] && $r['error'] !== '' && !$r['changes'], $r['error']);
}
$big = $file(['motd' => str_repeat('a', 270000)]);
$r = settings_import_preview($big);
ok('refused: over 256 KB', !$r['ok'] && str_contains($r['error'], '256 KB'), $r['error']);

echo "== apply and undo\n";
q('DELETE FROM admin_log');
$p['changes']['site_name'] = 'Hijacked';            // a tampered preview: excluded keys are dropped again at apply time
$p['changes']['stop_core'] = '99';                  // and invalid values
$p['changes']['nope_key'] = '1';
[$n, $undo] = settings_import_apply($p, 'test.json');
ok('apply wrote 3', $n === 3, $n);
ok('the valid ones changed', setting('starting_coins') === '900' && setting('registration_open') === '0' && setting('sights_walk_cap') === '10');
ok('excluded / invalid / unknown untouched', setting('site_name') === 'Secret Garden Site' && setting('stop_core') === $cur && !q_val("SELECT COUNT(*) FROM settings WHERE name = 'nope_key'") && setting('travel_cost') === '150' && setting('season_mode') === $schema['season_mode']['default']);
ok('undo map: old stored value, or null when there was no row', $undo === ['starting_coins' => '777', 'registration_open' => null, 'sights_walk_cap' => null] || $undo == ['registration_open' => null, 'sights_walk_cap' => null, 'starting_coins' => '777'], $undo);
$lg = q_one("SELECT * FROM admin_log WHERE action = 'settings_import'");
ok('one admin log line, with the file name and the changes', $lg && (int)q_val("SELECT COUNT(*) FROM admin_log WHERE action = 'settings_import'") === 1 && $lg['target'] === 'test.json' && str_contains($lg['details'], 'starting_coins') && (int)$lg['user_id'] === (int)$admin['id']);
ok('undo kept in the session', isset($_SESSION['settings_import_undo']['prev']['starting_coins']));
[$n0] = settings_import_apply(['changes' => ['starting_coins' => '900']], 'again.json');
ok('applying values already there writes nothing and keeps the undo', $n0 === 0 && array_key_exists('registration_open', $_SESSION['settings_import_undo']['prev'] ?? []));
set_setting('sights_walk_cap', '12'); setting('__reload__');   // the admin changes one again after the import
[$done, $kept] = settings_import_undo();
ok('undo restored 2, left the one changed since alone', $done === 2 && $kept === 1, [$done, $kept]);
ok('undo: values back (a key with no row before has no row again)', setting('starting_coins') === '777' && setting('registration_open') === $schema['registration_open']['default'] && !q_val("SELECT COUNT(*) FROM settings WHERE name = 'registration_open'") && setting('sights_walk_cap') === '12');
ok('undo logged and gone from the session', (int)q_val("SELECT COUNT(*) FROM admin_log WHERE action = 'settings_import_undo'") === 1 && !isset($_SESSION['settings_import_undo']));
ok('a second undo does nothing', settings_import_undo() === [0, 0]);

echo "== the validator is the form's\n";
ok('int range', settings_validate_value($schema['stop_core'], '9')[0] === false && settings_validate_value($schema['stop_core'], ' 4 ')[1] === '4');
ok('select options', settings_validate_value($schema['season_mode'], 'real')[0] && !settings_validate_value($schema['season_mode'], 'x')[0]);
ok('bool 0/1 only', settings_validate_value($schema['registration_open'], '1')[0] && !settings_validate_value($schema['registration_open'], 'yes')[0]);
ok('text length', !settings_validate_value($schema['motd'], str_repeat('a', 5001))[0]);
foreach (['act_fx_on', 'repair_items_on', 'area_rebuild_on', 'repair_leads_on'] as $k)   // 2.9.90 rebuild the area: four switches and repair_free_gates travel
    ok("2.9.90 $k: a 0 / 1 switch, default 1, travels", isset($schema[$k]) && $schema[$k]['default'] === '1' && settings_transfer_excluded($k, $schema[$k]) === '' && settings_validate_value($schema[$k], '0')[0] && !settings_validate_value($schema[$k], '2')[0]);
ok('2.9.90 repair_free_gates: int 0-20, default 4, travels', isset($schema['repair_free_gates']) && $schema['repair_free_gates']['default'] === '4' && settings_transfer_excluded('repair_free_gates', $schema['repair_free_gates']) === ''
    && settings_validate_value($schema['repair_free_gates'], '20')[0] && !settings_validate_value($schema['repair_free_gates'], '21')[0] && !settings_validate_value($schema['repair_free_gates'], '1.5')[0]);
$pr = settings_import_preview($file(['repair_free_gates' => '6', 'act_fx_on' => '0']));
ok('2.9.90 an import file can carry them', $pr['ok'] && ($pr['changes']['repair_free_gates'] ?? '') === '6' && ($pr['changes']['act_fx_on'] ?? '') === '0', $pr['changes'] ?? $pr);

echo "== only admins\n";
foreach (['player' => $player, 'nobody' => null] as $who => $u) {
    $GLOBALS['CURRENT_USER'] = $u;
    foreach (['settings_export_array' => fn() => settings_export_array(), 'settings_export_json' => fn() => settings_export_json(), 'settings_import_preview' => fn() => settings_import_preview($file(['starting_coins' => '5'])),
              'settings_import_apply' => fn() => settings_import_apply(['changes' => ['starting_coins' => '5']]), 'settings_import_undo' => fn() => settings_import_undo()] as $fn => $call) {
        $threw = false; try { $call(); } catch (RuntimeException $e) { $threw = $e->getMessage() === 'Admins only.'; }
        ok("$who cannot call $fn", $threw);
    }
}
ok('nothing changed by them', setting('starting_coins') === '777');
$GLOBALS['CURRENT_USER'] = $admin;
$reset();
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
