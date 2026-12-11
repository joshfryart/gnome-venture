# Plan: stop jobs (build contract)

Decided by Josh 2026-12-11 (see `claude/proposal-stop-acts.md`): fixed 4 slots per stop; one-click acts retired from stops, data kept; Repairs bar moves from the repair job only; 12 open havens get a job, 6 ruined havens use their landmark rebuild as the job. Market towns and the hub are NOT touched.

This file is the contract between the people building it. If the code forces a change to it, change this file in the same piece of work and say so in your report.

## 1. Scope and switch

- Setting `stop_jobs_on`, default `'1'` (settings schema in `game/includes/functions.php`). `'0'` = everything behaves exactly as before this work.
- New file `game/includes/stop_jobs.php`. `stop_jobs_on(): bool` = `stop_marks_on()` and the setting is 1.
- `stop_job_place(array $loc): bool`: jobs on, `kind` is `village` or `haven`, `stop_is_place($loc)`, and the stop has a row in `stop_menu.txt`. Everything below applies only where this is true. Kind `market` and `hub` always take the old code path.
- 166 stops are in scope: 146 + 2 villages, 18 havens. List with slug, name, type, landscape, region, ruined flag: `/tmp/claude-0/s/163056535226/scratchpad/sj/stops.json` (from a fresh install).

## 2. Data files (`game/includes/data/`)

All `|` separated, `#` comment lines, same reading rules as `stops_file_rows()`.

`stop_menu.txt`: `loc slug | signature act slug | special act slug or -`

`stop_jobs.txt`: `loc slug | thing | stage 1 | stage 2 | stage 3 | done line`
- thing: noun phrase that starts with lower-case "the", at most 40 characters. Example: `the cracked millwheel`.
- stage: `task title ~ stat:label ; stat:label` with 2 or 3 approaches. Title at most 40 characters, label at most 28. stat is one the game's `stop_check()` accepts (same names as in `stop_acts.txt` check specs).
- done line: one sentence shown when the job is finished, at most 120 characters. May use `{place}`.

`stop_acts_sig.txt`: new act rows in the 15-column format of `stop_acts_regional.txt`. Slugs start `sg_`. Imported with the other regional files by `stops_import_regional()`.

Rules for the menu:
- Signature: kind is `check` with 2 or 3 approaches (no difficulty 0), `pick`, `power` or `contest`; `when` is `-`; tier 0; its stop types include the stop's type; its region is blank or includes the stop's region. Each signature slug is used by exactly ONE stop in the whole game.
- Special: same kinds, but `when` has a dp / se / we condition. `-` when the stop has none. A special may be shared by at most 2 stops in a region.
- Ruined havens still get a full row in both files (the thing is used as a label; the stages are not used while the landmark rebuild is the job).

## 3. The pool at a job place

`stop_pool()` returns the same array shape as today (`offer`, `later`, `tiers`, `happening`). At a job place:
- `offer`, in order: the village-quest act when `maplewold_side_quests_open` asks for one (as today); the special when its condition holds now; the signature; the services; unlocked adopter tier acts whose time is now (as today).
- Services = active tier-0 rows with `when` `-`, kind `rest`, `buy`, `snack`, `swap` or `seedswap`, matching the stop type and region, as the old pool would allow them.
- `later`: the special when its condition does not hold now; tier acts whose time is not now.
- No core/extra rotation, no answer acts (`mend_board`, `tidy_yard`, `fill_shelf`, `hang_lanterns`, `host_table`), no story thread, no happening acts. `happening` is still returned for display.
- `stop_do()` keeps refusing anything not in `offer`.
- `sg_` acts (rows of `stop_acts_sig.txt`) are offered ONLY where a menu row names them. They never enter the old pool: not at market towns, not at the hub, not with `stop_jobs_on` 0.
- Every stop type has a service. Josh, 2026-12-11: workshop and jetty get one too. Added to `stop_acts.txt`: `rope_yard` (workshop: buy 1 Rope for 14, once a day) and `chowder_pot` (jetty: buy 1 Fisherman’s Stew for 30). These two are ordinary rows, so with `stop_jobs_on` 0 they also join the old pool at workshops and jetties.

## 4. The repair job

State per gnome per stop, in `stop_prog`:
- `job:stage` n = stages finished (0..3).
- `job:brought` n = 1 when the current stage's materials are handed in.
- `job:units` n = work units done in the current stage.
- `job:v` n = 1 once the old-world step (section 7) has run for this gnome and stop.

Tier = the region tier already used by repair crates (`REPAIR_REGION_TIER`; a gnome's home village is tier 1).

| Tier | Sessions per stage | Minutes per session | Energy per session |
|---|---|---|---|
| 1 | 1 | 60 | 1 |
| 2 | 2 | 60 | 1 |
| 3 | 2 | 90 | 2 |
| 4 | 3 | 90 | 2 |
| 5 | 3 | 120 | 2 |

As a constant `STOP_JOB_TIERS` in `stop_jobs.php`.

Bring:
- Needs for stage s = the crate row of gate 34 / 67 / 100 for the stop's tier and region (`data/repair_needs.txt`, same tokens, same take order, all or nothing). Havens use their region's tier row.
- An empty need row is handed in automatically. Wren's free crates (`repair_free_gates`) still pay a tier-1-row bring automatically.
- Costs 0 energy and 0 minutes. Gives what a crate hand-in gives today (XP 10 × tier, +2 friendship with the mender).

Work:
- Only after bring (kept old-world progress is the one exception, section 7).
- One session per game day per stop (logged in `stop_log` as act `job_work`, kind `job`).
- Refused when the stop is closed, when the session would run past closing, or when the gnome lacks the energy. Charges the energy and the session's minutes on the game clock.
- The gnome picks one of the stage's approaches. Roll with `stop_check()`, difficulty 10 + tier. Success = 2 units, miss = 1 unit. Units needed per stage = sessions × 2.
- Pays coins and XP like a stop act of that energy (reward spec `c=10:3,xp=5:1` on success, `xp=2` on a miss), friendship +1 with the mender on success.

Stage done = brought and units reached. Then: `job:stage` + 1, `job:brought` 0, `job:units` 0.

Repairs bar at a job place = `[0, 34, 67][stage] + floor(33 × units / units needed)`, at most the next gate minus 1, and 100 after stage 3. Stage 3 done latches the bar through the same path a full bar takes today (`stop_marks` row, perk, lines, fx, art change, town lift, Wren letters, area rebuild). Stages 1 and 2 done fire what crossing 34 does today (scaffolding line, art state `work`).

Public functions (signatures may gain optional arguments, not lose these):
- `stop_job_state(array $u, array $loc): ?array` with keys `thing`, `stage` (finished stages), `done` (bool), `landmark` (bool: a ruined haven whose rebuild is the job), `brought`, `needs` (list of `['label' =>, 'have' =>, 'need' =>]`), `can_bring`, `units`, `units_need`, `sessions_left`, `minutes`, `energy`, `task` (title), `approaches` (list of `['stat' =>, 'label' =>, 'pct' =>]`), `worked_today`, `why_not` (string or null: why work is refused right now), `done_line`.
- `stop_job_bring(array $u, array $loc): array` and `stop_job_work(array $u, array $loc, int $opt): array`, each returning result lines the same way `stop_do()` does, throwing `UserError` on refusal.
- Routed from `local_do()` (`game/includes/local.php`) as kinds `_job_bring` and `_job_work` (input `opt`).

## 5. Bars at a job place

- No act adds Repairs points. Where an act's first bar is Repairs, use its second bar, else the type's lean if that is not Repairs, else Cheer. A Repairs second bar is dropped. Same for the Trail Sight feed.
- Larder and Cheer points at a job place are multiplied by setting `stop_job_bar_pct` (default 125; Josh, 2026-12-11: was 150), because a visit now has fewer acts.
- The "+5 for feeding all three bars in a day" bonus: at a job place it is given when Larder and Cheer were both fed and a job step (bring or work) was done that game day; it goes to the lower of Larder and Cheer.
- The crate holds (`repair_gate_filter`) and the crate bank do not apply at a job place. `game/crate.php` keeps working and does a bring.

## 6. Havens

- Open haven (not `landmarks.ruined`, or the gnome is not affected by the ruin): job exactly as a village.
- Ruined haven: `stop_job_state()` returns `landmark => true`. When the gnome has finished the landmark rebuild, the Repairs bar is latched (on rebuild finish, and checked again when the state is read). No bring/work of its own.
- Rest / Stay / Buy at a haven are unchanged.

## 7. Old worlds (runs once per gnome per stop, when the job state is first read)

- Repairs latched: job done.
- Else `job:stage` = number of gates already paid (`gate:repairs` 0 / 34 / 67), `job:brought` = 0, `job:units` = `round((bar - base) / 33 × units needed)` capped at units needed, plus the crate bank converted the same way. If units are already full, the stage completes as soon as the bring is done.
- Havens and other stops that never had gates: stage = 0 if bar < 34, 1 if < 67, 2 otherwise; units from the remainder.
- Nothing is taken away: Larder, Cheer, perks, latches stay.

## 8. Screen

- Stop page (`local_panel`): a "Repair job" panel first (thing, "Stage k of 3", the bring list with have/need and a Hand over button, then the task with approaches, minutes and energy and a Start work button; or the done line), then "Do here" (special, signature), then "For sale" (services). No "Other times here" list beyond the special.
- Here picture and dock strip: the job is the first spot, then the signature, then the special.
- Rest stop card (`place_ui.php`): the job line replaces the crate row.
- Ruined haven: the panel points to the rebuild.
- No inline style attributes (CSP). Works at 390 px wide.
- Help / Almanac text that explains stop activities, Repairs and crates is brought in line.

## 8b. State of the data (2026-12-11)

`stop_menu.txt` 166 rows, `stop_jobs.txt` 166 rows, `stop_acts_sig.txt` 130 new acts (123 signatures, 7 specials); 43 signatures and 73 specials reuse existing regional acts. `tools/lint_stop_jobs.py claude/stop-jobs-stops.json ITEMS.txt` (ITEMS = `slug|category|name` lines from the items table) reports 0 problems. The loaders must accept these files as they are (fields trimmed; stages split on `~` and `;`).

## 8c. As built by the engine (2026-12-11; where this differs from the sections above, this is what the code does)

- Section 4, return values: `stop_job_bring()` and `stop_job_work()` return `[bool ok, string message]` exactly like `stop_do()` and `local_do()`. A refusal is `[false, why]`; they do not throw.
- Section 4, state: `stop_job_state()` also returns `tier`, `bar` (Repairs now), `take` (text of what a hand-over would take) and `notes` (lines of a lazy step that just ran, for example Wren paying a bring). Each `needs` entry also has `token` and `text`. The first read of a stop writes the job rows (old-world step), so it is not a pure read.
- Section 3: every row of the pool at a job place carries `job_slot` = `special`, `signature`, `service` or `tier`.
- Section 4, log: a hand-over is logged in `stop_log` as act `job_bring`, kind `job` (work is `job_work`). An automatic bring (empty need, Wren's free crate) is not logged, gives no XP and is not a job step.
- Section 4, work: the lasting marks for stop coins (F15) and a kinder check (F16) count for a work session; the daily charges A1 to A3 (first act free, re-roll) do not.
- Section 5, multiplier: `stop_job_bar_pct` multiplies the Larder and Cheer points of acts (first and second bar, rounded down, at least 1). It does not multiply a Trail Sight feed (+3 / +1) or the +5 round bonus.
- Section 5, round bonus: where no job step can be done (the job is finished, or a ruined haven), Larder + Cheer fed in one game day is the round.
- Section 5: `mark_bar_add()` ignores any Repairs add at a job place that does not come from the job itself.
- Section 6: every haven whose landmark has `ruined` = 1 has the landmark state; there is no per-gnome exemption in the code besides having finished the rebuild (then it is done and latched).
- Section 7, stage: stage = the higher of (gates paid: 0 / 34 / 67) and (bar under 34 = 0, under 67 = 1, else 2). The bar rule is needed for tier 1 and 2, whose crate rows have no gate 34 / 67. `job:brought` = 1 when the gate of that stage is already paid (the last crate handed in but the bar not yet full).
- Section 7, bar: the stored Repairs bar is never lowered. The job writes the larger of the stored bar and the formula of section 4.
- Test hook: with the constant `GV_TEST_JOB_ROLL` defined, `$GLOBALS['gv_test_job_roll']` decides a work roll (tests only).

## 8d. As built by the screen (2026-12-11)

- The job's card is `local_job_block()` (local.php): the same HTML on the stop page (`#repairjob`, `.jobpanel`), in the Here picture's dialog and in the JSON reply. Its states (`data-job`): `bring`, `work`, `worked`, `wait` (closed, too late, no energy), `done`, `rebuild`.
- The Here picture: the job is the first Do front (pseudo slug `_job`) until it is finished; a finished job leaves the fronts and the dock strip (its done line stays on the stop page and on the stop cards). At a haven the job is the first tile of the dock strip (dialog `hubpop-x-do-job`).
- JSON reply of `_job_bring` / `_job_work` (card=do): the usual keys plus `bars` (the stop page's bar rows) and `job` {state, stage}. Dialogs carry `data-why` (too late, closed, no energy, not now) for a greyed dock tile.
- Where the crate row was (stop-state card, Rest stop card): one job line with a button to the job. The job's two forms carry `.doacts` like every act card.
- Stop page order at a job place: bars, Repair job, Do here, For sale, Services.
- Almanac: the 'Rest stops' page follows the switch (`stops_almanac_jobs_sync()` in stops.php, one boot line in bootstrap.php, setting `stop_jobs_almanac_v`). `STOPS_ALMANAC` and `REPAIR_WHAT_IS` are unchanged for the off path.
- repair_lines.txt: at a job place `held` = the bring list is not handed over, `paid` = handed over today and no work yet.
- An open haven's art state card still reads "Fixed" while its job is open (haven art states are not changed here). Changed in 8g.

## 8e. As changed by the test pass, CI shards 3 and 4 (2026-12-11)

- `local_job()` (local.php) keeps the `notes` of a lazy step for the rest of the request. A page reads the job several times (tab badge, card, picture) and only the first read got the lines, so an old-world gnome whose first page finished a stage or latched the stop (Wren's free crate, kept work) saw "Mended" with no word why. `stop_job_state()` itself is unchanged.
- `mkf_best_slug()` (stop_mark_flags.php, the "best for" tag of the perk Reads the Leaves) leaves Repairs out at a job place. No act feeds Repairs there, so with Repairs the lowest bar no act was ever tagged.
- Nine reused regional contests listed their moves the wrong way round in the blurb (`stop_do()` plays each move as beating the one before it). `stop_acts_regional.txt` has the corrected blurbs; mechanics unchanged. For a world that already holds the rows: `STOP_CONTEST_BLURB_FIX` and `stop_contest_blurbs_fix()` in stops.php, one boot line, marker setting `stop_contest_blurbs_v`. Only a row still at the old text is changed (the rule of `upgrade_2758_stop_acts`).
- Tests that keep cover of the old machinery set `stop_jobs_on` to 0 for those blocks and name the reason in a comment: stop_marks (point rules, latching by acts, crate hold), stop_art_states (lines from `mark_after`, the crate block), town_states (the lift from `mark_after`), rebuild_hooks, actfx (a tale or gossip), stop_mark_flags (section 10). Each of them also checks the job-place behaviour with the switch on.

## 8f. As changed by the review (2026-12-11)

- Section 3, offer: an act that an open step of Wren's Journey asks for by name (a step or its alt of kind `act`; today only `r_na_owl_hoot`, the alt of "The Great White Owl" in The Lighting) stays on offer at the job places the old pool had it (its stop types and region: Mossgate, Iciclecrest, Granitegate) while the step is open, with `job_slot` = `journey`. Without it the act was on no stop and the alt could not be done. `stop_job_journey_acts()` in stop_jobs.php. This is a fifth entry at those three stops until the step is done; if that is not wanted, the step's alt has to change instead.
- Section 3, services: a world that already holds its `stop_acts` rows did not get `rope_yard` and `chowder_pot` (only an install reads `stop_acts.txt`), so its 23 workshops and jetties had no service. `stop_job_services_import()` adds the two rows once (boot line, marker `stop_jobs_serv_v`). As section 3 says, they are ordinary rows: with `stop_jobs_on` 0 they are in the old pool at workshops and jetties, so there the off path is not the same as before this work (seen on Birchhollow: the stall takes a place in the day's list).
- Section 4: `_job_bring` and `_job_work` through `local_do()` are refused while a walk is on ("Finish your trip first."), as `game/crate.php` already did. Other stop acts are not changed.
- Section 4, bar: the Repairs bar the job writes carries `job` = 1 in its `stop_prog` data, and `mark_bar_get()` does not apply `mark_decay` to it while `stop_jobs_on` is 1. The old-world step stamps the bar it takes over the same way.
- Section 7: a village at 90 or more whose `gate:repairs` row was never written counts gate 100 as paid when repair crates are on (`job:brought` = 1 at stage 3). That is what the old first read did ("Wren left the last crate").

## 8g. Owner decisions 2026-12-11

Josh decided three things after the review. All three are built.

1. Boost. `stop_job_bar_pct` defaults to 125 (was 150): settings schema, the two code fallbacks (stop_marks.php `mark_points`, stop_living.php `stop_perk_body`). The Almanac text names no number.

2. Perks: "Rewire to new menu: each perk triggers on that stop's signature act or a repair job work day. Text updated to match."
   - Mechanism: `data/stop_perks_jobs.txt` (`key | effect | family | scope`). While `stop_jobs_on` is 1, `mark_catalogue()` lays each row over the `stop_perks.txt` row with the same key (effect, family, scope). With the switch at 0 the file is not read and every perk is as before. `stop_perks.txt` itself is unchanged (it is generated).
   - Perks are read from the file on every request and are not stored in the database, and Admin cannot edit them, so every world gets the change with the code. No boot step and no marker are needed.
   - New scope key `slot` (`MARK_SLOTS`): `signature`, `special`, `job`. `mark_ctx_act()` passes it only at a job place (`mark_act_slot()`); a work session passes `job`. A charge that names a slot fits by the slot alone, not by act-kind words in its text.
   - A work session (`stop_job_work`) takes only the charges that name `slot=job` (`mark_job_charges()`, A3 gifts). All other first-act charges keep to stop acts, as 8c says.
   - New trigger `lost_signature_replay` (`mark_signature_replay()`, stops.php `stop_do`): a miss at the perk's own stop's signature act can be played again that day.
   - A number perk with `slot=signature` and family F16 ("kinder"): on a check it works as before; on a pick a wrong guess comes right, on a contest a lost throw is thrown again, that often (`mark_slot_pct()`, capped like every place stack).
   - The four "1 energy less" perks became "gives 1 energy" (family A3): the signature acts of their stops cost no energy, and the three Repairs perks are held only after the job is finished, so "1 less" could never pay.
   - Rows (13). From the review's "cannot trigger" list: `driftwood_fence_mended`, `rain_gutter_reeds`, `new_rope_on_the_well` (signature: 1 energy), `paddle_beat_song` (signature or work day: 1 energy), `melon_in_the_quench_trough`, `coals_under_the_sand` (signature or work day: the item). From the "weaker" list: `says_it_back_twice`, `the_baboon_has_your_towel` (also a miss at their own signature act is replayed), `a_story_from_the_spider` (the web also marks a job place's own act until tried; `mkf_lore_unheard`), `cedar_shaving_broom` (NOT rewired: an ingredient back needs a craft act and no act of a job place takes ingredients; text only, it now says the craft acts are at the Dunewhisper Market). Not on the review's list, found by the new check, same rule: `samovar_never_cold` (Thistleburrow: signature or work day, 1 energy), `one_very_small_brush` (Painted Egg House) and `roof_cloth_stretched_tight` (Spice Souk): kinder on the signature act (a pick, a contest).
   - Check: tests/stop_jobs.php, "every perk of a village or haven that needs a stop act can trigger with the switch on": all 24 act-bound perks pass with the overlay; without it the same check names the 10 rows above that were rewired by trigger. tests/stop_perks_lint.php also lints the overlay rows.

3. Open haven picture. An open (never ruined) haven that is a job place goes by its repair job like a village (`stop_art_job_haven()`, stop_art.php): Ruined until stage 1 is done (Repairs under 34), Being worked on after that, Fixed when the job is done. Read from the Repairs bar the job writes; no home or "knows it well" floor. Its state card shows the Repairs bar of the job (0 to 100) and the job's next line, and the "scaffolding is up" / "is mended" lines are said (`mark_repairs_watch`). There is no ruin or work drawing of the haven scene (`here-haven.png`), so the Here picture keeps its drawing under the state filter (`sart-ruin` / `sart-work` + `sart-filter`), as a ruined haven's already does; the small pictures by stop type (`stops/<type>-ruin.png`, `-work.png`) are drawn and are used. Wren's whole-map page counts such a haven as not mended until its job is done. Ruined havens (landmark rebuild) and `stop_jobs_on` 0 are as before.

## 9. Rules for everyone working on this

- Do not commit, push, or switch branches. Do not edit files outside your part without saying so.
- Never run a test suite against the repo's `game/` folder. Use `tests/ci_suites.sh <suites>` with your own `PORT_BASE`, which works on a temp copy.
- Do not skip, delete or weaken a test to make it pass. Where a test checks old behaviour that this work changes on purpose, either update what it expects, or keep its old-path cover by setting `stop_jobs_on` to 0 in that test, and say which you did.
- Player-facing words: plain, warm, short; no em dashes; curly apostrophes as the existing data uses.

### Perks whose text no longer holds at job places (review, 2026-12-11; decided and built, see 8g)

Cannot trigger any more (switch on):
- `driftwood_fence_mended` (Turtle Nesting Beach): first tend or mend act
- `paddle_beat_song` (Fenmead): first power act
- `rain_gutter_reeds` (Heronwick): first tend act
- `melon_in_the_quench_trough` (Emberhollow): first craft act
- `new_rope_on_the_well` (Poppywell): first craft act
- `coals_under_the_sand` (Ambercove): first lore act

Weaker:
- `cedar_shaving_broom` (Cragmead): craft acts are left only at the Dunewhisper market town
- `a_story_from_the_spider` (Cloverbottom): lore acts are left only at the 14 market towns
- `says_it_back_twice` (Echonook): no contest at Echonook; 3 stops in the region have one (was 10)
- `the_baboon_has_your_towel` (Pinecombe): 4 stops in the region have a contest (was 8)

Also open: 8 contests on no stop menu still state their rules in the wrong order in the blurb (`r_sa_mirror_poses`, `r_nwe_puddle_jump`, `r_se_grape_stomp`, `r_csa_seven_stones`, `r_sea_rattan_ball`, `r_wca_clap_jump`, `r_wca_paddle_race`, `r_cb_marble_ring`); they play at market towns and with the switch off.
