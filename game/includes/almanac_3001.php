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
    // A text that already holds the new text is left alone: some new texts contain their old text (a sentence was added), and a new world gets the new text from the data files
    $swap = fn(string $t, string $old, string $new): string => (str_contains($t, $old) && !str_contains($t, $new)) ? str_replace($old, $new, $t) : $t;
    $news = [];
    foreach ($pairs as [$key, $title, $old, $new]) {
        if (!str_starts_with((string)$key, 'recipe:')) $news[$old][$new] = true;   // a recipe page text is about that one recipe: it stays on its page (the item is shared by other recipes)
        foreach (q('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ? AND title = ?', [$key, $title])->fetchAll() as $row) {
            $n = $swap((string)$row['body'], $old, $new);
            if ($n !== (string)$row['body']) q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$n, $row['id']]);
        }
    }
    $map = [];
    foreach ($news as $old => $set) if (count($set) === 1 && strlen((string)$old) >= 30) $map[(string)$old] = (string)array_key_first($set);
    foreach (ALMANAC_3001_TABLES as $table => $col) {
        try { $rows = q("SELECT id, $col AS t FROM $table")->fetchAll(); } catch (Throwable $e) { continue; }   // a table this world does not have
        foreach ($rows as $row) {
            $t = (string)$row['t'];
            if (strlen($t) < 30) continue;
            $n = $t;
            foreach ($map as $old => $new) $n = $swap($n, $old, $new);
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
    // Josh, 2026-12-10: the keeper of Condor's Crag is the Grand Condor, as its text calls it (was "Guardian of Condor's Crag")
    foreach (q("SELECT id, slug, name FROM creatures WHERE slug LIKE 'boss-lm-%condor-s-crag' AND name LIKE 'Guardian of Condor%'")->fetchAll() as $c) {
        q('UPDATE creatures SET name = ? WHERE id = ?', ['Grand Condor', $c['id']]);
        q('UPDATE encyclopedia_entries SET title = ? WHERE unlock_key = ? AND title = ?', ['Grand Condor', 'creature:' . $c['slug'], $c['name']]);
        foreach (q('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['landmark:' . substr((string)$c['slug'], 5)])->fetchAll() as $row) {
            $n = str_replace('[b]Keeper:[/b] ' . $c['name'], '[b]Keeper:[/b] Grand Condor', (string)$row['body']);
            if ($n !== (string)$row['body']) q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$n, $row['id']]);
        }
    }
    foreach (['puzzles_open', 'jigsaw_open', 'ppal_open'] as $k) if (setting($k) !== '1') set_setting($k, '1');   // Josh, 2026-12-10: Puzzles, Jigsaw and Puzzle Pals are open to every player, old worlds too (their Almanac pages were already unlocked for everyone)
    if (setting('time_shift') === '480') set_setting('time_shift', '240');   // Josh, 2026-12-10: a florist shift takes 4 game hours (was 8); only where the old default was stored as it was
    set_setting('almanac3001fix', '1');
}
