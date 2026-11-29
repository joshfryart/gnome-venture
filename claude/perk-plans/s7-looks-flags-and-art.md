# Plan s7-looks-flags-and-art: make the 78 A6 "looks" flags real (art-free now, PNG drop-in later)

Planner: Opus. Doer: Sonnet, follow exactly. Base branch ccr-45ffe12f-9cokuo. Read `claude/perk-audit.md` (top problem 1, fix 9) and
`claude/perk-art-backlog.md` (the art list this plan feeds) first. Verified in code: all 78 A6 keys have zero hits in game code (grep);
the only consumer is the header chip (`layout.php:219` -> `mark_flags_html`, `stop_mark_charges.php:189`); CSP is `style-src 'self'`
(`functions.php:195`): NO inline `style=` and no `<style>`; positions are SVG attributes or classes in a .css FILE (gyard.php pattern).
Dock agent edits dock.js/css, dock.php, adventure.php, style.css: this plan touches NONE of them (new `assets/marklooks.css` instead).

## 1. Scope
78 perks, family A6, class F, hook=page. By host (count / now-built-as: C = CSS or code-drawn shapes, R = an existing picture reused,
N = nothing visible until the art workflow drops `assets/img/perks/<key>.png`; conditions and placement are still built and tested):
garden yard 27 (C8 R9 N10), hovel room + avatar + Perks card (gnome_home) 16 (C3 R4 N9), Today header 12 (C4 R2 N6), tile-walk map 10
(C5 R4 N1), delve map 3 (C3), stop page 4 (C3 N1), satchel 3 (C2 R1), passport 2 (C2), cooking scene 1 (R1). Totals C30 R21 N27.
The per-key spec (host, condition, box, primitive or reuse file) is the registry table in W2; the art list is the backlog file.

## 2. Decisions
| # | Question | Choice | Why |
|---|---|---|---|
| D1 | Owner Q1 for A6 | Build every look now with CSS/code shapes or a reused game picture; drawn-only looks wait for PNGs | Owner: art goes to a separate workflow; behaviour must be real now |
| D2 | Art drop-in | `assets/img/perks/<key>.png` (+ `<key>-2x.png`, optional `<key>-<variant>.png`); file present = used, overrides the reuse picture; absent and no reuse/CSS = nothing | Art workflow needs no code (scene.php precedent: "every picture optional") |
| D3 | N looks before art | Header chip gets class `mk-soon` and title suffix " (picture coming)"; it drops automatically when the PNG exists | Honest, no nagging, no fail state |
| D4 | "Now and then" | Shows on 1 game day in 3: `crc32("$key|$uid|$date") % 3 === 0` | Deterministic, testable, no randomness per request |
| D5 | Weather/daypart source | Garden: `garden_weather_on(plotId,date)` + `hollow_daypart()`; walk/delve: weather of the walk's region; others: `gclock_my_weather(region where the gnome is)`; another gnome's profile: `hollow_weather(their region)` | Fixes the audit's "wrong gnome's clock" for new code |
| D6 | Word sets | rainy = rain,storm; windy = wind,storm; clear night = sun at daypart night; sunny = sun and not night; hot = heat; snows = snow; no wind = not wind,storm; after rain = today or the day before rainy; morning = dawn hour .. 11; midday = hour 11-13; festival = `festival_active() !== null` | One table, matches HOLLOW_WEATHER keys |
| D7 | Plot-anchored text (dragonfly, egret, swallowtail) | Reword to the yard; dragonfly = for a day after any watering (`MAX(last_watered) >= now-86400`) | Yard picture has no plots; cheap honest data |
| D8 | Data the game does not keep | Reword: dominoes drop "laid out in your last winning line"; basket drop "filled with whatever you last harvested" | No win-line or harvest log; a log table is not worth a looks perk |
| D9 | Things not visible from the room (chimney, roof, staff) | Reword: stork and weathercock "outside your hovel window"; amber bead "hangs by your hovel door" | The hovel picture is an interior |
| D10 | gull_proof_hat "gulls on your route map" (none exist) | Reword "On coast walks, gulls circle your gnome on the route map but never land" | Makes the gulls the look itself |
| D11 | cross_stitch "Perks page" | Reword "Perks card"; host = `mark_card_html` | That is the real perks surface |
| D12 | Chip pages that never show | `mark_flags_html` also maps town.php?view=passport -> passport, inventory.php?tab=craft -> kitchen_recipes_tea | passport.php/kitchen.php only redirect; s6b needs the same (whoever lands first; do not duplicate) |
| D13 | Garden host when the Yard picture is off (gnav_garden 0) | Also a thin strip of image-backed looks (32 px) on the Beds tab, always | Beds is the default tab; looks stay reachable |
| D14 | Text edits | Add to s6a's `FLAG_TEXT_FIX` in `claude/tools_export_stop_perks.py` (create as s6a W6 says if absent), regenerate stop_perks.txt, mirror in proposal-perk-impact.csv | Generated file; shared route |
| D15 | Motion | CSS animations only, all off under `prefers-reduced-motion: reduce`; every look `aria-hidden` | Accessibility; looks are decoration |

## 3. Work items
### W1 (medium) Engine: new `game/includes/stop_mark_looks.php` + data `game/includes/data/mark_looks.php`
```php
function mark_looks_held(int $uid): array   // $uid<1 || !mark_hooks_on() -> [] NO query; mark_held filtered family A6, deduped by key, catalogue order; static per uid
function mark_look_env(int $uid, string $host, array $x = []): array
// ['uid','date'=>gclock_my_date(),'prev'=>date -1 day,'we','we_prev','dp'=>hollow_daypart(),'hour'=>gclock_my_hour(),'se'=>hollow_season(date),
//  'fest'=>festival_active()!==null,'land','region'] + $x (host facts below override). Computed only when mark_looks_held is non-empty.
function mark_look_fits(array $row, array $env): bool   // PURE: every token of $row['when'] must hold (list below); [] = always
function mark_looks_on(int $uid, string $host, array $env): array   // rows of held keys with host===$host that fit, + ['key','name'=>catalogue name]
function mark_look_src(string $key, string $reuse = '', string $variant = ''): string
// first file that exists (static cache): perks/<key>-<variant>-2x.png, perks/<key>-<variant>.png, perks/<key>-2x.png, perks/<key>.png, $reuse; '' none.
// returns url('assets/img/...'); key must match /^[a-z0-9_]+$/ else ''. $GLOBALS['gv_perk_img_dir'] (tests only) replaces 'assets/img/perks'.
function mark_looks_svg(int $uid, string $host, array $env): string    // <g class="mkl" data-mkl="KEY">...</g> per fitting row, in host units
function mark_looks_html(int $uid, string $host, array $env): string   // <i|img class="mkl mkl-k-KEY fx-..." aria-hidden="true"> per row (HTML hosts)
function mark_looks_css(): string   // '<link rel="stylesheet" href="assets/marklooks.css?v=APP_VERSION">' the FIRST time a look renders in the request, else ''
```
`when` tokens: `we=a,b` `we!=a,b` `after_rain` `dp=a,b` `dp!=night` `hour=11-13` `morning` `se=a,b` `fest` `odds=3` `land=a` `region=X`
`type=spring` and host facts `planted` `flower` `ripe` `watered` `built=rain_barrel` `torch0` `delve=firefly-caves` `full3` `coastwalk`.
A row = `['host','when'=>[],'box'=>[x,y,w,h],'prim'=>primitive|'img','reuse'=>'ico/ico-bee.png','fx'=>'bob|drift|orbit|fly|spin|glow|sway','n'=>copies]`.
Rendering of a row: if `prim==='img'`: `$src = mark_look_src(key, reuse, variant)`; '' -> render nothing; else `<image href x y w h image-rendering="pixelated">`
n times (W2 says the spread). Other prims are code-drawn shapes (W2). Renderer exceptions: `error_log` + skip (a look never breaks a page).
Chip (D3): in `mark_flags_html` for A6 rows add `mk-soon` + " (picture coming)" when `!mark_look_drawable($key)` (prim !== 'img' -> true; img -> src !== '').
Also D12 in `mark_flags_html`: `$pages = MARK_FLAG_PAGES[$script] ?? []`; town.php && `$_GET['view']==='passport'` -> add 'passport'; inventory.php && `$_GET['tab']==='craft'` -> add 'kitchen_recipes_tea'.
Create `game/assets/img/perks/.gitkeep`. New `game/assets/marklooks.css`: all classes below + `@media (prefers-reduced-motion:reduce){.mkl,.mkl *{animation:none!important}}`.

### W2 (medium) Registry `includes/data/mark_looks.php` (78 rows; boxes in host units; art workflow may tune boxes only)
Garden yard (host `yard`, 480x270): bees `the_bees_know_you` odds=3 [190,60,16,16] img ico/ico-bee.png fx bob · `frog_on_the_gatepost` we=rain,storm
[72,142,22,22] img animals/frog.png · `heron_on_one_leg` we=rain,storm [444,140,34,46] img mini/mini-grey-heron.png · `poppies_on_the_sill` always
[98,214,22,22] img flowers/poppy.png · `raked_hatchling_run` always [226,232,28,28] img ico/ico-shrine.png · `ring_of_toadstools` after_rain
[420,232,52,30] img ico/ico-mushroom.png n=5 on an ellipse (12x12 each) · `swallowtail_hour` hour=11-13,planted [250,150,20,16] img animals/butterfly.png
fx sway · `the_fox_comes_back` dp=dusk [250,214,40,28] img mini/mini-red-fox.png · `walked_one_to_the_sea` odds=3 [180,236,20,16] img ico/ico-turtle.png
fx cross (translateX 0->120 over 20s, once) · `carp_in_the_millpond` built=rain_barrel prim `shadow` (ellipse rx8 ry4 #1d2b3a op .35 orbiting
centre of [404,104,40,16]) · `karoo_sky` we=sun,dp=night prim `milkyway` (40 r1 dots on a diagonal band [0,0,480,90], fixed seed list in code, op .7)
· `kite_day` we=wind,storm prim `kite` (diamond 14x18 #d0453a + 4 tail bows along a 40-unit line, fx sway) at [330,10,26,52]
· `restrung_prayer_flags` we=wind,storm prim `flags` (line (10,124)->(118,132), 5 rects 9x11 colours #2f6fd0 #f2f2f2 #d0453a #3a9a4a #f2c230, fx sway)
· `screens_re_papered` se=spring prim `petals` (8 pink ellipses #f6b6c8 rx3 ry2 drifting down-left, staggered delays) full scene
· `sky_dazzled` we=sun,dp=night prim `aurora` (rect [0,0,480,80] class mkl-aurora: linear-gradient green->violet op .35, fx glow)
· `steering_by_stars` we=sun,dp=night prim `cross` (5 white circles r1.6 at (410,20)(410,44)(398,32)(422,30)(415,38)) · `tin_windmill_on_the_fence`
always prim `pinwheel` (circle r9 class mkl-pin = conic 4 colours via 4 path wedges, fx spin; add class `fast` when we=wind,storm) at [104,150,20,20]
· N (img, no reuse): `black_and_white_visitor` we=rain,storm [404,206,64,48] · `dominoes_under_the_sea_grape` [300,214,40,28] · `egret_on_the_buffalo`
after_rain [372,190,28,40] · `hammock_between_two_limes` [392,8,80,36] · `hummingbird_at_the_window` flower [236,120,22,18] fx bob · `jade_wings_over_the_water`
watered [200,150,20,14] fx bob · `parrot_on_the_ladder` ripe [56,128,22,24] · `reed_mats_on_the_paths` [150,240,180,20] · `stripes_in_the_shade` odds=3
[458,120,22,40] · `tall_neighbours` dp=dusk [0,96,52,92].
Hovel room (host `room`, 480x270, drawn under the night tint): `egg_on_the_windowsill` [62,98,12,14] img ico/ico-egg.png variant=season, class
`se-<season>` (CSS hue-rotate 0/90/200/300deg when no variant PNG) · `pearl_divers_string` [58,62,44,12] img ico/ico-shell.png n=3 on a line + a
#e8e2d0 polyline · `re_papered_lanterns` dp=night [402,112,16,20] img ico/ico-lantern.png + circle r14 class mkl-lampglow · `woven_basket_lid`
[338,96,22,18] img ico/ico-basket.png · `amber_bead_on_a_string` prim `bead` (line (452,120)->(452,140), circle r3.5 #e39a2b; class glow when dp=dusk)
· `blue_door_fresh_paint` prim `tint` (rect [412,100,60,120] class mkl-bluedoor: fill #3f7fd6, mix-blend-mode:color, op .55) unless the PNG exists
(then img) · N: `mended_wind_vane` [80,64,22,26] (class fast when windy) · `stork_wheel_back_on_the_pole` se=spring,summer [58,66,24,22]
· `whittled_snow_leopard` [84,98,18,12] · `reed_fish_trap` [150,118,26,36] · `restrung_echo_horn` [380,184,28,36].
Avatar (host `avatar`, 64x80 canvas, full-canvas layer): N `flower_behind_the_ear`, `pink_on_the_horizon`, `ochre_thumbprint` (profile page only),
`knitted_while_you_waited` we=snow (profile and Today header). Perks card (host `perks`): `cross_stitch_awning` prim class `mkl-xstitch`.
Today header (host `today`, HTML, positions in marklooks.css per `.mkl-k-<key>`): C `the_amber_hour` dp=dusk (box class mkl-amber: warm
gradient bg) · `tin_roof_drumming` we=rain,storm (top edge `<i>`: repeating-linear-gradient streaks, fx fall) · `sky_underfoot` after_rain (bottom
band `<i>` 10px, mirrored sky gradient) · `knows_the_chorus` fest (`<i>` with text "♪ ♫ ♪" drifting right) · R `monkey_has_the_soap` odds=3
ico/ico-monkey.png 24px fx cross · `rhythm_in_the_feet` fest ico/ico-drum.png 16px inline right after the hollow chip, fx bob · N `condor_country`
we=sun,dp!=night (48x20, fx fly) · `hush_under_the_cedars` (16x16 inline after the name) · `post_by_canoe` morning (40x16, fx cross along the foot)
· `seal_off_the_slipway` morning,land=coast (24x16 bottom-right, fx bob) · `the_stones_hum_back` dp=dusk (120x16 horizon) · `yawn_across_the_water` dp=dusk (40x14 foot).
Tile-walk map (host `map`, units cols*42 x rows*42, gnome centre gx,gy): C `counting_the_herds` land=grassland,region=ESA (class mkl-zebra on
.tmwrap: 6px striped border) · `longtail_wake` land=coast (two white lines from the gnome back 60 units against the last step's direction; no
step: downward; op .6) · `oasis_rumour` land=desert,we=heat (rect right 70 units, class mkl-shimmer) · `salt_on_the_rim` land=coast (class mkl-salt on
.tmwrap: inset sparkle border) · `what_the_dunes_said` land=desert (small ellipse pairs on the last step's path tiles, opacity 0.15..0.6 oldest
first) · R `frog_on_the_tiller` land=wetland animals/frog.png [4, H-34, 30, 30] · `gull_proof_hat` land=coast ico/ico-bird.png n=2 20x20 fx orbit
around (gx,gy) r 40 · `otters_ride_along` land=rainforest,region=SA ico/ico-otter.png [W-38, H-38, 32, 32] fx bob · `paw_prints_in_the_mud`
land=rainforest,after_rain ico/ico-paw.png n=4 14x14 on a diagonal · N `hornbill_overhead` land=rainforest (36x20 at top, fx fly).
Delve (host `delve`): `glow_moss_in_the_pocket` torch0 -> tm glow colour #7be07b · `glow_in_the_gully` region=OC -> glow #3fd6c0 (moss wins when both)
· `followed_home_by_fireflies` delve=firefly-caves -> 3 circles r2.5 #f6f08a class mkl-fly near (gx,gy) offsets (-18,-10)(14,-16)(-6,18), fx glow.
Stop page (host `stop`): `still_mere` land=mountain,we!=wind,storm (mirror: the scene image again, `transform="matrix(1 0 0 -1 0 2H)"`, clipped
to the bottom 22% of the scene, class mkl-mere op .3 + blue multiply rect) · `piazza_lamps` dp=night,full3 (catenary path across y 6%..12%,
9 circles r3 #ffd56a class mkl-lampglow) · `garland_round_the_plaque` region=CSA (li.mk-full class mkl-garland: 3px dotted #f0a020 border +
::before "🌼") · N `star_tile_floor` type=spring (full-scene overlay, variant = scene key).
Satchel (host `satchel`, HTML band 100% x 40px above the shelves): C `wax_print_awnings` (band class mkl-wax-<n>, n = count of the gnome's
latched bars in WCA % 6; 6 bold repeating-gradient patterns in marklooks.css) · `goldsand_in_the_turn_ups` coastwalk (12 gold dots fall once,
class mkl-sand) · R `borrowed_shell` odds=3 mini/mini-hermit-crab-hoarder.png 32px fx cross. If only sand/crab are held the band is transparent.
Passport (host `passport`): `jade_in_the_ink` -> CA stamp tiles get class mkl-jade (CSS filter hue to jade #2e9d6a) · `sandpipers_in_the_margins`
-> `.st-pass` class mkl-sandpiper (background: inline-SVG data URI of 3-toed tracks in marklooks.css, op .25, repeat-y on the margins).
Cooking (host `kitchen`, 900x600 over `figure.cmap-scene`): R `steam_on_cold_mornings` when `cook_pots_on() && cook_pots_busy(uid)>0`:
fx/fx-steam-a.png [430,100,30,30] + fx/fx-steam-b.png [452,84,24,24], fx rise.

### W3 (medium) Wire the hosts (each call guarded: returns '' with marks off or nothing held; no query in that case)
- yard: `gyard.php gyard_html`: env x = plot facts (`garden_weather_on(plotId)`, `we_prev` same for prev date, `planted/flower/ripe/watered` lazy
  closures, `built` from `$built`); append `<svg class="mkl-yard" viewBox="0 0 480 270" preserveAspectRatio="none" aria-hidden="true">...` after
  `$sprites`, before `$hits`. flower = a planted tile of plant kind 'flower' with growth >= half its need; ripe = kind fruit|tree tile with growth
  >= need (same maths as `garden_ready_count`). `garden.php` Beds tab top: `mark_looks_strip_html` (img rows only, 32px, title = perk name).
- room: `home_slim.php hovel_room_svg`: insert `mark_looks_svg($uid,'room',$env)` just before `hovel_gnome_svg(...)` in BOTH branches.
- avatar: `gnome_avatar_pals(array $u, int $size = 96, bool $looks = false)`: when $looks, inject `<image>` layers before the first `</svg>` of
  `$svg` (before ppal wrapping): width/height 64x80 if the svg has `viewBox="0 0 64 80"` else 80x100. Pass true at `profile.php:31` (owner =
  `$g`, D5 weather) and in `today_head_html` tavatar (mittens only; the three "profile page" keys skip host today).
- today: `today_view.php today_head_html`: add mkl classes to the box div; append `mark_looks_html` inside it; drum after the hollow chip span;
  cedar after the h1 (overlap s6a W5: same function, merge).
- map: `trail_tiles.php trail_view_html`: overlay `<svg class="mkl-map" viewBox="0 0 W H" ...>` right after `$svg` inside `.tmstage`; classes
  mkl-zebra/mkl-salt on `.tmwrap`. land = `$land`; region = `mark_region_code(exp_scene($exp)['region_id'])`; step path = `$walk['p']`.
- delve: `tilemap.php tm_render_svg`: `$P['glow'] = $state['glow'] ?? $P['glow']` (one line, before the gradient). `delve_v2.php dv2_floor_html`:
  pass 'glow' when a look fits; fireflies overlay after `$svg`. torch0 = `$torch <= 0`; delve = `dv2_slug($sc['lm'])`.
- stop: `hub_scene.php hub_scene`: `if (is_callable($opts['looks'] ?? null)) $svg .= ($opts['looks'])($vbW, $vbH, $src);` right after `$anim`
  in both branches (use the viewBox numbers and backdrop src hub_scene already has). `here_view.php here_view` sets it when `!$peek && stop_is_place($node)`;
  full3 = `count(mark_latched($uid,$locId)) === 3`. `stop_marks.php mark_bars_html`: mkl-garland on li.mk-full.
- perks: `mark_card_html` wraps its output in `<div class="mkl-xstitch">` when held. satchel: `inventory.php` before `satchel_view($u)`.
  coastwalk = latest `expeditions` row of the gnome with status 'done' (ORDER BY id DESC LIMIT 1) whose `exp_scene()['land'] === 'coast'`.
- passport: `stop_pass.php stop_stamp_tile(array $s, ?array $stamp, string $cls = '')`; `stop_passport_html` passes 'mkl-jade' for CA stops.
- kitchen: `craft_map.php craft_area_header`: overlay inside the figure when `$tab === 'cooking'`; marklooks.css sets `.cmap-scene{position:relative}`.

### W4 (small) Text (D7-D11, D14), exact effects ("(looks only)" kept at the end of each):
jade_wings_over_the_water "A jade dragonfly hovers over your garden for a day after you water"; egret_on_the_buffalo "After rain an egret stands
in your garden"; swallowtail_hour "At midday a swallowtail rests in your garden while something grows there"; dominoes_under_the_sea_grape "A set
of dominoes sits on a table in your garden"; woven_basket_lid "A woven Savanna basket sits on your hovel shelf"; amber_bead_on_a_string "An amber
bead on a string hangs by your hovel door and glows at dusk"; mended_wind_vane "A weathercock outside your hovel window turns with the wind";
stork_wheel_back_on_the_pole "A stork nests outside your hovel window in spring and summer"; gull_proof_hat "On coast walks, gulls circle your gnome
on the route map but never land"; cross_stitch_awning "Your Perks card gets a red and black cross-stitch border". Scope/page fields unchanged.

### W5 (medium) Tests: new `tests/stop_mark_looks.php` + `.sh` (stop_marks_hooks2.sh pattern, sprout, `$latch/$reset/setg` copied); add
`stop_mark_looks` after `stop_marks_hooks2` in `.github/workflows/ci.yml` line 77. Clean rows/settings at the end.
1 **fails on current code**: latch `poppies_on_the_sill`; `gyard_html(...)` contains `data-mkl="poppies_on_the_sill"` and `flowers/poppy.png`.
2 registry: 78 rows, every A6 key once, every host known, every `reuse` file exists, every box inside its canvas, every token parses.
3 marks off: latch all 78, `stop_marks_open=0`: every host renders '' and `mark_looks_css()` was never emitted; gyard_html identical to unlatched.
4 `mark_look_fits` table: rainy/windy/after_rain (we=sun, we_prev=rain -> true; both sun -> false), dusk, hour 11-13 edges (10 f, 11 t, 13 t, 14 f),
  morning, se, fest, odds (find a date with crc32%3===0 and one without in a loop; assert one true one false), land/region, `we!=wind,storm`.
5 drop-in: `$GLOBALS['gv_perk_img_dir']` = temp dir; `mark_look_src('hammock_between_two_limes')` '' -> chip has `mk-soon`; copy any 1x1 PNG to
  `<dir>/hammock_between_two_limes.png` -> src set, chip loses `mk-soon`; add `-2x` -> 2x chosen; bad key 'a/../b' -> ''.
6 room: latch lanterns + egg: `mark_looks_svg($uid,'room',$env)` with `$env['dp']='night'` has both; `'day'` only the egg; egg class
  `se-<season>`; and `hovel_room_svg($u,$chosen,'full',['things'=>[]])` contains `data-mkl="egg_on_the_windowsill"` (wiring proof).
7 avatar: `knitted_while_you_waited` with weather_force snow + PNG in temp dir -> layer in `gnome_avatar_pals($u,80,true)`, not with `false`, not in sun.
8 map: `mark_looks_svg` for host map with env land=coast -> wake + gulls; land=forest -> ''. delve: glow colour string in tm_render_svg output
  when `glow` passed; torch0 + OC -> #7be07b.
9 stop: full3 false -> no lamps; latch 3 bars at the stop, night -> lamps; garland class only in a CSA stop's `mark_bars_html`.
10 D12: `$_GET['view']='passport'` + held `jade_in_the_ink` -> `mark_flags_html($uid,'town.php')` contains Jade in the Ink.
11 wax: 0 WCA marks -> mkl-wax-0; one latched WCA bar -> mkl-wax-1. Two keys same host (poppies + shrine) -> both, catalogue order; latched twice -> once.
`tests/stop_marks_hooks2.php` 193-210: no assertion changes (the chip still shows; bees is image-backed so no `mk-soon`); only update the
file comment line 4 to "flags render as a header chip; A6 looks are tested in stop_mark_looks.php".

### W6 (small) CHANGELOG line; `claude/perk-audit.md` untouched (the orchestrator closes it).

## 4. Order, files, size
W1 -> W2 -> W3 (any order inside) -> W4 -> W5 -> W6. Sizes: W1 M, W2 M (data + primitives), W3 M (many small call sites), W4 S, W5 M, W6 S. No large item.
Files: NEW game/includes/stop_mark_looks.php, game/includes/data/mark_looks.php, game/assets/marklooks.css, game/assets/img/perks/.gitkeep,
tests/stop_mark_looks.php, tests/stop_mark_looks.sh. EDIT game/includes/stop_mark_charges.php (mark_flags_html; overlap s6a/s6b), gyard.php,
garden.php, home_slim.php, gnome.php (gnome_avatar_pals), profile.php, today_view.php (overlap s6a W5), trail_tiles.php, tilemap.php, delve_v2.php,
hub_scene.php, here_view.php (overlap s6a W3, dock-adjacent: `git diff --stat` first), stop_marks.php (mark_bars_html, mark_card_html; overlap s6a W1 doc
line), stop_pass.php, inventory.php, craft_map.php, claude/tools_export_stop_perks.py + stop_perks.txt + proposal-perk-impact.csv (overlap every text
slice: serialise), .github/workflows/ci.yml (overlap s6a W7), CHANGELOG.md. Not touched: adventure.php, dock.*, style.css, layout.php.

## 5. ART BACKLOG
27 required + 23 optional upgrades: see `claude/perk-art-backlog.md` (also references s6a's 4 icons and s6b).

## 6. Risks
- Boxes are first guesses on busy pictures (yard, room); a look may sit over a building. Boxes live in data only: the art workflow tunes them.
- 27 N looks show nothing (chip says "picture coming") until art lands: owner-sanctioned, but players see the gap.
- `mix-blend-mode` on SVG rect (blue door) and CSS filters differ slightly by browser; harmless.
- Trail map overlay must sit inside `.tmstage` so `assets/tilemap.js` camera moves keep it aligned; the wider walk picture (`$extSvg`) has no looks.
- `festival_active()` caches statically: tests set `festivals_on` before the first call or test `mark_look_fits` with a crafted env.
- Text regen file shared with s2/s5/s6a/s6b; hub_scene.php/here_view.php shared with other picture work.
