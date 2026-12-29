<?php
// Brings one player's account from the website into the app's save. Reads the website's own SQL backup (Admin > Tools > Download SQL backup).
// The file is only read, never run: each row is taken apart here and written with prepared statements.
// Usage: php import_live.php list   <game folder> <backup file>            prints the accounts in it as JSON
//        php import_live.php load   <game folder> <backup file> <user id>  fills a save that first_run.php has just made
//        php import_live.php finish <game folder>                          runs the game's own upgrade steps, then checks the result
// The world (items, places, people, settings) comes along whole, because every id in the account points into it. Other players do not:
// their rows are left out, and where the account's own history needs a name (a gift, a trade) a nameless "gnome who moved away" stands in,
// the same one the game shows after somebody deletes their account.
declare(strict_types=1);
ini_set('memory_limit', '512M');
set_time_limit(0);

// ---------- what belongs to whom ----------
const LIVE_SKIP = ['admin_log', 'login_attempts', 'password_resets', 'reports', 'player_friends', 'player_blocks', 'sights_shared_reports', 'pal_gift_days', 'garden_react_notes'];
/** Tables whose owner is not simply user_id: a row stays when any of these columns is the player. */
const LIVE_OWN = [
    'gifts' => ['from_id', 'to_id'], 'trade_offers' => ['from_id', 'to_id'], 'town_rps' => ['from_id', 'to_id'], 'town_meets' => ['a_id', 'b_id'],
    'player_jobs' => ['poster_id', 'taker_id'], 'stall_listings' => ['seller_id'], 'sights_shared_items' => ['user_id', 'to_user'],
    'pmentor_links' => ['mentor_id', 'newcomer_id'], 'pmentor_grads' => ['mentor_id', 'newcomer_id'], 'pmentor_days' => ['mentor_id'], 'users' => ['id'],
    'garden_waterings' => [],
];
/** Rows that stay for the world's sake; another player's id in these columns is emptied. */
const LIVE_WORLD = ['stop_adoptions' => ['user_id', 'founder_id'], 'landmarks' => ['restored_by'], 'community_beds' => ['planted_by'], 'news' => ['author_id'],
    'puzzle_pics' => ['created_by'], 'puzzle_tournaments' => ['created_by']];
/** Rows about the player's own garden stay too, whoever made them. */
const LIVE_ON_PLOT = ['garden_admires', 'garden_reacts', 'garden_stamps', 'garden_waterings'];
/** Rows that hang on another table's row. */
const LIVE_CHILD = ['garden_pal_memory' => ['tile_id', 'plot_tiles'], 'trek_flags' => ['run_id', 'trek_runs'], 'trek_pack' => ['run_id', 'trek_runs'],
    'trek_party' => ['run_id', 'trek_runs'], 'trek_recruits' => ['run_id', 'trek_runs'], 'feedback_replies' => ['feedback_id', 'feedback']];
/** Columns that can name another player in a row that stays. */
const LIVE_GHOST = ['gifts' => ['from_id', 'to_id'], 'trade_offers' => ['from_id', 'to_id'], 'town_rps' => ['from_id', 'to_id'], 'town_meets' => ['a_id', 'b_id'],
    'player_jobs' => ['poster_id', 'taker_id'], 'sights_shared_items' => ['user_id', 'to_user'], 'pmentor_links' => ['mentor_id', 'newcomer_id', 'closed_by'],
    'pmentor_grads' => ['mentor_id', 'newcomer_id'], 'garden_admires' => ['user_id'], 'garden_reacts' => ['user_id'], 'garden_stamps' => ['user_id'],
    'garden_waterings' => ['helper_id'], 'feedback_replies' => ['user_id']];
/** The website's own set-up: its address, mail and sign-in secrets have no use in the app. */
const LIVE_NOT_SETTING = '/^(site_url|base_url|vote_url|mail_.*|smtp.*|sso_.*|trusted_proxy|google_site_verification|bing_site_verification|maintenance_mode|registration_open|guest_open|boot_retry_after|boot_failed_steps)$/';

/** Reads INSERT rows out of a SQL file without running any of it. */
final class SqlRows
{
    private $fh; private string $buf = ''; private int $pos = 0; private bool $eof = false; private string $val;
    public int $size;

    public function __construct(string $file)
    {
        $this->fh = @fopen($file, 'rb') ?: throw new RuntimeException('That file could not be opened.');
        $this->size = (int)filesize($file);
        $head = (string)fread($this->fh, 400);
        $own = str_contains($head, 'Gnome Venture backup');
        if (!$own && !preg_match('/^\s*(--|INSERT|CREATE|DELETE|\/\*)/', $head)) throw new RuntimeException('That is not a database backup of the game.');
        if ($own) {   // the game writes this last line, so a download that broke off is noticed
            fseek($this->fh, max(0, $this->size - 200));
            if (!str_contains((string)stream_get_contents($this->fh), '-- END OF BACKUP')) throw new RuntimeException('That backup is cut off. Please download it again.');
        }
        // MySQL writes \" and \' and \n inside texts, SQLite only doubles the ' (a bare " can then stand in a text).
        $ansi = false;
        if ($own) {
            rewind($this->fh);
            while (!$ansi && ($l = fgets($this->fh)) !== false) if (str_starts_with($l, 'INSERT') && preg_match('/(?<!\\\\)"/', str_replace('\\\\', '', $l))) $ansi = true;
        }
        $this->ansi = $ansi;
        $this->val = $ansi ? "'[^']*+(?:''[^']*+)*+'" : "'[^'\\\\]*+(?:(?:\\\\.|'')[^'\\\\]*+)*+'";
        $this->val = "(?:NULL|{$this->val}|-?[0-9][0-9.eE+-]*+)";
        rewind($this->fh);
    }
    private bool $ansi;

    private function more(): bool
    {
        if ($this->eof) return false;
        $this->buf = substr($this->buf, $this->pos);
        $this->pos = 0;
        $s = (string)fread($this->fh, max(1 << 18, strlen($this->buf)));   // long rows: read twice as much each time
        $this->buf .= $s;
        if (feof($this->fh)) $this->eof = true;
        return true;
    }

    /** Matches at the current place; reads on until it does (null = it never does). */
    private function take(string $re): ?array
    {
        while (true) {
            $r = preg_match($re, $this->buf, $m, 0, $this->pos);
            if ($r === false) throw new RuntimeException('The backup could not be read (' . preg_last_error_msg() . ').');
            if ($r === 1 && ($this->pos + strlen($m[0]) < strlen($this->buf) || $this->eof)) { $this->pos += strlen($m[0]); return $m; }
            if (!$this->more()) return null;
        }
    }

    /** Calls $row(table, columns, raw values) for each row of the tables $want says yes to. */
    public function each(callable $want, callable $row): void
    {
        $this->pos = 0; $this->buf = ''; $this->eof = false;
        rewind($this->fh);
        $tuple = "/\\G\\s*\\(\\s*(?:{$this->val}\\s*,\\s*)*+{$this->val}\\s*\\)\\s*([,;])/sS";
        while (true) {
            $this->take('/\G(?:\s++|--[^\n]*+(?:\n|$)|\/\*.*?\*\/;?)*+/s');
            if ($this->eof && $this->pos >= strlen($this->buf)) return;
            if (strlen($this->buf) - $this->pos < 12) { $this->more(); }
            if (strncasecmp(substr($this->buf, $this->pos, 6), 'INSERT', 6) !== 0) {
                if ($this->take("/\\G(?:[^;'`]++|'[^']*+'|`[^`]*+`)*+;/s") === null) return;   // DELETE, CREATE, SET...: not needed
                continue;
            }
            $m = $this->take('/\GINSERT\s+INTO\s+`?([A-Za-z0-9_]+)`?\s*\(([^)]*)\)\s*VALUES/i') ?? throw new RuntimeException('The backup has a line this app cannot read.');
            $cols = array_map(static fn($c) => trim($c, " \t\r\n`\""), explode(',', $m[2]));
            $yes = $want($m[1], $cols);
            do {
                $t = $this->take($tuple) ?? throw new RuntimeException('The backup has a row this app cannot read (table ' . $m[1] . ').');
                if ($yes) {
                    preg_match_all('/' . $this->val . '/s', $t[0], $v);
                    if (count($v[0]) !== count($cols)) throw new RuntimeException('The backup has a row with missing values (table ' . $m[1] . ').');
                    $row($m[1], $cols, $v[0]);
                }
            } while ($t[1] === ',');
        }
    }

    public function text(string $raw): ?string
    {
        if ($raw[0] !== "'") return $raw === 'NULL' ? null : $raw;
        $s = substr($raw, 1, -1);
        if ($this->ansi) return str_replace("''", "'", $s);
        if (!str_contains($s, '\\') && !str_contains($s, "''")) return $s;
        return preg_replace_callback("/\\\\(.)|''/s", static fn($m) => !isset($m[1]) ? "'" : (['0' => "\0", 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'Z' => "\x1a"][$m[1]] ?? $m[1]), $s);
    }
}

function out(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n"; }

function app_version(string $root): string
{
    return preg_match("/define\('APP_VERSION', '([0-9.]+)'\)/", (string)file_get_contents($root . '/includes/bootstrap.php'), $m) ? $m[1] : '0';
}

/** The accounts and the version in a backup. */
function live_list(SqlRows $f, string $root): array
{
    $users = []; $ver = ''; $gardens = [];
    $f->each(static fn($t) => in_array($t, ['users', 'settings', 'plots'], true), static function ($t, $c, $v) use ($f, &$users, &$ver, &$gardens): void {
        $g = static function (string $k) use ($f, $c, $v) { $i = array_search($k, $c, true); return $i === false ? null : $f->text($v[$i]); };
        if ($t === 'settings') { if ($g('name') === 'db_version') $ver = (string)$g('value'); return; }
        if ($t === 'plots') { $gardens[(int)$g('user_id')] = ($gardens[(int)$g('user_id')] ?? 0) + 1; return; }
        if ($g('deleted_at') !== null || (int)$g('guest') === 1) return;
        $users[] = ['id' => (int)$g('id'), 'username' => (string)$g('username'), 'gnome' => (string)$g('gnome_name'), 'level' => (int)$g('level'), 'coins' => (int)$g('coins'),
            'admin' => $g('role') === 'admin', 'seen' => (string)$g('last_seen')];
    });
    if (!$users) throw new RuntimeException('There is no player in that backup.');
    if ($ver === '') throw new RuntimeException('That backup does not say which version of the game it is from.');
    foreach ($users as &$u) $u['gardens'] = $gardens[$u['id']] ?? 0;
    unset($u);
    usort($users, static fn($a, $b) => [$b['admin'], $b['seen']] <=> [$a['admin'], $a['seen']]);   // the site owner's own account first
    return ['ok' => true, 'version' => $ver, 'app' => app_version($root), 'newer' => version_compare($ver, app_version($root), '>'), 'users' => $users];
}

function live_load(SqlRows $f, string $root, int $me): array
{
    $list = live_list($f, $root);
    if ($list['newer']) throw new RuntimeException('That backup is from version ' . $list['version'] . ' and this app is ' . $list['app'] . '. Please update the app first.');
    if (!in_array($me, array_column($list['users'], 'id'), true)) throw new RuntimeException('That player is not in the backup.');
    // which gardens, tiles and trips are the player's
    $mine = ['plots' => [], 'plot_tiles' => [], 'trek_runs' => [], 'feedback' => []];
    $f->each(static fn($t) => isset($mine[$t]), static function ($t, $c, $v) use ($f, $me, &$mine): void {
        if ((int)$f->text($v[array_search('user_id', $c, true)]) === $me) $mine[$t][(int)$f->text($v[array_search('id', $c, true)])] = true;
    });
    $pdo = new PDO('sqlite:' . $root . '/data/game.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $have = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
    $colsOf = [];
    foreach ($have as $t) $colsOf[$t] = $pdo->query("PRAGMA table_info($t)")->fetchAll(PDO::FETCH_COLUMN, 1);
    $pdo->exec('PRAGMA synchronous = OFF');
    $pdo->exec('BEGIN');
    $seen = $kept = $unknown = $lostCols = $bad = []; $others = []; $st = [];
    foreach ($have as $t) if (in_array($t, LIVE_SKIP, true) || $t === 'users') $pdo->exec("DELETE FROM $t");
    $f->each(static function ($t, $c) use (&$colsOf, &$seen, &$unknown, &$lostCols, $pdo): bool {
        if (in_array($t, LIVE_SKIP, true)) return false;
        if (!isset($colsOf[$t])) { $unknown[$t] = ($unknown[$t] ?? 0) + 1; return false; }
        if (!isset($seen[$t])) {   // this table's rows come from the website, not from the fresh start
            $seen[$t] = true;
            if ($t === 'settings') $pdo->exec("DELETE FROM settings WHERE name NOT IN ('site_url', 'mail_mode', 'mail_from', 'registration_open', 'guest_open')"); else $pdo->exec("DELETE FROM $t");
            foreach (array_diff($c, $colsOf[$t]) as $x) $lostCols[] = "$t.$x";
        }
        return true;
    }, static function ($t, $c, $v) use ($f, $me, $mine, $pdo, &$colsOf, &$st, &$kept, &$others, &$bad): void {
        $ix = static fn(string $k) => array_search($k, $c, true);
        $id = static function (string $k) use ($ix, $f, $v): ?int { $i = $ix($k); $x = $i === false ? null : $f->text($v[$i]); return $x === null ? null : (int)$x; };
        // ---- is it the player's? ----
        if (isset(LIVE_WORLD[$t])) {
            foreach (LIVE_WORLD[$t] as $k) if (($i = $ix($k)) !== false && $id($k) !== null && $id($k) !== $me) $v[$i] = 'NULL';
        } elseif (isset(LIVE_CHILD[$t])) {
            if (!isset($mine[LIVE_CHILD[$t][1]][(int)$id(LIVE_CHILD[$t][0])])) return;
        } else {
            $own = LIVE_OWN[$t] ?? (($ix('user_id') !== false) ? ['user_id'] : null);
            $plot = $ix('plot_id') !== false ? (int)$id('plot_id') : null;
            if ($own === null && $plot !== null) { if (!isset($mine['plots'][$plot])) return; }
            elseif ($own !== null) {
                $ok = false;
                foreach ($own as $k) { $x = $id($k); if ($x === $me || (($x === null || $x <= 0) && count($own) === 1 && $t !== 'feedback')) $ok = true; }   // no player at all: one of the game's own rows
                if (!$ok && in_array($t, LIVE_ON_PLOT, true) && $plot !== null && isset($mine['plots'][$plot])) $ok = true;
                if (!$ok) return;
            }
        }
        if ($t === 'settings' && preg_match(LIVE_NOT_SETTING, (string)$f->text($v[$ix('name')]))) return;
        foreach (LIVE_GHOST[$t] ?? [] as $k) if (($x = $id($k)) !== null && $x > 0 && $x !== $me) $others[$x] = true;
        // ---- write it ----
        $use = [];
        foreach ($c as $i => $k) if (in_array($k, $colsOf[$t], true)) $use[$i] = $k;
        $key = $t . '|' . implode(',', $use);
        $st[$key] ??= $pdo->prepare('INSERT INTO ' . $t . ' (' . implode(',', $use) . ') VALUES (' . rtrim(str_repeat('?,', count($use)), ',') . ')');
        $p = [];
        foreach ($use as $i => $k) $p[] = $f->text($v[$i]);
        try { $st[$key]->execute($p); $kept[$t] = ($kept[$t] ?? 0) + 1; }
        catch (PDOException $e) { $bad[$t] = ($bad[$t] ?? 0) + 1; fwrite(STDERR, "$t: " . $e->getMessage() . "\n"); }
    });
    if ($bad) throw new RuntimeException('Some rows would not fit: ' . implode(', ', array_map(static fn($t, $n) => "$t ($n)", array_keys($bad), $bad)) . '. Nothing was changed.');
    foreach (['users', 'settings', 'items', 'locations', 'plants'] as $t) if (empty($kept[$t])) throw new RuntimeException("That backup has nothing in its $t table.");

    // ---- the player in the app: no password, mail address or website sign-in goes along ----
    $set = ['email' => 'player@app.invalid', 'password_hash' => '!', 'guest' => 0, 'guest_ip' => null, 'reg_ip_hash' => null, 'verify_hash' => null, 'verify_expires' => null, 'email_nudges' => 0];
    foreach ($set as $k => $x) if (in_array($k, $colsOf['users'], true)) $pdo->prepare("UPDATE users SET $k = ? WHERE id = ?")->execute([$x, $me]);
    foreach (array_keys($others) as $o) {
        $pdo->prepare('INSERT INTO users (id, username, email, password_hash, gnome_name, banned, ban_reason, garden_public, email_nudges, created_at, deleted_at) VALUES (?,?,?,?,?,1,?,0,0,?,?)')
            ->execute([$o, 'gone_' . $o, 'deleted-' . $o . '@invalid', '!', 'A gnome who moved away', 'Account deleted', gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
    }
    $set = $pdo->prepare('INSERT OR REPLACE INTO settings (name, value) VALUES (?, ?)');
    foreach (['app_player_id' => $me, 'app_from_live' => $list['version'] . ' ' . gmdate('Y-m-d H:i:s'), 'registration_open' => '0', 'guest_open' => '0', 'maintenance_mode' => '0', 'mail_mode' => 'log'] as $k => $x) $set->execute([$k, (string)$x]);
    $pdo->exec('COMMIT');
    ksort($kept);
    return ['ok' => true, 'rows' => array_sum($kept), 'tables' => count($kept), 'kept' => $kept, 'unknown' => $unknown, 'lost_columns' => array_values(array_unique($lostCols)), 'ghosts' => count($others)];
}

/** Settles what was open with other players, the way the game does when the other one leaves, and checks the save. */
function live_finish(): array
{
    global $CONFIG;
    require_once APP_ROOT . '/includes/trade.php';
    require_once APP_ROOT . '/includes/player_jobs.php';
    if (setting('db_version') !== APP_VERSION) throw new RuntimeException('The upgrade to ' . APP_VERSION . ' did not finish (' . setting('boot_failed_steps') . ').');
    $me = (int)setting('app_player_id');
    $back = 0;
    db_tx(static function () use ($me, &$back): void {
        foreach (q("SELECT * FROM trade_offers WHERE status = 'open'")->fetchAll() as $o) {
            q("UPDATE trade_offers SET status = 'cancelled', closed_at = ? WHERE id = ?", [now(), $o['id']]);
            if ((int)$o['from_id'] === $me) { offer_refund($o); $back++; }
        }
        foreach (q("SELECT * FROM player_jobs WHERE status IN ('open', 'taken')")->fetchAll() as $j) {
            if ((int)$j['poster_id'] === $me) pjob_close($j, 'cancelled');   // the wage held for the job comes back
            else {   // the player was working for someone: they keep the wage that was held
                q("UPDATE player_jobs SET status = 'cancelled', escrow = 0, closed_at = ? WHERE id = ?", [now(), $j['id']]);
                if ($j['user_job_id']) q("UPDATE user_jobs SET status = 'expired' WHERE id = ? AND status = 'active'", [$j['user_job_id']]);
                q('UPDATE users SET coins = coins + ? WHERE id = ?', [(int)$j['escrow'], $me]);
            }
            $back++;
        }
        q("DELETE FROM town_rps WHERE status = 'open'");
        q("DELETE FROM pmentor_links WHERE status IN ('active', 'pending')");
    });
    $u = q_one('SELECT * FROM users WHERE id = ?', [$me]) ?? throw new RuntimeException('The player is missing after the move.');
    if (q_val('PRAGMA integrity_check') !== 'ok') throw new RuntimeException('The new save did not pass its check.');
    db()->exec('VACUUM');
    db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    return ['ok' => true, 'version' => APP_VERSION, 'name' => $u['gnome_name'] ?: $u['username'], 'level' => (int)$u['level'], 'coins' => (int)$u['coins'], 'returned' => $back,
        'items' => (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ?', [$me]), 'gardens' => (int)q_val('SELECT COUNT(*) FROM plots WHERE user_id = ?', [$me]),
        'plants' => (int)q_val('SELECT COUNT(*) FROM plot_tiles WHERE user_id = ? AND plant_id IS NOT NULL', [$me]),
        'pictures' => live_pictures()];
}

/** Uploaded pictures the world asks for. They are files on the website, not part of a database backup. */
function live_pictures(): array
{
    $p = [];
    foreach (['items', 'npcs'] as $t) foreach (q("SELECT image FROM $t WHERE image LIKE 'uploads/%'")->fetchAll(PDO::FETCH_COLUMN) as $i)
        foreach (str_contains($i, '{shape}') ? ['end', 'straight', 'corner', 'tee', 'cross', 'gate'] : [''] as $s) $p[] = str_replace('{shape}', $s, $i);
    foreach (q("SELECT file, still, thumb, kind FROM puzzle_pics WHERE source = 'upload'")->fetchAll() as $r)
        foreach (['file', 'still', 'thumb'] as $k) if ((string)$r[$k] !== '') $p[] = ($r['kind'] === 'still' ? 'uploads/jigsaw/' : 'uploads/puzzles/') . $r[$k];
    return array_values(array_unique(array_filter($p, static fn($x) => preg_match('~^uploads/[a-z0-9_/-]+\.(png|jpg|jpeg|gif|webp)$~', $x) && !is_file(APP_ROOT . '/' . $x))));
}

[, $what, $gvRoot] = $argv + ['', '', ''];
try {
    if ($what === 'finish') {
        chdir($gvRoot);
        $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'] = '/index.php';
        ob_start();
        require $gvRoot . '/includes/bootstrap.php';
        ob_end_clean();
        out(live_finish());
    } elseif ($what === 'tables') {   // the tables the game only makes when they are first needed; a backup can hold rows for them
        chdir($gvRoot);
        $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'] = '/index.php';
        ob_start();
        require $gvRoot . '/includes/bootstrap.php';
        ob_end_clean();
        foreach (['catfish' => 'catfish_ensure', 'pfcodex' => 'pfcx_ensure', 'pfintro' => 'pfi_ensure', 'pfight_game' => 'pbox_ensure'] as $file => $fn) { require_once APP_ROOT . "/includes/$file.php"; $fn(); }
        pfcx_parts_ensure(); pmod_ensure();
        out(['ok' => true]);
    } else {
        $f = new SqlRows($argv[3]);
        out($what === 'list' ? live_list($f, $gvRoot) : live_load($f, $gvRoot, (int)$argv[4]));
    }
} catch (Throwable $e) {
    while (ob_get_level()) ob_end_clean();
    out(['ok' => false, 'error' => $e->getMessage()]);
    exit(1);
}
