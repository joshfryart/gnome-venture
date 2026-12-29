# Gnome Venture as an offline Android app (test app)

The whole game runs on the phone: PHP and SQLite are inside the APK, and nothing is fetched from the internet. The website and its MySQL setup are not
changed by anything in this folder; no file under `game/` is edited for the app.

- `php/build-php.sh`: builds PHP 8.5 for Android from the official sources (pinned versions and SHA-256).
- `tools/pack_game.py`: packs the tracked files of `game/` with smaller art (WebP under the same `.png` names). Never `config.php`, `data/` or `uploads/`.
- `server/`: what the app adds around the game: `router.php` (blocks private files, lets only this app in, signs the one player in),
  `first_run.php` (runs `install.php` with SQLite and adds the player), `prepend.php` (reads WebP art, times pages), `php.ini`.
- `app/`: the Android app. `GameServer` unpacks the game, makes the save, starts `php -S 127.0.0.1`; `MainActivity` shows it.
- `test/`: `server_smoke.sh` (any PHP on a computer), `drive.mjs` (plays the first steps and opens many pages), `emulator.sh`.

On the phone: `files/app/` is the game and is replaced by an app update; `files/save/` is the player's save (`data/game.sqlite`, `uploads/`,
`config.php` made on the phone) and is kept. Uninstalling the app deletes the save.

`.github/workflows/android.yml` builds and tests on pushes to `claude/android-*` branches. It publishes nothing; the APK is a build artifact, signed
with a throw-away debug key, so each new test APK needs the old test app uninstalled first.
