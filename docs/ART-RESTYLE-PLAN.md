# Art restyle plan: "polished 3D hard-pixel"

Date 2026-11-29. Status: plan only, no art made, nothing committed.
Templates and the sample Workflow script are in `docs/art-restyle/`.

## 1. The style (proven)

| Rule | Detail |
|---|---|
| Volume | Per-pixel normal-lit shading, snapped to 5-6 crisp tones per material |
| Light | Key light upper-left; terminator, bounce, ambient occlusion, contact shadow; coloured glow-spill from emissive parts |
| Material | Texture follows the form (weave, bark grain, fuzz, wax); marks are 1-tone steps on the current band |
| Edge | 1 px ink outline `#2b1c26`, outside only; hard pixels, no semi-transparency |
| Scenes | Layered depth planes, fog by depth |
| Unchanged | `aseprite-source/art-style-guide-v3.md` sections 2-5: canvas sizes, file names, locked eye, designed nose, one quirk, reads at 100/50/25% |

Proof: `art-creator-guide-v2/` (`final/`, `sprites/gnome`, `sprites/npc`, `creatures/final`).
Kit: `tools/make_guide_mockups_v2.py` (volume, light rig, motion, face + hand, texture, scene kits), `tools/make_gnome_rig_mockups.py`, `tools/make_npc_sprite_mockups.py`, `tools/make_creature_mockups.py`.

## 2. Inventory (measured 2026-11-29)

`game/assets/img`: 19,325 files. Raster (PNG/JPG/GIF): **17,489**. SVG: 1,836 (twins of rasters, not counted). Byte-identical raster duplicates: 1,855 (mostly `puzzles/pals` = copy of `pals`). Unique raster: 15,634.

The guide's own section 2 lists 6,680; the tree has grown since (pfight, catfish room, acts, trail, pals, wear, scenes).

**Designs** = things that must be drawn or modelled once. Files that come from a rig, a recolour, a tier, a view or a bake are not designs.

| Family | Folders | Files | Designs | How files derive from designs |
|---|---|---|---|---|
| A NPC + player world sprites | `npc25` 126, `sprite` 85, `folk/sprite` 63, `gnome25` base 45, `gnome` 8 | 327 | 35 | ~31 species x 3 views; gnome = 1 rig x 12 presets x 3 views |
| B Gnome wear | `gnome25/wear` 840, `wearpiece` 280, `ph/<region>-*` 849 | 1,969 | 34 | 280 pieces = ~20 garment shapes x 14 region material sets; x3 views, card, x3 tiers (base/fine/lined) |
| C NPC portraits | `ph/npc-*` 124, `folk/portrait` 63, `folk` 11 | 198 | 150 | 124 named; 21 species x 3 variants; 11 icons |
| D Creatures | `ph/creature-*` 137, `mini` 201, `fight/rig-*` 125 | 463 | 137 | One model gives portrait, mini and fight strip |
| E Place scenes | `scenes` (here 482, door 87, stage 86, stop 36, hovel 28, banner 27, other 95) | 841 | 66 | ~40 place types x 14 region themes x states |
| F1 Hero scenes | `wonders` 90, `gather` 89, `jigsaw` 28 + places 81 (crops) | 246* | 146 | 14 region paintings feed 28 jigsaw + 81 crops |
| F2 Minor scenes | `trek` 46, `stops` 48, `stoptiers` 48, `town` 24, `landing` 19, `route` 15, `map` 15, `journal` 14, `welcome` 9, other | 262 | 150 | Tiers = one design grown per step |
| G Acts | `acts` | 1,667 | 150 | 838 poses + 829 `-anim` strips = ~30 gnome poses x prop x region tint |
| H Pals | `pals` 570, `pals/perch` 570, `puzzles/pals` 571 | 1,711 | 570 | Perch = second pose; puzzles = copy |
| I Items | `ph` rest ~1,590, `items`, `flowers`, `flowers-pixel`, `animals`, `games` | 1,775 | 1,775 | Every item unique (guide rule) |
| J Catfish | `catfish` 1,413 + `room2` 570 | 1,983 | 167 | Layered cat rig: 688 coat patterns, 153 tails, 153 ears; 55 pets; room props |
| K Trail | `trail/ground` 731, `trail/obj` 581, marks 27 | 1,339 | 256 | Ground = baked maps (1920x1192); 219 landmarks; ~37 props x palette |
| L Tiles + yard | `cover` 335, `paths` 189, `fam` 360, `gyard` 115 | 999 | 31 | 47-tile autotile sets and 7-frame buildings, all baked by `tools/bake_*`, `build_gyard_assets.py` |
| M Puzzle-fight | `pfight` (pieces 2,600 at 20/32 px, board 388, parts 204) | 3,195 | (1,300) | Built by `tools/build_parts*.py` |
| N UI | `ico` 310, `nav` 72, `fx`, `ui`, `steps`, `roadkinds`, `craftmap`, root | ~514 | (~450) | |
| **Total** | | **17,489** | **~3,670 to draw** | |

*F1 counts 81 jigsaw place crops as derived.

## 3. Decision per family

Benefit 1-5 = how much the player sees the gain (screen time x size on screen x how much volume, light and texture can show at that size).

| Family | Decision | Benefit | Reason |
|---|---|---|---|
| A NPC + player sprites | **Restyle fully, as rigs** | 5 | On screen all the time, animated, proof exists for gnome + 6 species |
| B Gnome wear | **Generator** (garment shapes x region materials) | 5 | Worn on the player sprite; weave and leather are where "texture follows form" shows most; 34 designs feed 1,969 files |
| C NPC portraits | **Restyle fully, one by one** | 5 | 80x100 is the largest face in the game; face + hand kit proven; needs unique characters, so no template |
| D Creatures | **Archetype rigs + per-creature dress pass** | 4 | Fight screen hero art; glow-spill suits them; one model yields three folders |
| E Place scenes | **Generator** (scene kit) | 4 | Current `here-*` are partly placeholders; layered scenes proven; 66 designs feed 841 files |
| F1 Hero scenes | **Restyle fully** | 4 | Big canvases, long view time; region paintings also feed the jigsaw |
| G Acts | **Rig reuse** (gnome pose library + restyled item as prop) | 3 | Seen on every action, but 1,667 files; only affordable as poses x props |
| H Pals | **Archetype rigs + dress pass** | 3 | Companions and puzzle pieces; 570 unique looks at 64 px |
| I Items | **Top 200 fully; rest later or leave** | 3 (top 200), 2 (rest) | v3 items already have per-pixel 6-tone light; the gain at 32-48 px on screen is small per file and this is the costliest family |
| K Trail | Landmarks: restyle. Props: generator. Ground: **re-bake only** | 3 / 2 / 1 | Landmarks are large; ground is flat texture where volume adds little |
| F2 Minor scenes | Restyle with the short pipeline | 2 | Small or rarely seen |
| L Tiles + yard | **Generator**; `gyard` and `fam` first | 2 | Yard buildings and pots gain from volume; flat ground covers gain only AO at edges |
| J Catfish | **Generator** (cat rig; patterns mapped over the form) | 2 | One mini-game; recolour tools exist (`catfish_recolor.py`) |
| M Puzzle-fight | **Leave** | 1 | 20 px and 32 px icons cannot hold 5-6 tones; board must stay flat and clear |
| N UI icons | **Leave** | 1 | Must read at 16 px; flat reads better; guide parts A-C still rule UI |

### Which side images gain most

1. NPC world sprites and the player rig (certain).
2. Gnome wear, because it rides on the player sprite.
3. NPC portraits. Yes: largest faces, strongest gain per file, but cost scales with 150 unique characters.
4. Creatures (fight rigs first, portraits and minis fall out of the same model).
5. Place scenes and hero scenes.
6. Acts and pals: worth it only through rigs.
7. Items: top 200 only. Catfish, tiles, trail ground: generator work, low priority.
8. Puzzle-fight icons and UI icons: no.

## 4. Pipeline (same for every family)

| Step | Model | Template | Job | Batch (designs per agent) |
|---|---|---|---|---|
| 0 Draft | `sonnet` | `pass-draft.md` | Spec line + first working generator code: silhouette, flat colours, canvas, file list | 6-12 |
| 1 Form + light | `opus` | `pass-1-form-light.md` | Volumes from kit primitives, 5-6 tone bands, key light, terminator, bounce, AO, contact shadow | 3-6 |
| 2 Detail | `opus` | `pass-2-detail.md` | Faces, hands, materials by family, emissive glow-spill, quirk, motion keys | 3-6 |
| 3 Consistency | `opus` | `pass-3-consistency.md` | Family lineup, scene and props, 100/50/25% read, checks, install dry-run | 6-20 |
| 3b Review (optional) | `opus` | `review-gate.md` | Only if step 3 reports more than 20% fails | whole batch |
| 4 Final polish | `fable` | `pass-fable-final.md` | Texture and polish only; no redesign | 3-6 |
| Gate | `fable` | `review-gate.md` | One review per family batch from contact sheets; returns redo list | 25-150 |

Short pipeline (families F2, I, J, K props): steps 0, 1+2 merged in one Opus pass, 3, gate. No per-asset Fable pass.

### Where Fable is worth it

| Use Fable | Do not use Fable |
|---|---|
| Final polish of rigs, archetypes and generators (one pass improves hundreds of files) | Per-file polish of generated outputs |
| Final polish of portraits and hero scenes | Drafts, specs, file handling, installs |
| One review gate per family batch | Per-asset review |
| Material texture kit functions (weave, bark, fuzz, wax), once per material | Items rest, tiles, catfish, minor scenes |

### Commands

Run a family with the Workflow tool (script: `docs/art-restyle/pipeline.workflow.js`):

```
Workflow({
  scriptPath: "docs/art-restyle/pipeline.workflow.js",
  args: {
    family: "npc-sprites",               // work dir name
    tier: "full",                        // "full" | "short"
    batch: 3,                            // designs per agent
    gateEvery: 30,                       // designs per Fable gate
    designs: [                           // from the manifest, see section 5
      { id: "npc-hedgehog", canvas: "512x80", files: ["npc25/hedgehog-side.png", "npc25/hedgehog-front.png", "npc25/hedgehog-back.png"], hint: "spiky crown" }
    ]
  }
})
```

Resume after a stop: `Workflow({scriptPath: "docs/art-restyle/pipeline.workflow.js", resumeFromRunId: "<runId>"})`.

Single pass by hand (Agent tool), same for every pass; swap model and template:

```
Agent({
  model: "opus",                          // "sonnet" | "opus" | "fable"
  description: "restyle pass 1: npc-sprites batch 04",
  prompt: "Read docs/art-restyle/pass-1-form-light.md and follow it exactly.\nFAMILY=npc-sprites\nBATCH=04\nDESIGNS=<json list>\nIN=art-restyle/npc-sprites/pass0-draft\nOUT=art-restyle/npc-sprites/pass1-form-light"
})
```

Each template states inputs, output dirs and acceptance checks.

## 5. Files, names and sizes

| Item | Path |
|---|---|
| Shared kit (Phase 0: extract from `make_guide_mockups_v2.py`, no behaviour change) | `tools/restyle/gvkit.py` |
| One generator per family or archetype | `tools/restyle/<family>.py` |
| Manifest: design id, target game files, exact canvas of each | `art-restyle/<family>/manifest.json` (built by `tools/restyle/manifest.py` from the live tree) |
| Pass outputs | `art-restyle/<family>/pass0-draft` ... `pass4-final`, each with `<id>.png`, `sheet.png` |
| Final PNG, staged | `art-restyle/<family>/final/<same relative path as under game/assets/img>` |
| `.aseprite` sources | `aseprite-source/restyle/<family>/<id>.aseprite` (layers and tags kept) |
| Originals | Left in git history; installer never deletes |

`tools/restyle/` (`gvkit.py`, `manifest.py`, `install.py`, `qa.py`) does not exist yet. Phase 0 builds it; the templates assume it.

Rules:
- Final PNG has the **same file name, folder, canvas size and frame layout** as the game file it replaces. Strips keep frame count and cell width. No game code changes.
- Canvases wider than ~100 px may be drawn small and scaled by a whole number with nearest neighbour (guide 5.4).
- SVG twins stay untouched.

Aseprite step (CLI works here: `Aseprite 1.3.18.6-x64`):

```
APPIMAGE_EXTRACT_AND_RUN=1 aseprite-source/Aseprite_1.3.18.6-x64.AppImage -b <png> --save-as <id>.aseprite
APPIMAGE_EXTRACT_AND_RUN=1 aseprite-source/Aseprite_1.3.18.6-x64.AppImage -b --script-param dir=<dir> --script <layers.lua>
```

First form for single images; second for rigs and strips (layers + idle/walk tags), as `make_gnome_rig_mockups.py` and `make_npc_sprite_mockups.py` already do. Extract the AppImage once (`--appimage-extract`) for batch speed.

Install (Phase 0 writes `tools/restyle/install.py`, modelled on `tools/install_art_2701.py`):

```
python3 tools/restyle/install.py <family> --check     # report size or name mismatches, write nothing
python3 tools/restyle/install.py <family>             # copy final/ into game/assets/img
```

The installer refuses any file whose size differs from the game file, or whose path is not in the manifest.

## 6. QA

| Check | Tool | Pass when |
|---|---|---|
| Name, folder, canvas, frame count | `install.py --check` | 0 mismatches |
| Hard pixels | `tools/restyle/qa.py` | 0 semi-transparent pixels, no pure black or white |
| Palette | `qa.py` | 5-6 tones per material ramp; ink is `#2b1c26`; outline outside only |
| Silhouette | `qa.py --sil` | Black-filled shape at 32 px (16 px for icons) is in the sheet for the gate |
| Light | Gate, from sheet | Key upper-left, one shade side, contact shadow present |
| Read at size | Sheet at 100/50/25% on grey and dark | Eyes, colour and silhouette survive |
| Uniqueness | `qa.py --dupes` (perceptual hash) | No two designs closer than the threshold (catches templating) |
| Scenes | Existing `tools/jigsaw_cell_check.py` | Cell rule in guide 5.4 |
| In game | `tools/build_test_site.sh` + screenshots | Before/after pair per screen |

Contact sheet: one `sheet.png` per batch per pass (old vs new side by side, plus silhouette row). The Fable gate reads sheets only, never single files.

## 7. Rollout

| Phase | Families | Milestone |
|---|---|---|
| 0 | Kit extract, manifest, installer, QA script | Proof GIFs re-render byte-identical from `gvkit.py`; `--check` passes on unchanged tree |
| 1 | A sprites, B wear | Player and all NPCs restyled in the world view; owner sign-off on in-game screenshots; **re-measure real cost and rescale this plan** |
| 2 | C portraits, I top-200 items | **MVP done** |
| 3 | D creatures, E place scenes | Fight screen and every `here-*` page restyled |
| 4 | G acts, H pals | All gnome action art from the pose library |
| 5 | F1 hero scenes, F2 minor scenes | 14 region paintings + jigsaw recut |
| 6 | I rest, K trail, L tiles | Optional; decide after phase 5 |
| 7 | J catfish | Optional |

Stop rule: owner approves a contact sheet at the end of each phase before the next starts. Batch at most 3 look-alike designs per agent (guide section 7) to avoid templating.

## 8. Cost estimate

### 8.1 Measured in this session

| Run | Agents (passes) | Designs | Tokens | Per agent pass | Per design per pass |
|---|---|---|---|---|---|
| Creator-guide GIFs | 6 (5 Opus + 1 Fable) | 5 | 1.09M | 182k (Fable ~225k) | 36k |
| Gnome rig sprites | 1 | 1 rig | 221k | 221k | 221k |
| NPC species sprites | 1 | 6 | 208k | 208k | 35k |
| Creatures | 5 (1 Sonnet, 3 Opus, 1 Fable) | 4 | 918k | 184k | 46k |

Finding: **an agent pass costs 180-225k tokens whatever it holds.** Cost is set by the number of agent passes, so by designs / batch size. Used below: 180k low, 200k likely, 225k high per pass.
Cross-check: items come to 51k tokens per design over three passes; the earlier hybrid pilot measured 50-55k per asset (`aseprite-source/HANDOFF.md`).

### 8.2 Prices

From the `claude-api` skill (cached 2026-11-03), USD per million tokens:

| Model | Input | Output | Cache read | Cache write (5 min, 1.25x) |
|---|---|---|---|---|
| Sonnet 5.5 (`sonnet`) | 2.00 | 10.00 | 0.10 | 2.50 |
| Opus 5.5 (`opus`) | 4.00 | 20.00 | 0.20 | 5.00 |
| Fable 5.2 (`fable`) | 8.00 | 40.00 | 0.20 | 10.00 |

**Assumptions** (not measured):
- USD to CAD = 1.38.
- The session reports one token total per subagent, not a split. Split assumed:

| Scenario | Output | Cache write / fresh input | Cache read | Tokens per pass | Rework |
|---|---|---|---|---|---|
| Low | 10% | 15% | 75% | 180k | +0% |
| Likely | 20% | 20% | 60% | 200k | +20% |
| High | 35% | 35% | 30% | 225k | +50% |

Blended USD per million: Opus likely = 0.2x20 + 0.2x5 + 0.6x0.2 = **5.12** (low 2.90, high 8.81). Sonnet likely = 0.2x10 + 0.2x2.5 + 0.6x0.1 = **2.56** (low 1.45, high 4.41). Fable likely = 0.2x40 + 0.2x10 + 0.6x0.2 = **10.12** (low 5.65, high 17.56).

### 8.3 Unit cost per agent pass (before rework)

| Pass | Tokens | USD low / likely / high | CAD low / likely / high |
|---|---|---|---|
| Sonnet draft | 180k / 200k / 225k | 0.26 / 0.51 / 0.99 | 0.36 / 0.71 / 1.37 |
| Opus pass 1, 2 or 3 | same | 0.52 / 1.02 / 1.98 | 0.72 / 1.41 / 2.74 |
| Fable final or gate | same | 1.02 / 2.02 / 3.95 | 1.40 / 2.79 / 5.45 |

Per design, likely, full pipeline (1 Sonnet + 3 Opus + 1 Fable = 5 passes = 1.0M tokens = CAD 7.73 per agent chain): batch of 3 = 333k tokens, CAD 2.58; batch of 5 = 200k tokens, CAD 1.55. Short pipeline per item: ~51k tokens, CAD 0.30.

### 8.4 Per family

S / O / F = agent passes by model. Tokens = (S+O+F) x 200k x 1.2. CAD likely = (S x 2.56 + O x 5.12 + F x 10.12) x 0.24 x 1.38.

| Phase | Family | Designs | S | O | F | Tokens likely | CAD low | CAD likely | CAD high |
|---|---|---|---|---|---|---|---|---|---|
| 0 | Kit + tooling | - | 4 | 6 | 1 | 2.6M | 7 | 17 | 41 |
| 1 | A NPC + player sprites | 35 | 13 | 39 | 13 | 15.6M | 51 | 121 | 293 |
| 1 | B Gnome wear | 34 | 10 | 44 | 10 | 15.4M | 49 | 117 | 283 |
| 2 | C NPC portraits | 150 | 30 | 90 | 30 | 36.0M | 118 | 279 | 676 |
| 2 | I top-200 items | 200 | 17 | 33 | 2 | 12.5M | 33 | 77 | 187 |
| 3 | D Creatures | 137 | 24 | 72 | 12 | 25.9M | 77 | 183 | 443 |
| 3 | E Place scenes | 66 | 22 | 87 | 8 | 28.1M | 82 | 193 | 468 |
| 4 | G Acts | 150 | 43 | 75 | 4 | 29.3M | 75 | 177 | 429 |
| 4 | H Pals | 570 | 24 | 101 | 8 | 31.9M | 93 | 218 | 529 |
| 5 | F1 Hero scenes | 146 | 49 | 170 | 41 | 62.4M | 198 | 467 | 1,134 |
| 5 | F2 Minor scenes | 150 | 50 | 100 | 3 | 36.7M | 94 | 222 | 538 |
| 6 | I rest of items | 1,575 | 131 | 263 | 5 | 95.8M | 244 | 574 | 1,389 |
| 6 | K Trail | 256 | 62 | 133 | 5 | 48.0M | 125 | 295 | 714 |
| 6 | L Tiles + yard | 31 | 11 | 33 | 3 | 11.3M | 32 | 75 | 183 |
| 7 | J Catfish | 167 | 20 | 44 | 3 | 16.1M | 43 | 102 | 246 |
| - | M, N (leave) | - | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| | **Full** | **3,667** | **510** | **1,290** | **148** | **468M** | **1,321** | **3,116** | **7,551** |

Worked example, family A likely: 65 passes x 240k = 15.6M tokens. USD = (13 x 2.56 + 39 x 5.12 + 13 x 10.12) x 0.24 = (33.3 + 199.7 + 131.6) x 0.24 = 87.5. CAD = 87.5 x 1.38 = 121.

### 8.5 Per phase

| Phase | Tokens low / likely / high | CAD low / likely / high |
|---|---|---|
| 0 | 2.0M / 2.6M / 3.7M | 7 / 17 / 41 |
| 1 | 23M / 31M / 44M | 100 / 237 / 576 |
| 2 | 36M / 49M / 68M | 150 / 356 / 863 |
| 3 | 41M / 54M / 76M | 159 / 376 / 910 |
| 4 | 46M / 61M / 86M | 168 / 395 / 958 |
| 5 | 74M / 99M / 139M | 292 / 689 / 1,671 |
| 6 | 116M / 155M / 218M | 401 / 944 / 2,286 |
| 7 | 12M / 16M / 23M | 43 / 102 / 246 |

### 8.6 Totals

| Scope | Agent passes | Tokens low / likely / high | USD low / likely / high | **CAD low / likely / high** |
|---|---|---|---|---|
| **Minimum viable** (phases 0-2: sprites, wear, portraits, top-200 items; 419 designs, ~2,700 files) | 342 | 62M / 82M / 115M | 187 / 442 / 1,072 | **258 / 610 / 1,480** |
| Recommended (phases 0-5; skips rest of items, trail, tiles, catfish) | 1,235 | 222M / 296M / 417M | 635 / 1,500 / 3,637 | 877 / 2,070 / 5,019 |
| **Full** (phases 0-7) | 1,948 | 351M / 468M / 657M | 957 / 2,258 / 5,472 | **1,321 / 3,116 / 7,551** |

Token split, likely, full: output ~94M, cache write or fresh input ~94M, cache read ~281M.
Fable share, likely, full: 148 passes = 35.5M tokens (8% of tokens), CAD 496 (16% of cost).

### 8.7 Uncertainty

- The output / input / cache split is assumed. Output share drives cost: each +10 points of output on Opus adds about USD 2 per million tokens.
- The reported subagent total may be a context size, not billed usage summed over turns. If so, real cache-read volume is higher. Each extra 1M cache-read tokens per pass adds USD 0.20 (Opus and Fable) or USD 0.10 (Sonnet), so even 5M extra per pass adds about CAD 1.40 per Opus pass. That case would roughly double the likely figure and sit near the high figure.
- Design counts for rig families (B, D, E, G, H, J) are estimates of archetypes. If a family needs twice the archetypes, its cost doubles; the rest does not move.
- Batch sizes come from four runs only. Phase 1 is the calibration: read real usage from the Console after it and rescale sections 8.4-8.6 before phase 2.
- On a Claude subscription plan this is API-equivalent value, not an invoice.
- Not included: owner review time, in-game fixes, any new art (22 missing species portraits are inside family C's 150).
