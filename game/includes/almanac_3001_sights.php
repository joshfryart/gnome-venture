<?php
declare(strict_types=1);

/**
 * Almanac review 2026-12-10, area "sights" (the Sights chapter). Called once per world by ensure_almanac_fixes_3001(), after its text pairs
 * (those bring the new captions and the corrected extra pages to a world that holds the old ones).
 * This part brings the lines the Sight page generator writes (trail_sight_page_lines) to the pages a world already has:
 *  - "You need a <tool>." reads "A <tool> gets more here." where Sights v2 is on (a tool never locks a Sight there); the lantern is named, not "a tool";
 *  - "a grit or item check" names the item that can be handed over instead of the roll;
 *  - a Sight that only works at a time, season, weather, tide or stance says so, and so does one that uses up an item.
 * Only the "What you can do" part exactly as the old generator wrote it is replaced, so a page an admin edited there is left alone, and so is the rest of every page.
 * Safe to run again (a page that already reads the new way matches nothing); plain SQL that SQLite and MySQL / MariaDB both take.
 */

/** The tool nouns the old generator knew (a lantern fell back to "tool"). */
const ALMANAC_3001_SIGHT_OLD_NOUN = ['forage' => 'foraging knife', 'pick' => 'rock pick', 'net' => 'bug net', 'bucket' => 'tide bucket', 'axe' => 'axe', 'rod' => 'fishing rod'];

/** The "What you can do" part of a Sight page as the old generator wrote it: one text, or two for a pick Sight (before and after the one-move puzzle sentence came in). */
function almanac_3001_sight_old_lines(array $r): array
{
    $head = '[b]What you can do:[/b] ' . $r['verb'] . '.'
        . ($r['tool'] !== '-' ? ' You need a ' . (ALMANAC_3001_SIGHT_OLD_NOUN[explode(':', (string)$r['tool'])[0]] ?? 'tool') . '.' : '');
    $check = $r['check'] !== '-' ? ' It takes a steady hand (a ' . implode(' or ', array_map(fn($a) => explode(':', $a)[0], explode('+', (string)$r['check']))) . ' check).' : '';
    $out = [$head . $check . TRAIL_SIGHT_PAGE_END];
    if (sight_puzzle_row($r)) $out[] = $head . TRAIL_SIGHT_PAGE_PUZZLE . TRAIL_SIGHT_PAGE_END;
    return $out;
}

function almanac_3001_sights(): void
{
    require_once __DIR__ . '/trail_sights.php';   // trail_sights_all, trail_sight_page_lines, sight_puzzle_row
    foreach (trail_sights_all(null, false) as $r) {
        $new = trail_sight_page_lines($r);
        $olds = array_values(array_filter(almanac_3001_sight_old_lines($r), fn($o) => $o !== $new));
        if (!$olds) continue;   // this Sight's lines read the same as before
        foreach (q('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['sight:' . $r['slug']])->fetchAll() as $row) {
            $body = (string)$row['body'];
            foreach ($olds as $old) {
                if (!str_contains($body, $old)) continue;
                q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [str_replace($old, $new, $body), $row['id']]);
                break;
            }
        }
    }
}
