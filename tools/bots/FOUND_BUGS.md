# Game findings from the bot harness

Found while building the harness and in the pilot (run `pilot`, 30 bots x 30 game days, commit in `out/pilot/meta.json`). Nothing here is fixed. Each item says how sure it is.

To replay a bot exactly: runs are repeatable from the seeds, so run the same world again with the request log on and read `actions-<bot>.log`:

```
php tools/bots/run.php --run replay --fresh --worlds 3 --bots-per-world 10 --days 30 --jobs 1 --only w00 --action-log
```

(the same `--worlds`, `--bots-per-world` and code as the pilot give the same bots, seeds and play; `--days` can be lower to stop early).

## Bugs

### 1. fair.php line 86: PHP warning "Undefined array key 3" (and 4)

- What: the "This month's leaders" list prints a medal from a 3-item array (`$mk = ['🥇', '🥈', '🥉']`) for every row of `$top`, but `$top` can hold more than 3 rows. Rows 4 and 5 raise a warning and print no medal.
- Where: `game/fair.php` line 86 (`$mk[$i]`).
- Seen: 235 times in the pilot, all in world w00 (the world with the gardeners, where the fair got more than 3 entries), from game day 2 on. First rows of `out/pilot/w00/errors.csv`: bot 4 (gardener, lax, seed 1004) day 2 at 15:20; bot 2 (generalist, uncaring, seed 1002) day 3 at 07:20.
- Reproduce: have 4 or more gnomes (or townsfolk entries) in the month's fair, open `fair.php` with warnings shown.
- Sure: yes (read in the code, and the only PHP warning of the whole pilot).

### 2. The stop's act forms on here.php have no `action`, and here.php does not handle POST

- What: the forms for stop acts built by `local_form()` (`game/includes/local.php` line 56) have no `action` attribute. On `here.php` they are sent to `town.php` by script (`data-post` on the block, `assets/hubscene.js`). `here.php` itself has no POST handler. Without the script (or if it fails) the form posts to `here.php`, which shows the page again: no message, nothing done. Only the repair job form carries `action="/town.php"`.
- Seen: the bot's first try posted these forms to `here.php`; the game answered 200 with no message and no effect.
- Reproduce: on `here.php` at a village, submit an act form with JavaScript off.
- Sure: yes for the behaviour. Low weight if the page is script-only by design.

## Speed

### 3. Every logged-in page decodes about 7 MB of trail map JSON

- What: `trail_authored_all()` (`game/includes/trail_art.php` line 199) loads `includes/data/trail_maps.json` and `includes/data/trail_maps/*.json` (about 7 MB) with `json_decode` and validates every route, once per request. The nav dock calls it on every page (`dock_now()` -> `sights_v2_area_count()` -> `sights_v2_area_slugs()`, `game/includes/trail_sights_v2.php` line 347), and `here.php`, `town.php`, `jobs.php`, `gnome.php?tab=today` reach it by other paths too.
- Measured on this machine (PHP 8.3 CLI, opcache on, fresh process per request): `garden.php`, `inventory.php`, `adventure.php` 125 to 135 ms per page as the game is; 22 to 27 ms with the dock off or with the decoded maps kept in a PHP array file. About 105 ms of every page is this one load.
- The harness keeps the decoded maps in a PHP file in its world copies for this reason (`lib/prep.php`).
- Sure: yes (timed before and after).

### 4. town.php and here.php stay slow after that

- `here.php` about 97 ms and `town.php` about 79 ms per page in the pilot (after the fix of item 3 in the copy), against 30 to 40 ms for other pages. One sampled profile of `town.php?hub=1` showed most of the time in `npc_now()` -> `npc_cw_overlay()` -> `npc_cw_covering()` -> `npc_cw_shop_cover()` (`game/includes/npc_clockwork.php` line 392), which runs queries per shop and per villager.
- Sure: the timings yes; the cause is from one sampling run, not studied further.

## Rules that look odd (for a person to judge; not counted as bugs)

### 5. Sleeping after 06:00 sets the gnome's clock back

- What: `game_sleep()` (`game/includes/game_clock.php` line 131) always sets `game_day + 1` and minute 06:00. A gnome that stays up past 06:00 without sleeping (minute 1800 or more on the same game day) and then sleeps lands on the 06:00 it has already passed: the sleep costs no game time (or less than none) and fills its energy.
- Seen: `out/pilot/w01/days.csv`, bot 14 (fighter, uncaring, seed 1014), day 9: 2 sleeps, `bed_minutes` -30. In the pilot 4 bot-days have negative `bed_minutes` and 44 more have a night's sleep of under 2 hours (uncaring bots going to bed between 04:00 and 05:40), each waking with full energy.
- Price paid: the tired surcharge on actions after 22:00 (10% per hour, by 05:00 it is +80%).
- Sure: the clock arithmetic yes. Whether it matters is a design call.

### 6. Naps have no limit

- What: `game_nap()` (`game/includes/game_clock.php` line 149) gives 40% of full energy for 2 game hours, any number of times a day, with no surcharge. A bot with nothing it can afford naps and goes on.
- Seen: about 5 naps per bot per game day in the pilot against 1 sleep (`sleep:home_nap`, `sleep:bench_nap` in `coverage.csv`; columns `naps` and `energy_gained` in `days.csv`). A day holds far more energy than one bar.
- Sure: yes as a fact of the rules; whether it is wanted is a design call. It shapes every energy number in the bot data.

### 7. A one-off payout of about 1,150 Petals and 12 or 13 items on day 0 or 1 (note for reading the data)

- What: each of the 6 bots whose request logs I read got +1,150 to +1,152 Petals and 12 to 13 items inside one early action. For 5 it was the request that ended its first won fight (`pf_finish`); for another it was a garden action on day 1. All other fight wins paid 0 to 4 Petals and 0 to 2 items.
- Likely a first-week or first-steps reward that is paid inside whatever request completes it. I did not find the code that pays it (it is not Wren's tour reward: no +100 XP came with it).
- Effect on the data: `petals_in_by` in `days.csv` books it under `fight` (or `garden`) for that day. Do not read it as fight income.
- To see it: replay a world as above and search a log for `dP+115`.

### 8. Petals that arrive on a page view (note for reading the data)

- In the pilot 246 of 791 bot-days show Petals arriving with no action of the bot's own, in round sums (300, 500, 550, 650, 1,000), 90,279 Petals in all. Example: `out/pilot/w00/days.csv`, bot 7 (cook, lax, seed 1007), day 9: balance +201 while its own actions spent 799, so 1,000 came in on a page view.
- Likely rewards paid when a page is opened (first week, journey, contests). Not traced to the code.
- In the pilot's `days.csv` the column `petals` is the true balance, but `petals_in` / `petals_out` only count what the bot's own POSTs changed. After the pilot the harness was changed to count these under the source `view`.
