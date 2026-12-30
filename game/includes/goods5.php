<?php
declare(strict_types=1);

/**
 * The goods of the new garden (rework): soil items, garden tools and leftovers say what they do now (soil hearts, a piece on the puzzle box belt),
 * things the garden has no use for leave Twigg's shelf, and the guides of closed regions go. Rows only; runs once a version, after everything that adds items.
 */

/** Soil goods: slug => what it is. How much it feeds stands on the item card (item_facts). */
const GOODS5_SOIL = [
    'plain-compost' => 'Dark, crumbly and smells of last autumn. Feeds one bed.',
    'rich-loam' => 'The good stuff. Black as cake and nearly as heavy. Feeds one bed well.',
    'worm-castings' => 'What worms leave behind. Beds adore it. Best not to ask.',
    'leaf-mould' => 'Last year’s leaves, rotted down to crumbs. Feeds one bed.',
    'kelp-meal' => 'Dried, ground seaweed. Feeds one bed, and the garden smells of the sea till supper.',
    'shell-meal' => 'Empty shells, crushed small. Feeds one bed.',
    'worm-tea' => 'Worm castings steeped in rainwater. For the bed. Only for the bed.',
    'wood-ash' => 'Soft grey ash from a garden fire. Feeds one bed.',
    'rock-dust' => 'Finely ground stone. Feeds one bed, though you’d never think it.',
    'fern-tea' => 'Young fern tips soaked until they smell green. Feeds one bed.',
    'earthworm' => 'A wriggly friend from the old mine. Let it go in a bed, or keep a few for a worm bin.',
    'garden-tonic' => 'A green bottle of seaweed and meadow herbs. Pour it on one bed.',
];

/** Other texts that spoke of the old garden or of closed regions. */
const GOODS5_TEXT = [
    'straw-mulch' => 'A bundle of clean straw. Thatchers want it, and leaf mould starts with it.',
    'wood-chips' => 'A log chipped small. Pressed into planks, or burned for ash.',
    'cardboard-sheet' => 'Flat, brown and out of work. Good for sitting on.',
    'frankincense-tear' => 'A golden bead of resin from a very long way off. Warm it and the whole burrow smells like a temple.',
    'saffron-thread' => 'A single red thread of saffron, worth more than its weight in almost anything.',
    'agarwood-chip' => 'A dark, resin-soaked chip of a very rare wood. One splinter scents a room for a week.',
    'tanzanite-chip' => 'A violet-blue chip of stone from a mountain nobody here has seen. It changes colour when you turn it.',
    'black-opal' => 'A black stone with a fire of every colour inside it.',
];

/** Tools whose old text counted squares, rows and weeds: slug => the new flavour. */
const GOODS5_TOOL = [
    'copper-watering-can' => 'A wide copper rose. It sounds like rain on a tin roof.', 'seed-scoop' => 'Drops seeds in neat little threes.', 'seed-drill' => 'Sows a straight line while you walk.',
    'compost-scoop' => 'A dented scoop. The dent is the best part.', 'garden-fork' => 'Four tines, all still pointing the same way.', 'wheelbarrow' => 'One wheel, one squeak.',
    'hand-fork' => 'Small, and pointier than it looks.', 'hori-hori' => 'A soil knife that roots out the stubborn ones.', 'stirrup-hoe' => 'Skims along just under the soil.',
    'masterwork-stirrup-hoe' => 'Roots seem to leave before it arrives.', 'harvest-trug' => 'A shallow wooden trug, mended twice.', 'harvest-sack' => 'Big enough to nap in.',
    'broadfork' => 'Two handles and a row of long tines. Stand on it and lean back.', 'soil-test-kit' => 'Paper strips, a tiny spoon and a chart nobody can read.',
    'soil-probe' => 'A long steel probe with a dial. The dial goes up to eleven.',
];

const GOODS5_CLOVER = 'A low clover that wakes tired soil up again. Bees adore it.';

/** Tools that cost more than their piece is worth: slug => Petals. */
const GOODS5_PRICE = ['broadfork' => 60, 'soil-test-kit' => 60];

/** Garden tools do no garden work any more: each is a piece on the puzzle box belt. type => the piece's name (data/pf_pieces.txt, t:<type>). */
function goods5_tool_pieces(): array
{
    static $n = null;
    if ($n !== null) return $n;
    $n = [];
    foreach (file(__DIR__ . '/data/pf_pieces.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) if (preg_match('/^t:(\w+)\|([^|]+)\|/', $line, $m)) $n[$m[1]] = $m[2];
    return $n;
}

/** "Sturdy tool. A wide copper rose. On your puzzle box belt it is the Cool Shower." '' for a tool that works on the trail. */
function goods5_tool_text(string $slug, string $type, int $tier, string $flavour): string
{
    $piece = goods5_tool_pieces()[$type] ?? '';
    if ($piece === '' || in_array($type, GATHER_TOOLS, true)) return '';
    return (TOOL_TIERS[$tier] ?? 'Worn') . ' garden tool. ' . (GOODS5_TOOL[$slug] ?? $flavour) . ' On your puzzle box belt it is the ' . $piece . '.';
}

/** Put it all right. Safe to repeat. */
function goods5_finish(): void
{
    require_once __DIR__ . '/tools.php';
    db_tx(function (): void {
        $new = GOODS5_SOIL + GOODS5_TEXT;
        foreach (TOOL_ITEMS as [$type, $tier, $name, , , $flavour]) $new[tool_slug($name)] = goods5_tool_text(tool_slug($name), $type, $tier, $flavour);
        foreach (['broadfork' => 'broadfork', 'soil-test-kit' => 'soiltest'] as $slug => $type) $new[$slug] = goods5_tool_text($slug, $type, 1, '');
        foreach (array_filter($new) as $slug => $text) goods5_text($slug, $text);
        q("UPDATE items SET category = 'soil' WHERE slug = 'leaf-mould'");
        q("UPDATE items SET category = 'part' WHERE slug IN ('straw-mulch', 'wood-chips')");
        q("UPDATE items SET category = 'misc' WHERE slug = 'cardboard-sheet'");
        q("DELETE FROM shop_stock WHERE item_id IN (SELECT id FROM items WHERE slug = 'cardboard-sheet')");
        foreach (GOODS5_PRICE as $slug => $p) {
            q('UPDATE items SET base_price = ? WHERE slug = ?', [$p, $slug]);
            q('UPDATE shop_stock SET price_min = ?, price_max = ?, current_price = ? WHERE item_id IN (SELECT id FROM items WHERE slug = ?)', [$p, $p, $p, $slug]);
        }
        q("UPDATE plants SET description = ? WHERE slug = 'white-clover'", [GOODS5_CLOVER]);
        q("UPDATE encyclopedia_entries SET body = ? WHERE unlock_key = 'plant:white-clover'", [GOODS5_CLOVER . "\n\nIt is dug in, not picked, and heals the bed."]);
        goods5_drop_guides();
    });
}

/** A new item text, also on the recipe pages that quote it. */
function goods5_text(string $slug, string $text): void
{
    $it = q_one('SELECT id, description FROM items WHERE slug = ?', [$slug]);
    if (!$it || (string)$it['description'] === $text) return;
    q('UPDATE items SET description = ? WHERE id = ?', [$text, $it['id']]);
    // a page is prose, a blank line, then "[b]Makes:[/b]": the prose keeps its own first sentence and drops the old numbers
    foreach (q('SELECT slug FROM recipes WHERE output_item_id = ?', [$it['id']])->fetchAll(PDO::FETCH_COLUMN) as $r) {
        if (!$e = q_one('SELECT id, body FROM encyclopedia_entries WHERE unlock_key = ?', ['recipe:' . $r])) continue;
        [$prose, $rest] = explode("\n\n", (string)$e['body'], 2) + [1 => ''];
        $own = str_starts_with((string)$it['description'], mb_substr($prose, 0, 12)) ? $text : preg_split('/(?<=[.!?])\s+/u', $prose, 2)[0];
        q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$own . ($rest === '' ? '' : "\n\n" . $rest), $e['id']]);
    }
}

/** Guides of regions that are closed, unless somebody holds one. */
function goods5_drop_guides(): void
{
    foreach (q("SELECT id, effects FROM items WHERE category = 'guide'")->fetchAll() as $g) {
        $code = strtoupper(substr((string)((json_decode((string)$g['effects'], true) ?: [])['guide'] ?? ''), 7));
        if ($code === '' || in_array($code, R5, true) || q_val('SELECT 1 FROM user_items WHERE item_id = ? AND qty > 0', [$g['id']])) continue;
        foreach (['shop_stock', 'user_items'] as $t) q("DELETE FROM $t WHERE item_id = ?", [$g['id']]);
        q('DELETE FROM items WHERE id = ?', [$g['id']]);
    }
}
