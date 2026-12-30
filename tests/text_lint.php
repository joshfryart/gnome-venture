<?php
// Rework: no banned word, no closed region, no website word and no real-world place in what the player can read (design 0.4 and 3).
// Three looks: the text of the pages (a crawl at level 1 and at level 60 with three lamps lit), the texts in a fresh save, and the letters and page texts kept in PHP.
// Run: php tests/text_lint.php      LINT_MAX=40 for a short crawl, LINT_ALL=1 prints every hit (else 40 a look).
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/dock.php';
rw_fn('mend_on');

const BAD = [
    'banned word' => '~\b(?:destiny|chosen one|(?:are|were|been) chosen|curse[sd]?|doom(?:ed)?|hero(?:es|ic|ine)?|saviou?rs?|quests?|saving (?:the|us|our)|fourteen)\b~iu',
    'em dash or double !!' => '~[^\s¦\x{2014}]\s*\x{2014}\s*[^\s¦\x{2014}]|!!~u',
    'AI name' => '~\b(?:Claude|Anthropic|ChatGPT|OpenAI|language model|A\.?I\. assistant)\b~u',
    'closed region' => '~\b(?:Olivewhistle|Birchbramble|Dunewhisper|Greatcanopy|Thornacre|Spicepeak|Blossomreach|Monsoon Tangle|Coralscatter)\b~u',
    'real time' => '~\b\d+(?:\.\d+)? ?(?:minutes?|hours|hrs?)\b|\b\d+h(?: ?\d+m)?\b|\bgame min\b|\bmin of\b~iu',   // the app counts sleeps; "30 min" of the game's own day is fine
    'removed system' => '~\bno-till\b|\bsoil grade|\bN[, ]+P (?:and|&) K\b|\bNPK\b|\bnitrogen\b|\bhired help|\bunstudied\b|\btreks?\b|\bregion seals?\b|\bmoisture\b|\bpH\b~u',
    'other players' => '~\b(?:(?:other|another|fellow) (?:players?|gnomes?)|multiplayer|leaderboard)\b~iu',
    'website word' => '~\b(?:browser|web ?site|sign[- ]?up|sign[- ]?in|log(?:ged)?[- ]?in|password|adverts?)\b~iu',
    'real-world place' => '~\b(?:(?:North |South |Central |Latin )?Americas?n?|Europe(?:an)?|Africa[n]?|Asian?|Australian?|Canad(?:a|ian)|Mexic(?:o|an)|Brazil(?:ian)?|Peru(?:vian)?|Andean|Andes|Japan(?:ese)?|Chin(?:a|ese)|India|Thai(?:land)?|Vietnam(?:ese)?|Korean?|Egypt(?:ian)?|Moroccan?|Ethiopian?|Nigerian?|Ital(?:y|ian)|Spain|Spanish|France|German(?:y)?|Scotland|Scottish|Ireland|Irish|England|English|Britain|British|Mediterranean|Caribbean|Jamaican?|Cuban?|Hawaii(?:an)?|Amazon|Siberian?|Himalayan?)\b~u',
];
/** Words that are the name of the plant, animal or dish itself, or plain English in that sentence. */
const FINE = '~Brussels sprouts?|(?:Easter|Savoy) \w+|English (?:ivy|lavender)~iu';

/** [kind, words around it] for each hit in a text. */
function lint_text(string $s): array
{
    $s = trim((string)preg_replace(['~\s+~u', FINE], [' ', ''], $s));
    $out = [];
    foreach (BAD as $kind => $re) if (preg_match_all($re, $s, $m, PREG_OFFSET_CAPTURE)) foreach ($m[0] as [$w, $at])
        $out[] = [$kind, mb_strcut($s, max(0, $at - 45), 45 + strlen($w) + 45)];
    return $out;
}

/** The words of a page: no script, no style, but the labels a screen reader or a long press shows. */
function lint_page(string $html): string
{
    $html = (string)preg_replace(['~<(script|style|template)\b.*?</\1>~s', '~<head\b.*?</head>~s'], ' ', $html);
    preg_match_all('~\s(?:alt|title|aria-label|placeholder|data-tip)="([^"]*)"~', $html, $m);
    return html_entity_decode(strip_tags((string)preg_replace('~<~', ' <', $html)) . ' ¦ ' . implode(' ¦ ', $m[1]), ENT_QUOTES);
}

/** One verdict for a look. $hits = [where, kind, words]; the same words on many pages count once. */
function lint_say(string $look, array $hits): void
{
    $seen = [];
    foreach ($hits as [$where, $kind, $words]) $seen[$kind . ': …' . $words . '…'][] = $where;
    $lines = [];
    foreach ($seen as $k => $w) $lines[] = $k . '  [' . $w[0] . (count($w) > 1 ? ' and ' . (count($w) - 1) . ' more' : '') . ']';
    $n = getenv('LINT_ALL') ? count($lines) : 40;
    ok($look, !$lines, count($lines) . " texts\n     " . implode("\n     ", array_slice($lines, 0, $n)) . (count($lines) > $n ? "\n     and " . (count($lines) - $n) . ' more' : ''));
}

// ---- 1. the letters and page texts in PHP
require_once APP_ROOT . '/includes/site_text.php';
foreach (['area_rebuild', 'stop_art', 'town_states', 'jigsaw', 'items', 'glossary', 'friends', 'tour'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$hits = [];
$eat = function (string $where, $v) use (&$eat, &$hits): void {
    if (is_array($v)) { foreach ($v as $k => $x) $eat($where . ' ' . $k, $x); return; }
    foreach (lint_text((string)$v) as [$k, $w]) $hits[] = [$where, $k, $w];
};
foreach (SITE_TEXTS as $k => $t) if (str_starts_with($k, 'guide.') && $k !== 'guide.title') $eat('SITE_TEXTS ' . $k, $t[2]);
foreach (['AREA_RB_BEATS', 'AREA_RB_BEAT_LETTERS', 'STOP_ART_WREN_LETTERS', 'TOWN_STATE_NAMES', 'TOWN_STORY_LINE', 'TOWN_WREN_ARRIVAL', 'JIGSAWS', 'ITEM_TRAIT_LINES', 'ITEM_FAMILY_LINES', 'ITEM_TOOLS5', 'GLOSSARY', 'TALK_LINES', 'TALK_LINES_MEND', 'TOUR_STEPS']
    as $c) if (defined($c)) $eat($c, constant($c));
lint_say('letters and page texts in PHP', $hits);
ok('every region has its four letters', !array_filter(R5, fn($c) => array_keys(AREA_RB_BEAT_LETTERS[$c] ?? []) !== array_keys(AREA_RB_BEATS)));

// ---- 2. the texts of a fresh save
$hits = [];
$skip = '~^(users|settings|sessions?|site_texts|.*_log|.*_tokens?|error.*|sqlite_.*|schema.*|pf_|admin.*|update_.*|pages|trek_.*)~';
foreach (q("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $tb) {
    if (preg_match($skip, $tb)) continue;   // the player's own rows, logs, and what the app never opens (account pages, treks)
    $rows = q('SELECT * FROM "' . $tb . '"')->fetchAll();
    foreach ($rows as $r) {
        if (isset($r['active']) && !(int)$r['active']) continue;
        foreach ($r as $col => $v) {
            if (!is_string($v) || !str_contains($v, ' ') || preg_match('~slug|_key$|^key$|ingredients|effects|real_~', (string)$col)) continue;
            foreach (lint_text($v) as [$k, $w]) $hits[] = [$tb . '.' . $col . ' ' . ($r['slug'] ?? $r['id'] ?? ''), $k, $w];
        }
    }
}
lint_say('texts of a fresh save', $hits);

// ---- 3. the pages
$max = (int)(getenv('LINT_MAX') ?: 160);
$root = dirname(APP_ROOT);
@mkdir($root . '/server'); copy(dirname(__DIR__) . '/android/server/router.php', $root . '/server/router.php');
$probe = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1); fclose($probe);
$srv = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', APP_ROOT, $root . '/server/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, APP_ROOT, ['GV_TOKEN' => 'abc123'] + getenv());
register_shutdown_function(static fn() => proc_terminate($srv));
$jar = ['gvapp' => 'abc123'];
$get = function (string $path) use ($port, &$jar): string {
    $ck = implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar));
    $body = (string)@file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => ['header' => "Cookie: $ck", 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20]]));
    foreach ($http_response_header ?? [] as $l) if (preg_match('~^Set-Cookie: ([^=]+)=([^;]*)~i', $l, $m)) $jar[$m[1]] = $m[2];
    return $body;
};
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$get('/app-enter');
$crawl = function (string $name) use ($get, $max): void {
    $queue = $seen = $per = $hits = [];
    foreach (glob(APP_ROOT . '/*.php') as $f) if (!in_array($b = basename($f), ['logout.php', 'install.php', 'sitemap.php', 'config.php'], true) && !solo_hide($b)) $queue[] = '/' . $b;
    for ($n = 0; $queue && $n < $max;) {
        $p = array_shift($queue); $base = (string)strtok($p, '?');
        if (isset($seen[$p]) || ($per[$base] ?? 0) >= 10 || in_array($base, ['/logout.php', '/install.php'], true) || solo_hide(ltrim($p, '/'))) continue;
        $seen[$p] = 1; $per[$base] = ($per[$base] ?? 0) + 1; $n++;
        $html = $get($p);
        if (!str_contains($html, '<body')) continue;
        foreach (lint_text(lint_page($html)) as [$k, $w]) $hits[] = [$p, $k, $w];
        preg_match_all('~<a\b[^>]*?\shref="([^"#]+)~', $html, $m);
        foreach (array_unique($m[1]) as $h) {
            $h = html_entity_decode($h, ENT_QUOTES);
            if ($h[0] === '?') $h = $base . $h; elseif (preg_match('~^[a-z]+:~i', $h)) continue; elseif ($h[0] !== '/') $h = '/' . $h;
            if (str_ends_with((string)strtok($h, '?'), '.php') && !isset($seen[$h])) $queue[] = $h;
        }
    }
    lint_say("$name: the words on $n addresses", $hits);
    ok("$name: enough was seen", $n >= min($max, 80), (string)$n);
};
$crawl('level 1');
foreach (['NA', 'NWE', 'CA'] as $c) mend_debug_set($uid, $c, 26, true);
q('UPDATE users SET level = 60, coins = 50000, energy = 40 WHERE id = ?', [$uid]);
$crawl('level 60');
rw_app_end();
