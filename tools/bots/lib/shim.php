<?php
// Bot harness shim. The world copy of game/ is rewritten (lib/prep.php) so these stand in for PHP's clock and random sources:
//   random_int / random_bytes -> the seeded Mt19937 (mt_srand per request), time / date / gmdate / idate / strtotime / microtime -> the fake clock,
//   header / http_response_code -> recorded (the CLI drops them), SQLite RANDOM() -> gvb_rand() on the same seeded generator.
// Nothing else in the game is changed. Without $GLOBALS['GVB_NOW'] the real clock is used.
function gvb_time(): int { return isset($GLOBALS['GVB_NOW']) ? (int)$GLOBALS['GVB_NOW'] : \time(); }
function gvb_microtime($as_float = false) { if (!isset($GLOBALS['GVB_NOW'])) return \microtime($as_float); $GLOBALS['GVB_USEC'] = ($GLOBALS['GVB_USEC'] ?? 0) + 1; $u = min(999999, $GLOBALS['GVB_USEC']) / 1e6; return $as_float ? $GLOBALS['GVB_NOW'] + $u : sprintf('%.8F %d', $u, $GLOBALS['GVB_NOW']); }
function gvb_date(string $f, ?int $ts = null): string { return \date($f, $ts ?? gvb_time()); }
function gvb_gmdate(string $f, ?int $ts = null): string { return \gmdate($f, $ts ?? gvb_time()); }
function gvb_idate(string $f, ?int $ts = null) { return \idate($f, $ts ?? gvb_time()); }
function gvb_strtotime(string $s, ?int $base = null) { return \strtotime($s, $base ?? gvb_time()); }
function gvb_random_int(int $a, int $b): int { if ($a > $b) throw new \ValueError('gvb_random_int(): Argument #1 ($min) must be less than or equal to argument #2 ($max)'); return \mt_rand($a, $b); }
function gvb_random_bytes(int $n): string { $s = ''; for ($i = 0; $i < $n; $i++) $s .= chr(\mt_rand(0, 255)); return $s; }
function gvb_rand(): int { return \mt_rand(-2147483647, 2147483647); }
function gvb_header(string $h, bool $replace = true, int $code = 0): void { $GLOBALS['GVB_HEADERS'][] = $h; if ($code) $GLOBALS['GVB_STATUS'] = $code; elseif (stripos($h, 'Location:') === 0 && ($GLOBALS['GVB_STATUS'] ?? 200) < 300) $GLOBALS['GVB_STATUS'] = 302; }
function gvb_http_response_code(int $code = 0) { $old = $GLOBALS['GVB_STATUS'] ?? 200; if ($code) $GLOBALS['GVB_STATUS'] = $code; return $old; }
/** Called from the rewritten db_connect(): no fsync (a temp world), and the seeded random for ORDER BY. */
function gvb_pdo_init(\PDO $pdo): void
{
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA synchronous = OFF');
    $pdo->exec('PRAGMA busy_timeout = 20000');
    $pdo->sqliteCreateFunction('gvb_rand', 'gvb_rand', 0);
}

/** Speed only: a pure function of static data files, computed once per world copy and kept as a PHP array file (opcache then serves it). */
function gvb_file_cache(string $file, callable $fn): array
{
    if (is_file($file)) return require $file;
    $v = $fn();
    $tmp = $file . '.' . getmypid() . '.tmp';
    file_put_contents($tmp, '<?php return ' . var_export($v, true) . ';');
    rename($tmp, $file);
    return $v;
}

/** Tracing (GVB_TRACE_PAY): one line per UPDATE of a gnome's Petals or XP: request method, page, the POST's do, the SQL, its values and the game functions on the stack. */
function gvb_trace_pay(string $sql, array $params): void
{
    $chain = [];
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 14) as $f) { $fn = $f['function'] ?? ''; if ($fn === 'gvb_trace_pay' || $fn === 'q') continue; $chain[] = $fn . '@' . basename((string)($f['file'] ?? '')) . ':' . ($f['line'] ?? 0); }
    $req = $GLOBALS['GVB_REQ'] ?? [];
    @file_put_contents(dirname(APP_ROOT) . '/pay_trace.log', json_encode([empty($_POST) ? (isset($req['eval']) ? 'EVAL' : 'GET') : 'POST', (string)($req['page'] ?? ''), (string)($_POST['do'] ?? ''), (int)($req['uid'] ?? 0), preg_replace('~\s+~', ' ', substr($sql, 0, 160)), array_slice(array_map('strval', $params), 0, 6), $chain], JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
}
