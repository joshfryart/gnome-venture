<?php
declare(strict_types=1);

/**
 * Almanac review 2026-12-10, growing area (Plants, Flowers, Region pages): brings a world that already has its pages in line with
 * what catalog.php and breeding110.php now write for a new world. Called once per world by ensure_almanac_fixes_3001(), after the
 * text pairs. Only exact generated text is replaced, so an admin-edited line is left alone; running it twice changes nothing.
 *
 * 0. The new page prose of a crop or flower is also put in its plant row and its produce item, where the old sentence is still the
 *    whole description (short sentences are skipped by the shared pass).
 * 1. Crop and flower pages: the stored "Grows in / Water every / Needs fertility" line goes (it held the grow time from before the
 *    v0.7.27 rescale, and book.php never printed it: the live Growing box gives those facts).
 * 2. Crop pages with no region: "Grown in home gardens all over the world." becomes CATALOG_EVERYWHERE_LINE.
 * 3. Flower pages: the label "Native to:" becomes "At home in:" (the region is where the flower is at home in the Hollow, not always
 *    where it first grew).
 * 4. Four flowers whose "Attracts ..." sentence was wrong (the pollinator word is flavour only; no rule reads it).
 * 5. Hybrid pages: the hint names the gnome level breeding opens at; Pomato's trait no longer promises two crops.
 * 6. Region pages: the Climate line is climate_text() (what the game does), the Soil line is flavour (soil type has no effect).
 *    The region markets' descriptions (locations) ended with the same old climate sentence and get climate_text() too.
 */

/** flower slug => [old pollinator, new pollinator] (data/flowers.txt col 6). */
const ALMANAC_3001_POLLINATORS = [
    'sausage-tree' => ['moth', 'bat'],        // the page itself says the bats come for it
    'kapok-blossom' => ['moth', 'bat'],
    'jade-vine' => ['bird', 'bat'],
    'clivia' => ['bird', 'butterfly'],
];

/** region code => [the Climate sentence the page was made with, the Soil line it was made with] (data/regions.txt before 3.0.01). */
const ALMANAC_3001_REGION_LINES = [
    'NA' => ['Crisp winters: cool crops grow 10% faster, tropical crops 10% slower', 'Deep prairie loam (high fertility)'],
    'CA' => ['Dry spells: water lasts a little shorter', 'Volcanic ash soil (fertile, drains fast)'],
    'CB' => ['Sea breeze: perennials regrow faster', 'Coral sand (low fertility, never waterlogs)'],
    'SA' => ['Two worlds: highland and rainforest zones', 'Rainforest humus (high soil life)'],
    'NWE' => ['Soft rain: water lasts longer', 'Peaty loam (holds water, slow to warm)'],
    'SE' => ['Long sunny days: fruit trees ripen faster', 'Terra rossa (red, stony, good for trees)'],
    'EE' => ['Short, hot summers: fast crops grow faster', 'Black earth (richest starting fertility)'],
    'MENA' => ['Dry heat: water lasts shorter, mulch matters more', 'Sandy loess (low soil life, easy to till)'],
    'WCA' => ['Rainy season: water lasts longer, weeds grow faster', 'Red laterite (needs compost to stay fertile)'],
    'ESA' => ['Highland sun: grains and coffee grow faster', 'Red highland clay (fertile, slow to drain)'],
    'CSA' => ['Monsoon: spices and herbs grow faster', 'River silt (fertile, balanced)'],
    'EA' => ['Four seasons: perennials give a little extra', 'Terraced loam (stays moist)'],
    'SEA' => ['Steamy: everything needs water more often, grows a bit faster', 'Paddy clay (holds water, great for rice)'],
    'OC' => ['Island time: travel between zones is slower, finds are richer', 'Coral and volcanic mix (varies by zone)'],
];

const ALMANAC_3001_OLD_EVERYWHERE = 'Grown in home gardens all over the world.';
const ALMANAC_3001_OLD_HYBRID_HINT = 'A hybrid. Find it by breeding two mastered crops that grow side by side.';
const ALMANAC_3001_POMATO_TRAIT = ['Two crops from one plant', 'A curious garden graft'];   // data/hybrids.txt col 6: old, new

/** "moth" => "moths", "butterfly" => "butterflies": the sentence catalog.php adds to a flower's flavour line. */
function almanac_3001_attracts(string $pollinator): string
{
    return 'Attracts ' . (str_ends_with($pollinator, 'y') ? substr($pollinator, 0, -1) . 'ies' : $pollinator . 's') . '.';
}

function almanac_3001_growing(): void
{
    require_once __DIR__ . '/catalog.php';
    require_once __DIR__ . '/climate.php';
    require_once __DIR__ . '/breeding110.php';

    // ----- 0: a crop's or flower's new page prose also goes to its plant row and its produce (the same sentence is stored there).
    // The shared pass of ensure_almanac_fixes_3001() skips old texts under 30 letters ("Ripens best off the tree."); here the plant is known,
    // so the whole description is compared: exactly the old sentence, or the old sentence and a flower's "Attracts ..." after it.
    foreach (require __DIR__ . '/data/almanac_3001.php' as [$key, $title, $old, $new]) {
        if (!str_starts_with((string)$key, 'plant:') || $old === $new) continue;
        $p = q_one('SELECT id, description, produce_item_id FROM plants WHERE slug = ?', [substr((string)$key, 6)]);
        if (!$p) continue;
        $swap = function (?string $d) use ($old, $new): ?string {
            $d = (string)$d;
            if ($d === $old) return $new;
            if (str_starts_with($d, $old . ' Attracts ') && !str_contains(substr($d, strlen($old) + 10), ' ')) return $new . substr($d, strlen($old));
            return null;
        };
        if (($d = $swap($p['description'])) !== null) q('UPDATE plants SET description = ? WHERE id = ?', [$d, $p['id']]);
        if ($p['produce_item_id'] && ($d = $swap(q_val('SELECT description FROM items WHERE id = ?', [$p['produce_item_id']]))) !== null) {
            q('UPDATE items SET description = ? WHERE id = ?', [$d, $p['produce_item_id']]);
        }
    }

    // ----- 1 to 3: crop and flower pages
    // The stat line exactly as catalog.php wrote it, at the end of the body. A line somebody rewrote does not match and stays (book.php still hides it).
    $statLine = '/\n*\[b\]Grows in:\[\/b\] about [0-9.]+ (?:h|min) of watered time · \[b\]Water every:\[\/b\] [0-9]+ h · \[b\]Needs fertility:\[\/b\] [0-9]+'
        . '(?: · \[b\]Perennial:\[\/b\] keeps producing after harvest)?\s*$/u';
    foreach (q("SELECT id, chapter, body FROM encyclopedia_entries WHERE unlock_key LIKE 'plant:%'")->fetchAll() as $row) {
        $body = (string)$row['body'];
        $new = preg_replace($statLine, '', $body) ?? $body;
        $new = str_replace("\n\n" . ALMANAC_3001_OLD_EVERYWHERE, "\n\n" . CATALOG_EVERYWHERE_LINE, $new);
        if ($row['chapter'] === 'Flowers') $new = str_replace("\n\n[b]Native to:[/b] ", "\n\n[b]At home in:[/b] ", $new);
        if ($new !== $body) q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$new, $row['id']]);
    }

    // ----- 4: the "Attracts ..." sentence of four flowers (plant row, cut flower, page)
    foreach (ALMANAC_3001_POLLINATORS as $slug => [$was, $now]) {
        $p = q_one('SELECT id, pollinator, description, produce_item_id FROM plants WHERE slug = ?', [$slug]);
        if (!$p) continue;
        $old = ' ' . almanac_3001_attracts($was);
        $fresh = ' ' . almanac_3001_attracts($now);
        if ((string)$p['pollinator'] === $was) q('UPDATE plants SET pollinator = ? WHERE id = ?', [$now, $p['id']]);
        if (str_ends_with((string)$p['description'], $old)) {
            q('UPDATE plants SET description = ? WHERE id = ?', [substr((string)$p['description'], 0, -strlen($old)) . $fresh, $p['id']]);
        }
        $item = $p['produce_item_id'] ? q_one('SELECT id, description FROM items WHERE id = ?', [$p['produce_item_id']]) : null;
        if ($item && str_ends_with((string)$item['description'], $old)) {
            q('UPDATE items SET description = ? WHERE id = ?', [substr((string)$item['description'], 0, -strlen($old)) . $fresh, $item['id']]);
        }
        foreach (q('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['plant:' . $slug])->fetchAll() as $row) {
            $body = (string)$row['body'];
            $at = strpos($body, $old . "\n");   // the sentence that closes the flavour paragraph
            if ($at === false && str_ends_with($body, $old)) $at = strlen($body) - strlen($old);
            if ($at === false) continue;
            q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [substr($body, 0, $at) . $fresh . substr($body, $at + strlen($old)), $row['id']]);
        }
    }

    // ----- 5: hybrids
    try {
        $hint = breeding110_page_hint();
        foreach (q('SELECT p.slug FROM hybrids h JOIN plants p ON p.id = h.plant_id')->fetchAll(PDO::FETCH_COLUMN) as $slug) {
            q('UPDATE encyclopedia_entries SET hint = ? WHERE unlock_key = ? AND hint = ?', [$hint, 'plant:' . $slug, ALMANAC_3001_OLD_HYBRID_HINT]);
        }
        [$wasTrait, $nowTrait] = ALMANAC_3001_POMATO_TRAIT;
        q('UPDATE hybrids SET trait = ? WHERE slug = ? AND trait = ?', [$nowTrait, 'pomato', $wasTrait]);
        foreach (q('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['plant:pomato'])->fetchAll() as $row) {
            $new = str_replace("[b]Trait:[/b] $wasTrait.", "[b]Trait:[/b] $nowTrait.", (string)$row['body']);
            if ($new !== (string)$row['body']) q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$new, $row['id']]);
        }
    } catch (Throwable $e) {
        // a world with no hybrids table yet: breeding110_import() makes the pages with the new texts
    }

    // ----- 6: regions (soil flavour in the regions table, Climate and Soil lines on the page)
    $soils = [];
    foreach (catalog_lines('regions.txt') as $r) if (count($r) >= 6) $soils[$r[0]] = $r[5];
    foreach (ALMANAC_3001_REGION_LINES as $code => [$wasClimate, $wasSoil]) {
        $reg = q_one('SELECT id, gnomish_name, real_name, climate_trait FROM regions WHERE code = ?', [$code]);
        if (!$reg) continue;
        // the region market's description ended with the same frozen climate sentence
        q('UPDATE locations SET description = ? WHERE slug = ? AND description = ?', [
            catalog_market_blurb((string)$reg['gnomish_name'], (string)$reg['real_name'], (int)$reg['id'], ''), 'market-' . strtolower($code),
            'The seed market at the heart of ' . $reg['gnomish_name'] . ((string)$reg['real_name'] !== '' ? ' (' . $reg['real_name'] . ')' : '') . '. ' . $wasClimate . '.']);
        $soil = $soils[$code] ?? null;
        if ($soil !== null) q('UPDATE regions SET soil_type = ? WHERE id = ? AND soil_type = ?', [$soil, $reg['id'], $wasSoil]);
        foreach (q('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['region:' . strtolower($code)])->fetchAll() as $row) {
            $lines = explode("\n", (string)$row['body']);
            foreach ($lines as $i => $line) {
                if ($line === '[b]Climate:[/b] ' . $wasClimate) $lines[$i] = climate_page_line($reg);
                elseif ($soil !== null && $line === '[b]Soil:[/b] ' . $wasSoil) $lines[$i] = '[b]Soil:[/b] ' . $soil;
            }
            $new = implode("\n", $lines);
            if ($new !== (string)$row['body']) q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$new, $row['id']]);
        }
    }
}
