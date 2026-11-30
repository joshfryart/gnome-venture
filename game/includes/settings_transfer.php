<?php
declare(strict_types=1);
/**
 * 2.9.89: Settings export / import between sites (Admin > Settings, the "Export / import settings" fold).
 *
 * Export: a JSON file of the game settings (by default only the ones whose stored value differs from the default), with a header
 * (format, format version, game version, export date, site name). Import: upload such a file, see a preview of every key in it
 * (will change / same / unknown key skipped / excluded / invalid value), then "Apply these N changes" writes the valid ones through
 * set_setting() in one transaction; "Undo this import" puts the previous values back for the rest of the admin's session.
 *
 * Allow-list approach: only keys that exist in settings_schema() can ever be exported or imported, and never a key that
 * settings_transfer_excluded() says is site-specific, secret-like or internal state, even if a file carries it.
 * Every function here checks for an admin itself (settings_transfer_guard()), so nothing but an admin can call them.
 */

const SETTINGS_TRANSFER_FORMAT = 'gnome-venture-settings';
const SETTINGS_TRANSFER_VERSION = 1;
const SETTINGS_TRANSFER_MAX_BYTES = 262144;   // 256 KB: a full export of every setting is about 30 KB

/** Keys that never leave a site and never come into one. */
const SETTINGS_TRANSFER_EXCLUDE = [
    // who and where this site is: copying them would make a site call itself by another site's name or send links to the other site
    'site_name', 'site_url', 'base_url', 'vote_url', 'seo_description',
    'google_site_verification', 'bing_site_verification',   // search-console ownership tokens belong to one domain
    // secrets and sign-in between sites
    'sso_secret', 'sso_targets',
    // email: the sender address, the postal address and send/log mode belong to one site's domain and mail set-up
    'mail_from', 'mail_address', 'mail_mode',
    // server set-up: which proxy to trust is about this host's network, not the game
    'trusted_proxy',
    // the game calendar of this site (moving it would change today's season on the other site)
    'season_epoch',
    // testing overrides: a forced season, weather, date or time of day on a test site must never reach a live one
    'season_force', 'weather_force', 'gourmand_force_date', 'stop_daypart_force',
];

/** Key patterns that are excluded too (secret-like names, and internal state such as boot step flags and migration markers). */
const SETTINGS_TRANSFER_EXCLUDE_KEY_RE = '/pass|secret|token|key|salt|smtp|mail_from|webhook|sso|_started$|_done$|_started_|_done_|migrat|^db_|^boot_|_last_|_last$|^last_|_lock$|_at$/i';
/** Label words that mark a setting as secret-like even when its key does not say so. */
const SETTINGS_TRANSFER_EXCLUDE_LABEL_RE = '/\b(password|passphrase|secret|token|api key|salt|smtp|webhook|sso)\b/i';

/** Why a key is excluded ('' = it may travel). */
function settings_transfer_excluded(string $k, ?array $def = null): string
{
    if (in_array($k, SETTINGS_TRANSFER_EXCLUDE, true)) return 'site-specific';
    if (preg_match(SETTINGS_TRANSFER_EXCLUDE_KEY_RE, $k)) return 'secret or internal';
    if ($def !== null) {
        if (($def['type'] ?? '') === 'secret') return 'secret';
        if (preg_match(SETTINGS_TRANSFER_EXCLUDE_LABEL_RE, (string)($def['label'] ?? ''))) return 'secret-like';
    }
    return '';
}

/** Stops anyone but a signed-in admin. */
function settings_transfer_guard(): void
{
    $u = current_user();
    if (!$u || ($u['role'] ?? '') !== 'admin') throw new RuntimeException('Admins only.');
}

/**
 * Checks one value for one setting the way the Admin > Settings form does. Returns [ok, value, error].
 * Used by admin/settings.php for its own form too, so a file can never put in a value the form would refuse.
 */
function settings_validate_value(array $def, string $raw): array
{
    $raw = trim($raw);
    $type = $def['type'] ?? 'text';
    $label = (string)($def['label'] ?? '');
    if ($type === 'bool') {
        if ($raw !== '0' && $raw !== '1') return [false, '', $label . ' must be 0 or 1.'];
        return [true, $raw, ''];
    }
    if ($type === 'select') {
        if (!array_key_exists($raw, $def['options'] ?? [])) return [false, '', 'Pick a valid ' . $label . '.'];
        return [true, (string)$raw, ''];
    }
    if ($type === 'secret') {
        if (strlen($raw) < 32 || strlen($raw) > 200 || preg_match('/\s/', $raw)) return [false, '', $label . ' must be 32 to 200 characters with no spaces.'];
        return [true, $raw, ''];
    }
    if ($type === 'int') {
        if (!preg_match('/^-?\d{1,10}$/', $raw)) return [false, '', $label . ' must be a whole number.'];
        $n = (int)$raw;
        if (isset($def['min']) && $n < $def['min']) return [false, '', $label . " must be at least {$def['min']}."];
        if (isset($def['max']) && $n > $def['max']) return [false, '', $label . " must be at most {$def['max']}."];
        return [true, (string)$n, ''];
    }
    if (mb_strlen($raw) > 5000) return [false, '', $label . ' is too long.'];
    return [true, $raw, ''];
}

/** Side effects some settings need once they change (shared with the settings form). $changes: key => [old, new]. */
function settings_after_change(array $changes): void
{
    if (isset($changes['guide_price'])) { setting('__reload__'); require_once __DIR__ . '/journey.php'; ensure_guide_price(); }   // v0.7.65: reprice the guides in every shop
    if (isset($changes['gourmand_open'])) { setting('__reload__'); require_once __DIR__ . '/gourmand.php'; gourmand_sync_active(); }   // Pomeroy is only on the folk lists while the feature is on
    if (($changes['seed_ladder_open'][1] ?? '') === '1') { setting('__reload__'); require_once __DIR__ . '/seed_ladder.php'; seed_ladder_ensure(); }   // 2.8.100: the gates and the switch-on time
}

/** The export as an array: header + settings (key => value as stored, always strings). */
function settings_export_array(bool $onlyChanged = true): array
{
    settings_transfer_guard();
    $out = [];
    foreach (settings_schema() as $k => $def) {
        if (settings_transfer_excluded($k, $def) !== '') continue;
        $v = setting($k);
        if ($onlyChanged && $v === (string)($def['default'] ?? '')) continue;
        $out[$k] = $v;
    }
    ksort($out);
    return [
        'format' => SETTINGS_TRANSFER_FORMAT,
        'format_version' => SETTINGS_TRANSFER_VERSION,
        'app_version' => APP_VERSION,
        'exported_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'site_name' => setting('site_name'),
        'only_changed' => $onlyChanged,
        'count' => count($out),
        'settings' => (object)$out,
    ];
}

function settings_export_json(bool $onlyChanged = true): string
{
    return json_encode(settings_export_array($onlyChanged), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}

/** gv-settings-<site>-<date>.json (letters, digits and dashes only). */
function settings_export_filename(): string
{
    $site = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', setting('site_name')), '-'));
    return 'gv-settings-' . ($site !== '' ? substr($site, 0, 40) : 'site') . '-' . gmdate('Y-m-d') . '.json';
}

/**
 * Reads an export file and says what importing it would do. Writes nothing.
 * Returns ['ok' => bool, 'error' => string, 'warnings' => [...], 'meta' => [...], 'rows' => [[key, label, current, new, status, note]...], 'changes' => [key => new value]].
 * Status: change / same / unknown / excluded / invalid.
 */
function settings_import_preview(string $json): array
{
    settings_transfer_guard();
    $bad = fn(string $msg) => ['ok' => false, 'error' => $msg, 'warnings' => [], 'meta' => [], 'rows' => [], 'changes' => []];
    if (strlen($json) > SETTINGS_TRANSFER_MAX_BYTES) return $bad('That file is too big (the limit is 256 KB).');
    if (trim($json) === '') return $bad('That file is empty.');
    try {
        $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
    } catch (JsonException $e) {
        return $bad('That is not a JSON file (or it is damaged).');
    }
    if (!is_array($data) || ($data['format'] ?? '') !== SETTINGS_TRANSFER_FORMAT || !isset($data['settings']) || !is_array($data['settings'])) {
        return $bad('That JSON is not a Gnome Venture settings export.');
    }
    $fv = $data['format_version'] ?? null;
    if (!is_int($fv) || $fv < 1) return $bad('That file has no format version.');
    if ($fv > SETTINGS_TRANSFER_VERSION) return $bad('That file uses a newer export format (' . $fv . '); update this game first.');
    $ver = is_string($data['app_version'] ?? null) ? (string)$data['app_version'] : '';
    $warnings = [];
    if ($ver === '' || !preg_match('/^\d+(\.\d+){1,3}$/', $ver)) $warnings[] = 'The file does not say which game version it came from.';
    elseif (version_compare($ver, APP_VERSION, '>')) $warnings[] = 'This file is from a newer game (' . $ver . ', this site runs ' . APP_VERSION . '). Settings this version does not know are skipped.';
    $schema = settings_schema();
    $rows = []; $changes = [];
    foreach ($data['settings'] as $k => $raw) {
        $k = (string)$k;
        $def = $schema[$k] ?? null;
        $label = $def ? (string)$def['label'] : '';
        $shown = is_scalar($raw) ? (is_bool($raw) ? ($raw ? '1' : '0') : (string)$raw) : json_encode($raw);
        if (mb_strlen((string)$shown) > 300) $shown = mb_substr((string)$shown, 0, 300) . '…';
        if (!preg_match('/^[a-z0-9_]{1,64}$/', $k) || !$def) { $rows[] = [$k, '', '', $shown, 'unknown', 'not a setting in this version']; continue; }
        if (($why = settings_transfer_excluded($k, $def)) !== '') { $rows[] = [$k, $label, '', '', 'excluded', $why . ': never imported']; continue; }
        $cur = setting($k);
        if (is_bool($raw)) $raw = $raw ? '1' : '0';
        elseif (is_int($raw)) $raw = (string)$raw;
        elseif (is_float($raw) && ($def['type'] ?? '') !== 'int') $raw = (string)$raw;
        if (!is_string($raw)) { $rows[] = [$k, $label, $cur, $shown, 'invalid', 'not a text or number value']; continue; }
        [$ok, $val, $err] = settings_validate_value($def, $raw);
        if (!$ok) { $rows[] = [$k, $label, $cur, $shown, 'invalid', $err]; continue; }
        if ($val === $cur) { $rows[] = [$k, $label, $cur, $val, 'same', '']; continue; }
        $rows[] = [$k, $label, $cur, $val, 'change', ''];
        $changes[$k] = $val;
    }
    // the form's cross check: the start plot may not be bigger than the biggest plot
    $sp = (int)($changes['starting_plot_size'] ?? setting('starting_plot_size'));
    $mp = (int)($changes['max_plot_size'] ?? setting('max_plot_size'));
    if ($sp > $mp) {
        foreach ($rows as $i => $r) if (in_array($r[0], ['starting_plot_size', 'max_plot_size'], true) && $r[4] === 'change') { $rows[$i][4] = 'invalid'; $rows[$i][5] = 'Starting plot size can’t be bigger than the max plot size.'; unset($changes[$r[0]]); }
    }
    $order = ['change' => 0, 'invalid' => 1, 'excluded' => 2, 'unknown' => 3, 'same' => 4];
    usort($rows, fn($a, $b) => [$order[$a[4]], $a[0]] <=> [$order[$b[4]], $b[0]]);
    return ['ok' => true, 'error' => '', 'warnings' => $warnings, 'rows' => $rows, 'changes' => $changes,
        'meta' => ['app_version' => $ver, 'site_name' => mb_substr(is_string($data['site_name'] ?? null) ? $data['site_name'] : '', 0, 80),
                   'exported_at' => mb_substr(is_string($data['exported_at'] ?? null) ? $data['exported_at'] : '', 0, 40)]];
}

/**
 * Writes the preview's changes (each checked again: still a setting, not excluded, still valid) in one transaction.
 * Returns [count written, undo map key => previous stored value or null when there was no row]. The undo map is also kept in the session.
 */
function settings_import_apply(array $preview, string $source = ''): array
{
    settings_transfer_guard();
    $schema = settings_schema();
    $write = [];
    foreach ((array)($preview['changes'] ?? []) as $k => $v) {
        $k = (string)$k; $def = $schema[$k] ?? null;
        if (!$def || !is_string($v) || settings_transfer_excluded($k, $def) !== '') continue;
        [$ok, $val] = settings_validate_value($def, $v);
        if ($ok && setting($k) !== $val) $write[$k] = $val;
    }
    $sp = (int)($write['starting_plot_size'] ?? setting('starting_plot_size'));
    if ($sp > (int)($write['max_plot_size'] ?? setting('max_plot_size'))) { unset($write['starting_plot_size'], $write['max_plot_size']); }
    if (!$write) return [0, []];
    $undo = []; $log = [];
    db()->beginTransaction();
    try {
        foreach ($write as $k => $v) {
            $had = q_one('SELECT value FROM settings WHERE name = ?', [$k]);
            $undo[$k] = $had ? (string)$had['value'] : null;
            $log[$k] = [setting($k), $v];
            set_setting($k, $v);
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    setting('__reload__');
    admin_log('settings_import', mb_substr($source, 0, 120), json_encode($log, JSON_UNESCAPED_UNICODE));
    $_SESSION['settings_import_undo'] = ['at' => time(), 'prev' => $undo, 'set' => $write, 'source' => mb_substr($source, 0, 120)];
    settings_after_change($log);
    return [count($write), $undo];
}

/**
 * Puts back the values the last import of this session replaced. A setting changed again since the import is left alone.
 * Returns [restored, left alone]. [0, 0] when there is nothing to undo.
 */
function settings_import_undo(): array
{
    settings_transfer_guard();
    $u = $_SESSION['settings_import_undo'] ?? null;
    if (!is_array($u) || !is_array($u['prev'] ?? null)) return [0, 0];
    $schema = settings_schema();
    $done = 0; $kept = 0; $log = [];
    db()->beginTransaction();
    try {
        foreach ($u['prev'] as $k => $old) {
            $k = (string)$k;
            if (!isset($schema[$k]) || settings_transfer_excluded($k, $schema[$k]) !== '') continue;
            if (setting($k) !== (string)($u['set'][$k] ?? '')) { $kept++; continue; }
            $was = setting($k);
            if ($old === null) q('DELETE FROM settings WHERE name = ?', [$k]);
            else set_setting($k, (string)$old);
            $log[$k] = [$was, $old ?? (string)($schema[$k]['default'] ?? '')];
            $done++;
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    setting('__reload__');
    unset($_SESSION['settings_import_undo']);
    if ($log) { admin_log('settings_import_undo', (string)($u['source'] ?? ''), json_encode($log, JSON_UNESCAPED_UNICODE)); settings_after_change($log); }
    return [$done, $kept];
}
