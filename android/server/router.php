<?php
// Router of the app's own little web server (php -S on 127.0.0.1). Same blocks as tests/router.php, plus: only this app gets in.
$gvPath = str_replace('\\', '/', rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)));

// Other apps on the phone can reach 127.0.0.1 too, so every request must carry the secret that the app made at this start.
$gvToken = (string)getenv('GV_TOKEN');
if ($gvToken === '' || !is_string($_COOKIE['gvapp'] ?? null) || !hash_equals($gvToken, $_COOKIE['gvapp'])) {
    http_response_code(403);
    exit('Forbidden');
}
// The game's files come with the app, so the website's own updater is closed too.
if (preg_match('~(^|/)(includes|data)(/|$)|(^|/)(config|install)\.php$|^/admin/update\.php$|(^|/)\.~i', $gvPath)) {
    http_response_code(403);
    exit('Forbidden');
}
if (preg_match('~(^|/)uploads/~i', $gvPath) && !preg_match('~(^|/)uploads/([a-f0-9]{24}\.(png|jpg|gif|webp)|(items|creatures|npcs|buildings|skins|yard)/[a-z0-9_{}-]+\.png|puzzles/[a-f0-9]{24}(\.gif|-still\.png)|jigsaw/[a-f0-9]{24}(-thumb)?\.jpg)$~', $gvPath)) {
    http_response_code(403);
    exit('Forbidden');
}
// One player, no passwords: opening the app (and any page that would ask to log in) signs the player in.
if ($gvPath === '/app-enter') {
    chdir($_SERVER['DOCUMENT_ROOT']);
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
    require $_SERVER['DOCUMENT_ROOT'] . '/includes/bootstrap.php';
    $gvU = q_one("SELECT * FROM users WHERE id = (SELECT CAST(value AS INTEGER) FROM settings WHERE name = 'app_player_id')") ?? q_one("SELECT * FROM users WHERE username = 'player'");
    if (!$gvU) { http_response_code(500); exit('No player in this save.'); }
    log_in_user($gvU);
    redirect((int)$gvU['onboarded'] === 1 ? 'index.php' : 'welcome.php');
}
if (in_array($gvPath, ['/login.php', '/logout.php', '/register.php', '/guest.php', '/forgot.php'], true)) {
    header('Location: /app-enter');
    exit;
}
// A page that is not there (an old link): the front door, not a bare "Not Found". Files a page asks for by itself still say 404.
if (!is_file($_SERVER['DOCUMENT_ROOT'] . $gvPath) && !is_file(rtrim($_SERVER['DOCUMENT_ROOT'] . $gvPath, '/') . '/index.php') && preg_match('~(\.php|/[^./]*)$~', $gvPath)) {
    header('Location: /');
    exit;
}
return false;
