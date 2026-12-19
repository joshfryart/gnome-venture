@echo off
rem Gnome Venture live bot, for Windows: double-click this file. First run downloads Playwright and its Chromium (about 150 MB, once).
rem The report opens at the end (livebot-out\report.md, next to this file). Extra options pass through, e.g.:  run-livebot.bat --actions 100 --show
cd /d "%~dp0"
where node >nul 2>nul
if errorlevel 1 (
  echo Node.js is not installed. Get the LTS version from https://nodejs.org , install it, then double-click this file again.
  pause
  exit /b 1
)
if not exist "node_modules\playwright" (
  echo First run: installing Playwright and Chromium...
  call npm install --no-audit --no-fund
  if errorlevel 1 ( echo npm install failed. & pause & exit /b 1 )
  call npx playwright install chromium
  if errorlevel 1 ( echo Chromium download failed. & pause & exit /b 1 )
)
node livebot.js --base https://www.gnomeventure.ca --out "%~dp0livebot-out" %*
echo.
echo Report: %~dp0livebot-out\report.md
start "" notepad "%~dp0livebot-out\report.md"
pause
