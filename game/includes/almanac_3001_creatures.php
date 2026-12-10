<?php
declare(strict_types=1);

/**
 * Almanac review 2026-12-10, the creature, landmark and gathering part for a world that already exists. Called once per world by
 * ensure_almanac_fixes_3001() (almanac_3001.php), after the page texts of data/almanac_3001.php are in. A new world gets all of this from the
 * importers (adventure_data.php, landmarks.php, creatures_v2.php, world_v2.php); this brings the stored rows in line with them. Safe to repeat.
 *
 * 1. A new page text also reaches the row behind the page: the creature's, the find's item, the landmark and its location. Exact old text only.
 * 2. A find that was an item before it was a gatherable (LANDSCAPE_FINDS) reads on the item as it does on its page (data/gatherables.txt).
 * 3. Lair keepers: the text of lair_keeper_text() where the page and the creature still hold the generated one (with the "Boss lair." label in it).
 * 4. Every creature page: the Can drop line from the real drop rows (all drops, real item names, region-only drops marked, the keeper's drops).
 * 5. Trek creature pages: the hint says where it is met.
 * 6. A landmark World v2 moved to another zone: the In line and the sort order of its page.
 * Prose an admin wrote is never touched: 1 to 3 replace exact old text, 4 to 6 rewrite one generated line.
 */
function almanac_3001_creatures(): void
{
    require_once __DIR__ . '/catalog.php';
    require_once __DIR__ . '/adventure_data.php';
    require_once __DIR__ . '/landmarks.php';
    require_once __DIR__ . '/world_v2.php';

    // new for old, unless the new text is there already (a new text can start with its old one)
    $swap = function (string $t, string $old, string $new): string {
        return ($old === '' || str_contains($t, $new) || !str_contains($t, $old)) ? $t : str_replace($old, $new, $t);
    };
    $pairsFile = __DIR__ . '/data/almanac_3001.php';
    $pairs = is_file($pairsFile) ? require $pairsFile : [];
    $lairLines = [];   // landmark slug => every line its page has had

    // 1. the rows behind the pages
    foreach ($pairs as [$key, , $old, $new]) {
        [$kind, $slug] = explode(':', (string)$key, 2) + [1 => ''];
        if ($slug === '') continue;
        if ($kind === 'creature') {
            $rows = [['creatures', 'description', q('SELECT id, description AS t FROM creatures WHERE slug = ?', [$slug])->fetchAll()]];
        } elseif ($kind === 'gather') {
            $rows = [['items', 'description', q('SELECT id, description AS t FROM items WHERE slug = ?', [$slug])->fetchAll()]];
        } elseif ($kind === 'landmark') {
            $rows = [['locations', 'description', q('SELECT id, description AS t FROM locations WHERE slug = ?', [$slug])->fetchAll()],
                ['landmarks', 'description', q('SELECT lm.id, lm.description AS t FROM landmarks lm JOIN locations l ON l.id = lm.location_id WHERE l.slug = ?', [$slug])->fetchAll()]];
            $lairLines[$slug][] = (string)$old;
            $lairLines[$slug][] = (string)$new;
        } else {
            continue;
        }
        foreach ($rows as [$table, $col, $found]) {
            foreach ($found as $row) {
                $t = $swap((string)$row['t'], (string)$old, (string)$new);
                if ($t !== (string)$row['t']) q("UPDATE $table SET $col = ? WHERE id = ?", [$t, $row['id']]);
            }
        }
    }

    // 2. finds that are also gatherables: the item says what the page says
    $gtext = gatherable_texts();
    foreach (LANDSCAPE_FINDS as $finds) {
        foreach ($finds as [$name, $desc]) {
            $slug = slugify($name);
            if (isset($gtext[$slug]) && $gtext[$slug] !== $desc) q('UPDATE items SET description = ? WHERE slug = ? AND description = ?', [$gtext[$slug], $slug, $desc]);
        }
    }

    // 3. lair keepers
    $fileLine = [];
    foreach (catalog_lines('landmarks.txt') as $r) if (($r[2] ?? '') === 'lair') $fileLine[$r[3]] = (string)($r[4] ?? '');
    foreach (q("SELECT lm.name, lm.description, l.slug, l.description AS loc_desc FROM landmarks lm JOIN locations l ON l.id = lm.location_id WHERE lm.kind = 'lair'")->fetchAll() as $lm) {
        $name = (string)$lm['name'];
        $new = lair_keeper_text($name, (string)$lm['description']);
        $lines = [(string)$lm['description'], (string)$lm['loc_desc'], $fileLine[$name] ?? ''];
        foreach ($lairLines[(string)$lm['slug']] ?? [] as $l) { $lines[] = $l; $lines[] = 'Boss lair. ' . $l; }
        $olds = [];
        foreach (array_unique($lines) as $l) {
            $o = rtrim('The legendary keeper of ' . $name . '. ' . $l);
            if ($o !== $new) $olds[] = $o;
        }
        $c = q_one('SELECT id, description FROM creatures WHERE slug = ?', ['boss-' . $lm['slug']]);
        if ($c && in_array(rtrim((string)$c['description']), $olds, true)) q('UPDATE creatures SET description = ? WHERE id = ?', [$new, $c['id']]);
        $page = q_one('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:boss-' . $lm['slug']]);
        if (!$page) continue;
        $body = (string)$page['body'];
        foreach ($olds as $o) {
            if ($body !== $o && !str_starts_with($body, $o . "\n")) continue;
            q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$new . substr($body, strlen($o)), $page['id']]);
            break;
        }
    }

    // 4. the Can drop line of every creature page, 5. the hint of the trek creatures
    foreach (q('SELECT slug, landscapes FROM creatures ORDER BY id')->fetchAll() as $c) {
        creature_page_drops((string)$c['slug']);
        if ((string)$c['landscapes'] === 'trek') {
            q('UPDATE encyclopedia_entries SET hint = ? WHERE unlock_key = ? AND hint = ?', [CREATURE_HINT_TREK, 'creature:' . $c['slug'], 'Defeat or befriend it on an adventure.']);
        }
    }

    // 6. landmarks World v2 moved to another zone
    foreach (world_v2_rows('M') as $m) {
        if (count($m) < 3) continue;
        $rid = (int)q_val('SELECT id FROM regions WHERE code = ?', [$m[0]]);
        if ($rid) world_v2_moved_page((string)$m[2], $rid);
    }
}
