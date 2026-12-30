<?php
declare(strict_types=1);
/**
 * Crafting: one system for cooking, tool-making and garden supplies.
 * A recipe is discovered once you've collected every ingredient (grown it, gathered it, or held it),
 * and stays discovered after the ingredients are used up.
 */
require_once __DIR__ . '/gardens.php';
require_once __DIR__ . '/gnome.php';
require_once __DIR__ . '/parts.php';

/** category => [label, icon, building needed (or null), blurb] */
const CRAFT_CATEGORIES = [
    'cooking' => ['Cooking', '🍳', 'kitchen', 'Meals from your harvests and the wild. One meal buff at a time; meals also restore energy.'],
    'pantry' => ['Pantry', '🫙', 'kitchen', 'Jam, pickles, sauerkraut and cordials from your harvests, kept in the jars of a Pantry (a Kitchen add-on). They take game days (one per sleep), never spoil, and sell for more than the crops.'],
    'tools'   => ['Tools', '🔨', 'tool_shed', 'Upgrade your tools with things you gather on adventures. Masterwork tools can only be made here.'],
    'garden'  => ['Garden supplies', '🪴', null, 'Compost, loam and mulch from gathered materials. No building needed.'],
    'potions' => ['Potions', '🧪', null, 'Healing potions for you and your pals, draughts and brews for a short boost, and a tonic for the soil. No building needed.'],
    'building' => ['Building', '🧱', null, 'Dressed stone, timber and rope for repairing the Hollow’s ruined landmarks (take on a repair at the place itself). No building needed.'],
    'decor' => ['Yard & decor', '🏡', null, 'Paths, fences and ornaments for your yard, from things you gather. No building needed. Place them with ✏️ Design yard.'],
];

/** Add any missing recipes from recipes.txt and crafts.txt. Never changes ones that exist. */
function ensure_crafts(): int
{
    require_once __DIR__ . '/catalog.php';
    require_once __DIR__ . '/rebuild.php';
    ensure_building_items();   // v0.7.29: stone, timber and rope must exist before their recipes
    ensure_food_scrap();       // v0.9.4: the Food Scrap item must exist before the scrap compost recipe
    require_once __DIR__ . '/yard.php';
    ensure_decor_items();      // v0.7.33: yard decor, some of it crafted
    require_once __DIR__ . '/pal_jobs.php';
    pj_ensure_content();       // v2.3.0: the Healing Potion must exist before its recipe
    require_once __DIR__ . '/gathering.php';
    gather_ensure_satchel_items();   // v2.6.06: the satchels must exist before their recipes
    require_once __DIR__ . '/pfdeck.php';
    pfd_ensure_content();      // 2.6.74: the fight belts (shop) and the Tool Repair Kit must exist before its recipe (only once the setting pfight_v1 is on)
    gclock_ensure_camping();   // sleep-days: canvas, pins, pot and the camping gear itself (items and shop stock) before the crafts file
    if (!q_val("SELECT 1 FROM recipes WHERE slug = 'opening-day-bunting'")) { require_once __DIR__ . '/festival.php'; festival_ensure_items(); }   // 2.7.58 EC4: the Opening Day Bunting must exist before its recipe
    $stats = ['items' => 0];
    $added = import_recipes($stats);
    // Recipes made before v0.7.5 have no slug: give them their dish's slug
    q("UPDATE recipes SET slug = (SELECT slug FROM items WHERE items.id = recipes.output_item_id) WHERE slug IS NULL");
    foreach (catalog_lines('crafts.txt') as $r) {
        if (count($r) < 6) continue;
        [$slug, $name, $cat, $makes, $ingr, $energy] = $r;   // an optional 7th field is the recipe's own Almanac text (craft_page_texts)
        if (!isset(CRAFT_CATEGORIES[$cat]) || q_val('SELECT 1 FROM recipes WHERE slug = ?', [$slug])) continue;
        [$outSlug, $outQty] = array_map('trim', explode(':', $makes) + [1 => 1]);
        $outId = item_id_by_slug($outSlug);
        if (!$outId) continue;   // output item missing (e.g. deleted in admin): skip quietly
        $ing = [];
        foreach (explode(',', $ingr) as $pair) {
            [$s, $n] = array_map('trim', explode(':', $pair) + [1 => 1]);
            if ($s !== '') $ing[$s] = max(1, (int)$n);
        }
        if (in_array($cat, ['cooking', 'pantry'], true) && array_filter(array_keys($ing), fn($k) => part_key((string)$k))) continue;   // 2.7.58: any-/rare- parts only in the untimed categories
        if ($slug === 'food-scrap-compost') $ing = ['food-scrap' => max(1, (int)setting('scrap_compost_cost'))];   // v0.9.4
        db_insert('recipes', ['name' => $name, 'slug' => $slug, 'category' => $cat, 'output_item_id' => $outId,
            'output_qty' => max(1, (int)$outQty), 'ingredients' => json_encode($ing), 'energy' => energy_cost_scale(max(0, (int)$energy)),
            'cook_minutes' => 0]);
        $added++;
    }
    // Almanac pages, one per recipe (chapter "Recipes"), unlocked the first time you make it
    foreach (q('SELECT r.slug, r.name, r.category, r.ingredients, r.output_qty, i.name AS out_name, i.description
                FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE r.slug IS NOT NULL')->fetchAll() as $r) {
        $key = 'recipe:' . $r['slug'];
        if (q_val('SELECT 1 FROM encyclopedia_entries WHERE unlock_key = ?', [$key])) continue;
        $cat = CRAFT_CATEGORIES[$r['category']] ?? CRAFT_CATEGORIES['cooking'];
        db_insert('encyclopedia_entries', ['chapter' => 'Recipes', 'category' => $r['category'] === 'pantry' ? 'Preserves' : $cat[0], 'title' => $r['name'],
            'body' => craft_page_prose((string)$r['slug'], (string)$r['description']) . "\n\n[b]Makes:[/b] " . (int)$r['output_qty'] . ' × ' . $r['out_name']
                . "\n[b]Needs:[/b] " . recipe_ingredient_text((string)$r['ingredients']),
            'unlock_key' => $key, 'hint' => 'Collect every ingredient, then make it.', 'sort_order' => 0]);
    }
    recipe_pages_name_ingredients();
    return $added;
}

/** A recipe's own Almanac text where it has one. The Worm Bin's recipe is made in games.php, so its text lives here; the rest are the 7th field of crafts.txt. */
const CRAFT_PAGE_TEXT = [
    'worm-bin' => 'Earthworms set to work on a little Plain Compost. What they leave behind is Worm Castings. {item}',
];

/** Recipe slug => its own Almanac text, from the optional 7th field of data/crafts.txt and CRAFT_PAGE_TEXT. */
function craft_page_texts(): array
{
    static $texts = null;
    if ($texts !== null) return $texts;
    require_once __DIR__ . '/catalog.php';
    $texts = CRAFT_PAGE_TEXT;
    foreach (catalog_lines('crafts.txt') as $r) if (($r[6] ?? '') !== '') $texts[$r[0]] = $r[6];
    return $texts;
}

/**
 * The prose of a recipe's Almanac page. Most recipes show what their item says. A recipe that is one of several ways to make an item can have its own text,
 * so the page talks about what goes into this one: {item} stands for the item's whole description, {rest} for the description after its first sentence.
 */
function craft_page_prose(string $slug, string $itemText): string
{
    $text = craft_page_texts()[$slug] ?? '';
    if ($text === '') return $itemText;
    $cut = strpos($itemText, '. ');
    return trim(strtr($text, ['{item}' => $itemText, '{rest}' => $cut === false ? '' : substr($itemText, $cut + 2)]));
}

/**
 * A recipe page is written once, and an ingredient item made after it (a creature part, say) was printed as its slug in the Needs line.
 * This puts the item's name there once the item exists. Only a "N × slug" that still reads exactly so is changed. Safe to repeat.
 */
function recipe_pages_name_ingredients(): int
{
    $n = 0;
    $ingredients = [];
    foreach (q("SELECT e.id, e.body, e.unlock_key FROM encyclopedia_entries e WHERE e.unlock_key LIKE 'recipe:%' AND e.body LIKE '%[b]Needs:[/b] %'")->fetchAll() as $row) {
        $body = (string)$row['body'];
        $at = strrpos($body, '[b]Needs:[/b] ') + strlen('[b]Needs:[/b] ');
        $end = strpos($body, "\n", $at);
        $line = $end === false ? substr($body, $at) : substr($body, $at, $end - $at);
        if (!preg_match('/ × [a-z0-9]+(-[a-z0-9]+)*(, |$)/u', $line)) continue;   // nothing that looks like a slug
        if (!$ingredients) foreach (q('SELECT slug, ingredients FROM recipes WHERE slug IS NOT NULL')->fetchAll() as $r) $ingredients[(string)$r['slug']] = json_decode((string)$r['ingredients'], true) ?: [];
        $mine = $ingredients[substr((string)$row['unlock_key'], 7)] ?? [];
        $parts = explode(', ', $line);
        foreach ($parts as $i => $part) {
            [$qty, $slug] = explode(' × ', $part, 2) + [1 => ''];
            if (!isset($mine[$slug]) || part_key($slug)) continue;
            $name = (string)q_val('SELECT name FROM items WHERE slug = ?', [$slug]);
            if ($name !== '') $parts[$i] = $qty . ' × ' . $name;
        }
        $new = implode(', ', $parts);
        if ($new === $line) continue;
        q('UPDATE encyclopedia_entries SET body = ? WHERE id = ?', [substr($body, 0, $at) . $new . ($end === false ? '' : substr($body, $end)), $row['id']]);
        $n++;
    }
    return $n;
}

function recipe_ingredient_text(string $json): string
{
    $parts = [];
    foreach (json_decode($json, true) ?: [] as $slug => $n) {
        $name = part_ingredient_label((string)$slug) ?? (q_val('SELECT name FROM items WHERE slug = ?', [$slug]) ?: $slug);
        $parts[] = (int)$n . ' × ' . $name;
    }
    return implode(', ', $parts);
}

/** Item slugs this player has ever collected: crops grown, things gathered, or anything in the satchel now. */
function collected_slugs(int $uid): array
{
    $s = [];
    foreach (q('SELECT p.slug FROM user_plant_knowledge k JOIN plants p ON p.id = k.plant_id WHERE k.user_id = ? AND k.knowledge > 0', [$uid])->fetchAll(PDO::FETCH_COLUMN) as $x) $s[$x] = true;
    foreach (q("SELECT SUBSTR(e.unlock_key, 8) FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id
                WHERE ue.user_id = ? AND e.unlock_key LIKE 'gather:%'", [$uid])->fetchAll(PDO::FETCH_COLUMN) as $x) $s[$x] = true;
    foreach (q('SELECT i.slug FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0', [$uid])->fetchAll(PDO::FETCH_COLUMN) as $x) $s[$x] = true;
    // v1.1.0: items you have ever received that have an Almanac page (give_item opens "item:<slug>"), e.g. a Hen Egg from Biddy: eggs are never grown, and used-up eggs still count
    foreach (q("SELECT SUBSTR(e.unlock_key, 6) FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id
                WHERE ue.user_id = ? AND e.unlock_key LIKE 'item:%'", [$uid])->fetchAll(PDO::FETCH_COLUMN) as $x) $s[$x] = true;
    return $s;
}

/** Rework: ids of the inn villages this gnome has mended as far as Build. The hearth there works as a level 1 Kitchen. */
function inn_hearths(int $uid): array
{
    if (!rw_on() || $uid < 1) return [];
    rw_load_modules();
    if (!mend_on()) return [];
    static $inns = null;
    if ($inns === null) {
        $slugs = array_column(R5_SERVICE, 'inn');
        $inns = array_map('intval', q('SELECT id FROM locations WHERE slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')', $slugs)->fetchAll(PDO::FETCH_COLUMN));
    }
    return array_keys(array_filter(mend_done_map($uid, $inns), fn(array $done) => in_array('build', $done, true)));
}

/** Is the gnome standing at such a hearth now? */
function inn_hearth(int $uid): bool
{
    $at = inn_hearths($uid);
    return $at && in_array((int)q_val('SELECT location_id FROM users WHERE id = ?', [$uid]), $at, true);
}

/** Is the gnome standing in a workshop they have mended? Tools can be made there without a shed, and an upgrade takes a quarter less material. */
function mended_workshop(int $uid): bool
{
    if (!rw_on() || $uid < 1) return false;
    rw_load_modules();
    if (!mend_on()) return false;
    $slug = (string)q_val('SELECT l.slug FROM users u JOIN locations l ON l.id = u.location_id WHERE u.id = ?', [$uid]);
    foreach (R5_SERVICE as $code => $places) if ($slug !== '' && $places['workshop'] === $slug) return place_open($uid, 'workshop', $code);
    return false;
}

/** [slug => qty] of a recipe at the bench where the gnome stands: in a mended workshop a tool upgrade (it uses up a tool) takes 25% less of the rest. */
function workshop_need(int $uid, array $need): array
{
    if (count($need) < 2 || !rw_on()) return $need;
    static $tools = null;
    $tools ??= array_flip(q("SELECT slug FROM items WHERE category = 'tool'")->fetchAll(PDO::FETCH_COLUMN));
    if (!array_intersect_key($need, $tools) || !mended_workshop($uid)) return $need;
    foreach ($need as $slug => $n) if (!isset($tools[$slug])) $need[$slug] = max(1, $n - (int)ceil($n / 4));
    return $need;
}

/** Why a known recipe cannot be made yet: its grain waits for a mill. '' when nothing is in the way. */
function recipe_shut_text(int $uid, string $slug): string
{
    if (!rw_on() || $uid < 1) return '';
    rw_load_modules();
    if (!mend_on() || place_open($uid, 'recipe', $slug)) return '';
    $code = place_recipe_mill($slug);
    return 'The grain needs a mill. Build the one at ' . q_val('SELECT name FROM locations WHERE slug = ?', [place_service_slug('mill', $code)]) . '.';
}

/** The best Kitchen this gnome can cook in right now: 1-3, the hearth of a mended inn counts as 1, 0 = none. */
function kitchen_level(int $uid): int
{
    require_once __DIR__ . '/gardens.php';
    return user_building_bonus($uid, 'kitchen')['best'] ?: (int)inn_hearth($uid);
}

/** What to do without a Kitchen. */
function kitchen_need_text(): string
{
    $b = BUILDINGS['kitchen'];
    return 'You need a ' . $b[0] . ' in one of your gardens for that (garden level ' . $b[2] . ').' . (rw_on() ? ' Or stand at the hearth of an inn you have mended, like the one in Honeybrook.' : '');
}

/** What to do without a Tool Shed. */
function shed_need_text(): string
{
    $b = BUILDINGS['tool_shed'];
    return 'You need a ' . $b[0] . ' in one of your gardens for that (garden level ' . $b[2] . ').' . (rw_on() ? ' Or stand in a village workshop you have mended.' : '');
}

/** Which building (if any) the player has for each category: category => plot id (0 = none needed / missing). */
function craft_stations(int $uid): array
{
    $out = [];
    foreach (CRAFT_CATEGORIES as $cat => [, , $b]) {
        $out[$cat] = $b === null ? -1 : (int)q_val('SELECT gb.plot_id FROM garden_buildings gb JOIN plots p ON p.id = gb.plot_id
                     WHERE p.user_id = ? AND gb.building = ? ORDER BY gb.plot_id LIMIT 1', [$uid, $b]);
    }
    if ($out['cooking'] === 0 && inn_hearth($uid)) $out['cooking'] = -1;
    if ($out['tools'] === 0 && mended_workshop($uid)) $out['tools'] = -1;
    return $out;   // -1 = no building needed, 0 = missing, >0 = the garden that has it
}

/** All recipes with ingredient status. Newly discovered ones are saved to user_recipes. */
function craft_recipes(int $uid, ?string $category = null): array
{
    $have = [];
    $famHave = [];   // 2.7.58: family => [any, rare, [slugs held]] for any-<family> / rare-<family> ingredients
    foreach (q('SELECT i.slug, i.category, i.rarity, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ?', [$uid])->fetchAll() as $r) {
        $have[$r['slug']] = (int)$r['qty'];
        if (($fam = part_family((string)$r['slug'], (string)$r['category'])) !== null && (int)$r['qty'] > 0) {
            $famHave[$fam]['any'] = ($famHave[$fam]['any'] ?? 0) + (int)$r['qty'];
            if (part_is_rare($r)) $famHave[$fam]['rare'] = ($famHave[$fam]['rare'] ?? 0) + (int)$r['qty'];
        }
    }
    $seen = collected_slugs($uid);
    $learned = array_fill_keys(q('SELECT recipe_id FROM user_recipes WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN), true);
    $names = [];
    $sql = 'SELECT r.*, i.name AS out_name, i.description, i.effects, i.category AS out_cat FROM recipes r JOIN items i ON i.id = r.output_item_id';
    $rows = $category ? q($sql . ' WHERE r.category = ? ORDER BY r.name', [$category])->fetchAll() : q($sql . ' ORDER BY r.name')->fetchAll();
    require_once __DIR__ . '/pfdeck.php';
    if (!pfd_gear_open(pfd_user($uid))) $rows = array_values(array_filter($rows, fn($r) => !pfd_gear_slug((string)($r['slug'] ?? ''))));   // 2.7.08: the Tool Repair Kit recipe waits for pfight_v1 on for all
    $want = [];   // v2.3.7: every ingredient name in one query (was one query per ingredient slug)
    foreach ($rows as $r) foreach (array_keys(json_decode((string)$r['ingredients'], true) ?: []) as $slug) $want[(string)$slug] = true;
    foreach (array_chunk(array_keys($want), 400) as $part) {
        foreach (q('SELECT slug, name FROM items WHERE slug IN (' . implode(',', array_fill(0, count($part), '?')) . ')', $part)->fetchAll() as $it) $names[(string)$it['slug']] = (string)$it['name'];
    }
    require_once __DIR__ . '/craft_mastery.php';
    $madeBy = [];   // mastery: makes per recipe in one query
    foreach (q('SELECT recipe_id, made FROM user_recipes WHERE user_id = ?', [$uid])->fetchAll() as $mr) $madeBy[(int)$mr['recipe_id']] = (int)$mr['made'];
    $marks = craft_mastery_list('mastery_tiers', [10, 50, 200]);
    $out = [];
    foreach ($rows as $r) {
        $mt = craft_mastery_tier_of($madeBy[(int)$r['id']] ?? 0, $marks);
        $ings = [];
        $all = true;
        $can = true;
        foreach (workshop_need($uid, json_decode((string)$r['ingredients'], true) ?: []) as $slug => $qty) {
            $qty = craft_mastery_qty((int)$qty, $mt);   // lighter materials at mastery tiers
            $names[$slug] ??= part_ingredient_label((string)$slug) ?? (string)$slug;
            $pk = part_key((string)$slug);
            $h = $pk ? ($famHave[$pk[1]][$pk[0]] ?? 0) : ($have[$slug] ?? 0);
            $all = $all && ($pk ? ($h > 0 || part_family_seen($pk, $seen)) : isset($seen[$slug]));
            $can = $can && $h >= $qty;
            $ings[] = ['slug' => $slug, 'name' => $names[$slug], 'qty' => (int)$qty, 'have' => $h, 'seen' => $pk ? ($h > 0 || part_family_seen($pk, $seen)) : isset($seen[$slug])];
        }
        $known = isset($learned[$r['id']]);
        if (!$known && $all && $ings) {
            try {
                db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => $r['id'], 'learned_at' => now()]);
            } catch (PDOException $e) {
                // two tabs at once: already saved
            }
            $known = true;
            $r['new'] = true;
        }
        $out[] = $r + ['ings' => $ings, 'known' => $known, 'can' => $can && $ings];
    }
    return $out;
}

/**
 * v0.7.88: the stock a recipe's ingredients need, read fresh for one gnome:
 * [slug => ['id', 'name', 'qty' (per make), 'have']]. Ingredients the gnome has never seen have have = 0.
 */
function craft_stock(int $uid, string $json, int $recipeId = 0): array
{
    require_once __DIR__ . '/craft_mastery.php';
    $mt = craft_mastery_recipe_tier($uid, $recipeId);   // mastery: lighter materials, never below 1 or half the base
    $need = workshop_need($uid, json_decode($json, true) ?: []);
    if (!$need) return [];
    $slugs = array_values(array_filter(array_map('strval', array_keys($need)), fn($k) => !part_key($k)));   // 2.7.58: any-/rare- keys are not item slugs
    $in = implode(',', array_fill(0, count($slugs), '?'));
    $by = [];
    if ($slugs) foreach (q("SELECT i.id, i.slug, i.name, COALESCE(ui.qty, 0) AS have FROM items i
                LEFT JOIN user_items ui ON ui.item_id = i.id AND ui.user_id = ?
                WHERE i.slug IN ($in)", array_merge([$uid], $slugs))->fetchAll() as $row) {
        $by[(string)$row['slug']] = $row;
    }
    $stock = [];
    foreach ($need as $slug => $qty) {
        if (($ps = part_stock($uid, (string)$slug, craft_mastery_qty(max(1, (int)$qty), $mt))) !== null) { $stock[(string)$slug] = $ps; continue; }
        $row = $by[(string)$slug] ?? null;
        $stock[(string)$slug] = ['id' => (int)($row['id'] ?? 0), 'name' => (string)($row['name'] ?? $slug),
            'qty' => craft_mastery_qty(max(1, (int)$qty), $mt), 'have' => (int)($row['have'] ?? 0)];
    }
    return $stock;
}

/**
 * 2.7.58: take $n of one craft_stock() entry. A normal ingredient is one stack; an any-/rare- entry is taken from its stacks cheapest first.
 * False when the gnome holds too little. Call inside the craft transaction: a partial take is rolled back by the caller.
 */
function craft_take(int $uid, array $s, int $n): bool
{
    if ($n < 1) return true;
    if (!isset($s['any'])) return (int)$s['id'] >= 1 && give_item($uid, (int)$s['id'], -$n);
    foreach ($s['any'] as [$id, $held]) {
        $use = min($n, (int)$held);
        if ($use > 0 && !give_item($uid, (int)$id, -$use)) return false;
        $n -= $use;
        if ($n <= 0) return true;
    }
    return false;
}

/** v0.9.1: the energy one make costs this gnome. Used by craft(), craft_fit and the card. v0.9.4: by dish tier (setting cook_energy_tiers); Brewroot no longer cooks free. */
function craft_energy_cost(array $u, string $cat, int $energy, string $tier = '', string $slug = ''): int
{
    if ($cat === 'cooking' && $tier !== '') {   // v0.9.4: cooking energy by tier: snack 0, meal 1, feast 2 (setting cook_energy_tiers)
        require_once __DIR__ . '/catalog.php';
        $energy = tier_setting('cook_energy_tiers', [0, 1, 2])[$tier] ?? $energy;
        if ($tier === 'snack' && str_contains($slug, 'jam')) $energy = max(1, $energy);   // Josh 2026-11-10: a jam is a snack that costs 1 energy
    }
    require_once __DIR__ . '/craft_mastery.php';
    return craft_mastery_energy((int)($u['id'] ?? 0), $cat, $energy);   // category mastery: -5% energy a tier
}

/** v0.7.88: how many makes the stock and the energy allow: the smallest of stock ÷ need and energy ÷ cost (0 = no limit on energy). */
function craft_fit(array $stock, int $energyCost, int $energy): int
{
    if (!$stock) return 0;
    $fit = PHP_INT_MAX;
    foreach ($stock as $s) $fit = min($fit, intdiv((int)$s['have'], max(1, (int)$s['qty'])));
    if ($energyCost > 0) $fit = min($fit, intdiv(max(0, $energy), $energyCost));
    return $fit === PHP_INT_MAX ? 0 : max(0, $fit);
}

/** v0.7.88: what stops $qty makes, in words ('' when nothing does). */
function craft_short_text(array $stock, int $energyCost, int $energy, int $qty): string
{
    $bits = [];
    foreach ($stock as $s) {
        $more = $s['qty'] * $qty - $s['have'];
        if ($more > 0) $bits[] = $more . ' more ' . $s['name'];
    }
    if ($bits) return 'You’re missing ' . implode(', ', $bits) . '.';
    if ($energyCost > 0 && $energy < $energyCost * $qty) {
        return 'You’re too tired. This takes ⚡' . ($energyCost * $qty) . ', you have ⚡' . $energy . '.';
    }
    return '';
}

/**
 * Make a recipe: once, or several times. $want is a number, or 'all' for as many as the stock and energy allow.
 * v0.7.88: the whole batch is one transaction. Ingredients and energy are taken with conditional UPDATEs; if anything
 * runs short, everything is rolled back and the message says what is missing.
 * v0.9.4: cooking goes to cook_start() (a pot with a timer) and is collected later; with kitchen_pots = 0 it is collected at once.
 * Tools, garden supplies and the rest stay instant. Returns [ok, message].
 */
function craft(array &$u, int $recipeId, int|string $want = 1): array
{
    $uid = (int)$u['id'];
    $r = q_one('SELECT * FROM recipes WHERE id = ?', [$recipeId]);
    if (!$r || !q_val('SELECT 1 FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, $recipeId])) {
        return [false, 'You don’t know that recipe yet.'];
    }
    $cat = isset(CRAFT_CATEGORIES[$r['category']]) ? $r['category'] : 'cooking';
    $station = craft_stations($uid)[$cat];
    if ($station === 0) {
        if ($cat === 'cooking') return [false, kitchen_need_text()];
        if ($cat === 'tools') return [false, shed_need_text()];
        $b = BUILDINGS[CRAFT_CATEGORIES[$cat][2]];
        return [false, 'You need a ' . $b[0] . ' in one of your gardens for that (garden level ' . $b[2] . ').'];
    }
    require_once __DIR__ . '/gardens.php';
    if (str_starts_with((string)$r['slug'], 'feast-') && !user_building_bonus($uid, 'kitchen')['feasts']) {   // v0.7.96: feasts need a level 3 Kitchen
        return [false, 'Feasts need a level 3 Kitchen (🍳 Kitchen III). Upgrade one in 🏠 Garden buildings.'];
    }
    if (($shut = recipe_shut_text($uid, (string)$r['slug'])) !== '') return [false, $shut];
    if ($cat === 'pantry') return pantry_start($u, $r, $want);   // v0.9.8: jars with game-day timers (ready after N sleeps; collected later, like pots)
    if ($cat === 'cooking') {
        [$ok, $msg, $info] = cook_start($u, $r, $want, (int)$station);
        if (!$ok || cook_pots_on()) return [$ok, $msg];
        // kitchen_pots = 0: no waiting, the dishes come out at once
        $done = [];
        foreach ($info['ids'] as $potId) {
            $res = cook_collect_one($u, $potId);
            if ($res[0]) $done[] = $res[2];
        }
        $cost = ($info['cost'] ? '−' . $info['cost'] . ' ⚡' : '') . ($info['fee'] ? ($info['cost'] ? ', ' : '') . '−' . money($info['fee']) : '');
        return [true, cook_collect_msg($done, 'Made', $cost) . ($info['clamped'] ? ' Only ' . $info['qty'] . ' fit your stock, energy and pots.' : '') . ($info['mk'] ? ' ' . implode(' ', $info['mk']) : '')];
    }
    $energy = craft_energy_cost($u, $cat, (int)$r['energy']);
    $stock = craft_stock($uid, (string)$r['ingredients'], (int)$r['id']);
    $now = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
    $fit = craft_fit($stock, $energy, $now);
    if ($fit < 1) return [false, craft_short_text($stock, $energy, $now, 1) ?: 'You’re missing some ingredients.'];
    $qty = $want === 'all' ? $fit : min($fit, max(1, (int)$want));
    $clamped = $want !== 'all' && (int)$want > $fit;
    $cost = $energy * $qty;
    // After a rollback: say what is missing now, so the gnome knows what to gather
    $short = function () use ($uid, $r, $energy, $qty): string {
        $stock = craft_stock($uid, (string)$r['ingredients'], (int)$r['id']);
        $now = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
        return (craft_short_text($stock, $energy, $now, $qty) ?: 'Something changed while you were making it.') . ' Nothing was used.';
    };
    db()->beginTransaction();
    if (!spend_energy($uid, $cost, 'craft', $qty)) {
        db()->rollBack();
        return [false, $short()];
    }
    $carry = null;   // 2.7.58: a tool upgrade that uses up a tool hands its augment on to the new one
    foreach ($stock as $s) {
        if ($carry === null && (int)$s['id'] > 0 && q_val("SELECT category FROM items WHERE id = ?", [(int)$s['id']]) === 'tool') {
            $ar = q_one('SELECT aug, aug_left FROM user_items WHERE user_id = ? AND item_id = ? AND aug IS NOT NULL AND qty <= ?', [$uid, (int)$s['id'], $s['qty'] * $qty]);   // only when the stack is used up (spare copies keep the shared one)
            if ($ar) $carry = $ar;
        }
    }
    foreach ($stock as $s) {
        if (!craft_take($uid, $s, $s['qty'] * $qty)) {
            db()->rollBack();
            return [false, $short()];
        }
    }
    require_once __DIR__ . '/craft_mastery.php';
    $made = craft_mastery_yield($uid, $cat, (int)$r['output_qty'] * $qty);   // category mastery: +5% yield a tier
    give_item($uid, (int)$r['output_item_id'], $made);
    if ($carry && q_val("SELECT category FROM items WHERE id = ?", [(int)$r['output_item_id']]) === 'tool') {
        q('UPDATE user_items SET aug = ?, aug_left = ? WHERE user_id = ? AND item_id = ? AND aug IS NULL', [$carry['aug'], (int)$carry['aug_left'], $uid, (int)$r['output_item_id']]);
    }
    q('UPDATE user_recipes SET made = made + ? WHERE user_id = ? AND recipe_id = ?', [$qty, $uid, $recipeId]);
    require_once __DIR__ . '/jobs.php';
    job_event($uid, 'craft', (string)$r['slug'], $qty, ['cat' => $cat]);   // v0.9.4 N10: craft carries recipe slug + category (cooking's cook event fires at pot collect)
    $xp = ($cat === 'tools' ? 15 : 5) * $qty;
    [$xp] = add_action_xp($uid, $xp, 'Crafting', (int)$u['level']);   // v0.9.7: action XP grows with the gnome's level
    if ($station > 0) add_garden_xp($station, 3 * $qty);
    $page = unlock_entries($uid, 'recipe:' . $r['slug']);
    db()->commit();
    $out = q_val('SELECT name FROM items WHERE id = ?', [$r['output_item_id']]);
    $msg = 'Made ' . $made . ' × ' . $out . ' (' . ($energy ? '−' . $cost . ' ⚡, ' : '') . '+' . $xp . ' XP).';
    if ($clamped) $msg .= ' Only ' . $qty . ' fit your stock and energy.';
    return [true, $msg . ($page ? ' 📖 New Almanac page!' : '')];
}

// ---------- v0.9.4 cooking part 2: pots and timers ----------

/** Pots are on unless the setting kitchen_pots is 0 (then cooking is instant, as before 0.9.4). */
function cook_pots_on(): bool
{
    return trim((string)setting('kitchen_pots')) !== '0';
}

/** How many pots this gnome has: by the best Kitchen level (kitchen_pots, "3,4,5"), +1 for a Brewroot master. 0 without a Kitchen. */
function cook_pot_limit(array $u): int
{
    require_once __DIR__ . '/gardens.php';
    $kb = user_building_bonus((int)$u['id'], 'kitchen');   // v0.9.5: best kitchen, plus 1 per extra Kitchen III (max 2)
    $kl = kitchen_level((int)$u['id']);
    if ($kl < 1) return 0;
    $v = array_values(array_filter(array_map('trim', explode(',', (string)setting('kitchen_pots'))), fn($x) => $x !== ''));
    $v = $v ? array_map('intval', $v) : [2, 3, 4];
    return max(1, $v[min($kl, count($v)) - 1]) + $kb['pots'] + max(0, calling_perk($u, 'extra_pot'));
}

/** v2.4.67: makes one pot of this recipe holds: the recipe's batch_max, or the Kitchen level's meal / feast size if bigger (snacks keep their own). */
function cook_chunk(array $u, array $r): int
{
    $chunk = max(1, (int)$r['batch_max']);
    $key = ['meal' => 'meal_batch_kitchen', 'feast' => 'feast_batch_kitchen'][(string)($r['tier'] ?? '')] ?? '';
    if ($key === '') return $chunk;
    require_once __DIR__ . '/gardens.php';
    $kl = kitchen_level((int)$u['id']);
    $v = array_values(array_filter(array_map('trim', explode(',', (string)setting($key))), fn($x) => $x !== ''));
    if ($kl < 1 || !$v) return $chunk;
    return max($chunk, (int)$v[min($kl, count($v)) - 1]);
}

/**
 * Pots in use: cooking, or done and waiting to be collected. A pal tending a pot (passive cooking) holds exactly one: the job counts it, so the pal's own
 * cook_pots rows (pal_uid set) are not counted again. Old up-front shifts (tool NULL) hold a pot until collected.
 */
function cook_pots_busy(int $uid): int
{
    $n = (int)q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ? AND collected_at IS NULL AND pal_uid IS NULL', [$uid]);
    try {
        $n += (int)q_val("SELECT COUNT(*) FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND target LIKE 'cooking:%' AND target <> 'cooking:all'
            AND ((tool = 'passive' AND state = 'active') OR (tool IS NULL AND state IN ('active','ready')))", [$uid]);
        // 2.7.06: a whole-kitchen pal (target cooking:all) holds exactly the pots it has started, not one
        $n += (int)q_val("SELECT COUNT(*) FROM cook_pots WHERE user_id = ? AND collected_at IS NULL AND pal_uid IN
            (SELECT pal_uid FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND target = 'cooking:all' AND tool = 'passive' AND state = 'active')", [$uid, $uid]);
    } catch (Throwable $e) {}
    return $n;
}

/** Pots whose timer has run out and that are still waiting to be collected (the nav badge). */
function cook_ready_count(int $uid): int
{
    [$rs, $rp] = gclock_pot_ready($uid);
    return (int)q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ? AND collected_at IS NULL AND pal_uid IS NULL AND ' . $rs, array_merge([$uid], $rp));
}

/**
 * Pots in use, oldest first, with the dish name and seconds left (0 = ready). A pot a pal tends has 'pal' (name), 'job' (ppal_jobs id), 'plan' (recipe id the pal
 * cooks next), 'plan_name' and a 'pal_uid'; a pal between two cooks gets an idle row (id 0, 'idle' true). Old up-front shifts show as locked rows too.
 */
function cook_pots_list(int $uid): array
{
    $rows = q('SELECT p.id, p.makes, p.dishes, p.ready_at, p.ready_tick, p.pal_uid, i.name, i.id AS item_id FROM cook_pots p
               LEFT JOIN recipes r ON r.id = p.recipe_id LEFT JOIN items i ON i.id = r.output_item_id
               WHERE p.user_id = ? AND p.collected_at IS NULL ORDER BY p.id', [$uid])->fetchAll();
    $jobs = [];
    try {
        foreach (q("SELECT * FROM ppal_jobs WHERE user_id = ? AND kind = 'station' AND target LIKE 'cooking:%' AND ((tool = 'passive' AND state = 'active') OR (tool IS NULL AND state IN ('active','ready'))) ORDER BY id", [$uid])->fetchAll() as $j) $jobs[] = $j;
    } catch (Throwable $e) {}
    $names = [];
    if ($jobs) {
        require_once __DIR__ . '/pal_jobs.php';
        foreach (pj_pals($uid) as $pu => $pp) $names[(string)$pu] = (string)$pp['name'];
    }
    $byPal = []; $allPal = [];
    foreach ($jobs as $j) if ($j['tool'] === 'passive') { if ((string)$j['target'] === 'cooking:all') $allPal[(string)$j['pal_uid']] = $j; else $byPal[(string)$j['pal_uid']] = $j; }
    $planName = function (array $j): array {
        $pid = (int)(json_decode((string)$j['result'], true)['plan'] ?? 0);
        return [$pid, $pid > 0 ? (string)q_val('SELECT i.name FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE r.id = ?', [$pid]) : ''];
    };
    $palNow = null;
    foreach ($rows as &$r) {
        $isPal = $r['pal_uid'] !== null && $r['pal_uid'] !== '';
        if ($isPal && $palNow === null) $palNow = gclock_pal_now($uid);   // a pal-tended pot is timed on the pal work clock (sleep-days: real time does not move it), seconds of pal work left
        $r['left'] = $r['ready_tick'] !== null && $r['ready_tick'] !== ''
            ? max(0, ((int)$r['ready_tick'] - gclock_user_tick($uid)) * 60)   // game clock: game seconds left
            : max(0, (int)strtotime($r['ready_at'] . ' UTC') - ($isPal ? $palNow : time()));
        $r['name'] = (string)($r['name'] ?? 'Dish');
        if ($r['pal_uid'] && isset($allPal[(string)$r['pal_uid']])) {   // 2.7.06: every pot of a whole-kitchen pal carries its name
            $j = $allPal[(string)$r['pal_uid']]; [$pid, $pn] = $planName($j);
            $r += ['pal' => $names[(string)$r['pal_uid']] ?? 'A pal', 'job' => (int)$j['id'], 'plan' => $pid, 'plan_name' => $pn, 'allpots' => true];
        } elseif ($r['pal_uid'] && isset($byPal[(string)$r['pal_uid']])) {
            $j = $byPal[(string)$r['pal_uid']]; [$pid, $pn] = $planName($j);
            $r += ['pal' => $names[(string)$r['pal_uid']] ?? 'A pal', 'job' => (int)$j['id'], 'plan' => $pid, 'plan_name' => $pn];
            unset($byPal[(string)$r['pal_uid']]);
        }
    }
    unset($r);
    foreach ($allPal as $pu => $j) {   // a whole-kitchen pal with no pot of its own cooking right now: one waiting row
        if (array_filter($rows, fn($x) => (string)($x['pal_uid'] ?? '') === (string)$pu)) continue;
        [$pid, $pn] = $planName($j);
        $rows[] = ['id' => 0, 'makes' => 0, 'dishes' => 0, 'ready_at' => '', 'pal_uid' => $pu, 'name' => 'Waiting for a free pot or ingredients', 'item_id' => 0, 'left' => 0, 'idle' => true,
            'pal' => $names[$pu] ?? 'A pal', 'job' => (int)$j['id'], 'plan' => $pid, 'plan_name' => $pn, 'allpots' => true];
    }
    foreach ($byPal as $pu => $j) {   // a tending pal with no pot cooking right now
        [$pid, $pn] = $planName($j);
        $rows[] = ['id' => 0, 'makes' => 0, 'dishes' => 0, 'ready_at' => '', 'pal_uid' => $pu, 'name' => $pn !== '' ? $pn : 'Nothing chosen', 'item_id' => 0, 'left' => 0, 'idle' => true,
            'pal' => $names[$pu] ?? 'A pal', 'job' => (int)$j['id'], 'plan' => $pid, 'plan_name' => $pn];
    }
    foreach ($jobs as $j) if ($j['tool'] === null) {   // old shift: the pot is held until collected
        $rows[] = ['id' => 0, 'makes' => 0, 'dishes' => 0, 'ready_at' => '', 'pal_uid' => (string)$j['pal_uid'], 'name' => 'Shift', 'item_id' => 0, 'left' => 0, 'idle' => true, 'locked' => true,
            'pal' => $names[(string)$j['pal_uid']] ?? 'A pal', 'job' => (int)$j['id'], 'plan' => 0, 'plan_name' => ''];
    }
    return $rows;
}

/** Seconds one pot of this recipe takes this gnome: the recipe's minutes (else the tier's), less Brewroot III's cook_time_pct. */
function cook_seconds(array $u, array $r): int
{
    require_once __DIR__ . '/catalog.php';
    $min = (int)$r['cook_minutes'];
    if ($min <= 0) $min = tier_setting('cook_minutes_tiers', [3, 15, 45])[(string)($r['tier'] ?: 'meal')] ?? 0;
    $uid = (int)($u['id'] ?? 0);
    if (inn_hearth($uid) && !q_val('SELECT 1 FROM cook_pots WHERE user_id = ? LIMIT 1', [$uid])) return 0;   // rework: the very first dish at a mended hearth is ready at once
    [$old, $mk] = mark_vs_old($uid, 'cook', mark_ctx_here($uid) + mark_ctx_item((int)($r['output_item_id'] ?? 0)), 'slow_simmer', 'perk_slow_simmer');   // F06 lasting marks: the larger of the two
    $pct = min(100, max(0, calling_perk($u, 'cook_time_pct') + $old));   // 2.6.33
    return mark_less((int)round($min * 60 * (100 - $pct) / 100), $mk);
}

/** "8 minutes", "45 seconds". */
function cook_time_text(int $secs): string
{
    if ($secs < 60) return $secs . ' second' . ($secs === 1 ? '' : 's');
    $m = (int)round($secs / 60);
    return $m >= 120 ? nice_minutes($m) : $m . ' minute' . ($m === 1 ? '' : 's');
}

/**
 * v0.9.4: start cooking: checks the recipe, a free pot, ingredients, energy and the feast fee, then in one transaction takes them and puts
 * the dish(es) in pots with a timer. A pot holds up to batch_max makes (snacks 5); more makes fill more pots. The Brewroot extra-dish roll
 * is made here, once per pot, and stored in cook_pots.dishes. Returns [ok, message, info]; info: ids (new pot ids), qty, cost (energy),
 * fee (Petals), clamped.
 */
function cook_start(array $u, array $r, int|string $want, int $station, bool $camp = false): array
{
    $uid = (int)$u['id'];
    $tier = (string)($r['tier'] ?: 'meal');
    $pots = cook_pots_on();
    $chunk = cook_chunk($u, $r);
    $free = $pots ? ($camp ? 1 : cook_pot_limit($u) - cook_pots_busy($uid)) : 0;   // a camp pot is one extra pot, whatever the kitchen holds
    $none = ['ids' => [], 'qty' => 0, 'cost' => 0, 'fee' => 0, 'clamped' => false];
    if (($shut = recipe_shut_text($uid, (string)$r['slug'])) !== '') return [false, $shut, $none];
    if ($pots && $free < 1) return [false, 'All your pots are busy. Collect a finished one, or wait for a timer.', $none];
    $energy = craft_energy_cost($u, 'cooking', (int)$r['energy'], $tier, (string)($r['slug'] ?? ''));
    $feeEach = $tier === 'feast' ? max(0, (int)setting('feast_petal_fee')) : 0;
    $stock = craft_stock($uid, (string)$r['ingredients'], (int)$r['id']);
    $haveE = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
    $coins = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
    $fit = craft_fit($stock, $energy, $haveE);
    if ($feeEach > 0) $fit = min($fit, intdiv($coins, $feeEach));
    if ($pots) $fit = min($fit, $free * $chunk);
    $feeText = 'The firewood and spices for a feast cost ' . money($feeEach) . ' (you have ' . money($coins) . ').';
    if ($fit < 1) return [false, craft_short_text($stock, $energy, $haveE, 1) ?: ($feeEach > 0 && $coins < $feeEach ? $feeText : 'You’re missing some ingredients.'), $none];
    $qty = $want === 'all' ? $fit : min($fit, max(1, (int)$want));
    $clamped = $want !== 'all' && (int)$want > $fit;
    $cost = $energy * $qty;
    $fee = $feeEach * $qty;
    $short = function () use ($uid, $r, $energy, $qty, $feeEach, $feeText): string {
        $stock = craft_stock($uid, (string)$r['ingredients'], (int)$r['id']);
        $haveE = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
        return (craft_short_text($stock, $energy, $haveE, $qty) ?: ($feeEach > 0 ? $feeText : 'Something changed while you were cooking.')) . ' Nothing was used.';
    };
    require_once __DIR__ . '/gourmand.php';
    $score = gourmand_dish_score($u, $stock);   // next version: the dish's quality, read before the ingredients leave the satchel
    db()->beginTransaction();
    if ($energy > 0 && !spend_energy($uid, $cost)) {
        db()->rollBack();
        return [false, $short(), $none];
    }
    if ($fee > 0 && !take_petals((int)$uid, (int)$fee)) {
        db()->rollBack();
        return [false, $short(), $none];
    }
    foreach ($stock as $s) {
        if ($s['id'] < 1 || !give_item($uid, $s['id'], -($s['qty'] * $qty))) {
            db()->rollBack();
            return [false, $short(), $none];
        }
    }
    [$mkExtra, $mkLines] = cook_mark_charges($uid, $r, $stock);   // lasting marks: one extra dish / one ingredient back, once a game day
    $secs = $pots ? cook_seconds($u, $r) : 0;   // pots off: ready at once
    $luck = calling_perk($u, 'extra_dish_pct');
    $ids = [];
    $extra = 0;
    for ($left = $qty; $left > 0; $left -= $chunk) {
        $makes = min($chunk, $left);
        require_once __DIR__ . '/craft_mastery.php';
        $dishes = craft_mastery_yield($uid, 'cooking', (int)$r['output_qty'] * $makes);   // category mastery: +5% dishes a tier
        if ($luck > 0 && random_int(1, 100) <= $luck) {   // v0.9.1/0.9.4: one roll per pot; a hit is +1 dish per make in that pot
            $dishes += $makes;
            $extra += $makes;
        }
        $dishes += $mkExtra;   // the first pot only
        $mkExtra = 0;
        $row = ['user_id' => $uid, 'recipe_id' => (int)$r['id'], 'makes' => $makes, 'dishes' => $dishes,
            'started_at' => now(), 'ready_at' => gmdate('Y-m-d H:i:s', time() + $secs), 'score' => $score];
        if (gclock_on() && $secs > 0) $row['ready_tick'] = gclock_user_tick($uid) + gclock_pot_minutes($secs);   // sleep-days: the pot cooks on the gnome's own clock
        $ids[] = db_insert('cook_pots', $row);
    }
    db()->commit();
    $info = ['ids' => $ids, 'qty' => $qty, 'cost' => $cost, 'fee' => $fee, 'clamped' => $clamped, 'mk' => $mkLines];
    $name = (string)q_val('SELECT name FROM items WHERE id = ?', [$r['output_item_id']]);
    $spent = ($cost ? '−' . $cost . ' ⚡' : '') . ($fee ? ($cost ? ', ' : '') . '−' . money($fee) : '');
    $msg = '🍳 Cooking ' . $qty . ' × ' . $name . ($pots ? ' in ' . count($ids) . ' pot' . (count($ids) === 1 ? '' : 's') : '') . ($spent ? ' (' . $spent . ')' : '')
        . '. ' . ($secs > 0 ? 'Ready in ' . cook_time_text($secs) . ': come back and collect.' : 'Ready now.');
    if ($clamped) $msg .= ' Only ' . $qty . ' fit your stock, energy and free pots.';
    if ($mkLines) $msg .= ' ' . implode(' ', $mkLines);
    return [true, $msg, $info];
}

/** Lasting marks at a cook (A3: one extra of a dish its scope names; A2: one ingredient back): [extra dishes, lines]. Takes the charges. */
function cook_mark_charges(int $uid, array $r, array $stock): array
{
    if (!mark_hooks_on()) return [0, []];
    $ready = mark_charges_ready($uid, 'first_dish_cooked', mark_ctx_here($uid) + mark_ctx_item((int)$r['output_item_id']));
    $back = 0;
    foreach ($stock as $s) if ((int)$s['id'] > 0) { $back = (int)$s['id']; break; }
    $pick = [];
    foreach (['A3', 'A2'] as $f) foreach ($ready as $p) if ($p['family'] === $f && ($f === 'A3' || $back)) { $pick[] = $p; break; }
    [$extra, $lines] = [0, []];
    foreach (mark_charges_take($uid, $pick) as $p) {
        if ($p['family'] === 'A3') { $extra = 1; $lines[] = '🏅 One extra (a lasting mark).'; }
        else { give_item($uid, $back, 1); $lines[] = '🏅 +1 × ' . q_val('SELECT name FROM items WHERE id = ?', [$back]) . ' back (a lasting mark).'; }
    }
    return [$extra, $lines];
}

/**
 * Collect one finished pot: dishes, XP (cook_xp_tiers per pot, x1.5 in a Kitchen III), garden XP, the last-cooked dish, the Almanac
 * recipe page, Food Scraps (1 per cook_scraps_per ingredient items) and one 'cook' job event per pot. Returns [ok, message, info];
 * info: name, dishes, xp, scraps, extra, page.
 */
function cook_collect_one(array $u, int $potId, bool $byPal = false): array
{
    $uid = (int)$u['id'];
    $pot = q_one('SELECT * FROM cook_pots WHERE id = ? AND user_id = ? AND collected_at IS NULL', [$potId, $uid]);
    if (!$pot) return [false, 'That pot is already empty.', []];
    if (!$byPal && $pot['pal_uid'] !== null && $pot['pal_uid'] !== '') return [false, 'A pal is tending that pot. They serve it at their next check.', []];
    if ($pot['ready_tick'] !== null && $pot['ready_tick'] !== '' ? (int)$pot['ready_tick'] > gclock_user_tick($uid) : $pot['ready_at'] > now()) return [false, 'That pot isn’t ready yet.', []];
    $r = q_one('SELECT r.*, i.name AS out_name FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE r.id = ?', [$pot['recipe_id']]);
    db()->beginTransaction();
    if (q('UPDATE cook_pots SET collected_at = ? WHERE id = ? AND user_id = ? AND collected_at IS NULL', [now(), $potId, $uid])->rowCount() !== 1) {
        db()->rollBack();
        return [false, 'That pot is already empty.', []];   // two tabs at once
    }
    if (!$r) {   // the recipe was deleted in the admin while it cooked
        db()->commit();
        return [false, 'That pot was empty: the recipe is gone.', []];
    }
    require_once __DIR__ . '/gardens.php';
    require_once __DIR__ . '/catalog.php';
    $makes = max(1, (int)$pot['makes']);
    $dishes = max(1, (int)$pot['dishes']);
    $tier = (string)($r['tier'] ?: 'meal');
    give_item($uid, (int)$r['output_item_id'], $dishes);
    if ((int)$pot['score'] > 0) market_note_quality($uid, (int)$r['output_item_id'], $dishes, (int)$pot['score']);   // next version: the dish keeps its score as quality (0 = a pot started before this existed)
    q('UPDATE user_recipes SET made = made + ? WHERE user_id = ? AND recipe_id = ?', [$makes, $uid, (int)$r['id']]);
    $xp = max(0, tier_setting('cook_xp_tiers', [1, 5, 15])[$tier] ?? 5);
    if (($xpPct = user_building_bonus($uid, 'kitchen')['xp_pct']) > 0) $xp = (int)round($xp * (100 + $xpPct) / 100);   // v0.7.96: level 3 kitchen +50%; v0.9.5: other gardens' kitchens add a little
    if ($xp > 0) [$xp] = add_action_xp($uid, $xp, 'Cooking', (int)$u['level']);   // v0.9.7: action XP grows with the gnome's level
    $station = craft_stations($uid)['cooking'];
    if ($station > 0) add_garden_xp($station, 3 * $makes);
    q('UPDATE users SET last_cooked_id = ? WHERE id = ?', [(int)$r['output_item_id'], $uid]);
    $items = 0;
    foreach (json_decode((string)$r['ingredients'], true) ?: [] as $n) $items += (int)$n;
    $scraps = intdiv($items * $makes, max(1, (int)setting('cook_scraps_per')));
    if ($scraps > 0 && ($scrapId = (int)q_val("SELECT id FROM items WHERE slug = 'food-scrap'"))) give_item($uid, $scrapId, $scraps); else $scraps = 0;
    $page = unlock_entries($uid, 'recipe:' . $r['slug']) > 0;
    db()->commit();
    require_once __DIR__ . '/jobs.php';
    job_event($uid, 'cook', (string)$r['slug'], $makes, ['tier' => $tier]);   // v0.9.4: once per pot; the calling questline and the Job Board read it
    $extra = $dishes - (int)$r['output_qty'] * $makes;
    $info = ['name' => (string)$r['out_name'], 'dishes' => $dishes, 'xp' => $xp, 'scraps' => $scraps, 'extra' => max(0, $extra), 'page' => $page];
    return [true, cook_collect_msg([$info], 'Collected'), $info];
}

/** Collect every finished pot. Returns [ok, message]. */
function cook_collect_all(array $u): array
{
    $done = [];
    foreach (cook_pots_list((int)$u['id']) as $p) {
        if ($p['left'] > 0 || !empty($p['pal_uid']) || (int)$p['id'] < 1) continue;
        $res = cook_collect_one($u, (int)$p['id']);
        if ($res[0]) $done[] = $res[2];
    }
    return $done ? [true, cook_collect_msg($done, 'Collected')] : [false, 'No pot is ready yet.'];
}

/** One message for any number of collected pots: "Collected 3 × Mint Tea, 1 × Soup (+6 XP, ♻️ +2 Food Scraps)." $spent (instant cooking) goes first inside the brackets. */
function cook_collect_msg(array $infos, string $verb, string $spent = ''): string
{
    $dishes = [];
    $xp = $scraps = $extra = 0;
    $page = false;
    foreach ($infos as $i) {
        $dishes[$i['name']] = ($dishes[$i['name']] ?? 0) + $i['dishes'];
        $xp += $i['xp'];
        $scraps += $i['scraps'];
        $extra += $i['extra'];
        $page = $page || $i['page'];
    }
    $parts = array_map(fn($n, $c) => $c . ' × ' . $n, array_keys($dishes), $dishes);
    $bits = array_filter([$spent, '+' . $xp . ' XP', $scraps ? '♻️ +' . $scraps . ' Food Scrap' . ($scraps === 1 ? '' : 's') : '']);
    return $verb . ' ' . implode(', ', $parts) . ' (' . implode(', ', $bits) . ').'
        . ($extra ? ' 🍳 Brewroot luck: ' . $extra . ' extra!' : '') . ($page ? ' 📖 New Almanac page!' : '');
}

/** v2.4.0: the one food line every surface shows: "⚡+12 energy · ✨ ..." (or '' if the item gives neither). $homeCooked = dishes at cook_energy_percent (the Brewroot perk stays hidden). */
function item_food_line(?string $effects, ?array $u = null, bool $homeCooked = false, int $itemId = 0): string
{
    $t = buff_text($effects, $u, $homeCooked, $itemId);
    return $t === '' ? '' : $t;
}

/** Short text for a food's energy and buff: "⚡+4 (🛡️ Hardiness +3 for 6 h)". v0.9.1a: buff in brackets, time adjusted for $u when given. */
function buff_text(?string $effects, ?array $u = null, bool $homeCooked = false, int $itemId = 0): string
{
    $fx = json_decode((string)$effects, true) ?: [];
    $parts = [];
    foreach ($fx['temp'] ?? [] as $k => $v) {
        if (isset(GNOME_STATS[$k])) $parts[] = GNOME_STATS[$k][1] . ' ' . GNOME_STATS[$k][0] . ' +' . $v;
    }
    $t = implode(', ', $parts);
    if ($t !== '' && isset($fx['temp']['minutes'])) {
        $m = (int)$fx['temp']['minutes'];
        $t .= rw_on() ? ' until you sleep' : ' for ' . nice_minutes($u ? buff_minutes($u, $m, $itemId) : $m);
    }
    if ($t !== '') $t = '(' . $t . ')';
    $me = rw_on() && $itemId > 0 ? ($u ?? current_user()) : null;
    if (!empty($fx['energy'])) $t = '⚡+' . ($me ? gclock_food_energy($me, q_one('SELECT * FROM items WHERE id = ?', [$itemId]) ?: [], (int)$fx['energy']) : ($homeCooked ? dish_energy((int)$fx['energy']) : (int)$fx['energy'])) . ($t !== '' ? ' ' . $t : '');   // v0.9.4: dishes show what you get at cook_energy_percent
    return $t;
}
