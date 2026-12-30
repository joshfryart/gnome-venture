<?php
declare(strict_types=1);
/** What keeper.php (Admin in the app) does and shows. Everything here acts on the one gnome of the save. */

const KEEPER_TABS = ['jump' => 'Jump', 'give' => 'Give', 'level' => 'Level', 'mend' => 'Mend', 'time' => 'Time', 'more' => 'More'];

/** The older admin pages that make sense with one player and no website. */
const KEEPER_PAGES = [['admin/settings.php', 'Game settings', 'Puzzle fights, crops, clock, prices'], ['admin/puzzlebox.php', 'Reset the Puzzle box', 'Back to the starter pieces'],
        ['admin/crud.php?r=items', 'Items', 'Names, prices, what they do'], ['admin/crud.php?r=plants', 'Plants', 'Growing times and harvests'], ['admin/crud.php?r=npcs', 'Folk', 'Names and what they say'],
        ['admin/crud.php?r=recipes', 'Recipes', 'What goes in, what comes out'], ['admin/crud.php?r=shop_stock', 'Shop shelves', 'What is sold and for how much']];

/** A region as the player reads it: "The Maplewold". */
function keeper_region(string $code): string
{
    return ucfirst(mend_region_name($code));
}

/** Set the gnome's level exactly. Up: with the stat points, gifts and card of a real level-up. Down: level and XP only, spent points stay. */
function keeper_level(int $uid, int $level): void
{
    $level = max(1, min(gnome_max_level(), $level));
    $u = q_one('SELECT level, xp FROM users WHERE id = ?', [$uid]);
    $xp = xp_for_level($level);
    if ($level > (int)$u['level']) add_xp($uid, max(1, $xp - (int)$u['xp']), 'admin');
    q('UPDATE users SET level = ?, xp = ? WHERE id = ?', [$level, $xp, $uid]);
}

/** Stand in a place. */
function keeper_go(int $uid, array $loc): void
{
    q('UPDATE users SET location = ?, location_id = ?, arrived_at = ? WHERE id = ?', [(string)$loc['region'], (int)$loc['id'], now(), $uid]);
    if (!empty($loc['region_id'])) record_region_visit($uid, (int)$loc['region_id']);
}

/** @return array{0:bool,1:string} */
function keeper_do(array $u, string $do, array $in): array
{
    $uid = (int)$u['id'];
    $n = is_scalar($in['n'] ?? null) ? (int)$in['n'] : 0;
    $code = is_string($in['code'] ?? null) && in_array($in['code'], R5, true) ? $in['code'] : '';
    $fresh = fn(): array => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (in_array($do, ['jump', 'go', 'sleep'], true)) {
        if ((int)($u['tour_step'] ?? 0) > 0) {   // the first hour would call the gnome back
            require_once __DIR__ . '/tour.php';
            tour_skip($uid);
            $u = $fresh();
        }
        if (($why = travel_blocked($u)) !== '') return [false, $why];
    }
    switch ($do) {
        case 'item':
            $item = q_one('SELECT id, name FROM items WHERE id = ?', [(int)(is_scalar($in['id'] ?? null) ? $in['id'] : 0)]);
            $n = max(1, min(999, $n));
            if (!$item || !give_item($uid, (int)$item['id'], $n)) return [false, 'That did not work.'];
            return [true, $n . ' × ' . $item['name'] . ' in your satchel.'];
        case 'coins':
            $n = max(1, min(1000000, $n));
            q('UPDATE users SET coins = coins + ? WHERE id = ?', [$n, $uid]);
            return [true, number_format($n) . ' ' . setting('currency_name') . ' more.'];
        case 'full':
            require_once __DIR__ . '/health.php';
            q('UPDATE users SET energy = ? WHERE id = ?', [max_energy($u), $uid]);
            hp_full($uid);
            return [true, 'Energy and health are full.'];
        case 'points':
            q('UPDATE users SET stat_points = stat_points + ? WHERE id = ?', [max(1, min(100, $n)), $uid]);
            return [true, max(1, min(100, $n)) . ' stat points more. Spend them on the Hovel page.'];
        case 'level':
            keeper_level($uid, $n);
            return [true, 'You are level ' . (int)$fresh()['level'] . '.'];
        case 'jump':   // the start of a region: everything before it is mended, at its first level
            if ($code === '') return [false, 'Pick a region.'];
            foreach (R5 as $c) {
                if ($c === $code) break;
                mend_debug_set($uid, $c, 26, true);
            }
            q('UPDATE users SET level = ?, xp = ?, stat_points = ? WHERE id = ?', [(int)$u['level'], (int)$u['xp'], (int)$u['stat_points'], $uid]);   // what the mending paid is not the point here
            if (R5_FLOOR[$code] > (int)$fresh()['level']) keeper_level($uid, R5_FLOOR[$code]);
            else q('UPDATE users SET level = ?, xp = ? WHERE id = ?', [R5_FLOOR[$code], xp_for_level(R5_FLOOR[$code]), $uid]);
            if (!($t = mend_town($code))) return [false, 'No town there.'];
            keeper_go($uid, $t);
            require_once __DIR__ . '/health.php';
            q('UPDATE users SET energy = ? WHERE id = ?', [max_energy($fresh()), $uid]);
            hp_full($uid);
            return [true, 'You stand in ' . $t['name'] . ', ' . mend_region_name($code) . ', at level ' . R5_FLOOR[$code] . '.'];
        case 'go':
            $loc = q_one('SELECT * FROM locations WHERE id = ?', [$n]);
            if (!$loc || !isset(keeper_places()[(int)$loc['id']])) return [false, 'There’s no such place.'];
            keeper_go($uid, $loc);
            return [true, 'You stand in ' . $loc['name'] . '.'];
        case 'mend':
            if ($code === '') return [false, 'Pick a region.'];
            $xp = $fresh();
            mend_debug_set($uid, $code, max(0, min(26, $n)), !empty($in['lamp']));
            q('UPDATE users SET level = ?, xp = ?, stat_points = ? WHERE id = ?', [(int)$xp['level'], (int)$xp['xp'], (int)$xp['stat_points'], $uid]);
            unset($_SESSION['lvlup']);
            return [true, keeper_region($code) . ' is ' . mend_region_pct($uid, $code) . '% mended' . (mend_lamp_lit($uid, $code) ? ', and its lamp is lit.' : '.')];
        case 'sleep':
            require_once __DIR__ . '/game_clock.php';
            $slept = 0;
            for ($i = max(1, min(30, $n)); $i > 0 && game_sleep($uid); $i--) $slept++;
            return $slept ? [true, $slept === 1 ? 'It is the next morning.' : $slept . ' days have gone by.'] : [false, 'You could not sleep now.'];
    }
    return [false, 'That button does nothing.'];
}

/** The places to stand in: Mossbottom, then each region's town, villages, haven, Great Repair and lair. @return array<int,array{0:string,1:string,2:string}> id => [region code, name, kind] */
function keeper_places(): array
{
    static $out = null;
    if ($out !== null) return $out;
    $out = [];
    if ($h = q_one("SELECT id, name FROM locations WHERE kind = 'hub' LIMIT 1")) $out[(int)$h['id']] = ['', (string)$h['name'], 'Hub'];
    foreach (R5 as $code) {
        if ($t = mend_town($code)) $out[(int)$t['id']] = [$code, (string)$t['name'], 'Town'];
        foreach (mend_places_of($code) as $id => $l) $out[$id] = [$code, (string)$l['name'], (mend_place($l)['kind'] ?? '') === 'haven' ? 'Haven' : 'Village'];
        if ($g = mend_great_lm($code)) $out[(int)$g['location_id']] = [$code, (string)$g['name'], 'Great Repair'];
        $lair = q_one('SELECT id, name FROM locations WHERE slug = ?', [substr(R5_BOSS[$code], 5)]);
        if ($lair) $out[(int)$lair['id']] = [$code, (string)$lair['name'], 'Lair'];
    }
    return $out;
}

/** One button that posts. $ask = the question asked first. */
function keeper_btn(string $label, array $fields, string $ask = '', string $small = ''): string
{
    $h = '<form method="post"' . ($ask !== '' ? ' data-confirm="' . e($ask) . '"' : '') . '>' . csrf_field();
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    return $h . '<button class="kp-b">' . e($label) . ($small !== '' ? '<small>' . e($small) . '</small>' : '') . '</button></form>';
}

function keeper_box(string $title, string $small, string $body): string
{
    return '<section class="kp-box"><h2>' . e($title) . '</h2>' . ($small !== '' ? '<p>' . e($small) . '</p>' : '') . $body . '</section>';
}

function keeper_html(array $u, string $tab, string $find = ''): string
{
    $uid = (int)$u['id'];
    $h = '<div class="kp"><nav class="kp-tabs" aria-label="Admin">';
    foreach (KEEPER_TABS as $k => $l) $h .= '<a href="' . e(url('keeper.php?t=' . $k)) . '"' . ($k === $tab ? ' aria-current="page"' : '') . '>' . e($l) . '</a>';
    $h .= '</nav>';
    if (in_array($tab, ['jump', 'mend'], true)) $h .= '<p class="kp-back">These change your save and can’t be undone. <a href="/app-menu">Make a backup first</a></p>';
    return $h . match ($tab) {
        'give' => keeper_give($u, $find), 'level' => keeper_levels($u), 'mend' => keeper_mend($uid), 'time' => keeper_time($u), 'more' => keeper_more(), default => keeper_jump($u),
    } . '</div>';
}

function keeper_jump(array $u): string
{
    $b = '';
    foreach (R5 as $code) {
        $b .= keeper_btn(keeper_region($code), ['do' => 'jump', 'code' => $code], 'Jump to ' . mend_region_name($code) . ' at level ' . R5_FLOOR[$code] . '? '
            . ($code === R5[0] ? '' : 'Every region before it becomes mended. ') . 'This can’t be undone.', 'Level ' . R5_FLOOR[$code]);
    }
    $h = keeper_box('Start of a region', 'Your level becomes the region’s first, and every region before it is mended.', '<div class="kp-row">' . $b . '</div>');
    $by = [];
    foreach (keeper_places() as $id => [$code, $name, $kind]) $by[$code][] = '<option value="' . $id . '"' . ($id === (int)$u['location_id'] ? ' selected' : '') . '>' . e($name . ' (' . $kind . ')') . '</option>';
    $o = '';
    foreach ($by as $code => $opts) $o .= '<optgroup label="' . e($code === '' ? HUB_REGION : keeper_region((string)$code)) . '">' . implode('', $opts) . '</optgroup>';
    return $h . keeper_box('Stand in a place', 'Moves you. Nothing else changes.', '<form method="post" class="kp-line">' . csrf_field() . '<input type="hidden" name="do" value="go"><select name="n" aria-label="Place">' . $o . '</select><button class="kp-b">Go</button></form>');
}

function keeper_give(array $u, string $find): string
{
    $c = (string)setting('currency_name');
    $h = keeper_box($c, 'You have ' . number_format((int)$u['coins']) . '.', '<div class="kp-row">'
        . implode('', array_map(fn(int $n): string => keeper_btn('+' . number_format($n), ['do' => 'coins', 'n' => $n]), [100, 1000, 10000])) . keeper_btn('Fill energy and health', ['do' => 'full']) . '</div>');
    $list = '';
    if ($find !== '') {
        $rows = q('SELECT * FROM items WHERE LOWER(name) LIKE ? ORDER BY LENGTH(name), name LIMIT 30', ['%' . mb_strtolower(str_replace(['%', '_'], '', $find)) . '%'])->fetchAll();
        foreach ($rows as $i) {
            $list .= '<li>' . item_icon($i, 'sm') . '<b>' . e((string)$i['name']) . '</b>';
            foreach ([1, 10, 50] as $n) $list .= keeper_btn('+' . $n, ['do' => 'item', 'id' => $i['id'], 'n' => $n, 'q' => $find]);
            $list .= '</li>';
        }
        $list = $list === '' ? '<p>Nothing is called that.</p>' : '<ul class="kp-items">' . $list . '</ul>';
    }
    return $h . keeper_box('Any item', '', '<form method="get" class="kp-line"><input type="hidden" name="t" value="give"><input type="search" name="q" value="' . e($find) . '" placeholder="Type a name, like radish" aria-label="Item name"><button class="kp-b">Find</button></form>' . $list);
}

function keeper_levels(array $u): string
{
    $now = (int)$u['level'];
    $ask = 'Change your level? This can’t be undone.';
    $b = '';
    foreach ([5, 10, 20, 40, 60, 80, 100] as $n) if ($n !== $now) $b .= keeper_btn('Level ' . $n, ['do' => 'level', 'n' => $n], $ask);
    return keeper_box('Level ' . $now, 'Going up gives the stat points and gifts of every level. Going down keeps what you spent.', '<div class="kp-row">' . $b . '</div>'
        . '<form method="post" class="kp-line" data-confirm="' . e($ask) . '">' . csrf_field() . '<input type="hidden" name="do" value="level"><input type="number" name="n" min="1" max="' . gnome_max_level() . '" value="' . $now . '" inputmode="numeric" aria-label="Level"><button class="kp-b">Set</button></form>')
        . keeper_box('Stat points', (int)$u['stat_points'] . ' to spend.', '<div class="kp-row">' . keeper_btn('+5', ['do' => 'points', 'n' => 5]) . keeper_btn('+20', ['do' => 'points', 'n' => 20]) . '</div>');
}

function keeper_mend(int $uid): string
{
    $h = '';
    foreach (R5 as $code) {
        $steps = mend_region_steps($uid, $code);
        $lit = mend_lamp_lit($uid, $code);
        $name = mend_region_name($code);
        $b = '';
        if ($steps < 13) $b .= keeper_btn('Half', ['do' => 'mend', 'code' => $code, 'n' => 13], 'Mend half of ' . $name . '? This can’t be undone.');
        if ($steps < 19) $b .= keeper_btn('Great Repair ready', ['do' => 'mend', 'code' => $code, 'n' => 19], 'Mend ' . $name . ' up to the Great Repair? This can’t be undone.');
        if ($steps < 26 || !$lit) $b .= keeper_btn('All, lamp lit', ['do' => 'mend', 'code' => $code, 'n' => 26, 'lamp' => 1], 'Mend all of ' . $name . '? This can’t be undone.');
        $h .= keeper_box(keeper_region($code), mend_region_pct($uid, $code) . '% mended' . ($lit ? ', lamp lit' : ''), $b === '' ? '<p>All done here.</p>' : '<div class="kp-row">' . $b . '</div>');
    }
    return '<div class="kp-two">' . $h . '</div>';
}

function keeper_time(array $u): string
{
    $m = (int)$u['game_minute'] % 1440;
    return keeper_box('Day ' . ((int)$u['game_day'] + 1) . ', ' . sprintf('%d:%02d', intdiv($m, 60), $m % 60), 'Each night works like a real one: crops grow, shops restock, letters come. Beds that are not watered stay dry.', '<div class="kp-row">'
        . keeper_btn('Next morning', ['do' => 'sleep', 'n' => 1]) . keeper_btn('3 days on', ['do' => 'sleep', 'n' => 3]) . keeper_btn('A week on', ['do' => 'sleep', 'n' => 7]) . '</div>');
}

function keeper_more(): string
{
    $h = '';
    foreach (KEEPER_PAGES as [$to, $name, $small]) {
        $h .= '<a class="kp-b" href="' . e(url($to)) . '">' . e($name) . '<small>' . e($small) . '</small></a>';
    }
    return keeper_box('Change the game itself', 'Only on this phone. A new version of the game may set some of these back.', '<div class="kp-row">' . $h . '</div>');
}
