<?php
declare(strict_types=1);

/**
 * Almanac review 2026-12-10, area "guides" (How to play, Callings, Treks, Villages, Towns). Called once per world by ensure_almanac_fixes_3001(),
 * after its text pairs. Brings a world that already has its pages in line with what the generators now write for a new world.
 * Only text we wrote ourselves is replaced (exact old text, or a page that still reads as generated), so a page an admin edited is left alone.
 * Every part is safe to run again, and uses plain SQL that SQLite and MySQL / MariaDB both take.
 */

/** Exact old text => new text on one General page: [title, [[old, new], ...]]. */
const ALMANAC_3001_GUIDE_TEXT = [
    ['The Job Board', [   // the board shows 3 / 3 / 2 offers (JOB_PERIODS)
        ['[b]Daily:[/b] pick one of five small jobs.', '[b]Daily:[/b] pick one of three small jobs.'],
        ['[b]Weekly:[/b] one of five bigger jobs a week', '[b]Weekly:[/b] one of three bigger jobs a week'],
        ['[b]Monthly:[/b] one of three big projects a month.', '[b]Monthly:[/b] one of two big projects a month.'],
    ]],
    ['Curb appeal and Garden of the Month', [   // contests are a tab of the Games page; a 0-vote entry gets no thank-you (yard.php, gotm_settle)
        ['enter one garden a month from the Games & Contests page.', 'enter one garden a month from the 🏆 Contests tab of the Games page.'],
        ['and everyone who entered gets a little thank-you.', 'and every other entry with at least one vote gets a little thank-you.'],
    ]],
];

/** Village second sentences that were reworded: today's line (data/village_quirks.txt, village_blurbs.txt) => the wordings it had before. */
const ALMANAC_3001_VILLAGE_LINES = [
    'The miller waves at every passer-by, in case the windmill missed one.' => ['Windmills turn lazily and the miller waves at every passer-by.', 'The miller waves at every passer-by too, in case the windmill missed one.'],
    'The question every stranger gets here is where they found that hat.' => ['Travellers are fed first and asked questions later.', 'The question is usually where you found that hat.'],
    'The planks underfoot creak in a friendly way, and everyone knows each one by name.' => ['Boardwalks creak in a friendly way, and everyone knows each plank’s name.', 'Every plank creaks in a friendly way, and everyone knows each one by name.'],
    'The ferry is a barrel on a rope, and as it keeps no timetable it has never once been late.' => ['The ferry is a barrel on a rope, and it has never once been late.', 'It is a barrel on a rope, and as it keeps no timetable it has never once been late.'],
    'The gossip is shared out just as fairly as the water.' => ['Water is shared at the well, and so is the gossip.'],
    'A thorn bush by the gate has been waved at so long it seems to wave back.' => ['A cactus by the gate has been waved at so long it seems to wave back.'],
    'Moles keep a surprisingly tidy lawn under the market stalls.' => ['Gophers keep a surprisingly tidy lawn under the market stalls.'],
    'Leave a spade in the ground overnight and by morning it has a vine and an opinion.' => ['Everything is damp, green and quietly growing into everything else.'],
    'The sea comes right up to the garden gate on windy days, and nobody minds in the least.' => ['The tide comes right up to the garden gate twice a day, and nobody minds in the least.'],
];

function almanac_3001_guides(): void
{
    // 1. How-to-play pages: exact old sentences
    foreach (ALMANAC_3001_GUIDE_TEXT as [$title, $pairs]) {
        foreach (q("SELECT id, body FROM encyclopedia_entries WHERE chapter = 'General' AND title = ?", [$title])->fetchAll() as $row) {
            $body = (string)$row['body'];
            foreach ($pairs as [$old, $new]) $body = str_replace($old, $new, $body);
            if ($body !== (string)$row['body']) q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$body, $row['id']]);
        }
    }

    // 2. Special roads: the page is generated, so a page that still reads as the old generator wrote it is written again (tiers by road, Flood Boots from the Tailor)
    require_once __DIR__ . '/almanac_pages.php';
    q("UPDATE encyclopedia_entries SET body = ? WHERE unlock_key = 'roadkinds' AND body = ?", [almanac_roads_body(), almanac_roads_body(true)]);
    q("UPDATE encyclopedia_entries SET hint = ? WHERE unlock_key = 'roadkinds' AND hint = ?", [ALMANAC_ROADS_HINT, ALMANAC_ROADS_HINT_OLD]);

    // 3. The mentor page's hint names the page as the menu does (Friends)
    q("UPDATE encyclopedia_entries SET hint = ? WHERE unlock_key = 'pmentor:graduate' AND hint = ?",
        ['Ask an experienced gnome to be your mentor (Friends → Gnome mentor).', 'Ask an experienced gnome to be your mentor (Gnome friends → Gnome mentor).']);

    // 4. Town lore: a reworded line replaces its old row (never both), the Tales pages are rebuilt and their hints get today's wording
    require_once __DIR__ . '/town.php';
    town_lore_reworded();
    town_lore_pages();

    // 5. Village pages: a page that reads as generated with an earlier wording of its second sentence gets today's text
    require_once __DIR__ . '/adventure_data.php';
    foreach (q("SELECT l.*, z.name AS zone_name FROM locations l LEFT JOIN zones z ON z.id = l.zone_id WHERE l.kind = 'village'")->fetchAll() as $v) {
        $page = q_one('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['village:' . $v['slug']]);
        if (!$page) continue;
        $now = village_page_body($v, (string)($v['zone_name'] ?? ''));
        $cur = (string)$page['body'];
        if ($cur === $now) continue;
        foreach (ALMANAC_3001_VILLAGE_LINES as $line => $olds) {
            if (!str_contains($now, $line)) continue;
            foreach ($olds as $old) {
                if ($cur !== str_replace($line, $old, $now)) continue;
                q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$now, $page['id']]);
                continue 3;
            }
        }
    }

    // 6. The Dam Debt: a curly apostrophe like every other page (data/world_v2_places.txt)
    $old = "The beavers' great dam, and the long ledger";
    $new = 'The beavers’ great dam, and the long ledger';
    foreach (['encyclopedia_entries' => 'body', 'locations' => 'description', 'landmarks' => 'description'] as $table => $col) {
        foreach (q("SELECT id, $col AS t FROM $table WHERE $col LIKE ?", ['%great dam, and the long ledger%'])->fetchAll() as $row) {
            $t = str_replace($old, $new, (string)$row['t']);
            if ($t !== (string)$row['t']) q("UPDATE $table SET $col = ? WHERE id = ?", [$t, $row['id']]);
        }
    }

    // 7. Petalpin’s Posies: a shift is not half an hour on the game clock (it takes the long-job time)
    q("UPDATE shops SET description = ? WHERE slug = 'petalpins-posies' AND description = ?", [
        'The florist at Mossbottom Market: buckets of cut flowers, string, scissors and a counter that smells wonderful. Gnomes are always welcome to lend a hand for a shift.',
        'The florist at Mossbottom Market: buckets of cut flowers, string, scissors and a counter that smells wonderful. Gnomes are always welcome to lend a hand for half an hour.']);

    // 8. Treks: the Chapter III book texts lose the shouted first line that repeated the page title (only a text that is still our draft),
    //    then every Treks page takes the text of its book.* slot (half of them were left on the first draft)
    try {
        require_once __DIR__ . '/trek_data.php';
        $drafts = trek_drafts();
        foreach (TREK_BOOK_OLD_HEADS as $slug => $head) {
            $draft = (string)($drafts['book.' . $slug] ?? '');
            if ($draft === '') continue;
            foreach (q('SELECT id, body FROM trek_texts WHERE text_key = ?', ['book.' . $slug])->fetchAll() as $row) {
                if (trim((string)$row['body']) === $head . "\n" . $draft) q('UPDATE trek_texts SET body = ? WHERE id = ?', [$draft, $row['id']]);
            }
        }
        trek_sync_book_pages();
    } catch (PDOException $e) { /* a world without the Treks tables */ }
}
