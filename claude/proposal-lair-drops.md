# Proposal: lair keeper drops that fit the keeper (2026-12-10)

Status: PROPOSAL. Nothing in `game/` is changed by this file. Waits for Josh's yes.

## The problem

A generated lair keeper copies the drop table of the lowest-level boss whose landscapes include the lair's landscape (`game/includes/landmarks.php`, keeper creation). Six keepers get a table that does not fit the animal. Their Almanac pages now list these real drops, so the mismatch shows.

| Keeper (lair, region, level) | What it is | Drops today (copied from) |
|---|---|---|
| Guardian of Smokecap Caldera (CA, 25) | fire salamander | Snowy Plume 60%, Frost Crystal 40%, Reindeer Lichen 25%, Icicle Chime 3% (Snow Owl Monarch) |
| Grand Condor (Condor's Crag, SA, 35) | condor | same Snow Owl Monarch table |
| Cinder Wyrm (Forge of the Cinder Wyrm, SE, 35) | lava lizard | same Snow Owl Monarch table |
| Grey Wolf King (EE, 35) | wolf | same Snow Owl Monarch table |
| Hurricane Crab (CB, 35) | giant crab | Turtle Scute 60%, Mossy Shell 40%, Golden Carp 3% (Ancient Snapping Turtle) |
| Frost Toad (Barrow of the Frost Toad, NWE, 25) | toad | Regent Plume 55%, Cottongrass 40%, Reindeer Lichen 22%, Frost Crystal 14%, Aurora Ribbon 3% (Frost Owl Regent) |

Fine as they are: Great White Owl (owl table), and the seven World v2 keepers (own tables in `data/creatures_v2_lairs.txt`).

## Proposed tables

Only items that exist today. Same number of rows as now. "Value" = sum of chance x base price, in Petals per win, to show the change is small.

| Keeper | Proposed drops | Value today | Value proposed |
|---|---|---|---|
| Guardian of Smokecap Caldera | Newt Tail 60%, Red Ochre 40%, Slate Shard 25%, Desert Gem 3% | 68.7 | 69.6 |
| Grand Condor | Storm Feather 60%, Slate Shard 40%, Red Ochre 25%, Sky Talon 3% | 68.7 | 76.5 |
| Cinder Wyrm | Wyrm Scale 60%, Red Ochre 40%, Slate Shard 25%, Wyrm Fang 3% | 68.7 | 72.6 |
| Grey Wolf King | Fox Fang 60%, Frost Crystal 40%, Reindeer Lichen 25%, Elder Pelt 8% | 68.7 | 70.0 |
| Hurricane Crab | Titan Claw 60%, Pearl 40%, Sea Glass 25% | 110.6 | 106.0 |
| Frost Toad | Croak Sac 70%, Cottongrass 40%, Frost Crystal 22%, Reindeer Lichen 14%, Aurora Ribbon 3% | 38.4 | 36.2 |

Base prices used: Newt Tail 93, Red Ochre 12, Slate Shard 12, Desert Gem 200, Storm Feather 107, Sky Talon 149, Wyrm Scale 100, Wyrm Fang 160, Fox Fang 85, Frost Crystal 12, Reindeer Lichen 12, Elder Pelt 140, Titan Claw 87, Pearl 127, Sea Glass 12, Croak Sac 37, Cottongrass 12, Aurora Ribbon 40, Snowy Plume 100, Icicle Chime 30, Turtle Scute 93, Mossy Shell 131, Golden Carp 80, Regent Plume 51.

## Things to weigh

- Recipes: Snowy Plume, Turtle Scute and Regent Plume stay available from their own bosses (Snow Owl Monarch, Ancient Snapping Turtle, Frost Owl Regent). The lairs stop being a second source. Not checked: whether a job, quest or build plan counts on a lair as the nearer source of one of these.
- Newt Tail, Croak Sac, Titan Claw, Wyrm Scale, Storm Feather become available in regions where they may not drop today. Not checked against region-gated recipes.
- Lair keepers also drop a gardening guide today? No: only the seven World v2 keepers do. Unchanged here.

## How it would be built (if yes)

1. `data/landmarks.txt`: a new optional column on the six lair rows with the drop list (same format as `data/creatures_v2_lairs.txt`), read where the keeper is made; no column = today's copy rule.
2. Old worlds: one boot step replaces the six keepers' `creature_drops` rows, only where the rows still equal the copied table, and rewrites the "Can drop" line (`creature_drops_line()`).
3. Tests: `lair_drops` gets the six tables; `almanac_pages` old checks stay.

## Questions for Josh

1. Tables as proposed, or other items?
2. Keep the rare 3% row on each (the "something special" slot), as proposed?
3. Smokecap's keeper is still named "Guardian of Smokecap Caldera". Name it (for example "Smokecap Salamander") in the same change?
