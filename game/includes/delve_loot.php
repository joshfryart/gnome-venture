<?php
declare(strict_types=1);

/**
 * 2.9.89 Delve-only loot (claude/plan-delves.md, Q5: one item per delve). Each delve of the redo (delve_v2) has one keepsake that drops nowhere else:
 * the guardian's chest on the first clear (always) and after that (dv_loot_pct, default 30), a chest on a signature floor and slipping past a prowler
 * unseen (the same chance). The items are made on the first drop (no install step). No art yet: the emoji in effects.icon is the Satchel icon
 * (item_emoji); the pictures wanted are listed in claude/perk-art-backlog.md.
 */

/** delve slug => [item slug, name, emoji, price, description]. */
const DV_LOOT = [
    'beaverdam-tunnels' => ['dvl-gnawed-dam-stick', 'Gnawed Dam Stick', '🦫', 60, 'A stick gnawed in a neat spiral by a Beaverdam beaver. Only the Beaverdam Tunnels have them.'],
    'jaguar-root-caves' => ['dvl-jaguar-root-knot', 'Jaguar Root Knot', '🐆', 60, 'A knot of jungle root clawed smooth. Found only in the Jaguar Root Caves.'],
    'mangrove-root-maze' => ['dvl-mangrove-pearl', 'Mangrove Pearl', '🦪', 90, 'A small grey pearl from an oyster on the mangrove roots. Found only in the Mangrove Root Maze.'],
    'anaconda-hollows' => ['dvl-shed-anaconda-scale', 'Shed Anaconda Scale', '🐍', 75, 'One great green scale, shed in the creek. Found only in the Anaconda Hollows.'],
    'sea-cave-smugglers-run' => ['dvl-smugglers-brass-token', 'Smuggler’s Brass Token', '🪙', 75, 'A brass token with a hole in the middle. The smugglers paid with these. Found only in the Sea-cave Smugglers’ Run.'],
    'pirate-gull-grottoes' => ['dvl-gulls-hoard-button', 'Gull’s Hoard Button', '🔘', 75, 'A shiny button a pirate gull stole and hid. Found only in the Pirate-gull Grottoes.'],
    'salt-mine-galleries' => ['dvl-rose-salt-crystal', 'Rose Salt Crystal', '🧂', 60, 'A pink salt crystal from the deep galleries. Found only in the Salt Mine Galleries.'],
    'rose-red-canyon-city' => ['dvl-carved-rose-tile', 'Carved Rose Tile', '🏺', 90, 'A rose-red tile carved with a tiny door. Found only in Rose-red Canyon City.'],
    'the-canopy-bridges' => ['dvl-bridge-rope-knot', 'Bridge-rope Knot', '🪢', 75, 'A knot cut from an old canopy bridge, still tight. Found only on the Canopy Bridges.'],
    'fynbos-fire-trails' => ['dvl-fire-opened-cone', 'Fire-opened Cone', '🌺', 90, 'A shrub cone that only opens after a fire. Found only on the Fynbos Fire Trails.'],
    'snowleopard-ledges' => ['dvl-snow-leopard-whisker', 'Snow Leopard Whisker', '❄️', 90, 'One long white whisker caught on a ledge. Found only on the Snowleopard Ledges.'],
    'the-long-wall-walk' => ['dvl-wall-brick-stamp', 'Wall Brick Stamp', '🧱', 90, 'A brick with an old maker’s stamp. Found only on the Long Wall Walk.'],
    'firefly-caves' => ['dvl-firefly-jar', 'Firefly Jar', '🫙', 90, 'A tiny jar that glows a little all by itself. Found only in the Firefly Caves.'],
    'hollow-peak' => ['dvl-miners-lamp-hook', 'Miner’s Lamp Hook', '🪝', 90, 'An iron hook a long-gone miner hung a lamp on. Found only in the Hollow Peak.'],
    'the-red-rock-songlines' => ['dvl-song-stone', 'Song Stone', '🪨', 90, 'A smooth ochre stone that hums a few notes when you hold it. Found only on the Red Rock Songlines.'],
];

/** The loot of a delve, or null. */
function dv_loot_of(string $slug): ?array
{
    return DV_LOOT[$slug] ?? null;
}

/** The chance (percent) of a delve-only drop after the first clear. Setting dv_loot_pct (default 30). */
function dv_loot_pct(): int
{
    $v = setting('dv_loot_pct');
    return $v === '' ? 30 : max(0, min(100, (int)$v));
}

/** The items row of a delve's loot, made when missing (an item edited in Admin is left alone). Null = no loot for that delve. */
function dv_loot_item(string $slug): ?array
{
    $l = dv_loot_of($slug);
    if (!$l) return null;
    [$itemSlug, $name, $icon, $price, $desc] = $l;
    $row = q_one('SELECT * FROM items WHERE slug = ?', [$itemSlug]);
    if ($row) return $row;
    try {
        db_insert('items', ['name' => $name, 'slug' => $itemSlug, 'category' => 'misc', 'rarity' => 20, 'base_price' => $price, 'description' => $desc, 'edible' => 0,
            'effects' => json_encode(['icon' => $icon, 'delve' => $slug], JSON_UNESCAPED_UNICODE), 'tradable' => 1]);
    } catch (Throwable $e) { /* made by another request a moment ago */ }
    return q_one('SELECT * FROM items WHERE slug = ?', [$itemSlug]) ?: null;
}

/** Give one of a delve's loot. $pct = the chance (100 = always). Returns the items row given, or null (no roll, no loot, or a full Satchel). */
function dv_loot_give(int $uid, string $slug, int $pct = 100): ?array
{
    if ($pct < 100 && random_int(1, 100) > $pct) return null;
    $it = dv_loot_item($slug);
    if (!$it || !give_item($uid, (int)$it['id'], 1)) return null;
    return $it;
}
