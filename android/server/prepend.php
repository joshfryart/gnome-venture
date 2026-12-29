<?php
// Runs before every page of the game inside the app (auto_prepend_file). Website code is not changed.
if (!function_exists('imagecreatefrompng')) {
    // The app's art is stored as WebP under its .png names (much smaller, same pixels). php.ini switches the built-in reader off, this one reads both.
    function imagecreatefrompng(string $filename): GdImage|false
    {
        $b = is_file($filename) ? file_get_contents($filename) : false;
        return $b === false ? false : imagecreatefromstring($b);
    }
}
if (PHP_SAPI === 'cli-server' && !defined('GV_APP_TIMER')) {
    define('GV_APP_TIMER', 1);
    register_shutdown_function(static function (): void {   // for the app's speed report
        $ms = (int)round((microtime(true) - (float)$_SERVER['REQUEST_TIME_FLOAT']) * 1000);
        $p = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        @file_put_contents((string)getenv('GV_TIMES'), time() . ' ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . $p . ' ' . $ms . "\n", FILE_APPEND);
    });
}
