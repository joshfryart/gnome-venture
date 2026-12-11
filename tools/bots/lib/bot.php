<?php
// A bot: a session, a role, a sleep profile, a seed. It sees what a player sees (the pages' POST forms and messages, its own status row) and
// acts by POSTing to the same pages. All game time moves inside the game (the bot never writes to the database).
require_once __DIR__ . '/setup.php';
require_once __DIR__ . '/record.php';

final class GvbBot
{
    public int $n; public int $uid; public string $sid; public string $csrf; public string $ip; public string $name;
    public string $role; public string $profile; public int $seed; public string $root;
    public array $st = [];          // last status row (gvb_state)
    public array $mem = [];         // the role's own notes
    public int $reqn = 0; public int $rng; public int $secPerMin = 1;
    public bool $dead = false; public string $deadWhy = '';
    public ?GvbRec $rec = null;
    public array $last = [];        // last result

    public function __construct(array $j, string $role, string $profile, int $seed, string $root)
    {
        $this->n = (int)$j['n']; $this->uid = (int)$j['uid']; $this->sid = $j['sid']; $this->csrf = $j['csrf']; $this->ip = $j['ip']; $this->name = $j['name'];
        $this->role = $role; $this->profile = $profile; $this->seed = $seed; $this->root = $root; $this->rng = ($seed * 2654435761 + 12345) & 0x7FFFFFFF;
    }
    /** The bot's own seeded random (the parent never touches the game's generator). */
    public function rnd(int $n): int { $this->rng = ($this->rng * 1103515245 + 12345) & 0x7FFFFFFF; return $n > 0 ? intdiv($this->rng, 65536) % $n : 0; }
    public function pick(array $a) { return $a ? array_values($a)[$this->rnd(count($a))] : null; }
    public function tick(): int { return (int)($this->st['game_day'] ?? 0) * 1440 + (int)($this->st['game_minute'] ?? 360); }
    public function minute(): int { return (int)($this->st['game_minute'] ?? 360); }
    /** Days on the bot's clock since it started (06:00 of game day 0): the day number every file uses. */
    public function dayIndex(): int { return intdiv(max(0, $this->tick() - 360), 1440); }
    public function clock(): string { $m = $this->minute(); return sprintf('%02d:%02d', intdiv($m, 60) % 24, $m % 60) . ($m >= 1440 ? '+' . intdiv($m, 1440) . 'd' : ''); }
    /** The fake real clock: one real day per game day, a play session from 12:00 UTC at secPerMin real seconds per game minute. */
    public function now(): int { $t = max(0, $this->tick() - 360); $d = intdiv($t, 1440); return GVB_EPOCH + $d * 86400 + 43200 + ($t % 1440) * $this->secPerMin + ($this->reqn % 30) + ((($this->mem['skew'][0] ?? -1) === $d) ? (int)$this->mem['skew'][1] : 0); }
    /** Real seconds that pass with no game time (the bot sits over a jigsaw): the fake real clock of this bot moves on for the rest of the day. At most 3 hours a day. */
    public function spend(int $secs): bool { $d = $this->dayIndex(); $have = (($this->mem['skew'][0] ?? -1) === $d) ? (int)$this->mem['skew'][1] : 0; if ($have + $secs > 10800) return false; $this->mem['skew'] = [$d, $have + $secs]; return true; }
    public function emax(): int { return max(1, (int)($this->st['emax'] ?? $this->mem['emax'] ?? 10)); }
    public function energy(): int { return (int)($this->st['energy'] ?? 0); }
    public function coins(): int { return (int)($this->st['coins'] ?? 0); }
    public function level(): int { return (int)($this->st['level'] ?? 1); }
    public function onRoad(): bool { return !empty($this->st['exp']); }
    public function atHome(): bool { return !$this->onRoad() && (int)($this->st['location_id'] ?? 0) === (int)($this->st['home_village_id'] ?? -1); }

    private function req(string $page, ?array $post, array $o): array
    {
        $this->reqn++;
        return gvb_req($this->root, $page, $post, $o + ['sid' => $this->sid, 'uid' => $this->uid, 'ip' => $this->ip, 'now' => $this->now(), 'seed' => crc32($this->seed . ':' . $this->reqn)]);
    }
    private function absorb(array $req, array $res, string $key): void
    {
        $this->last = $res;
        if ($this->rec) { $this->rec->request($this); foreach ($res['errors'] ?? [] as $e) { $this->rec->error($this, $key, $req, $e); if ($this->rec->actionLog) $this->rec->log($this, '   ERROR ' . ($e['type'] ?? '') . ' ' . substr(str_replace("\n", ' ', (string)($e['msg'] ?? '')), 0, 300) . ' @' . ($e['file'] ?? '') . ':' . ($e['line'] ?? '')); } }
        if (!empty($res['csrf'])) $this->csrf = $res['csrf'];
        if (!empty($res['sid'])) $this->sid = $res['sid'];
        if (is_array($res['state'] ?? null) && $res['state']) {
            if ($this->rec && ($req['post'] ?? null) === null && $this->st) {   // Petals and XP that arrive on a page view (a prize, a reward claimed by opening a page): counted as "view"
                $dc = (int)($res['state']['coins'] ?? 0) - (int)($this->st['coins'] ?? 0); $dx = (int)($res['state']['xp'] ?? 0) - (int)($this->st['xp'] ?? 0);
                if ($dc !== 0 || $dx > 0) $this->rec->passive($this, $dc, $dx);
            }
            $this->st = $res['state'];
        }
        if (str_contains((string)($res['loc'] ?? ''), 'login.php')) { $this->dead = true; $this->deadWhy = 'logged out (sent to login.php) at ' . $key; }
    }
    /** GET a page: its forms come back in $res['forms']. */
    public function get(string $page, array $o = []): Generator
    {
        $req = $this->req($page, null, $o + ['forms' => 1]);
        $res = yield $req;
        $this->absorb($req, $res, 'view:' . strtok($page, '?'));
        if ($this->rec && $this->rec->actionLog) $this->rec->log($this, sprintf('%d %s GET %s -> %s%s forms=%d E%d P%d', $this->dayIndex(), $this->clock(), $page, $res['status'], $res['loc'] !== '' ? ' ' . $res['loc'] : '', count($res['forms'] ?? []), $this->energy(), $this->coins()));
        return $res;
    }
    /** POST an action. $key = "category:what" for the records. Returns the result with ['ok'] (no error message came back) and ['msg']. */
    public function post(string $page, array $fields, string $key, array $o = []): Generator
    {
        $b = $this->st; $at = $this->minute(); $t0 = $this->tick();
        $req = $this->req($page, $fields + ['csrf' => $this->csrf, '_n' => dechex($this->reqn)], $o);
        $res = yield $req;
        $this->absorb($req, $res, $key);
        $errs = array_values(array_filter($res['flash'] ?? [], fn($f) => $f[0] === 'err'));
        $oks = array_values(array_filter($res['flash'] ?? [], fn($f) => $f[0] !== 'err'));
        $ok = !$errs && ($res['status'] ?? 0) < 400 && empty($res['crash']);
        if (isset($res['json']) && is_array($res['json']) && array_key_exists('ok', $res['json'])) { $ok = (bool)$res['json']['ok']; if (!$ok) $errs[] = ['err', (string)($res['json']['message'] ?? $res['json']['msg'] ?? $res['json']['error'] ?? 'refused')]; }
        $msg = $errs ? $errs[0][1] : ($oks ? $oks[0][1] : '');
        if (!$ok && $msg === '') $msg = !empty($res['crash']) ? 'request crashed' : 'HTTP ' . ($res['status'] ?? '?');
        $d = [$this->energy() - (int)($b['energy'] ?? 0), $this->coins() - (int)($b['coins'] ?? 0), (int)($this->st['xp'] ?? 0) - (int)($b['xp'] ?? 0), $this->tick() - $t0, (int)($this->st['items'] ?? 0) - (int)($b['items'] ?? 0)];
        if ($this->rec) {
            if (empty($o['norec'])) $this->rec->action($this, $key, $ok, $d, $at, $msg);
            if ($this->rec->actionLog) { $pf = $fields; $this->rec->log($this, sprintf('%d %s POST %s %s %s -> %s %s | dE%+d dP%+d dXP%+d dMin%+d dIt%+d | %s', $b ? intdiv(max(0, $t0 - 360), 1440) : 0, sprintf('%02d:%02d', intdiv($at, 60) % 24, $at % 60), $key, $page, json_encode($pf, JSON_UNESCAPED_UNICODE), $ok ? 'ok' : 'REFUSED', $res['loc'] ?? '', $d[0], $d[1], $d[2], $d[3], $d[4], mb_substr($msg, 0, 140))); }
            $this->firsts($b);
        }
        return $res + ['ok' => $ok, 'msg' => $msg, 'd' => $d, 'oks' => array_column($oks, 1)];
    }
    /** Submit a parsed form (optionally with one of its buttons and extra fields). */
    public function submit(array $form, ?array $btn, string $key, array $extra = [], array $o = []): Generator
    {
        $f = $form['f']; unset($f['csrf'], $f['_n']);
        if ($btn && $btn[0] !== null && $btn[0] !== '') $f[$btn[0]] = $btn[1];
        return yield from $this->post($form['a'], $extra + $f, $key, $o);
    }
    /** Run a read-only helper inside a request child (after the game's bootstrap). */
    public function evalReq(string $fn, array $args = []): Generator
    {
        $req = $this->req('index.php', null, $args + ['eval' => $fn]);
        $res = yield $req;
        $this->absorb($req, $res, 'eval:' . $fn);
        return $res['eval'] ?? null;
    }
    private function firsts(array $before): void
    {
        $s = $this->st; $r = $this->rec;
        foreach ([5, 10, 20, 30, 40, 50] as $lv) if ((int)($s['level'] ?? 1) >= $lv && (int)($before['level'] ?? 1) < $lv) $r->first($this, 'level_' . $lv);
        if (($s['loc_region'] ?? 0) && ($before['loc_region'] ?? 0) && $s['loc_region'] !== $before['loc_region']) { $r->first($this, 'left_start_region', 'to region ' . $s['loc_region']); $r->first($this, 'region_' . $s['loc_region'], (string)$s['loc_name']); }
        if ((int)($s['mended'] ?? 0) > max(0, (int)($before['mended'] ?? 0))) { $r->first($this, 'stop_mended', (string)($s['loc_name'] ?? '')); }
        if (!empty($s['exp']) && empty($before['exp'])) { $k = $s['exp']['kind']; if ($k !== 'walk') $r->first($this, 'first_' . $k); else $r->first($this, 'first_road'); }
        if ((int)($s['stamps'] ?? 0) > (int)($before['stamps'] ?? 0)) $r->first($this, 'stamps_' . (int)$s['stamps']);
        if (($s['calling'] ?? '') !== '' && ($before['calling'] ?? '') === '') $r->first($this, 'calling', (string)$s['calling']);
    }
}

// ---- form helpers ---------------------------------------------------------------------------------------------------
/** Forms of a result posting to $page (prefix match on the action) whose hidden fields include $with; enabled buttons only unless $any. */
function gvb_forms(array $res, string $page, array $with = []): array
{
    $out = [];
    foreach ($res['forms'] ?? [] as $f) {
        if ($page !== '' && strtok($f['a'], '?') !== $page) continue;
        foreach ($with as $k => $v) { if (!array_key_exists($k, $f['f']) && !gvb_has_btn($f, $k, $v)) continue 2; if (array_key_exists($k, $f['f']) && $v !== null && $f['f'][$k] !== $v) continue 2; }
        $out[] = $f;
    }
    return $out;
}
function gvb_has_btn(array $f, string $name, ?string $value): bool { foreach ($f['b'] as $b) if ($b[0] === $name && ($value === null || $b[1] === $value) && !$b[3]) return true; return false; }
/** The enabled buttons of a form ([] when it has only disabled ones); a form with no button at all counts as one unnamed button. */
function gvb_btns(array $f): array { if (!$f['b']) return [[null, '', '', false]]; return array_values(array_filter($f['b'], fn($b) => !$b[3])); }
function gvb_btn(array $f, string $name, ?string $value = null): ?array { foreach ($f['b'] as $b) if ($b[0] === $name && ($value === null || $b[1] === $value) && !$b[3]) return $b; return null; }
/** A number written in a button label ("⚡2", "14 Petals"). */
function gvb_label_num(string $label, string $re): ?int { return preg_match($re, $label, $m) ? (int)str_replace(',', '', $m[1]) : null; }
