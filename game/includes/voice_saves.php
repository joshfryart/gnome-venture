<?php
declare(strict_types=1);

/**
 * The text in Josh's style (2026-12-30): most lines are read from the data files, but some were copied into the save when it was made
 * (letters, lore, stop acts, trail problems, a few bios). This brings a save that holds the old words in line, once (marker voice_saves_v).
 * data/voice_saves.json: [old, new] pairs. Only the exact old words are replaced; running it again changes nothing.
 */
const VOICE_SAVES_COLS = ['calling_chapters' => ['intro', 'outro'], 'calling_tasks' => ['label'], 'creatures' => ['description'],
    'encyclopedia_entries' => ['body'], 'job_templates' => ['text'], 'npcs' => ['bio'], 'problems' => ['options'],
    'quest_chapters' => ['intro', 'outro'], 'quest_tasks' => ['label'], 'stop_acts' => ['blurb', 'line_lose', 'line_win', 'spec'],
    'stop_folk' => ['bio'], 'stop_types' => ['ambience', 'intro'], 'town_actions' => ['fail_text'], 'town_lore' => ['text'], 'town_spots' => ['description']];

/** The text with every old line swapped for its new one. A short line only counts as a whole line or a whole button label. */
function voice_saves_text(string $t, array $pairs): string
{
    foreach ($pairs as [$old, $new]) {
        foreach ([[$old, $new], [substr((string)json_encode($old), 1, -1), substr((string)json_encode($new), 1, -1)]] as [$o, $n]) {
            if (!str_contains($t, $o) || str_contains($t, $n)) continue;
            if (strlen($o) >= 40) $t = str_replace($o, $n, $t);
            else $t = (string)preg_replace_callback('/(^|[":;|\n])' . preg_quote($o, '/') . '(?=$|[";|\n])/u', fn($m) => $m[1] . $n, $t);
        }
    }
    return $t;
}

function voice_saves_boot(): void
{
    $pairs = json_decode((string)file_get_contents(__DIR__ . '/data/voice_saves.json'), true) ?: [];
    foreach (VOICE_SAVES_COLS as $table => $cols) {
        foreach ($cols as $col) {
            try { $rows = q("SELECT id, $col AS t FROM $table")->fetchAll(); } catch (Throwable $e) { continue; }   // a table this save does not have
            foreach ($rows as $row) {
                $n = voice_saves_text((string)$row['t'], $pairs);
                if ($n !== (string)$row['t']) q("UPDATE $table SET $col = ? WHERE id = ?", [$n, $row['id']]);
            }
        }
    }
    set_setting('voice_saves_v', '2');
}
