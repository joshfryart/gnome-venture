<?php
declare(strict_types=1);

/**
 * Almanac review 2026-12-10, the Recipes chapter: brings a world that already has its recipe pages in line with what a new world writes.
 * Called once per world by ensure_almanac_fixes_3001() (almanac_3001.php), after the page texts of data/almanac_3001.php. Safe to repeat.
 * Only text the game itself wrote is touched (exact sentences, or a page whose prose is one of the forms the game can have written), so an admin's edit stays.
 *
 * What changed for a new world, and so here:
 * - A recipe that is one of several ways to make an item has its own page text (data/crafts.txt, 7th field; crafting.php craft_page_prose).
 *   The item itself keeps a description that is true however it was made: ALMANAC_3001_ITEM_OWN puts that back where a recipe's text had landed on the item.
 * - Leaf Mould spells out its potassium, Garden Tonic gives its time in game hours, every augment tells of the rare part a Fine or Masterwork tool takes,
 *   six dish texts use the curly apostrophe (ALMANAC_3001_RECIPE_TEXT).
 * - Needs lines name every ingredient (a part made after the page was written showed as its slug).
 * - Mossbottom's shops keep hours.
 */

/** Item slug => [the text of one recipe, the item's own text]. The first is taken off the item and off every page that is not that recipe's. */
const ALMANAC_3001_ITEM_OWN = [
    'worm-castings' => ['Gnat dust, aphid wings, flea legs and an earwig pincer, ground fine enough to pass for Worm Castings. Works into the soil over about 16 game hours: fertility +10, soil life +12, nitrogen +8, phosphorus +3, potassium +3. No worms were troubled.',
        'Works into the soil over about 16 game hours: fertility +10, soil life +12, nitrogen +8, phosphorus +3, potassium +3. Pure worm magic.'],
    'rock-dust' => ['Red Ochre and River Clay, dried and ground to a fine dust.', 'Finely ground stone.'],
    'straw-mulch' => ['Cottongrass dried and bundled into Straw Mulch. Covers a bed for 6 days.', 'Covers a bed for 6 days.'],
    'wood-chips' => ['A Birch Log chipped small. Covers a bed for 10 days.', 'Covers a bed for 10 days.'],
    'tool-repair-kit' => ['Flint and a twist of creature silk.', 'Flint, resin and a twist of fibre.'],
    'metal-pins' => ['Short tent pins knapped from a Flint Nodule. They hold a guy rope as well as iron ones.', 'Short iron tent pins, hammered flat at one end.'],
    'camping-pot' => ['A small pot shaped from River Clay and fired black, with a bail handle.', 'A small blackened pot with a bail handle.'],
    'canvas-sheet' => ['A stiff sheet of canvas woven from Coir Fibre alone.', 'A stiff sheet of waxed canvas.'],
    'beeswax-candles' => ['Candles in a clay dish, rolled from wasps’ Paper Comb and passed off as beeswax.', 'Honey-scented candles in a clay dish, made from your own hive’s wax.'],
    'bird-box' => ['A snug nest box on a post, with a Stolen Trinket inside to tempt the tenants.', 'A snug nest box on a post.'],
    'firefly-jar' => ['A single borrowed glow in a clay jar, which turns out to be enough.', 'Borrowed glow in a clay jar.'],
    'toadstool-ring' => ['A little ring of chanterelles.', 'A little ring of mushrooms.'],
    'healing-potion' => ['A sweet green tonic brewed from Leech Slime, and best not thought about.', 'A sweet green tonic.'],
    'strong-healing-potion' => ['A Venom Fang turned to better use, in a deep green tonic that fizzes.', 'A deep green tonic that fizzes.'],
    'stoneskin-brew' => ['A Scorpion Plate ground into River Clay. Muddy, gritty and very good for you.', 'Muddy, gritty and very good for you.'],
    'garden-tonic' => ['A green bottle brewed from a Croak Sac and a handful of Sphagnum Moss.', 'A green bottle of seaweed and meadow herbs.'],
];

/** [old, new]: sentences of item descriptions that changed, wherever they stand (the item, its recipe pages, a page that quotes it). */
const ALMANAC_3001_RECIPE_TEXT = [
    ['Covers a bed for 5 days. Moisture +12, soil life +6, fertility +3. Crumbly rotted leaves. K +3.', 'Covers a bed for 5 days. Moisture +12, soil life +6, fertility +3, potassium +3. Crumbly rotted leaves.'],
    ['nitrogen, phosphorus and potassium +10 each, soil life +4, within 5 minutes.', 'nitrogen, phosphorus and potassium +10 each, soil life +4, within about 8 game hours.'],
    ['its wear limit is 25% longer. Stays until the tool is replaced.', 'its wear limit is 25% longer. Stays until the tool is replaced. A Fine or Masterwork tool also takes one rare Hide part.'],
    ['even above what the tool could gather alone. 40 uses.', 'even above what the tool could gather alone. 40 uses. A Fine or Masterwork tool also takes one rare Plate part.'],
    ['35% chance of one extra item per find. 25 uses.', '35% chance of one extra item per find. 25 uses. A Fine or Masterwork tool also takes one rare Wing part.'],
    ['Luck +4 when the find is picked. 30 uses.', 'Luck +4 when the find is picked. 30 uses. A Fine or Masterwork tool also takes one rare Gem part.'],
    ['the next 3 mends that would cost Petals are free.', 'the next 3 mends that would cost Petals are free. A Fine or Masterwork tool also takes one rare Ooze part.'],
    ['a kit mend takes one fewer Tool Repair Kit (at least 1). 40 mends.', 'a kit mend takes one fewer Tool Repair Kit (at least 1). 40 mends. A Fine or Masterwork tool also takes one rare Silk part.'],
    ["the Maplewold's whole autumn on one table.", 'the Maplewold’s whole autumn on one table.'],
    ["Made from a breeder's cross, plum-dark with an apricot glow.", 'Made from a breeder’s cross, plum-dark with an apricot glow.'],
    ["A wild forager's jam, dark blue and tasting of heath and sky.", 'A wild forager’s jam, dark blue and tasting of heath and sky.'],
    ["Thick, tangy goat's-milk yogurt.", 'Thick, tangy goat’s-milk yogurt.'],
    ["A barrel's worth in a few small jars.", 'A barrel’s worth in a few small jars.'],
    ["A desert-traveller's friend.", 'A desert-traveller’s friend.'],
];

/** $old becomes $new in $text, once: a text that already holds $new is left as it is (several new texts start with their old one). */
function almanac_3001_swap(string $text, string $old, string $new): string
{
    return str_contains($text, $new) ? $text : str_replace($old, $new, $text);
}

/** Every text the game can have made from $seeds by putting a new text in the place of its old one, up to $depth times: [text => true]. */
function almanac_3001_forms(array $seeds, array $pairs, int $depth = 3): array
{
    $all = array_fill_keys($seeds, true);
    $front = array_keys($all);
    for ($d = 0; $d < $depth && $front; $d++) {
        $next = [];
        foreach ($front as $text) {
            $text = (string)$text;
            foreach ($pairs as [$old, $new]) {
                if (!str_contains($text, $old)) continue;
                $made = str_replace($old, $new, $text);
                if (!isset($all[$made])) { $all[$made] = true; $next[] = $made; }
            }
        }
        $front = $next;
    }
    return $all;
}

function almanac_3001_recipes(): void
{
    require_once __DIR__ . '/crafting.php';
    $recipes = q('SELECT r.slug, r.output_item_id, i.slug AS item FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE r.slug IS NOT NULL')->fetchAll();
    $ways = [];   // output item id => how many recipes make it
    foreach ($recipes as $r) $ways[(int)$r['output_item_id']] = ($ways[(int)$r['output_item_id']] ?? 0) + 1;
    $bySlug = array_column($recipes, null, 'slug');
    $own = craft_page_texts();

    // The review's [old, new] texts of the recipe pages, by the item the recipe makes
    $pairs = [];   // output item id => [[old, new], ...]
    $file = __DIR__ . '/data/almanac_3001.php';
    foreach (is_file($file) ? require $file : [] as [$key, , $old, $new]) {
        $r = str_starts_with((string)$key, 'recipe:') ? ($bySlug[substr((string)$key, 7)] ?? null) : null;
        if (!$r || $old === $new) continue;
        $item = (int)$r['output_item_id'];
        $pairs[$item][] = [(string)$old, (string)$new];
        if ($ways[$item] > 1 || isset($own[$r['slug']])) continue;
        // the only recipe of its item, and its page shows the item's text: the item says the same as the page
        $text = (string)q_val('SELECT description FROM items WHERE id = ?', [$item]);
        $fixed = almanac_3001_swap($text, (string)$old, (string)$new);
        if ($fixed !== $text) q('UPDATE items SET description = ? WHERE id = ?', [$fixed, $item]);
    }

    // 1. Item descriptions: a new text put in twice is put right, one recipe's text comes off the shared item, changed sentences go in
    $itemText = [];   // item id => description, as it stands after this step
    foreach (q('SELECT id, slug, description FROM items WHERE id IN (SELECT output_item_id FROM recipes)')->fetchAll() as $it) {
        $text = (string)$it['description'];
        foreach ($pairs[(int)$it['id']] ?? [] as [$old, $new]) {
            $twice = str_contains($new, $old) ? str_replace($old, $new, $new) : '';
            while ($twice !== '' && $twice !== $new && str_contains($text, $twice)) $text = str_replace($twice, $new, $text);
        }
        if (isset(ALMANAC_3001_ITEM_OWN[$it['slug']])) {
            [$one, $all] = ALMANAC_3001_ITEM_OWN[$it['slug']];
            while (str_contains($text, $one)) $text = str_replace($one, $all, $text);
        }
        foreach (ALMANAC_3001_RECIPE_TEXT as [$old, $new]) $text = almanac_3001_swap($text, $old, $new);
        if ($text !== (string)$it['description']) q('UPDATE items SET description = ? WHERE id = ?', [$text, $it['id']]);
        $itemText[(int)$it['id']] = $text;
    }

    // 2. Pages
    $forms = [];   // output item id => texts the game can have written for a page of it, without the recipe's own text
    foreach (q('SELECT id, unlock_key, title, chapter, body FROM encyclopedia_entries')->fetchAll() as $e) {
        $body = (string)$e['body'];
        $key = (string)$e['unlock_key'];
        $r = str_starts_with($key, 'recipe:') ? ($bySlug[substr($key, 7)] ?? null) : null;
        $new = $body;
        if (!$r) foreach (ALMANAC_3001_ITEM_OWN as [$one, $all]) while (str_contains($new, $one)) $new = str_replace($one, $all, $new);   // a page that quotes the item
        foreach (ALMANAC_3001_RECIPE_TEXT as [$old, $to]) $new = almanac_3001_swap($new, $old, $to);
        if ($e['title'] === 'Mossbottom Market' && $e['chapter'] === 'General') {
            $new = str_replace('Shops never close here.', 'Its shops open at 06:00 and shut at 22:00 by your gnome’s clock.', $new);   // the shops keep hours (the game clock)
        }
        if ($r && ($cut = strpos($new, "\n\n[b]Makes:[/b]")) !== false) {
            // A recipe page: its prose is the recipe's own text, or the item's. Only prose the game can have written is replaced.
            $item = (int)$r['output_item_id'];
            $mine = $own[$r['slug']] ?? '';
            foreach ($pairs[$item] ?? [] as [$old, $to]) {   // a new text that starts with its old one, put in twice
                $twice = str_contains($to, $old) ? str_replace($old, $to, $to) : '';
                while ($twice !== '' && $twice !== $to && str_contains($new, $twice)) $new = str_replace($twice, $to, $new);
            }
            $cut = (int)strpos($new, "\n\n[b]Makes:[/b]");
            if (isset(ALMANAC_3001_ITEM_OWN[$r['item']])) {
                // another recipe's text on this page (it came with the shared item): the item's own sentence goes back, whatever the item says now
                [$one, $all] = ALMANAC_3001_ITEM_OWN[$r['item']];
                $first = strpos($one, '. ') === false ? $one : substr($one, 0, strpos($one, '. ') + 1);
                if (!str_starts_with($mine, $first)) while (str_contains($new, $one)) $new = str_replace($one, $all, $new);
                $cut = (int)strpos($new, "\n\n[b]Makes:[/b]");
            }
            $text = $itemText[$item] ?? '';
            $want = craft_page_prose((string)$r['slug'], $text);
            $prose = substr($new, 0, $cut);
            if ($prose !== $want && $text !== '') {
                if (!isset($forms[$item])) {
                    $back = $text;   // the item's text as it was before the review
                    foreach (array_merge($pairs[$item] ?? [], ALMANAC_3001_RECIPE_TEXT) as [$old, $to]) $back = str_replace($to, $old, $back);
                    $forms[$item] = [[$text, $back], $pairs[$item] ?? []];
                }
                [$seeds, $steps] = $forms[$item];
                if ($mine !== '') $seeds = array_merge($seeds, [$want, craft_page_prose((string)$r['slug'], $seeds[1])]);
                if (isset(almanac_3001_forms($seeds, $steps)[$prose])) $new = $want . substr($new, $cut);
            }
        }
        if ($new !== $body) q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [$new, $e['id']]);
    }

    // 3. Needs lines: an ingredient made after the page was written is named now
    recipe_pages_name_ingredients();
}
