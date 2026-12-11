# Bot harness (tools/bots)

Rule bots that play the whole game for many game days. Plan: `claude/proposal-bot-run.md`. What each role really touches: `COVERAGE.md`. Game bugs the bots found: `FOUND_BUGS.md`.

## How it works

- A run never touches the repo's `game/`. At the start it copies `game/` to a scratch folder (the template), installs a fresh SQLite database there, and copies the template once per world. `meta.json` records the git commit and any uncommitted game files.
- A bot is a logged-in session. It registers and goes through `welcome.php` like a player, then plays by sending the same GET and POST requests a browser sends (same pages, same form fields, CSRF token, session). Every request runs the real page file in a forked child process, so every game rule in the pages applies. The harness never writes to the database.
- Game time moves only when the game moves it (actions that cost minutes, naps, sleep).
- This is a change from the proposal, which said "call the game functions in-process, no pages". Much of the game's logic sits in the page files, so the bots go through the pages instead. Cost: it is slower (see Speed).

### What is changed in the copy (and only in the copy)

`lib/prep.php` rewrites calls in the copied PHP source so a run is repeatable:

- `random_int`, `random_bytes` -> seeded stand-ins (seed = bot seed + request number). SQLite `RANDOM()` -> a seeded function.
- `time`, `microtime`, `date`, `gmdate`, `idate`, `strtotime` -> a fake clock.
- `header`, `http_response_code` -> recorded, so the harness sees redirects.
- SQLite: WAL journal with `synchronous = OFF` (speed).
- `trail_authored_load()` (7 MB of trail map JSON decoded on every page) reads a PHP array file built once per world (speed; same data).

Nothing else in the game is changed. Counts of each rewrite are in `meta.json`.

### The fake real clock

- Starts 2026-12-12 00:00 UTC. One real day passes per game day of a bot.
- Inside a day a bot's session starts at 12:00 UTC and one real second passes per game minute. So real-time energy trickle behaves like a 16 to 24 minute session per day, and real-time timers shorter than a day (cooking pots, drying, cooldowns, community shifts, shop restock) are done by the next game day.
- Bots in one world are on the same real day when they are on the same game day. A bot that is ahead on its own clock (uncaring profile) is also ahead on the fake real clock.

## Commands

Run from the repo root. PHP 8.3 CLI with pcntl, posix, pdo_sqlite and opcache.

```
# pilot: 30 bots (one per role x sleep profile), 30 game days, 3 worlds of 10, 3 processes
php tools/bots/run.php --run pilot --pilot --fresh

# full run: 300 bots, 15 worlds of 20, 1000 game days, 4 processes
nohup php tools/bots/run.php --run full1000 --worlds 15 --bots-per-world 20 --days 1000 --jobs 4 > tools/bots/out/full1000.run.log 2>&1 &

# progress per world (any time, from another shell)
php tools/bots/run.php status --run full1000

# resume after a kill or reboot: the same command again (without --fresh). Each world goes back to its last checkpoint.
php tools/bots/run.php --run full1000 --worlds 15 --bots-per-world 20 --days 1000 --jobs 4

# proof of repeatability and of resume (3 small runs, compares every logged request)
php tools/bots/determinism.php --bots 6 --days 10

# sum the action counts of a run (for COVERAGE.md)
php tools/bots/coverage_counts.php pilot
```

Options of `run.php`: `--checkpoint N` (days between checkpoints, default 100; pilot 10), `--action-log` (every request of every bot to `actions-<bot>.log`; about 50 KB per bot-day, do not use on the full run), `--stop-after N` (stop at day N, for testing resume), `--scratch DIR` (where the world copies live; default the session scratch folder; env `GVB_SCRATCH` also works), `--seed-base N`, `--fresh` (delete the run first).

The worlds (game copies, databases, checkpoints) live in the scratch folder, about 60 MB per world plus the checkpoint. If the scratch folder is lost the run cannot resume. The results are in `tools/bots/out/<run>/`.

## Bots

- 10 roles x 3 sleep profiles = 30 cells. Bot `i` gets cell `i mod 30` and seed `seed_base * (i div 30 + 1) + cell`. Worlds are consecutive slices of the bot list, so every world holds a mix. The list is in `meta.json`.
- Roles (`lib/roles.php`, `GVB_ROLES`): weights over activities. An activity is a small piece of play (`lib/acts.php`): work the garden, do an act or the repair job at the stop, walk a road, sell at a shop, and so on. Several activities are "open the page and use one of the things it offers" (the form buttons a player would see, minus a deny list of destructive or account buttons).
- Sleep profiles (`gvb_sleep_call`): strict goes to bed from 21:30 and starts nothing that would end after 22:30; lax goes to bed at a random time between 00:00 and 02:00; uncaring compares each turn the energy per hour of carrying on, napping and sleeping, and may stay up all night.
- A bot's day number is counted on its game clock: day `d` is 06:00 to 06:00, `floor((game_day * 1440 + game_minute - 360) / 1440)`. Sleeps and naps are reported separately.
- Fights are played with the fight bot policies of `tests/pf_bots.php` and `tests/pfboard_tune_v1.php` (copied at the start of a run), one policy per role (`GVB_FIGHT_BOT`). The moves are sent to `adventure.php` like the fight screen's script sends them.

## Output (tools/bots/out/<run>/)

- `meta.json`: commit, version, numbers, the bot list, the rewrites, wall time of each session.
- Per world `wNN/`:
  - `days.csv`: one row per bot per game day (level, XP, Petals, energy used / gained / lost to sleeping with energy left, sleeps, naps, bed minutes, bedtime, tired actions and surcharge estimate, Petals in and out by activity, minutes by activity, items, fights, repair job turns, stops mended, stamps, Almanac pages).
  - `firsts.csv`: the game day of each first (first sleep, first sleep away from home, first road, first fight won, first stop job, stop mended, region left, each region, levels 5/10/20/30/40/50, calling).
  - `refusals.csv`: every refusal, counted per bot, action, reason and 10-day block.
  - `errors.csv`: every PHP warning, notice, exception, crashed request and new line in the game's own error log, with bot, seed, day, action and POST fields. At most 50 rows per distinct error; `errors_summary.csv` has the full counts.
  - `stuck.csv`: days with no useful action, bots that could not rest, bots that stopped (`BOT STOPPED`).
  - `coverage.csv`: count of every action key (ok / refused). `timing.csv`: wall time per request kind.
  - `progress.json`, `world.log`.

## Speed and size (pilot, 2026-12-11)

- Pilot: 900 bot-days in 56 minutes with 3 processes. 9.0 seconds of one process per bot-day; 357 requests per bot-day; 25 ms per request. Requests per bot-day stayed level over the 30 days (321, 354, 333 per bot-day in days 0-9, 10-19, 20-29).
- Full run by that rate: 300 bots x 1000 days / 4 processes = about 188 hours (7.8 days). 180 bots: about 113 hours. 48 hours holds about 76,000 bot-days (76 bots x 1000 days, or 300 bots x 255 days).
- Where the time goes: loading the road page `adventure.php` between road actions 28%, fight moves 26%, `here.php` 11%, `town.php` 5%.
- Output of a full run, by the pilot's bytes per bot-day: about 185 MB as plain CSV, about 35 MB with `days.csv` and `refusals.csv` gzipped. A finished world gzips these two files itself when they pass 4 MB.
- Scratch space: 230 MB per world at day 30 (10 bots). The database grew from 5 MB to 12-14 MB in 30 days with 10 bots. If it keeps growing in a line, a 20-bot world is near 600 MB at day 1000, twice that with its checkpoint: allow 20 GB for 15 worlds. Not measured beyond day 30.

## Helper scripts (for working on the harness)

- `page.php WORLD/game BOT PAGE [k=v ...] [--html]`: one request as a bot; prints the forms the bot would see.
- `mkworld.php DIR N`: a world copy with N joined bots, no run.
- `trace.php DIR BOT [role] step...`: single steps (`get:PAGE`, `forms:PAGE`, `do:ACTIVITY`, `turn:N`, `rest`, `nap`, `road:N`, `goto:KIND`) with the request log on screen.

## Known limits

- Bots only see forms that are in the page HTML. Anything that only works through JavaScript (mini-game rounds, the jigsaw, puzzles, catfish play, drag and drop) is not played. See `COVERAGE.md`.
- No page layout, CSS or script is checked.
- One process per world; a world's bots take turns day by day (bot 0 plays its whole day, then bot 1, ...). They share the world's database (markets, stop repair progress, contests) but never act at the same instant.
