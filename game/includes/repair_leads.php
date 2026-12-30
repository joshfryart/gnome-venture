<?php
declare(strict_types=1);
/**
 * 2.9.90 rebuild the area, repair leads (claude/plan-rebuild-final.md section 9).
 * A lead is always a database row: a townsfolk row of `npcs` or a villager row of `stop_folk`. The story cast are not rows: they are never a
 * lead and may only be quoted inside a line of data/area_leads.txt. Lines live in data/repair_lines.txt (the stop's mender, by the Repairs bar)
 * and data/area_leads.txt (story beats of an area's parts); neither file names a lead.
 *   Stop mender: the stop's first active villager in slot order (none = no line).
 *   Area lead:   the giver of the area's first chapter that has one, when that slug is a row of npcs; else the mender of the area's lowest-id village.
 *   Part lead:   the chapter's giver when it resolves; else the mender of the lowest-id village of the chapter's zone; zone 0, town, havens: the area lead.
 * Section 4 contract: lead_part_html() (area_rebuild.php parts list), lead_stop_line() (stop_folk.php stop_chat_line).
 * Calls into other build tasks' files (repair_needs.php, area_rebuild.php) are guarded: a missing file = that part of the line is left out.
 */

require_once __DIR__ . '/stops.php';
require_once __DIR__ . '/stop_folk.php';
require_once __DIR__ . '/stop_marks.php';

/** Lines and beats only with repair_leads_on 1 and Lasting marks on. */
function lead_on(): bool
{
    return setting('repair_leads_on') === '1' && function_exists('stop_marks_on') && stop_marks_on();
}

/** Are places mended step by step (includes/mend.php)? */
function lead_mends(): bool
{
    return rw_fn('mend_on') && mend_on();
}

// ---------------------------------------------------------------- the data files

/** data/repair_lines.txt: [[state, personality, line], ...]. */
function lead_stop_lines(): array
{
    static $rows = null;
    if ($rows !== null) return $rows;
    $rows = [];
    foreach (stops_file_rows('repair_lines.txt') as $r) if (count($r) >= 3 && in_array($r[0], LEAD_STATES, true) && $r[2] !== '') $rows[] = [$r[0], $r[1], $r[2]];
    return $rows;
}

const LEAD_STATES = ['low', 'held', 'paid', 'work', 'done'];

/** data/area_leads.txt: ["code|part|beat" => line]. */
function lead_beat_lines(): array
{
    static $rows = null;
    if ($rows !== null) return $rows;
    $rows = [];
    foreach (stops_file_rows('area_leads.txt') as $r) {
        if (count($r) < 4 || $r[3] === '' || (int)$r[2] < 1 || (int)$r[2] > 5) continue;
        $rows[$r[0] . '|' . $r[1] . '|' . (int)$r[2]] ??= $r[3];
    }
    return $rows;
}

/** The line of a beat: area + part, area + kind (chapter, town, haven), then * + kind, then area + *. '' = none. */
function lead_beat_text(string $code, string $part, string $kind, int $beat): string
{
    $L = lead_beat_lines();
    foreach ([$code . '|' . $part, $code . '|' . $kind, '*|' . $kind, $code . '|*'] as $k) if (isset($L[$k . '|' . $beat])) return $L[$k . '|' . $beat];
    return '';
}

// ---------------------------------------------------------------- who the leads are (rows only)

/** A stop's mender: its first active villager in slot order, as a lead, or null. */
function lead_mender(array $loc): ?array
{
    if (($loc['kind'] ?? '') !== 'village') return null;
    $folk = stop_folk_of($loc);
    return $folk ? lead_from_folk($folk[0], $loc) : null;
}

function lead_from_folk(array $f, array $loc): array
{
    return ['kind' => 'folk', 'id' => (int)$f['id'], 'name' => (string)$f['name'], 'species' => (string)$f['species'],
        'personality' => (string)$f['personality'], 'loc_id' => (int)$loc['id'], 'place' => (string)$loc['name']];
}

/** An npcs row by slug, as a lead, or null when the slug does not resolve (or the row is off). */
function lead_npc(string $slug): ?array
{
    if ($slug === '' || $slug === '-') return null;
    $n = q_one('SELECT * FROM npcs WHERE slug = ? AND active = 1', [$slug]);
    return $n ? ['kind' => 'npc', 'id' => (int)$n['id'], 'name' => (string)$n['name'], 'species' => (string)($n['species'] ?? ''),
        'personality' => (string)($n['personality'] ?? ''), 'slug' => (string)$n['slug']] : null;
}

/** The chapters in play of an area, in order (the journey's own list). */
function lead_chapters(int $rid): array
{
    require_once __DIR__ . '/journey.php';
    return array_values(array_filter(journey_chapters(), fn($c) => (int)$c['region_id'] === $rid));
}

/** The mender of the lowest-id village of an area (of one zone when $zone > 0). Null when there is no such village or no active villager. */
function lead_village_mender(int $rid, int $zone = 0): ?array
{
    $loc = $zone > 0
        ? q_one("SELECT l.* FROM locations l JOIN zones z ON z.id = l.zone_id WHERE l.region_id = ? AND l.kind = 'village' AND z.zone_num = ? ORDER BY l.id LIMIT 1", [$rid, $zone])
        : q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'village' ORDER BY id LIMIT 1", [$rid]);
    return $loc ? lead_mender($loc) : null;
}

/** The area lead. */
function lead_area(int $rid): ?array
{
    if (lead_mends() && ($code = mend_code($rid)) !== '' && ($l = lead_npc(R5_LEAD[$code]))) return $l;
    foreach (lead_chapters($rid) as $ch) {
        if ((string)($ch['npc_slug'] ?? '') === '') continue;
        if ($l = lead_npc((string)$ch['npc_slug'])) return $l;
        break;   // the first chapter that has a giver decides; a slug that does not resolve falls to the mender
    }
    return lead_village_mender($rid);
}

/**
 * What a part string names: ['type' => chapter|town|haven, 'ch' => chapter row, 'loc' => location row] or null.
 * $part: a chapter slug of the area, 'town', or a haven of the area (its slug or id, "haven:" before it allowed).
 */
function lead_part_of(int $rid, string $part): ?array
{
    if ($part === 'town') {
        $t = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$rid]);
        return ['type' => 'town', 'ch' => null, 'loc' => $t ?: null];
    }
    foreach (lead_chapters($rid) as $ch) if ((string)$ch['slug'] === $part) return ['type' => 'chapter', 'ch' => $ch, 'loc' => null];
    $h = preg_replace('/^haven:/', '', $part);
    $loc = ctype_digit($h) ? q_one("SELECT * FROM locations WHERE id = ? AND region_id = ? AND kind = 'haven'", [(int)$h, $rid])
        : q_one("SELECT * FROM locations WHERE slug = ? AND region_id = ? AND kind = 'haven'", [$h, $rid]);
    return $loc ? ['type' => 'haven', 'ch' => null, 'loc' => $loc] : null;
}

/** The lead of one part of an area (section 9 table). */
function lead_part(int $rid, string $part): ?array
{
    $p = lead_part_of($rid, $part);
    if (!$p || $p['type'] !== 'chapter') return lead_area($rid);
    $ch = $p['ch'];
    if ($l = lead_npc((string)($ch['npc_slug'] ?? ''))) return $l;
    $zone = (int)($ch['zone_num'] ?? 0);
    return ($zone > 0 ? lead_village_mender($rid, $zone) : null) ?? lead_area($rid);
}

/** A stop_folk lead who is away today (visiting family, or out on their rounds) says nothing. */
function lead_away(array $lead): bool
{
    if ($lead['kind'] !== 'folk') return false;
    $k = 's' . (int)$lead['id'];
    if (rw_fn('folk_stays') && ($f = q_one('SELECT * FROM stop_folk WHERE id = ?', [(int)$lead['id']])) && folk_stays($f)) return false;   // holding up the roof
    return (function_exists('gclock_npc_away') && gclock_npc_away($k)) || (function_exists('npc_cw_out') && npc_cw_out($k));
}

// ---------------------------------------------------------------- the stop line (stop_chat_line hook)

/** The crate a gate waits for, as text ("3 Birch Log, 1 Timber Plank"), from repair_gate_state()'s needs (any of the usual shapes). */
function lead_needs_text(array $needs): string
{
    $out = [];
    foreach ($needs as $k => $n) {
        if (is_string($n)) { $out[] = $n; continue; }
        if (is_int($n) && is_string($k)) { $out[] = $n . ' ' . $k; continue; }
        if (!is_array($n)) continue;
        $name = (string)($n['name'] ?? $n['label'] ?? $n['item'] ?? (is_string($n[0] ?? null) ? $n[0] : ''));
        $qty = (int)($n['qty'] ?? $n['need'] ?? $n['n'] ?? (is_numeric($n[1] ?? null) ? $n[1] : 0));
        if ($name !== '') $out[] = ($qty > 0 ? $qty . ' ' : '') . $name;
    }
    return implode(', ', $out);
}

/** The needs of the next step at a place that are not in the satchel yet, as text ("3 Birch Log"). '' = nothing missing, or nothing asked. */
function lead_mend_need(int $uid, int $locId): string
{
    $s = mend_state($uid, $locId);
    foreach ($s['steps'] as $st) {
        $short = array_filter($st['needs'], fn(array $n): bool => $n[2] < $n[1]);
        if ($short) return implode(', ', array_map(fn(array $n): string => $n[1] . ' ' . mend_need_name((string)$n[0]) . ' (you have ' . (int)$n[2] . ')', $short));
    }
    return '';
}

/** The same for a region: the first place of it, in order, that lacks something. */
function lead_region_need(int $uid, string $code): string
{
    foreach (mend_places_of($code) as $id => $loc) {
        if (count(mend_done($uid, $loc, mend_place($loc))) < mend_place($loc)['steps'] && ($t = lead_mend_need($uid, (int)$id)) !== '') return $t . ' for ' . $loc['name'];
    }
    return '';
}

/** lead_stop_state() while places are mended: by the steps of a mend place, by the region's look for a hamlet. Null = neither. */
function lead_mend_state(int $uid, array $loc): ?array
{
    if (!lead_mends()) return null;
    if (mend_hamlet($loc) !== '') return [['ruin' => 'low', 'work' => 'work', 'fixed' => 'done'][mend_region_look($uid, mend_hamlet($loc))], ''];
    if (!($p = mend_stop($loc))) return null;
    $done = mend_done($uid, $loc, $p);
    if (count($done) >= $p['steps']) return ['done', ''];
    if (!$done) return ['low', ''];
    $need = (string)preg_replace('/ \(you have \d+\)/', '', lead_mend_need($uid, (int)$loc['id']));
    if ($need !== '') return ['held', $need];
    return [$done === ['clear'] && stop_job_raw($uid, (int)$loc['id'])['brought'] ? 'paid' : 'work', ''];
}

/** What the mender of a village has to say for themselves: their line before the one they wait for is home, their line after (data/mend_home.txt). '' = none, or nothing done yet. */
function lead_own_line(int $uid, array $loc): string
{
    if (!lead_mends() || !($p = mend_stop($loc)) || $p['steps'] < 4) return '';
    $done = mend_done($uid, $loc, $p);
    return $done ? (string)mend_home($loc)[in_array('home', $done, true) ? 'after' : 'before'] : '';
}

/** [state, item text] of a village's Repairs bar for a gnome: low, held, paid, work or done. */
function lead_stop_state(int $uid, array $loc): array
{
    if ($m = lead_mend_state($uid, $loc)) return $m;
    $lid = (int)$loc['id'];
    if (isset(mark_latched($uid, $lid)['repairs'])) return ['done', ''];
    $bar = mark_bar_get($uid, $lid, 'repairs');
    if (function_exists('mark_job_place') && mark_job_place($loc) && ($ju = q_one('SELECT * FROM users WHERE id = ?', [$uid])) && ($js = stop_job_state($ju, $loc)) && !$js['done'] && !$js['landmark']) {
        // stop jobs: the mender talks about the repair job. held = the stage's materials are not handed over yet ({item} = what it needs);
        // paid = they were handed over today and no work is done yet; else low / work by the bar, as before
        if (!$js['brought']) { $item = lead_needs_text((array)$js['needs']); return ['held', $item !== '' ? $item : 'the materials']; }
        if ((int)$js['units'] === 0 && q_val("SELECT 1 FROM stop_log WHERE user_id = ? AND location_id = ? AND day = ? AND act = 'job_bring' LIMIT 1", [$uid, $lid, gclock_my_date()])) return ['paid', ''];
        return [$bar >= 34 ? 'work' : 'low', ''];
    }
    if (function_exists('rb_fn') && rb_fn('repair_needs', 'repair_gate_state') && function_exists('repair_gates_on') && repair_gates_on()) {
        $s = repair_gate_state($uid, $loc);
        $paid = (int)($s['paid'] ?? $s[0] ?? 0);
        if ((int)($s['held'] ?? $s[2] ?? 0) === 1) {
            $item = lead_needs_text((array)($s['needs'] ?? $s[4] ?? []));
            return ['held', $item !== '' ? $item : 'the crate'];
        }
        if ($paid > 0 && $paid < 100 && $bar >= $paid && $bar < $paid + 5) return ['paid', ''];
    }
    return [$bar >= 34 ? 'work' : 'low', ''];
}

/** The mender talks about the bar every day while a crate holds or was just paid; otherwise every other day, so the stop's own chat still turns up. */
function lead_stop_today(int $uid, int $folkId): bool
{
    return crc32('lead|' . $uid . '|' . $folkId . '|' . gclock_my_date()) % 2 === 0;
}

/** The mender's line by the bar (section 4), '' = no change (not the mender, away, a switch off, not a village, or a quiet day). */
function lead_stop_line(int $uid, array $loc, array $folk): string
{
    if (!lead_on() || $uid < 1 || ($loc['kind'] ?? '') !== 'village') return '';
    $m = lead_mender($loc);
    if (!$m || $m['id'] !== (int)($folk['id'] ?? 0) || lead_away($m)) return '';
    $own = lead_own_line($uid, $loc);
    if ($own !== '') {   // step 1 and step 4: their own two lines; later every other time
        $n = count(mend_done($uid, $loc, mend_stop($loc)));
        if ($n === 1 || $n === 4 && crc32('own|' . $uid . '|' . $m['id'] . '|' . gclock_my_date()) % 2 === 0) return '“' . $own . '”';
    }
    [$state, $item] = lead_stop_state($uid, $loc);
    if (!in_array($state, ['held', 'paid'], true) && !lead_stop_today($uid, $m['id'])) return '';
    $rows = array_values(array_filter(lead_stop_lines(), fn($r) => $r[0] === $state));
    $own = array_values(array_filter($rows, fn($r) => $r[1] === (string)$folk['personality']));
    $pick = $own ?: array_values(array_filter($rows, fn($r) => $r[1] === 'any'));
    if (!$pick) return '';
    $text = $pick[crc32($uid . '|' . $m['id'] . '|' . gclock_my_date()) % count($pick)][2];
    if ($state !== 'held') $item = '';
    $text = str_replace(['{folk}', '{place}', '{item}'], [(string)$folk['name'], (string)$loc['name'], $item], $text);
    return '“' . ($state === 'held' ? ucfirst($text) : $text) . '”';
}

// ---------------------------------------------------------------- the beats of an area's parts

/** Rebuild % of the area in tenths (area_rebuild.php), or null when that file or its switch is off. */
function lead_rb_tenths(int $uid, int $rid): ?int
{
    if (setting('area_rebuild_on') !== '1' || !function_exists('rb_fn') || !rb_fn('area_rebuild', 'area_rb_tenths')) return null;
    return (int)area_rb_tenths($uid, $rid);
}

/** The stop_prog key of a beat on the town row (at most 60 characters). */
function lead_beat_key(string $part, int $beat): string
{
    $k = 'lead:' . $part . ':' . $beat;
    return strlen($k) <= 60 ? $k : 'lead:' . substr(md5($part), 0, 16) . ':' . $beat;
}

/** Beats already had for a part: [beat => true]. */
function lead_beats_had(int $uid, int $townId, string $part): array
{
    $had = [];
    for ($b = 1; $b <= 5; $b++) if ($townId > 0 && q_val('SELECT 1 FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $townId, lead_beat_key($part, $b)])) $had[$b] = true;
    return $had;
}

/** The next stage of a chapter as text with what the gnome holds: "2 Timber Plank (you have 1), 1 Rope (you have 0)". '' = none. */
function lead_stage_need(array $u, array $st): string
{
    if (empty($st['next_stage'])) return '';
    $out = [];
    foreach (journey_need_status($u, (string)$st['next_stage']['spec']) as [$label, $need, $have]) $out[] = $need . ' ' . $label . ' (you have ' . min((int)$have, 999999) . ')';
    return implode(', ', $out);
}

/**
 * The beat a part is at for a gnome, and its line: [beat 0-5, text]. Stores a beat the first time it is reached (once, on the town row);
 * beat 4 with a stop_folk lead gives +3 friendship, paid only by the request whose insert worked.
 */
function lead_beat(int $uid, int $rid, string $part, ?array $lead = null): array
{
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $p = lead_part_of($rid, $part);
    if (!$u || !$p) return [0, ''];
    $lead ??= lead_part($rid, $part);
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$rid]);
    $town = q_one("SELECT id FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$rid]);
    $townId = $town ? (int)$town['id'] : 0;
    $B = lead_rb_tenths($uid, $rid);
    $open = $half = $done = false; $need = '';
    if ($p['type'] === 'chapter') {
        $st = journey_status($u, $p['ch']);
        $row = $st['row'];
        $done = $row && !empty($row['done_at']);
        $open = $row && !$done;
        $stages = count(array_filter($st['tasks'], fn($t) => $t[0]['kind'] === 'stage'));
        $tdone = count(array_filter($st['tasks'], fn($t) => $t[3]));
        $half = $row && ($stages > 0 ? 2 * (int)$st['stages_done'] >= $stages : 2 * $tdone >= max(1, count($st['tasks'])));
        if ($open) $need = lead_stage_need($u, $st);
    } elseif ($p['loc']) {
        $lid = (int)$p['loc']['id'];
        $done = isset(mark_latched($uid, $lid)['repairs']);
        $bar = mark_bar_get($uid, $lid, 'repairs');
        $open = !$done;
        $half = $bar >= 50;
        if ($code !== '' && lead_mends() && mend_code($rid) !== '') {   // the town follows the region, a haven its own two steps
            $pct = $p['type'] === 'town' ? mend_region_pct($uid, $code) : 50 * count(mend_done($uid, $p['loc'], mend_stop($p['loc']) ?? ['steps' => 2]));
            [$done, $open, $half] = [$pct >= 100, $pct < 100, $pct >= 50];
        }
    }
    if ($open && $need === '' && lead_mends() && mend_code($rid) !== '') $need = $p['type'] === 'haven' && $p['loc'] ? lead_mend_need($uid, (int)$p['loc']['id']) : lead_region_need($uid, $code);
    $first = lead_chapters($rid)[0]['slug'] ?? 'town';   // the Seal beat is said once for the area: on its first part
    $seal = false;
    if ($part === $first && setting('seals_open') === '1') { require_once __DIR__ . '/seals.php'; try { $seal = seal_held($uid, $rid); } catch (PDOException $e) { $seal = false; } }
    $had = lead_beats_had($uid, $townId, $part);
    $beat = 0;
    if ($seal) $beat = 5;
    elseif ($done) $beat = 4;
    elseif ($half || ($B !== null && $B >= 340)) $beat = 3;
    elseif (!isset($had[1]) && ($B === null || $B < 150)) $beat = 1;   // the first talk: what broke, before any ask
    elseif ($open && $need !== '') $beat = 2;
    $kind = $p['type'] === 'chapter' ? 'chapter' : $p['type'];
    $text = fn(int $b) => $b === 2 && $need === '' ? '' : lead_beat_text($code, $part, $kind, $b);
    while ($beat > 0 && $text($beat) === '') $beat--;   // a beat with no line in the file (a town has no stage): the one before
    if ($beat > 0 && $townId > 0 && !isset($had[$beat])) {
        $won = false;
        try { db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $townId, 'k' => lead_beat_key($part, $beat), 'n' => 1, 'data' => null, 'updated_at' => now()]); $won = true; }
        catch (PDOException $e) { /* had a moment ago */ }
        if ($won && $beat === 4 && $lead && $lead['kind'] === 'folk') stop_friend_add($uid, (int)$lead['id'], 3);
        $had[$beat] = true;
    }
    if ($beat === 0 && $had) $beat = max(array_keys($had));   // nothing new: the last line said stays
    while ($beat > 0 && $text($beat) === '') $beat--;
    if ($beat === 0) return [0, ''];
    $area = (string)q_val('SELECT gnomish_name FROM regions WHERE id = ?', [$rid]);
    return [$beat, str_replace(['{need}', '{folk}', '{place}'], [$need, (string)($lead['name'] ?? ''), $area], $text($beat))];
}

/** The lead's name, linked to their page when the lead is a townsfolk row (npcs). Escaped HTML. */
function lead_name_html(array $lead): string
{
    $icon = function_exists('npc_icon') ? npc_icon($lead['species'] ?: null) . ' ' : '';
    if ($lead['kind'] === 'npc') return $icon . '<a href="' . e(url('villagers.php?id=' . (int)$lead['id'])) . '">' . e($lead['name']) . '</a>';
    return $icon . '<b>' . e($lead['name']) . '</b> <small class="muted">at ' . e($lead['place']) . '</small>';
}

/** One part's lead for Wren's area page (section 4): name, line, link. '' when leads are off or the part has no lead. */
function lead_part_html(int $uid, int $rid, string $part): string
{
    if (!lead_on() || $uid < 1 || $rid < 1) return '';
    $lead = lead_part($rid, $part);
    if (!$lead) return '';
    $h = '<span class="jlead">' . lead_name_html($lead);
    if (lead_away($lead)) return $h . ' <small class="muted">(away today)</small></span>';
    [$beat, $line] = lead_beat($uid, $rid, $part, $lead);
    return $h . ($beat > 0 ? ': “' . e($line) . '”' : '') . '</span>';
}

/** The lead of a chapter whose giver is not a townsfolk row (journey_view.php): who to ask, no line. '' when the giver resolves or leads are off. */
function lead_link_html(array $ch): string
{
    if (!lead_on() || lead_npc((string)($ch['npc_slug'] ?? ''))) return '';
    if (in_array((string)$ch['slug'], ['the-crossing', 'the-last-page'], true)) return '';
    $lead = lead_part((int)$ch['region_id'], (string)$ch['slug']);
    return $lead ? '<p class="help jlead">👉 Ask ' . lead_name_html($lead) . '</p>' : '';
}
