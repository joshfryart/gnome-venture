<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/admin_helpers.php';   // v1.6.3
require_once dirname(__DIR__) . '/includes/settings_transfer.php';   // 2.9.89: export / import, and the value checks the form shares with it
$me = require_admin();
$schema = settings_schema();
$errors = [];

/** v2.0.4: rarely-touched tuning (shipped list; prefixes end in _ or are whole keys). Hidden unless "Show advanced" is on or a search finds them. Nothing is deleted or changed. */
function settings_is_adv(string $k): bool
{
    static $exact = ['season_epoch', 'season_force', 'weather_force', 'weather_regions', 'luck_percent_per_2', 'upgrade_cost_percent', 'explore_step_levels', 'explore_warn_from', 'explore_wild_from', 'explore_deep_from',
        'road_fixed_below', 'walk_rest_heal_percent', 'curio_price_pct', 'arrange_value_pct', 'dried_price_pct', 'shop_food_energy_pct', 'price_noise', 'price_season_swing', 'price_buy_season',
        'xp_steep_percent', 'xp_action_scale_percent', 'native_bonus_percent', 'care_growth_percent', 'pest_slow_pct', 'pest_max_pct', 'pest_butterfly_pct', 'pest_charm_pct', 'pest_counter_cut_pct', 'trek_xp_daily', 'trek_base_level'];
    static $prefix = ['weather_weights_', 'price_vol_', 'price_wanted_', 'price_market_', 'low_road_', 'road_roll_', 'outlevel_', 'creature_', 'trek_event_', 'trek_oldcamp_', 'trek_cold_', 'trek_ms_', 'trek_ambush_', 'trek_enc_', 'trek_sneak_',
        'trek_ko_', 'storm_', 'frost_', 'heat_', 'wind_', 'stack_kitchen_', 'unstudied_', 'companion_', 'critter_', 'hybrid_', 'biddy_', 'clementine_', 'butterfly_', 'snail_', 'pmentor_', 'yard_barrel', 'yard_shade', 'yard_hive', 'yard_birds', 'yard_path_'];
    if (in_array($k, $exact, true)) return true;
    foreach ($prefix as $p) if (str_starts_with($k, $p)) return true;
    return false;
}
// v2.0.4: search (?q= on label or key) and "Show advanced" (?adv=1). A search also finds advanced settings.
$sq = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
$showAdv = ($_POST['adv'] ?? $_GET['adv'] ?? '') === '1';
$isVisible = function (string $k, array $def) use ($sq, $showAdv): bool {
    if ($sq !== '') return mb_stripos((string)$def['label'] . ' ' . $k, $sq) !== false;
    return $showAdv || !settings_is_adv($k);
};

// 2.9.89: Export / import settings between sites (includes/settings_transfer.php). Every action is a POST with the CSRF token;
// the preview lives in the session (the apply form only names it), so nothing a file or a form says is trusted at apply time.
if (is_post() && isset($_POST['xfer']) && !isset($_POST['s'])) {   // a body with s[...] is the settings form itself (a scraped whole-page body carries both)
    csrf_check();
    $act = (string)$_POST['xfer'];
    if ($act === 'export') {
        $only = !empty($_POST['only_changed']);
        $json = settings_export_json($only);
        admin_log('settings_export', $only ? 'changed' : 'all', '');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . settings_export_filename() . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo $json;
        exit;
    }
    if ($act === 'preview') {
        $f = $_FILES['gvfile'] ?? null; $err = ''; $p = null;
        $fe = is_array($f) ? (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($fe === UPLOAD_ERR_NO_FILE) $err = 'Pick a settings file first.';
        elseif ($fe === UPLOAD_ERR_INI_SIZE || $fe === UPLOAD_ERR_FORM_SIZE || (int)($f['size'] ?? 0) > SETTINGS_TRANSFER_MAX_BYTES) $err = 'That file is too big (the limit is 256 KB).';
        elseif ($fe !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) $err = 'The upload did not arrive. Try again.';
        else {
            $type = strtolower((string)($f['type'] ?? ''));   // loose: browsers send application/json, text/plain or nothing for .json
            $isJsonName = (bool)preg_match('/\.json$/i', (string)($f['name'] ?? ''));
            if (!$isJsonName && $type !== '' && !preg_match('~json|text/plain|octet-stream~', $type)) $err = 'That is not a JSON file.';
            else {
                $raw = (string)file_get_contents((string)$f['tmp_name'], false, null, 0, SETTINGS_TRANSFER_MAX_BYTES + 1);
                $p = settings_import_preview($raw);
                if (!$p['ok']) $err = $p['error'];
            }
        }
        if ($err !== '') { unset($_SESSION['settings_import_preview']); flash($err, 'err'); redirect('admin/settings.php?xfer=1#xfer'); }
        $name = mb_substr((string)preg_replace('/[^A-Za-z0-9._ -]+/', '', basename((string)$f['name'])), 0, 80);
        $_SESSION['settings_import_preview'] = ['token' => bin2hex(random_bytes(8)), 'name' => $name, 'preview' => $p, 'at' => time()];
        redirect('admin/settings.php?xfer=preview#xfer');
    }
    if ($act === 'apply') {
        $pv = $_SESSION['settings_import_preview'] ?? null;
        if (!is_array($pv) || !hash_equals((string)($pv['token'] ?? ''), (string)($_POST['pv'] ?? ''))) { flash('That preview is gone (applied, cancelled or replaced). Upload the file again.', 'err'); redirect('admin/settings.php?xfer=1#xfer'); }
        unset($_SESSION['settings_import_preview']);
        [$n] = settings_import_apply($pv['preview'], (string)$pv['name']);
        flash($n ? 'Imported ' . $n . ' setting' . ($n === 1 ? '' : 's') . ' from ' . ($pv['name'] ?: 'the file') . '.' : 'Nothing to import: every setting already had that value.');
        redirect('admin/settings.php?xfer=1#xfer');
    }
    if ($act === 'undo') {
        [$n, $kept] = settings_import_undo();
        flash($n || $kept ? 'Undone: ' . $n . ' setting' . ($n === 1 ? '' : 's') . ' put back' . ($kept ? ', ' . $kept . ' left as they are (changed again since the import)' : '') . '.' : 'There is no import to undo.', $n || $kept ? 'ok' : 'err');
        redirect('admin/settings.php?xfer=1#xfer');
    }
    if ($act === 'cancel') { unset($_SESSION['settings_import_preview']); flash('Import cancelled; nothing was changed.'); redirect('admin/settings.php?xfer=1#xfer'); }
    http_response_code(400);
    exit('Unknown action.');
}

if (is_post()) {
    csrf_check();
    $new = [];
    foreach ($schema as $k => $def) {
        if (!$isVisible($k, $def)) continue;   // v2.0.4: a setting that was not on the page keeps its value (an unticked box would otherwise read as off)
        $raw = $_POST['s'][$k] ?? '';
        $raw = is_string($raw) ? trim($raw) : '';
        if ($def['type'] === 'bool') {
            $new[$k] = isset($_POST['s'][$k]) ? '1' : '0';
            continue;
        }
        if ($def['type'] === 'secret') {   // test site SSO: never drawn on the page; blank keeps the saved value, the Clear box empties it
            if (!empty($_POST['s_clear'][$k])) { $new[$k] = ''; continue; }
            if ($raw === '') continue;
        }
        [$ok, $val, $err] = settings_validate_value($def, $raw);   // 2.9.89: shared with the settings import (includes/settings_transfer.php)
        if (!$ok) { $errors[] = $err; continue; }
        $new[$k] = $val;
    }
    if (!$errors && (int)($new['starting_plot_size'] ?? setting('starting_plot_size')) > (int)($new['max_plot_size'] ?? setting('max_plot_size'))) {
        $errors[] = 'Starting plot size can’t be bigger than the max plot size.';
    }
    if (!$errors) {
        $changes = [];
        foreach ($new as $k => $v) {
            if (setting($k) !== $v) {
                $changes[$k] = ($schema[$k]['type'] ?? '') === 'secret' ? [setting($k) === '' ? '(blank)' : '(set)', $v === '' ? '(blank)' : '(changed)'] : [setting($k), $v];   // a secret never goes into the admin log
                set_setting($k, $v);
            }
        }
        if ($changes) admin_log('settings', '', json_encode($changes, JSON_UNESCAPED_UNICODE));
        settings_after_change($changes);   // guide prices, Pomeroy, the seed ladder gates (2.9.89: shared with the settings import)
        flash('Settings saved.');
        redirect('admin/settings.php' . ($sq !== '' || $showAdv ? '?' . http_build_query(array_filter(['q' => $sq, 'adv' => $showAdv ? '1' : ''])) : ''));
    }
}

page_header('Game settings', true);
?>
<?php admin_crumbs('settings.php');   // v1.6.3 ?>
<h1>Game settings</h1>
<?php foreach ($errors as $err): ?><div class="flash err"><?= e($err) ?></div><?php endforeach; ?>
<?php
// Sections, picked from each setting's name, so a long page is easy to jump around (v0.7.17)
$sectionOf = function (string $k): string {
    foreach (['site_' => 'Site', 'motd' => 'Site', 'registration' => 'Site', 'maintenance' => 'Site', 'sso_' => 'Site', 'mail_' => 'Site', 'trusted_' => 'Site', 'blocked_' => 'Site',
              'job_' => 'Job Board', 'player_job' => 'Job Board', 'player_tend' => 'Job Board',
              'worm_' => 'Games & contests', 'memory_' => 'Games & contests', 'race_' => 'Games & contests', 'spit_' => 'Games & contests', 'marrow_' => 'Games & contests', 'carving' => 'Games & contests', 'gotm_' => 'Games & contests', 'yard_' => 'Yard & designer',
              'community_' => 'Community garden', 'trade' => 'Trading', 'gifts' => 'Trading', 'stall_' => 'Trading', 'sapling' => 'Trading',
              'helper_' => 'Hired help', 'notill_' => 'Soil & no-till', 'amend_' => 'Soil & no-till', 'broadfork' => 'Soil & no-till',
              'stat_' => 'Gnomes', 'food_' => 'Gnomes', 'calling' => 'Gnomes', 'max_energy' => 'Gnomes', 'energy_' => 'Gnomes', 'tour_' => 'Gnomes',
              'trek_' => 'Treks', 'stop_' => 'Rest stops', 'season' => 'Seasons & weather', 'weather_' => 'Seasons & weather', 'daypart_' => 'Seasons & weather', 'travel' => 'World', 'game_timezone' => 'World', 'town_' => 'World', 'gourmand_' => 'World', 'orders_' => 'Market & orders', 'market_' => 'Market & orders', 'price_' => 'Market & orders', 'basket_' => 'Market & orders'] as $pre => $sec) {
        if (str_starts_with($k, $pre)) return $sec;
    }
    return 'Gardens & economy';
};
$sections = [];
$advHidden = 0; $shownN = 0;
foreach ($schema as $k => $def) {
    if (!$isVisible($k, $def)) { if ($sq === '' && settings_is_adv($k)) $advHidden++; continue; }
    $sections[$sectionOf($k)][$k] = $def; $shownN++;
}
// v1.7.1: inside a section, settings are grouped under a small heading by the "Feature:" prefix of their label
$prefixOf = fn(array $def): string => preg_match('/^([^:]{2,40}): /u', (string)$def['label'], $m) ? $m[1] : 'Other';
foreach ($sections as $sec => $defs) {
    $groups = [];
    foreach ($defs as $k => $def) $groups[$prefixOf($def)][$k] = $def;
    $sections[$sec] = $groups;
}
?>
<form method="get" class="box setfind">
  <input type="search" name="q" value="<?= e($sq) ?>" placeholder="Search settings…" aria-label="Search settings by name or key">
  <select name="adv" data-autosubmit aria-label="Which settings to show"><option value="">Everyday settings</option><option value="1"<?= $showAdv ? ' selected' : '' ?>>Show advanced too</option></select>
  <button class="btn small">Search</button><?php if ($sq !== '' || $showAdv): ?> <a href="<?= e(url('admin/settings.php')) ?>">Clear</a><?php endif; ?>
  <p class="help"><?= $shownN ?> setting<?= $shownN === 1 ? '' : 's' ?> shown<?= $advHidden ? ', ' . $advHidden . ' advanced hidden (tick “Show advanced too”, or search for one)' : '' ?>. Save before you search: searching reloads the page.</p>
</form>
<?php if (!$sections): ?><div class="box"><p class="muted">No setting matches “<?= e($sq) ?>”.</p></div><?php endif; ?>
<nav class="chips jump"><?php foreach (array_keys($sections) as $sec): ?><a href="#s-<?= e(slugify($sec)) ?>"><?= e($sec) ?></a><?php endforeach; ?></nav>
<?php if ($sections): ?>
<form method="post" class="form">
  <?= csrf_field() ?><input type="hidden" name="q" value="<?= e($sq) ?>"><input type="hidden" name="adv" value="<?= $showAdv ? '1' : '' ?>">
  <?php foreach ($sections as $sec => $defs): ?>
  <fieldset class="box setsec" id="s-<?= e(slugify($sec)) ?>"><legend><?= e($sec) ?></legend>
  <?php foreach ($defs as $pre => $group): ?><?php if (count($group) > 1): ?><h3 class="setpre"><?= e($pre) ?></h3><?php endif; ?>
  <?php foreach ($group as $k => $def): $val = $_POST['s'][$k] ?? setting($k); ?>
    <?php if ($def['type'] === 'bool'): ?>
      <label class="check"><input type="checkbox" name="s[<?= e($k) ?>]" value="1" <?= $val === '1' ? 'checked' : '' ?>> <?= e($def['label']) ?></label>
    <?php elseif ($def['type'] === 'select'): ?>
      <label><?= e($def['label']) ?><select name="s[<?= e($k) ?>]"><?php foreach ($def['options'] as $ov => $ol): ?><option value="<?= e((string)$ov) ?>"<?= (string)$ov === (string)$val ? ' selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?></select></label>
    <?php elseif ($def['type'] === 'secret'): $isSet = setting($k) !== ''; ?>
      <label><?= e($def['label']) ?><input type="password" name="s[<?= e($k) ?>]" value="" autocomplete="off" placeholder="<?= $isSet ? 'Set (hidden). Type a new value to replace it' : 'Not set' ?>"></label>
      <?php if ($isSet): ?><label class="check"><input type="checkbox" name="s_clear[<?= e($k) ?>]" value="1"> Clear <?= e($k) ?> (turns it off)</label><?php endif; ?>
    <?php elseif ($def['type'] === 'textarea'): ?>
      <label><?= e($def['label']) ?><textarea name="s[<?= e($k) ?>]" rows="3"><?= e($val) ?></textarea></label>
    <?php else: ?>
      <label><?= e($def['label']) ?><input name="s[<?= e($k) ?>]" value="<?= e($val) ?>" <?= $def['type'] === 'int' ? 'type="number"' : '' ?>></label>
    <?php endif; ?>
  <?php endforeach; endforeach; ?>
  </fieldset>
  <?php endforeach; ?>
  <div class="savebar"><button class="btn">Save settings</button></div>
</form>
<?php require_once dirname(__DIR__) . '/includes/maps.php'; require_once dirname(__DIR__) . '/includes/region_layout.php'; if (function_exists('map_v2_report')): ?><details class="card"><summary>Map v2 check (why the new maps show or not)</summary><ul><?php foreach (map_v2_report() as $ln): ?><li><?= e($ln) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php endif; ?>
<?php // 2.9.89: Export / import settings between sites (always shown, also when a search matches nothing)
$xpv = $_SESSION['settings_import_preview'] ?? null; $xundo = $_SESSION['settings_import_undo'] ?? null;
$xOpen = isset($_GET['xfer']) || $xpv || $xundo;
$xLabels = ['change' => 'Will change', 'same' => 'Same', 'unknown' => 'Unknown key, skipped', 'excluded' => 'Excluded', 'invalid' => 'Invalid value'];
?>
<details class="card xfer" id="xfer"<?= $xOpen ? ' open' : '' ?>><summary>Export / import settings</summary>
  <p class="help">Copy game settings from one site to another (say the test site to the live one). Never in the file: the site's name and address, email set-up, secrets and keys, and testing overrides.</p>
  <form method="post" class="xfer-row">
    <?= csrf_field() ?><input type="hidden" name="xfer" value="export">
    <label class="check"><input type="checkbox" name="only_changed" value="1" checked> Only the ones I changed</label>
    <button class="btn">Export settings (.json)</button>
  </form>
  <?php if (is_array($xundo)): ?>
  <form method="post" class="xfer-row">
    <?= csrf_field() ?><input type="hidden" name="xfer" value="undo">
    <span class="muted">Last import: <?= count((array)$xundo['prev']) ?> setting<?= count((array)$xundo['prev']) === 1 ? '' : 's' ?> from <?= e((string)($xundo['source'] ?? '') ?: 'a file') ?>.</span>
    <button class="btn ghost">Undo this import</button>
  </form>
  <?php endif; ?>
  <?php if (is_array($xpv)): $P = $xpv['preview']; $nCh = count($P['changes']); ?>
  <h3 class="xfer-h">Preview of <?= e($xpv['name'] ?: 'the file') ?></h3>
  <p class="help">From <?= e($P['meta']['site_name'] ?: 'an unnamed site') ?>, game <?= e($P['meta']['app_version'] ?: '?') ?>, exported <?= e($P['meta']['exported_at'] ?: '?') ?>. Nothing is saved until you press Apply.</p>
  <?php foreach ($P['warnings'] as $w): ?><div class="flash err"><?= e($w) ?></div><?php endforeach; ?>
  <?php $cnt = array_count_values(array_column($P['rows'], 4)); ?>
  <p class="xfer-sum"><?php foreach ($xLabels as $st => $lb): if (!empty($cnt[$st])): ?><span class="chip xs-<?= e($st) ?>"><?= e($lb) ?>: <?= (int)$cnt[$st] ?></span> <?php endif; endforeach; ?></p>
  <?php if ($P['rows']): ?>
  <table class="grid xfer-tbl"><thead><tr><th>Setting</th><th>Now</th><th>In the file</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($P['rows'] as [$rk, $rl, $rc, $rn, $rs, $rnote]): ?>
    <tr class="xs-<?= e($rs) ?>"><td><code><?= e($rk) ?></code><?php if ($rl !== ''): ?><br><small><?= e(mb_strimwidth($rl, 0, 90, '…')) ?></small><?php endif; ?></td><td><?= e(mb_strimwidth((string)$rc, 0, 60, '…')) ?></td><td><?= e(mb_strimwidth((string)$rn, 0, 60, '…')) ?></td><td><?= e($xLabels[$rs] ?? $rs) ?><?php if ($rnote !== ''): ?><br><small><?= e($rnote) ?></small><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php else: ?><p class="muted">The file has no settings in it.</p><?php endif; ?>
  <div class="xfer-row">
    <?php if ($nCh): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="xfer" value="apply"><input type="hidden" name="pv" value="<?= e($xpv['token']) ?>"><button class="btn">Apply these <?= $nCh ?> change<?= $nCh === 1 ? '' : 's' ?></button></form><?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="xfer" value="cancel"><button class="btn ghost">Cancel</button></form>
  </div>
  <?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="xfer-row">
    <?= csrf_field() ?><input type="hidden" name="xfer" value="preview"><input type="hidden" name="MAX_FILE_SIZE" value="<?= SETTINGS_TRANSFER_MAX_BYTES ?>">
    <label class="xfer-file">Import a settings file (.json, up to 256 KB)<input type="file" name="gvfile" accept=".json,application/json" required></label>
    <button class="btn">Preview import</button>
  </form>
</details>
<?php page_footer();
