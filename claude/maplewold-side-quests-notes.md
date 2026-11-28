# Maplewold side quests: the 17 off-road villages (text pass, 2026-11-28)

Text only, no game code. Source: `PROPOSAL-HOLLOW-MASTER.md` 17, `proposal-stop-states.md` 3.1 and 4.

## Files
- `game/includes/data/journey_errands_villages.txt`: 17 Q rows and 85 S rows, in the exact grammar of `journey_errands.txt`.
- `game/includes/data/journey_extras_villages.txt`: 17 PAGE rows (one Almanac page a village) and 2 ITEM rows (carried things), in the grammar of `journey_extras.txt`.

Both are new files and nothing reads them yet. They are kept out of `journey_errands.txt` and `journey_extras.txt` because the lint and `tests/quest_data.php` pin those files' counts (63 errands, 11 side quests in NA, 14 titles, 7 treasure seeds). Taking them in is a copy of the rows plus those count changes.

## Counts (checked)
28 villages on the Maplewold's map = 9 road + 17 side quest + 2 story (Cattailmere, Granitegate). The 17 are **7 the Maplewold owns** and **10 border villages** that belong to another area in the data (`stop_perks.txt`, `route-list.md`):

| Area | Villages | Band | Reached by |
|---|---|---|---|
| NA | Acornby, Birchhollow, Mossgate, Shellhollow, Pebblestead, Iciclecrest, Snowcombe | 1 | side paths off Poppyburrow, Honeybrook, Cloverholt |
| CA | Frondthorpe, Orchiddell, Stonethorpe, Flintcove | 2 | off Larkbrook and Poppynook |
| NWE | Fernden, Hazelmere, Froststead, Sleetford | 2 | off Windbottom and Windburrow |
| EA | Brambleburrow, Sprayholt | 5 | off Honeythorpe and Clovercove (behind the 14-Seal road) |

So each border row carries its own area code, band level and band pay. All 17 were placed. See "Open points" for the two EA ones.

## How a row names its village
The grammar has no village field. Each row uses the area, the zone number and the giver's stop type, and every such triple here matches one village only. The id carries the location slug (`v-na-2-1` = `na-v21-acornby`). Villagers named in the text are the stop's own folk from `stop_folk_ensure()` (made from the slug, the same on every world; the NA names match the Sights data).

## Rules kept
- Step kinds: only the errand kinds of the lint. Used: deliver 29, act 20, talk 11, visit 7, find 6, plant 6, escort 4, defeat 2 (each with a peaceful alt and three endings).
- 5 steps each. No timer, no fail state, nothing on the main line, no chapter step names these ids.
- Trigger `regular@zone:Z`, so a quest is on offer while its village is still a ruin. Each hook is the broken thing in that kind's ruined picture.
- Acts are real stop acts of the village's type (tier 0), so each feeds one of its three bars. One act is in words until it exists (Hazelmere: "judge the conker final"). Two real acts wait for a time of day: `dawn_bell` (dawn) and `signal_fire` (dusk, night).
- Seeds: every crop or flower asked for is in Twigg's start 14 or the area's start five (`seed_ladder.txt`, gate ''), mostly as either of two. Treasure seeds are only given.
- Other things asked for are forage or crafts with a second choice where one tool could block: logs (axe), driftwood or planks, river clay or pine resin. Single-choice forage: flint (Flintcove), red ochre (Brambleburrow), blue mussels (Sprayholt), river clay (Pebblestead).
- Reward vocabulary is the existing one: `c=`, `xp=`, `fp=`, `item=`, and extras `page=`, `seed=`, `title=`, `mark=1`. There is no reward key for Standing or bar points: the Standing credit is one "Folk: errands" each by kind (cap 2 of 5), and bar points come from the act steps.
- Voice rules of `proposal-story-3-flavor.md` 1: no banned words, no questions to the player, no capitals for shouting, no thanks for saving anything.

## The 17

| Village (area, type) | Quest | Kind | Steps | Needs | Reward, then first-time extra | Bars fed |
|---|---|---|---|---|---|---|
| Acornby (NA, camp) | The Seventh Seat | deliver | find, escort, deliver, act, deliver | 2 logs (oak, birch or pine), 1 meal | c=110 xp=90 fp=2; page, 2 Oak Log | larder (`firewood`) |
| Birchhollow (NA, workshop) | The Door That Was Lent | deliver | talk, find, deliver, escort, act | 3 Timber Plank | c=120 xp=100 fp=2; page, 2 Timber Plank | repairs (`tinker`) |
| Mossgate (NA, shrine) | The Bell in the Moss | deliver | talk, deliver, act, deliver, act | 3 mint, lettuce or strawberry; 2 Rope | c=120 xp=100 fp=2; page, pecan seed | larder (`moss_tend`), cheer (`dawn_bell`) |
| Shellhollow (NA, jetty) | Three Planks Short | deliver | talk, deliver, act, deliver, visit | 3 Driftwood or Timber Plank, 1 Beeswax | c=120 xp=100 fp=2; page, 2 Rope | repairs (`twist_rope`) |
| Pebblestead (NA, ferry) | One Word, by Crab | lost | talk, deliver, act, find, escort | 2 River Clay, 1 Rope | c=130 xp=110 fp=2; page, title Reads Crab | repairs (`oar_ferry`) |
| Iciclecrest (NA, tower) | Three Roads and a Long Way | deliver | deliver, act, find x3 (Sights of road 309), act, visit | 3 Timber Plank | c=130 xp=110 fp=2; page, 1 map mark | repairs (`dress_stone`), cheer (`scan_horizon`) |
| Snowcombe (NA, spring) | The Hare on the Hot Pipe | creature | find, defeat (alt: 2 Straw Mulch + 2 oats), deliver, act, visit | Frost Hare; 2 River Clay or Pine Resin | c=130 xp=110 fp=2; page, title Egg Timer | larder + cheer (`egg_boil`) |
| Frondthorpe (CA, orchard) | Two From One Stone | garden | deliver, plant, plant, deliver, act | 3 Timber Plank or Building Stone; 3 black bean or corn; 2 marigold | c=200 xp=280 fp=2; page, cacao seed | larder (`shake_tree`) |
| Orchiddell (CA, herb) | A Hole in the Thatch | garden | talk, plant, deliver, act, visit | 3 marigold, 1 Beeswax | c=200 xp=280 fp=2; page, cardamom seed | larder (`pick_herbs`) |
| Stonethorpe (CA, spring) | Ash for the Beds | deliver | act, deliver (2 ash buckets to 2 stops), plant, deliver, act | 3 black bean or corn | c=220 xp=300 fp=2; page, title Bucket Carrier | larder + repairs (`chores`), cheer (`soak`) |
| Flintcove (CA, workshop) | The Comal | deliver | talk, deliver, deliver, act, deliver | 2 Building Stone, 3 Flint, 3 tomatillo or corn | c=220 xp=300 fp=2; page, 2 Flint | repairs (`tinker`) |
| Fernden (NWE, camp) | Hedgerow Pudding | garden | talk, deliver, plant, deliver, act | 3 Bilberries or Wild Strawberries; 3 rye or barley | c=200 xp=280 fp=2; page, gooseberry seed | larder (`firewood`) |
| Hazelmere (NWE, orchard) | The Conker Final | lost | talk, deliver, find, escort, act | 2 Timber Plank | c=200 xp=280 fp=2; page, title Conker Judge | none yet (act in words) |
| Froststead (NWE, workshop) | One Runner | deliver | deliver, act, deliver, deliver (mitten parcel to a stop), visit | 2 Birch or Pine Log, 2 Beeswax | c=220 xp=300 fp=2; page, cloudberry seed | repairs (`saw_planks`) |
| Sleetford (NWE, tower) | The Lee Side | creature | talk, defeat (alt: grow 3 heather), deliver, act, visit | Ptarmigan Flock; 3 Building Stone | c=220 xp=300 fp=2; page, 1 map mark | repairs (`signal_fire`) |
| Brambleburrow (EA, shrine) | A Persimmon for the Fox | garden | talk, plant, deliver, act, deliver | 2 persimmon, 2 Red Ochre | c=900 xp=2000 fp=2; page, yuzu seed | cheer (`make_wish`) |
| Sprayholt (EA, jetty) | The Wave-Watcher's Almanac | deliver | talk, deliver, act, deliver, visit | 2 Rope, 3 Blue Mussels | c=900 xp=2000 fp=2; page, title Wave-Watcher | repairs (`twist_rope`) |

## Checks run
- The checks of `claude/tools_lint_quest_data.py` (`lint_errand_rows`, the extras checks, `check_text`) were run on the two new files through a wrapper: 0 errors. The wrapper also checked 3 to 5 steps, ids and page slugs not in use, titles not in use, each act slug real and offered at that stop type, and the voice rules above.
- `python3 claude/tools_lint_quest_data.py` on the existing files is still clean (the new files do not touch its counts).
- `tests/quest_data.php` was not run: it needs a `walk.sh` install and reads `journey_errands.txt` only.

## Open points
1. **The two EA villages are band 5.** Brambleburrow and Sprayholt sit behind the Clovercove road (all 14 Seals), so they are written at level 48 and 51 with band 5 pay. If they should open from the Maplewold side early, they need band 1 pay and a different ask than persimmon and Red Ochre.
2. **Standing.** 17 more errands in 4 areas: NA would have 18 side quests against the lint's 11, CA and NWE 11 against 7, EA 7 against 5. `SIDE_PER_AREA`, the 63 and 80 counts, the 14 titles (+5) and the 7 treasure seeds (+6: pecan, cacao, cardamom, gooseberry, cloudberry, yuzu) change on import.
3. **Errand length.** Master doc 6 says an errand is 1 to 4 steps. These are 5, as section 17 asks for in-depth ones. The engine should not cap at 4.
4. **Existing short errands at the same villages** stay as they are: `na-s07` (jetty, Shellhollow) and `na-s10` (spring, Snowcombe).
5. **Folk names** come from the generator. If Admin renames a stop villager, the text keeps the old name.
