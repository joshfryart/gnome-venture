# Closed roads: every refusal (2.9.8 inventory)

A road is **closed** for a gnome when the game refuses the walk (or fast travel) for an access reason the gnome cannot pay for in the same step.

## Walks: `start_expedition()` (includes/adventure.php), in this order

| # | Refusal | Decided by | Closed? |
|---|---------|-----------|---------|
| 1 | "You're already on the road." / on a trek / on a tending shift | `active_expedition()`, `trek_inside()`, `community_shift_until` | No: the gnome's state, not the road |
| 2 | "That path doesn't start here." | route lookup | No: a bad request |
| 3 | "You don't know the way there yet." (side path to an unfound place) | `place_known()`, `on_road()`, `world_v2_signposted_from()` | No: unfound, already hidden or "?" |
| 4 | Owl door: "The Northern Rim Pass opens once the Great White Owl has been beaten or charmed." | `world_v2_door_refusal()` (includes/world_v2.php), `WORLD_V2_DOORS` 'owl' | **Yes** |
| 5 | Granitegate Seal door: "Hobb's Warden at Granitegate: the high road to X opens with the Maplewold Seal." | `world_v2_door_refusal()`, 'seal' | **Yes** |
| 6 | Ferry Landing tide door: "The tide is out..." (only while seals_open is 0) | `world_v2_door_refusal()`, 'tide' | **Yes** (only with Seals off) |
| 7 | Seal door on a region crossing (tier 3-5 regions, the Clovercove road): the Warden | `seal_warden_message()` -> `road_gate_open()`, `seal_road_needs()` (includes/seals.php) | **Yes** |
| 8 | Tunnel without a lantern of the route's tier; pass without a walking staff of the route's tier | `rk_start_check()` -> `rk_tool_refusal()` (includes/road_kinds.php), data/road_kinds.txt: 14 tunnels, 14 passes, all side paths between found places | **Yes** |
| 9 | Ferry without 20 Petals | `rk_start_check()` | No: a cost |
| 10 | Not enough energy | `spend_energy()` | No: a cost |
| 11 | Overgrown / flooded / hazard / toll | `rk_start_costs()` | No: time or Petals |
| 12 | Danger level above the gnome | `route_danger()` | No: advice only |

Not a walk refusal: a destination closed for repairs (`journey_lock()`) and a ruin (`landmark_in_ruins()`) are already shown as 🚧 / 🏚️ on the route card and are about the place, not the road.

## Fast travel: `travel_to()` (includes/world.php)

| Refusal | Decided by | Closed? |
|---------|-----------|---------|
| Busy (walk, trek, shift) | `travel_blocked()` | No |
| A Seal-locked region: the Warden | `seal_region_warden_message()` -> `seal_region_gate_open()` (also `can_fast_travel()` via `region_gate_open()`) | **Yes** (was shown as "🔒 walk there first") |
| Not walked there yet | `can_fast_travel()` (`travel_needs_visit`) | No: unvisited, already "🔒 walk there first" |
| Not enough Petals / energy | the UPDATE in `travel_to()` | No: a cost |

## GPS planner

`dest_path()` / `dest_plan()` (includes/destination.php) plan by `dest_edges()`, which ignores every door: a plan could run through a closed Seal door, Owl door or tunnel. 2.9.8 keeps the plan and marks the first closed leg (and every one after it) with the same reason.

## When marks show

One function, `road_closed()` (includes/closed_roads.php), asks the same functions in the same order as `start_expedition()`. 2.9.9: the Owl, Granitegate and tide doors are marked whenever `world_v2_door_refusal()` refuses, whatever `seals_open` says (with Seals off the Owl and Granitegate doors still refuse and the tide door refuses only then; with Seals on the tide door defers to the Seal crossing, marked with the Warden's words). Seal crossings (`seal_warden_message()`) are marked only while `seals_open` is 1, since the walk checks them only then. Tunnels and passes are marked always (they refuse whatever the setting).
