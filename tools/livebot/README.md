# Live bot (tools/livebot)

A bot that plays the **live site** (https://www.gnomeventure.ca) in a phone-sized Chromium, like one player, and writes a bug report.
Not the same as `tools/bots` (many rule bots on a local copy for many game days). This one checks what players get on the real server today.

## How it plays

- As a **guest garden** (`guest.php`, "Start my guest garden"): no account, no email, no password. The game deletes a guest garden after
  `guest_ttl_hours` (24) idle hours, and a guest cannot trade, post or enter contests, so the bot never touches other players.
  Each run makes one guest garden (it adds 1 to the admin counter `guest_made_total`). It needs Admin setting `guest_open` = On.
- Phases: start the guest garden (and any welcome steps) -> explore: open every page it can reach from the links, press up to 2 new kinds
  of button per page (roads left out) -> garden: plant, water, harvest (random button on `garden.php`) -> road: set off from the stop's
  list of ways on, walk the trail map (arrive > walk to the way on > next stretch > farthest tile, the order `tools/bots` uses), answer
  road events with the first choice, play puzzle fights to the end (random hand piece on a lit spot). Gives up a road after 6 tries
  that change nothing.
- Never: admin, account, register (turning the guest into an account), log-in pages, logout, delete, reset, rename, sell all, travel, sleep,
  anything with a password, email or upload field. A confirm box ("are you sure?") is always answered No.
- Gentle: one browser, one page at a time, about 2 s between actions (`--pace`), about 220 actions per run (`--actions`). Stops early after
  5 server errors. User agent ends with `GnomeVentureLiveBot/1` so its requests can be told apart in the server logs.

## What it reports

PHP errors and warnings on a page, the "Something went wrong" page, HTTP 4xx/5xx, files that fail to load (pictures, scripts, CSS),
broken images, JavaScript errors, console errors, near-empty pages, pages that do not load. Also, apart from the bugs: buttons a real tap
could not reach (something covers them, or they are off screen), with what was in the way; the bot then sends that form directly.
The guest "needs an account" card (403) is listed as normal, not as a bug. A game refusal (a red message such as
"Not enough energy") is normal play: it goes in the log, not in the bug list.

Output folder: `report.md` (the list), `issues.json`, `log.txt` (every action), `shots/` (a screenshot at the first time each problem was seen).

## Run it

- GitHub: Actions tab -> "Live bot" -> Run workflow (you can set actions and pace). The report shows on the run's Summary page; the files are
  in the `livebot-report` artifact. Since 2026-12-19 the host's bot shield turns GitHub's runners away, so use your own computer for now.
- Windows PC: install Node.js LTS from nodejs.org once, then double-click `tools/livebot/run-livebot.bat`. The first run downloads
  Playwright and Chromium (about 150 MB, once). It plays for about 10 to 20 minutes, then opens `livebot-out\report.md` in Notepad.
  Options pass through: `run-livebot.bat --actions 100` (shorter run), `run-livebot.bat --show` (a visible browser window, to watch it play).
- Any computer with Node 20+: in `tools/livebot`, `npm install && npx playwright install chromium`, then
  `node livebot.js --base https://www.gnomeventure.ca --out livebot-out --actions 220 --pace 2000 [--seed N] [--show]`.

## The web host's bot shield

The host can answer an automated browser with a challenge page instead of the game (seen 2026-12-19 on the second run from GitHub:
`wsidchk ... failedChecks=webdriverCheck`). The bot does not try to get past it: it stops, says so at the top of the report, and exits with
code 3. To let it play, ask the host to let it through (its user agent ends with `GnomeVentureLiveBot/1`), or run it from your own computer.
