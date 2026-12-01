<?php
declare(strict_types=1);
/**
 * 2.9.89 Map notes (World page, Map tab): the World-map flags of lasting marks (stop_mark_flags_b.php, slot world_map) laid out for reading.
 * The per-stop lists (Answered Beacon's bars, Star-Counter's Chart's last visits) are one table in a "Notes" fold, closed by default: a header row
 * of labels, one row per stop, a stop with nothing yet greyed. The bars' totals are a strip at the top. With Map v2 on (mapv2.js), a toggle row
 * above the map puts one number per stop on the map (Repairs, Larder, Cheer or Done; Off by default, remembered in this browser), and a tap on a
 * stop shows a small card with all its numbers in words. The one-line notes (wind, weather, zones) stay as they were.
 * Same data as before (mkf_beacon_bar_rows, mkf_last_visit_text); nothing here writes.
 */

require_once __DIR__ . '/stop_mark_flags_b.php';
require_once __DIR__ . '/stop_living.php';

const MAP_NOTES_LAYERS = ['repairs' => ['🔨', 'Repairs'], 'larder' => ['🧺', 'Larder'], 'cheer' => ['🎈', 'Cheer'], 'done' => ['✔', 'Done'], 'off' => ['', 'Off']];

/** What the Map notes show for a region: ['top' => strip + toggles ('' without bars), 'box' => the notes box's lines and fold ('' with no flag), 'code' => region code]. */
function map_notes_parts(array $u, int $rid): array
{
    $uid = (int)($u['id'] ?? 0);
    $out = ['top' => '', 'box' => '', 'code' => ''];
    $lines = mark_flag_fx($uid, 'world_map', ['u' => $u, 'rid' => $rid])['line'];
    if (!$lines) return $out;
    $code = mark_region_code($rid);
    $out['code'] = $code;
    $keys = [];
    $other = '';
    foreach ($lines as $ln) {
        $k = preg_match('/data-mkf="([^"]+)"/', $ln, $m) ? $m[1] : '';
        $keys[$k] = true;
        if ($k !== 'answered_beacon' && $k !== 'star_counters_chart') $other .= $ln;
    }
    $bars = isset($keys['answered_beacon']) ? mkf_beacon_bar_rows($uid, $code) : [];
    $last = isset($keys['star_counters_chart']);
    $stops = $bars ?: ($last ? array_map(fn($l) => ['id' => (int)$l['id'], 'name' => (string)$l['name'], 'bars' => []], mkf_region_stops($code)) : []);
    if ($bars) {
        $full = array_fill_keys(array_keys(STOP_METERS), 0);
        foreach ($bars as $r) foreach ($r['bars'] as $b => $v) if ($v['full']) $full[$b]++;
        $bits = [];
        foreach (STOP_METERS as $b => $m) $bits[] = '<span class="mvn-sum">' . $m[0] . ' ' . e($m[1]) . ' <b>' . $full[$b] . '</b>/' . count($bars) . ' full</span>';
        $tog = '';
        foreach (MAP_NOTES_LAYERS as $k => [$ic, $w]) $tog .= '<button type="button" class="btn small alt mvn-lay" data-layer="' . $k . '" aria-pressed="' . ($k === 'off' ? 'true' : 'false') . '">' . ($ic !== '' ? $ic . ' ' : '') . e($w) . '</button>';
        $out['top'] = '<div class="mvn-top" data-region="' . e($code) . '" data-u="' . $uid . '">'
            . '<p class="mvn-strip" data-mkf="answered_beacon">🗼 <b>Your bars</b> ' . implode(' ', $bits) . map_notes_rb($uid, $rid) . '</p>'
            . '<div class="mvn-tog" role="group" aria-label="Numbers on the map" hidden><span class="mvn-togl">On the map:</span>' . $tog . '</div></div>';
    }
    $tab = '';
    if ($stops) {
        $head = '<th scope="col">Stop</th>';
        if ($bars) foreach (STOP_METERS as $m) $head .= '<th scope="col">' . $m[0] . ' <span class="mvn-w">' . e($m[1]) . '</span></th>';
        if ($last) $head .= '<th scope="col">⭐ <span class="mvn-w">Last visit</span></th>';
        $body = '';
        foreach ($stops as $r) {
            $cells = ''; $nums = []; $fulls = []; $zero = true;
            foreach ($bars ? $r['bars'] : [] as $b => $v) {
                $nums[] = $v['n']; $fulls[] = $v['full'] ? 1 : 0;
                if ($v['n'] > 0 || $v['full']) $zero = false;
                $cells .= '<td>' . ($v['full'] ? '✔<span class="visually-hidden"> full</span>' : $v['n']) . '</td>';
            }
            $lv = $last ? mkf_last_visit_text($uid, $r['id']) : '';
            if ($last) { $cells .= '<td class="mvn-last">' . e($lv) . '</td>'; if ($lv !== 'not since your log') $zero = false; }
            $body .= '<tr class="mvn-row' . ($zero ? ' zero' : '') . '" data-stop="' . $r['id'] . '" data-name="' . e($r['name']) . '"'
                . ($bars ? ' data-b="' . implode(' ', $nums) . '" data-f="' . implode(' ', $fulls) . '"' : '') . ($last ? ' data-last="' . e($lv) . '"' : '') . '>'
                . '<th scope="row">' . e($r['name']) . '</th>' . $cells . '</tr>';
        }
        $tab = '<details class="fold mvn-fold"><summary>📜 Notes <small class="muted">' . count($stops) . ' stops</small></summary>'
            . '<div class="mvn-scroll"><table class="mvn-tab" data-region="' . e($code) . '" data-mkf="' . ($bars ? 'answered_beacon' : 'star_counters_chart') . '">'
            . '<thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></div>'
            . ($bars ? '<p class="help">The bars of each stop (0 to 100); ✔ is a full bar, a mark you keep. Greyed: nothing yet.</p>' : '')
            . '</details>';
    }
    $out['box'] = $other . $tab;
    return $out;
}

/** 2.9.90 rebuild the area (claude/plan-rebuild-final.md 7.1): the area's Rebuild %, one figure, at the end of the strip ('' when off or the file is missing). */
function map_notes_rb(int $uid, int $rid): string
{
    if ($uid < 1 || $rid < 1 || setting('area_rebuild_on') !== '1' || !rb_fn('area_rebuild', 'area_rb_figure')) return '';
    try { $f = area_rb_figure($uid, $rid); } catch (Throwable $e) { return ''; }
    return $f === '' ? '' : ' <span class="mvn-sum rb-sum">🧱 Rebuilt <b>' . $f . '</b></span>';
}

/** The notes box; the strip goes in it unless it was already drawn above the map. */
function map_notes_box(array $parts, bool $topShown): string
{
    if ($parts['box'] === '') return '';
    $top = $topShown || $parts['top'] === '' ? '' : preg_replace('/<div class="mvn-tog".*?<\/div>/s', '', $parts['top']);   // no map to put numbers on: no toggles
    return '<section class="box mkf-notes" id="mapnotes"><h3>📜 Map notes</h3>' . $top . $parts['box'] . '</section>';
}
