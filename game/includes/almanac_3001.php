<?php
declare(strict_types=1);

/**
 * Almanac review 2026-12-10 (docs/almanac-review/review.md), once per world (marker almanac3001fix).
 * The data files and generators now give the corrected and nicer texts to a new world; this brings a world that already
 * holds the old texts in line. Only exact old text is replaced, so an admin-edited page is left alone.
 * 1. data/almanac_3001.php: [unlock_key, title, old, new] per page, replaced on that page only.
 * 2. An old text that has one new text everywhere is also replaced wherever else it is stored (item, crop, creature,
 *    landmark and place descriptions, lore, trek and calling texts, and other pages that quote it).
 * 3. The area steps (almanac_3001_*.php): lines the generators write (drops, grow times, tools, hints and so on).
 */
const ALMANAC_3001_TABLES = ['encyclopedia_entries' => 'body', 'items' => 'description', 'plants' => 'description', 'creatures' => 'description',
    'landmarks' => 'description', 'locations' => 'description', 'town_lore' => 'text', 'calling_chapters' => 'outro', 'trek_texts' => 'body'];
const ALMANAC_3001_AREAS = ['creatures', 'growing', 'recipes', 'guides', 'sights'];

function ensure_almanac_fixes_3001(): void
{
    if (setting('almanac3001fix') === '1') return;
    $pairs = require __DIR__ . '/data/almanac_3001.php';
    $news = [];
    foreach ($pairs as [$key, $title, $old, $new]) {
        $news[$old][$new] = true;
        foreach (q('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ? AND title = ?', [$key, $title])->fetchAll() as $row) {
            if (!str_contains((string)$row['body'], $old)) continue;
            q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [str_replace($old, $new, (string)$row['body']), $row['id']]);
        }
    }
    $map = [];
    foreach ($news as $old => $set) if (count($set) === 1 && strlen((string)$old) >= 30) $map[(string)$old] = (string)array_key_first($set);
    foreach (ALMANAC_3001_TABLES as $table => $col) {
        try { $rows = q("SELECT id, $col AS t FROM $table")->fetchAll(); } catch (Throwable $e) { continue; }   // a table this world does not have
        foreach ($rows as $row) {
            $t = (string)$row['t'];
            if (strlen($t) < 30) continue;
            $n = strtr($t, $map);
            if ($n !== $t) q("UPDATE $table SET $col = ? WHERE id = ?", [$n, $row['id']]);
        }
    }
    foreach (ALMANAC_3001_AREAS as $area) {
        $file = __DIR__ . '/almanac_3001_' . $area . '.php';
        if (!is_file($file)) continue;
        require_once $file;
        $fn = 'almanac_3001_' . $area;
        if (function_exists($fn)) boot_step('almanac_3001_' . $area, $fn);
    }
    set_setting('almanac3001fix', '1');
}
