# Gnome Venture as an offline Android app

The whole game runs on the phone: PHP and SQLite are inside the APK, and playing needs no internet. Only two
things go online: the update check (GitHub) and, when a garden is brought over, pictures that were uploaded on the website. The website and its MySQL setup are not
changed by anything in this folder; no file under `game/` is edited for the app.

- `php/build-php.sh`: builds PHP 8.5 for Android from the official sources (pinned versions and SHA-256).
- `tools/pack_game.py`: packs the tracked files of `game/` with smaller art (WebP under the same `.png` names). Never `config.php`, `data/` or `uploads/`.
  It leaves out the trail pictures of roads that a fresh save no longer has (`tools/fresh_save.sh` makes that save, `tools/keep_art.py` decides, `tools/keep_regions.txt`
  lists the regions) and stops when a kept road would miss a picture or when a new file under `game/` is not in git yet.
- `server/`: what the app adds around the game: `router.php` (blocks private files, lets only this app in, signs the one player in),
  `first_run.php` (runs `install.php` with SQLite and adds the player), `prepend.php` (reads WebP art, times pages), `php.ini`,
  `import_live.php` (moves one account out of the website's own SQL backup), `save_tool.php` (checks and copies a save).
- `app/`: the Android app. `GameServer` unpacks the game, makes the save, starts `php -S 127.0.0.1`; `MainActivity` shows it and has the app's own menu;
  `Saves` makes, copies, restores and swaps saves; `Updates` finds and installs newer releases.
- `test/`: `server_smoke.sh` (any PHP on a computer), `drive.mjs` (welcome, then `glow.mjs` plays the tour by tapping what glows, through the first fight, then many pages; what it presses
  and opens is in `steps.json`), `phone.sh` (the emulated phone; a step that never comes ends the run with one clear line; 21 minutes at most), `sheet.py` (pictures into the job log), `emulator.sh`
  (first start, sideways play, turning, backup, restore, cut-off, update, beside the real app), `moves.sh` (account move, cut off on purpose), `port_check.sh` (account move from a MySQL site, compared row by row).

On the phone: `files/app/` is the game and is replaced by an app update; `files/save/` is the player's save (`data/game.sqlite`, `uploads/`,
`config.php` made on the phone) and is kept. Uninstalling the app deletes the save.

## Bringing the website's garden over

On the website an admin presses Admin > Tools > Download SQL backup. In the app: App and backup > Bring my garden, pick that file, pick the gnome. Everything
happens on the phone; the website is only read by its own backup button. The world comes along whole, the account with every row it owns, other players not
(history shows "a gnome who moved away"). Not carried: friends and blocks, other players' gardens, open trades and jobs (closed, and refunded), the admin log,
sign-in and mail settings. The backup file holds other players' details: never put one in this repository, an issue or a build.
New tables or columns with a user id: add them to the lists at the top of `import_live.php` and to `test/port_seed.php`.

## Builds and releases

`.github/workflows/android.yml` builds and tests on pushes to `claude/android-*` branches that change something under `android/`. After a change to `game/` alone, raise the
number in `android/BUILD`. It publishes nothing. The test APK is under the run's Artifacts as `GnomeMend-3.1.0-rework.<run>.apk`, not zipped.

The test app is called "Gnome Mend" (`ca.gnomeventure.game.rework`, violet icon with a lamp, made by `tools/test_icon.py`). It sits beside the real app and the older "Gnome Test",
keeps its own save, never looks for updates and does not offer the website's garden. Its key is kept in the workflow's cache, so a newer test APK installs over an older one; when
the cache has expired (7 days without a build) the run says so, and the old one must be uninstalled first (save a backup before that).
The account move from the website is tested in releases, or by hand with `website_move` ticked.

`.github/workflows/android-release.yml` is started by hand (Actions > Android release > Run workflow). It runs all those tests, signs the real app, publishes a release
`app-<game version>.<build>`, then downloads it like anybody and updates an older app to it on an emulated phone. Installed apps offer a new release within a day.
The key is made from the repository secret `GV_SIGN_PHRASE` (`tools/signing_key.py`): 40 or more random characters, chosen and kept by the owner, never changed. The same
phrase always gives the same key, so keep a copy in a password manager. If it is lost, a new one means: save a backup, uninstall, install, open the backup.

Android may close the app at any time, for one when Google Play services updates itself while a page has borrowed a font from it. A change of save
that is cut off this way is undone at the next start and the person is told (`Saves.undoCutOff`, marks `save-old` and `save-unfinished`).
