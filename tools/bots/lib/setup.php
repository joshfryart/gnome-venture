<?php
// World building: template (copy + install), then the bots join through the game's own register and welcome pages.
require_once __DIR__ . '/prep.php';
require_once __DIR__ . '/browser.php';

const GVB_EPOCH = 1797033600;   // 2026-12-12 00:00:00 UTC: the fake "real" clock starts here in every world (06:00 of game day 0 = epoch + 6 h)
const GVB_BLOCKED_PAGES = ['account.php', 'reset.php', 'logout.php', 'login.php', 'register.php', 'feedback.php', 'report.php', 'modtools.php', 'unsub.php', 'forgot.php', 'install.php', 'verify.php', 'sso_issue.php'];

/** A request array for a world. */
function gvb_req(string $root, string $page, ?array $post = null, array $o = []): array
{
    static $n = 0; $n++;
    $get = [];
    if (str_contains($page, '?')) { [$page, $qs] = explode('?', $page, 2); parse_str($qs, $get); }
    return ['root' => $root, 'page' => $page, 'get' => ($o['get'] ?? []) + $get, 'post' => $post, 'now' => $o['now'] ?? GVB_EPOCH, 'seed' => $o['seed'] ?? $n] + $o;
}

/** Generator: install the game in $root (fresh SQLite). Deterministic: fixed clock and seeds. */
function gvb_install(string $root): Generator
{
    @unlink($root . '/config.php');
    $o = ['sid' => 'install', 'forms' => 1, 'now' => GVB_EPOCH - 3600];
    $r = yield gvb_req($root, 'install.php', null, $o + ['seed' => 101]);
    $csrf = ''; foreach ($r['forms'] as $f) if (isset($f['f']['csrf'])) $csrf = $f['f']['csrf'];
    $r = yield gvb_req($root, 'install.php', ['csrf' => $csrf, 'driver' => 'sqlite', 'site_name' => 'Gnome Venture', 'base_url' => '', 'admin_user' => 'admin', 'admin_email' => 'a@b.local', 'admin_pass' => 'TestPassword123', 'admin_pass2' => 'TestPassword123'], $o + ['seed' => 102, 'html' => 1]);
    if (!str_contains((string)($r['html'] ?? ''), 'All planted')) throw new RuntimeException('install failed: ' . substr(strip_tags((string)($r['html'] ?? '')), 0, 800) . json_encode($r['errors']));
    // first page loads run the boot steps (as the first visitor's would)
    $r = yield gvb_req($root, 'index.php', null, ['sid' => 'install', 'now' => GVB_EPOCH - 3000, 'seed' => 103]);
    $r2 = yield gvb_req($root, 'index.php', null, ['sid' => 'install', 'now' => GVB_EPOCH - 2900, 'seed' => 104]);
    return ['errors' => array_merge($r['errors'], $r2['errors'])];
}

/** Generator: one bot joins: register.php, then welcome.php (gnome, village, garden). Returns ['uid','sid','csrf','state'] . */
function gvb_join(string $root, int $n, string $name, int $now): Generator
{
    $sid = 'bot' . $n; $o = ['sid' => $sid, 'forms' => 1, 'now' => $now, 'ip' => '10.9.' . intdiv($n, 200) . '.' . (1 + $n % 200)];
    $seed = 5000 + $n * 20;
    $form = function (array $r, callable $want): ?array { foreach ($r['forms'] as $f) if ($want($f)) return $f; return null; };
    $r = yield gvb_req($root, 'register.php', null, $o + ['seed' => $seed++]);
    $f = $form($r, fn($f) => isset($f['in']['username'])) ?? throw new RuntimeException('no register form');
    $r = yield gvb_req($root, 'register.php', $f['f'] + ['username' => $name, 'email' => $name . '@bots.local', 'password' => 'BotPass123!x', 'password2' => 'BotPass123!x', 'rules' => '1', 'age' => '1'], $o + ['seed' => $seed++]);
    if (!str_contains($r['loc'], 'welcome.php')) throw new RuntimeException("register $name: " . json_encode([$r['loc'], $r['flash'], $r['errors']]));
    $sid = $r['sid']; $o['sid'] = $sid;   // logging in gives a new session id (the cookie a browser would get back)
    $r = yield gvb_req($root, 'welcome.php', null, $o + ['seed' => $seed++]);
    $f = $form($r, fn($f) => ($f['f']['do'] ?? '') === 'gnome') ?? throw new RuntimeException('no gnome form');
    $hat = $f['sel']['hat'][$n % max(1, count($f['sel']['hat'] ?? [1]))] ?? '#2e7d4f'; $beard = $f['sel']['beard'][$n % max(1, count($f['sel']['beard'] ?? [1]))] ?? '#b5651d';
    $r = yield gvb_req($root, 'welcome.php', ['gnome_name' => 'Bot ' . chr(65 + intdiv($n, 26) % 26) . chr(97 + $n % 26) . strtr((string)$n, '0123456789', 'abcdefghij'), 'hat' => $hat, 'beard' => $beard] + $f['f'], $o + ['seed' => $seed++]);
    $r = yield gvb_req($root, 'welcome.php?step=place', null, $o + ['seed' => $seed++]);
    $f = $form($r, fn($f) => ($f['f']['do'] ?? '') === 'place') ?? throw new RuntimeException('no place form: ' . json_encode($r['flash']));
    $vs = $f['sel']['village_id'] ?? []; if (!$vs) throw new RuntimeException('no start villages offered');
    $r = yield gvb_req($root, 'welcome.php', ['village_id' => $vs[$n % count($vs)]] + $f['f'], $o + ['seed' => $seed++]);
    $r = yield gvb_req($root, 'welcome.php?step=garden', null, $o + ['seed' => $seed++]);
    $f = $form($r, fn($f) => ($f['f']['do'] ?? '') === 'finish') ?? throw new RuntimeException('no finish form: ' . json_encode($r['flash']));
    $r = yield gvb_req($root, 'welcome.php', ['garden_name' => ucfirst($name) . ' Patch'] + $f['f'], $o + ['seed' => $seed++]);
    $r = yield ['root' => $root, 'page' => 'index.php', 'get' => [], 'post' => null, 'now' => $now, 'seed' => $seed++, 'sid' => $sid, 'eval' => 'gvb_eval_whoami'];
    $uid = (int)($r['eval']['uid'] ?? 0);
    if (!$uid || empty($r['eval']['onboarded'])) throw new RuntimeException("join $name failed: " . json_encode([$r['eval'] ?? null, $r['errors']]));
    return ['uid' => $uid, 'sid' => $sid, 'csrf' => $r['csrf'], 'name' => $name, 'ip' => $o['ip'], 'n' => $n];
}
function gvb_eval_whoami(array $req): array { $u = current_user(); return $u ? ['uid' => (int)$u['id'], 'onboarded' => (int)$u['onboarded']] : []; }
