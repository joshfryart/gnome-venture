<?php
// What a world writes: days.csv (one row per bot per game day), firsts.csv, refusals.csv (counts per bot / action / reason / 10-day bucket),
// errors.csv (every PHP warning, exception or crashed request, capped per signature; errors_summary.csv has the full counts), stuck.csv, and
// optionally actions-<bot>.log (every request; the determinism proof and debugging). All state is serialisable for checkpoints.
final class GvbRec
{
    public string $dir; public int $world;
    public array $day = [];        // bot n => the running day row
    public array $firsts = [];     // bot n => [key => 1]
    public array $refusals = [];   // "bot|bucket|key|reason" => count
    public array $errsig = [];     // signature => count
    public array $coverage = [];   // action key => [ok, refused]
    public array $sys = [];        // bot n => [action key => times it went through] since the last systems.csv row (one row per bot per 30 days)
    public bool $actionLog = false;
    public int $errCap = 50;
    const DAY_COLS = ['world', 'bot', 'role', 'profile', 'seed', 'day', 'game_day', 'clock_end', 'level', 'xp', 'petals', 'energy_end', 'region', 'place', 'place_kind', 'on_road',
        'requests', 'actions_ok', 'refusals', 'energy_used', 'energy_gained', 'energy_wasted', 'sleeps', 'naps', 'sleep_how', 'bed_minutes', 'bedtime', 'tired_actions', 'tired_surcharge_est',
        'petals_in', 'petals_out', 'xp_gained', 'items_gained', 'items_used', 'fights_won', 'fights_lost', 'fights_fled', 'job_brings', 'job_works', 'stops_mended', 'stamps', 'almanac_pages',
        'useful_actions', 'minutes_by', 'actions_by', 'petals_in_by', 'petals_out_by',
        'xp_by', 'nap_energy', 'sleep_energy', 'rest_log', 'nap_refusals'];   // round 2: XP by source; energy from naps and from sleeps; every rest as kind@bed>wake+energy (n = nap, s = sleep; minutes of the game day, a wake of 360 = 06:00); naps the game refused
    const HOLD_COLS = ['marks', 'mark_uses', 'old_perks', 'adopted', 'founder_of_stops', 'stops_mended', 'meters_full', 'repairs', 'founder_of_landmarks', 'landmark_runs', 'hybrids', 'pals', 'pal_jobs', 'journey', 'calling_chapters', 'village_quests', 'jigsaw_done', 'garden_buildings', 'recipes', 'milestones', 'standing', 'standing_rows', 'seals'];

    public function __construct(string $dir, int $world) { $this->dir = $dir; $this->world = $world; }

    public function open(bool $fresh): void
    {
        if (!is_dir($this->dir)) mkdir($this->dir, 0777, true);
        $heads = ['days.csv' => self::DAY_COLS, 'firsts.csv' => ['world', 'bot', 'role', 'profile', 'seed', 'first', 'day', 'clock', 'detail'],
            'errors.csv' => ['world', 'bot', 'role', 'profile', 'seed', 'day', 'clock', 'action', 'page', 'post', 'type', 'message', 'file', 'line'],
            'stuck.csv' => ['world', 'bot', 'role', 'profile', 'seed', 'day', 'why', 'energy', 'petals', 'place', 'detail'],
            'sleeps.csv' => ['world', 'bot', 'role', 'profile', 'seed', 'day', 'how', 'bed_minute', 'bed_clock', 'energy_before', 'energy_max', 'stated', 'stated_pct', 'energy_after', 'floor_rule_min', 'check'],
            'systems.csv' => ['world', 'bot', 'role', 'profile', 'seed', 'day_from', 'day_to', 'level', 'systems_touched', 'actions'],
            'holdings.csv' => array_merge(['world', 'bot', 'role', 'profile', 'seed', 'day', 'level'], self::HOLD_COLS)];
        foreach ($heads as $f => $cols) if ($fresh || !is_file($this->dir . '/' . $f)) file_put_contents($this->dir . '/' . $f, implode(',', $cols) . "\n");
    }
    public static function csv(array $row): string { return implode(',', array_map(function ($v) { $v = (string)$v; return preg_match('/[",\n\r]/', $v) ? '"' . str_replace(['"', "\n", "\r"], ['""', ' ', ' '], $v) . '"' : $v; }, $row)) . "\n"; }
    private function put(string $f, array $row): void { file_put_contents($this->dir . '/' . $f, self::csv($row), FILE_APPEND); }
    public function sizes(): array { $o = []; foreach (['days.csv', 'firsts.csv', 'errors.csv', 'stuck.csv', 'sleeps.csv', 'systems.csv', 'holdings.csv'] as $f) { clearstatcache(true, $this->dir . '/' . $f); $o[$f] = filesize($this->dir . '/' . $f); } foreach (glob($this->dir . '/actions-*.log') ?: [] as $p) { clearstatcache(true, $p); $o[basename($p)] = filesize($p); } return $o; }
    public function truncateTo(array $sizes): void { foreach ($sizes as $f => $n) { $h = fopen($this->dir . '/' . $f, 'c+'); ftruncate($h, $n); fclose($h); } }

    private function &row(GvbBot $b): array
    {
        if (!isset($this->day[$b->n])) $this->day[$b->n] = ['requests' => 0, 'ok' => 0, 'ref' => 0, 'eu' => 0, 'eg' => 0, 'ew' => 0, 'sl' => 0, 'nap' => 0, 'how' => [], 'bed' => 0, 'bedtime' => '', 'ta' => 0, 'ts' => 0, 'pin' => 0, 'pout' => 0, 'xp' => 0, 'ig' => 0, 'iu' => 0,
            'fw' => 0, 'fl' => 0, 'ff' => 0, 'jb' => 0, 'jw' => 0, 'useful' => 0, 'min' => [], 'act' => [], 'pinb' => [], 'poutb' => [], 'xpb' => [], 'en' => 0, 'es' => 0, 'rl' => [], 'nr' => 0];
        return $this->day[$b->n];
    }
    public function request(GvbBot $b): void { $r = &$this->row($b); $r['requests']++; }

    /** One finished action (a POST). $d = [dEnergy, dPetals, dXp, dMinutes, dItems], $at = minute of day it started. */
    public function action(GvbBot $b, string $key, bool $ok, array $d, int $at, string $msg): void
    {
        $r = &$this->row($b); $cat = strtok($key, ':');
        [$de, $dc, $dx, $dm, $di] = $d;
        if ($ok) { $r['ok']++; if (!in_array($cat, ['sleep', 'nav', 'ui'], true)) $r['useful']++; $this->sys[$b->n][$key] = ($this->sys[$b->n][$key] ?? 0) + 1; } else $r['ref']++;
        $this->coverage[$key][$ok ? 0 : 1] = ($this->coverage[$key][$ok ? 0 : 1] ?? 0) + 1;
        $r['act'][$cat] = ($r['act'][$cat] ?? 0) + 1;
        if ($dm > 0 && $cat !== 'sleep') $r['min'][$cat] = ($r['min'][$cat] ?? 0) + $dm;
        if ($cat !== 'sleep') { if ($de < 0) $r['eu'] -= $de; elseif ($de > 0) $r['eg'] += $de; }
        if ($dc > 0) { $r['pin'] += $dc; $r['pinb'][$cat] = ($r['pinb'][$cat] ?? 0) + $dc; } elseif ($dc < 0) { $r['pout'] -= $dc; $r['poutb'][$cat] = ($r['poutb'][$cat] ?? 0) - $dc; }
        if ($dx > 0) { $r['xp'] += $dx; $r['xpb'][$cat] = ($r['xpb'][$cat] ?? 0) + $dx; }
        if ($di > 0) $r['ig'] += $di; elseif ($di < 0) $r['iu'] -= $di;
        if ($at >= 1320 && $de < 0 && $cat !== 'sleep') { $pct = (intdiv($at - 1320, 60) + 1) * 10; $base = (int)round(-$de * 100 / (100 + $pct)); $r['ta']++; $r['ts'] += max(0, -$de - $base); }
        if (!$ok) {
            $reason = preg_replace('~\d+~', '#', mb_substr($msg, 0, 90));
            $k = $b->n . '|' . intdiv($b->dayIndex(), 10) * 10 . '|' . $key . '|' . $reason;
            $this->refusals[$k] = ($this->refusals[$k] ?? 0) + 1;
        }
    }
    /** Petals or XP that changed on a GET (no action of the bot's): kept in the day's totals under "view". */
    public function passive(GvbBot $b, int $dc, int $dx): void
    {
        $r = &$this->row($b);
        if ($dc > 0) { $r['pin'] += $dc; $r['pinb']['view'] = ($r['pinb']['view'] ?? 0) + $dc; } elseif ($dc < 0) { $r['pout'] -= $dc; $r['poutb']['view'] = ($r['poutb']['view'] ?? 0) - $dc; }
        if ($dx > 0) { $r['xp'] += $dx; $r['xpb']['view'] = ($r['xpb']['view'] ?? 0) + $dx; }
    }
    public function sleep(GvbBot $b, string $how, bool $nap, int $energyBefore, int $energyAfter, int $minutes, int $at): void
    {
        $r = &$this->row($b);
        $gain = max(0, $energyAfter - $energyBefore);
        if ($nap) { $r['nap']++; $r['eg'] += $gain; $r['en'] += $gain; }
        else { $r['sl']++; $r['ew'] += $energyBefore; $r['es'] += $gain; $r['bed'] += $minutes; $r['bedtime'] = sprintf('%02d:%02d', intdiv($at, 60) % 24, $at % 60) . ($at >= 1440 ? '+' . intdiv($at, 1440) . 'd' : ''); }
        $r['how'][$how] = 1;
        if (count($r['rl']) < 40) $r['rl'][] = ($nap ? 'n' : 's') . '@' . $at . '>' . $b->minute() . '+' . $gain;
    }
    /** One row per night's sleep (round 3): energy before, what the game said the sleep gave, energy after, and the least the floor rule allows
     *  (energy becomes at least share x max, never lowered). stated_pct: 100 when the game's line names no share (a full night); check = ok | LOW. */
    public function sleepRow(GvbBot $b, string $how, int $at, int $e0, int $e1, int $max, string $msg): void
    {
        $pct = preg_match('~about (\d+)% of a full rest~', $msg, $m) ? (int)$m[1] : (preg_match('~no night left|no energy or health back~i', $msg) ? 0 : ($msg === '' ? -1 : 100));
        $min = $pct < 0 ? '' : max($e0, (int)floor($max * $pct / 100));
        $this->put('sleeps.csv', [$this->world, $b->n, $b->role, $b->profile, $b->seed, $b->dayIndex(), $how, $at, sprintf('%02d:%02d', intdiv($at, 60) % 24, $at % 60), $e0, $max, mb_substr(str_replace(["\n", ','], ' ', $msg), 0, 90), $pct < 0 ? '' : $pct, $e1, $min, $min === '' ? '' : ($e1 >= $min ? 'ok' : 'LOW')]);
    }
    public function count(GvbBot $b, string $what, int $n = 1): void { $r = &$this->row($b); $r[$what] = ($r[$what] ?? 0) + $n; }

    public function first(GvbBot $b, string $key, string $detail = ''): void
    {
        if (isset($this->firsts[$b->n][$key])) return;
        $this->firsts[$b->n][$key] = 1;
        $this->put('firsts.csv', [$this->world, $b->n, $b->role, $b->profile, $b->seed, $key, $b->dayIndex(), $b->clock(), $detail]);
    }
    public function error(GvbBot $b, string $action, array $req, array $e): void
    {
        $sig = ($e['type'] ?? '') . '|' . ($e['file'] ?? '') . '|' . ($e['line'] ?? '') . '|' . preg_replace('~\d+~', '#', substr((string)($e['msg'] ?? ''), 0, 120));
        $this->errsig[$sig] = ($this->errsig[$sig] ?? 0) + 1;
        if ($this->errsig[$sig] > $this->errCap) return;
        $post = $req['post'] ?? null; if (is_array($post)) unset($post['csrf'], $post['_n']);
        $this->put('errors.csv', [$this->world, $b->n, $b->role, $b->profile, $b->seed, $b->dayIndex(), $b->clock(), $action, ($req['page'] ?? '') . (!empty($req['get']) ? '?' . http_build_query($req['get']) : ''), $post === null ? '' : substr(json_encode($post), 0, 300), $e['type'] ?? '', substr((string)($e['msg'] ?? ''), 0, 500), $e['file'] ?? '', $e['line'] ?? '']);
    }
    public function stuck(GvbBot $b, string $why, string $detail = ''): void
    {
        $this->put('stuck.csv', [$this->world, $b->n, $b->role, $b->profile, $b->seed, $b->dayIndex(), $why, $b->st['energy'] ?? '', $b->st['coins'] ?? '', $b->st['loc_name'] ?? '', $detail]);
    }
    public function log(GvbBot $b, string $line): void
    {
        if ($this->actionLog) file_put_contents($this->dir . '/actions-' . $b->n . '.log', $line . "\n", FILE_APPEND);
    }
    /** Close a bot's day row. */
    public function endDay(GvbBot $b, int $day): void
    {
        $r = $this->row($b); unset($this->day[$b->n]);
        $kv = function (array $a): string { ksort($a); $o = []; foreach ($a as $k => $v) $o[] = $k . '=' . $v; return implode(';', $o); };
        $s = $b->st;
        if ($r['useful'] === 0) $this->stuck($b, 'no useful action all day', 'requests ' . $r['requests'] . ', refusals ' . $r['ref']);
        $this->put('days.csv', [$this->world, $b->n, $b->role, $b->profile, $b->seed, $day, $s['game_day'] ?? '', $b->clock(), $s['level'] ?? '', $s['xp'] ?? '', $s['coins'] ?? '', $s['energy'] ?? '', $s['loc_region'] ?? '', $s['loc_name'] ?? '', $s['loc_kind'] ?? '', empty($s['exp']) ? 0 : 1,
            $r['requests'], $r['ok'], $r['ref'], $r['eu'], $r['eg'], $r['ew'], $r['sl'], $r['nap'], implode('+', array_keys($r['how'])), $r['bed'], $r['bedtime'], $r['ta'], $r['ts'],
            $r['pin'], $r['pout'], $r['xp'], $r['ig'], $r['iu'], $r['fw'], $r['fl'], $r['ff'], $r['jb'], $r['jw'], $s['mended'] ?? '', $s['stamps'] ?? '', $s['pages'] ?? '',
            $r['useful'], $kv($r['min']), $kv($r['act']), $kv($r['pinb']), $kv($r['poutb']),
            $kv($r['xpb']), $r['en'], $r['es'], implode(' ', $r['rl']), $r['nr']]);
        if (($day + 1) % 30 === 0) $this->flushSystems($b, $day);
    }
    /** One row: every kind of action that went through for this bot since the last row (30 game days). */
    public function flushSystems(GvbBot $b, int $day): void
    {
        $a = $this->sys[$b->n] ?? []; unset($this->sys[$b->n]);
        ksort($a); $sysn = []; foreach ($a as $k => $n) { $c = strtok($k, ':'); $sysn[$c] = 1; }
        $o = []; foreach ($a as $k => $n) $o[] = $k . '=' . $n;
        $this->put('systems.csv', [$this->world, $b->n, $b->role, $b->profile, $b->seed, intdiv($day, 30) * 30, $day, $b->st['level'] ?? '', implode(' ', array_keys($sysn)), implode(';', $o)]);
    }
    public function holdings(GvbBot $b, int $day, array $h): void
    {
        $row = [$this->world, $b->n, $b->role, $b->profile, $b->seed, $day, $b->st['level'] ?? ''];
        foreach (self::HOLD_COLS as $c) $row[] = $h[$c] ?? '';
        $this->put('holdings.csv', $row);
    }
    /** Files rewritten whole at every checkpoint and at the end. */
    public function writeAggregates(array $bots): void
    {
        $h = fopen($this->dir . '/refusals.csv', 'w'); fwrite($h, "world,bot,role,profile,seed,day_from,action,reason,count\n");
        ksort($this->refusals);
        foreach ($this->refusals as $k => $n) { [$bn, $bucket, $key, $reason] = explode('|', $k, 4); $b = $bots[(int)$bn]; fwrite($h, self::csv([$this->world, $bn, $b->role, $b->profile, $b->seed, $bucket, $key, $reason, $n])); }
        fclose($h);
        $h = fopen($this->dir . '/errors_summary.csv', 'w'); fwrite($h, "world,count,type,file,line,message\n");
        arsort($this->errsig);
        foreach ($this->errsig as $sig => $n) { [$t, $f, $l, $m] = explode('|', $sig, 4); fwrite($h, self::csv([$this->world, $n, $t, $f, $l, $m])); }
        fclose($h);
        $h = fopen($this->dir . '/coverage.csv', 'w'); fwrite($h, "world,action,ok,refused\n");
        ksort($this->coverage);
        foreach ($this->coverage as $k => $c) fwrite($h, self::csv([$this->world, $k, $c[0] ?? 0, $c[1] ?? 0]));
        fclose($h);
    }
}
