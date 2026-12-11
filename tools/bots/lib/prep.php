<?php
// Make a world copy of game/ (never the repo's own folder is run): files copied, assets linked to one shared copy, clock/random calls rewritten to the shim.
require_once __DIR__ . '/shim.php';

const GVB_REWRITES = [   // function name => shim name (calls only; not methods, not definitions)
    'random_int' => 'gvb_random_int', 'random_bytes' => 'gvb_random_bytes', 'time' => 'gvb_time', 'microtime' => 'gvb_microtime',
    'date' => 'gvb_date', 'gmdate' => 'gvb_gmdate', 'idate' => 'gvb_idate', 'strtotime' => 'gvb_strtotime',
    'header' => 'gvb_header', 'http_response_code' => 'gvb_http_response_code',
];

function gvb_sh(string $cmd): string { $out = []; $rc = 0; exec($cmd . ' 2>&1', $out, $rc); if ($rc !== 0) throw new RuntimeException("command failed ($rc): $cmd\n" . implode("\n", $out)); return implode("\n", $out); }

/** Rewrite one PHP source text. Returns [text, counts]. */
function gvb_rewrite_src(string $src, string $rel): array
{
    $counts = [];
    foreach (GVB_REWRITES as $from => $to) {
        $src = preg_replace_callback('~(?<![\w>:$\\\\])(?<!function )' . $from . '\s*\(~', function ($m) use ($to, &$counts, $from) { $counts[$from] = ($counts[$from] ?? 0) + 1; return $to . '('; }, $src);
    }
    if ($rel === 'includes/trail_art.php') {   // speed only: the trail maps (7 MB of JSON, decoded on every page) are read once and kept as a PHP array file
        $n = 0;
        $src = str_replace("function trail_authored_load(string \$dir): array\n{", "function trail_authored_load(string \$dir): array\n{\n    return gvb_file_cache(\$dir . '/gvb_cache_trail_authored.php', fn() => gvb_orig_trail_authored_load(\$dir));\n}\nfunction gvb_orig_trail_authored_load(string \$dir): array\n{", $src, $n);
        if ($n !== 1) throw new RuntimeException('prep: trail_authored_load not found in includes/trail_art.php');
        $counts['trail_art.php cache'] = 1;
    }
    if ($rel === 'includes/db.php') {
        $n = 0;
        $src = str_replace("\$pdo->exec('PRAGMA journal_mode = WAL');", 'gvb_pdo_init($pdo);', $src, $n); if ($n !== 1) throw new RuntimeException('prep: db_connect WAL line not found in includes/db.php');
        $src = str_replace("'RAND()' : 'RANDOM()'", "'RAND()' : 'gvb_rand()'", $src, $n); if ($n !== 1) throw new RuntimeException('prep: sql_random not found in includes/db.php');
        $counts['db.php patches'] = 2;
        if (getenv('GVB_TRACE_PAY')) {   // opt-in tracing (never in a measured run): every UPDATE of users.coins / users.xp is logged with the page and the chain of game functions that made it
            $src = str_replace("function q(string \$sql, array \$params = []): PDOStatement\n{", "function q(string \$sql, array \$params = []): PDOStatement\n{\n    if (stripos(\$sql, 'UPDATE users') === 0 && preg_match('~\\b(coins|xp)\\b~', \$sql)) gvb_trace_pay(\$sql, \$params);", $src, $n);
            if ($n !== 1) throw new RuntimeException('prep: q() not found in includes/db.php');
            $counts['db.php pay trace'] = 1;
        }
    }
    return [$src, $counts];
}

/** Copy $repoGame to $dst (code rewritten), assets as a link to $assetsDir (copied once from the repo). Returns the rewrite counts. */
function gvb_make_copy(string $repoGame, string $dst, string $assetsDir): array
{
    if (realpath($dst) !== false && str_starts_with(realpath($dst), realpath($repoGame))) throw new RuntimeException('refusing to write inside the repo game folder');
    if (!is_dir($assetsDir)) { @mkdir(dirname($assetsDir), 0777, true); gvb_sh('cp -r ' . escapeshellarg($repoGame . '/assets') . ' ' . escapeshellarg($assetsDir)); }
    @mkdir($dst, 0777, true);
    gvb_sh('cd ' . escapeshellarg($repoGame) . ' && tar cf - --exclude=./assets --exclude=./data --exclude=./config.php --exclude=./uploads . | (cd ' . escapeshellarg($dst) . ' && tar xf -)');
    @mkdir($dst . '/data', 0777, true); @mkdir($dst . '/uploads', 0777, true);
    if (!file_exists($dst . '/assets')) symlink($assetsDir, $dst . '/assets');
    $total = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dst, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $p = (string)$f;
        if (!str_ends_with($p, '.php') || str_contains($p, '/assets/') || str_contains($p, '/data/')) continue;
        $rel = substr($p, strlen($dst) + 1);
        [$src, $c] = gvb_rewrite_src((string)file_get_contents($p), $rel);
        if ($c) { file_put_contents($p, $src); foreach ($c as $k => $n) $total[$k] = ($total[$k] ?? 0) + $n; }
    }
    ksort($total);
    return $total;
}
