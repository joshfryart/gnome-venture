<?php
declare(strict_types=1);
/**
 * v2.0.75: the pieces of "make a gnome" that welcome.php (new players) and guest.php (guest gardens) share.
 * onboard_create() is the one transaction that turns a bare account into a gnome with a garden; the WHERE onboarded = 0 claim means a double click makes one garden.
 */
require_once __DIR__ . '/gnome.php';
require_once __DIR__ . '/adventure_data.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/world.php';
require_once __DIR__ . '/items.php';

const ONBOARD_SNACK = 'toffee';

/** Names Wren suggests (the dice): any first with any last. */
const ONBOARD_FIRST = ['Pip', 'Bramble', 'Tuck', 'Hazel', 'Fennel', 'Dilly', 'Posy', 'Thimble', 'Nutmeg', 'Barley', 'Sorrel', 'Cobb', 'Tansy', 'Quill', 'Rowan', 'Biscuit', 'Clem', 'Juniper', 'Button', 'Wick'];
const ONBOARD_LAST = ['Muddyknees', 'Puddlefoot', 'Mossgrove', 'Crumblewick', 'Thistledown', 'Teaspoon', 'Kettleby', 'Acorncap', 'Bumbleby', 'Dewdrop', 'Oakenpot', 'Lanternby', 'Snailwick', 'Honeycomb', 'Wheelbarrow', 'Turnipseed'];

/** The opening, on two dark screens with Continue: the owner's own words, so leave them as they are. */
const WELCOME_OPENING = [
    ['Ages ago the ground shook, and a terrible bellow emerged from the depths. A horrible earthquake tore through all regions of the Hollow.', 'Roofs caved in, gardens ruined. Towns scattered.'],
    ['Then, this morning, you awoke in this world - you are here to help.'],
];

/** Make the gnome, garden and starter basket for an account that has none. Returns true when this call did it. $tourStep 0 = no Wren tour (guests). */
function onboard_create(int $uid, string $name, string $hat, string $beard, int $regionId, int $villageId, string $garden, int $tourStep): bool
{
    $claimed = false;
    db()->beginTransaction();
    try {
        // Only once: the WHERE onboarded = 0 stops a double click making two gardens.
        $claimed = q('UPDATE users SET gnome_name = ?, hat_color = ?, beard_color = ?, region_id = ?, onboarded = 1, tour_step = ?, tour_ask = ?
                      WHERE id = ? AND onboarded = 0', [$name, $hat, $beard, $regionId, $tourStep, $tourStep > 0 && !rw_on() ? 1 : 0, $uid])->rowCount() === 1;
        if ($claimed) {
            setup_new_player($uid, $villageId, $garden);
            if (rw_on()) {   // the basket of the rework is the starter_items setting and one snack, nothing else
                if (!str_contains(setting('starter_items'), ONBOARD_SNACK) && ($snack = item_id_by_slug(ONBOARD_SNACK))) give_item($uid, $snack, 1);
            } else foreach (village_welcome_pack($villageId) as [$itemId, , $qty]) {
                give_item($uid, $itemId, $qty);
            }
            $vslug = (string)q_val('SELECT slug FROM locations WHERE id = ?', [$villageId]);
            unlock_entries($uid, 'village:' . $vslug);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    return $claimed;
}

/** The villages a new gnome may start in: on a road, and gentle when the region has any gentle one. [id, ...] */
function onboard_start_villages(int $regionId): array
{
    $ids = array_map('intval', q("SELECT l.id FROM locations l WHERE l.region_id = ? AND l.kind = 'village'
        AND EXISTS (SELECT 1 FROM routes r WHERE r.kind = 'road' AND (r.a_id = l.id OR r.b_id = l.id)) ORDER BY l.sort_order, l.id", [$regionId])->fetchAll(PDO::FETCH_COLUMN));
    $gentle = array_values(array_filter($ids, fn($id) => gentle_start_village($id)));
    return $gentle ?: $ids;
}

/**
 * A village's welcome basket: both of its landscape's finds, a seed of one of the region's market crops
 * and a local snack. Picked from the village's name, so it's always the same for a village but
 * villages differ. [[item_id, name, qty, kind, label, icon], ...]
 */
function village_welcome_pack(int $villageId): array
{
    $v = q_one("SELECT id, slug, region_id, landscape FROM locations WHERE id = ? AND kind = 'village'", [$villageId]);
    if (!$v) return [];
    $pick = fn(array $rows, string $salt) => $rows ? $rows[crc32($v['slug'] . $salt) % count($rows)] : null;
    $out = [];
    foreach (LANDSCAPE_FINDS[$v['landscape']] ?? [] as [$name]) {
        $id = item_id_by_slug(slugify($name));
        if ($id) $out[] = [$id, $name, 1, 'find', $name, LANDSCAPES[$v['landscape']][0] ?? '✨'];
    }
    $seed = $pick(q("SELECT i.id, i.name, p.kind, p.name AS plant FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id
                     JOIN items i ON i.id = p.seed_item_id WHERE pr.region_id = ? AND pr.tier = 'uncommon' ORDER BY p.id",
                     [$v['region_id']])->fetchAll(), ':seed');
    if ($seed) $out[] = [(int)$seed['id'], (string)$seed['name'], 2, (string)$seed['kind'], (string)$seed['name'], null];
    $snack = $pick(q("SELECT i.id, i.name, p.kind FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id
                      JOIN items i ON i.id = p.produce_item_id WHERE pr.region_id = ? AND pr.tier IN ('staple','uncommon')
                      AND i.edible = 1 ORDER BY p.id", [$v['region_id']])->fetchAll(), ':snack');
    if ($snack) $out[] = [(int)$snack['id'], (string)$snack['name'], 2, (string)$snack['kind'], (string)$snack['name'], '🧺'];
    return $out;
}

/**
 * v2.4.96: icon for one pack row ([id, name, qty, kind, label, icon]); same choice as seed_chips() in welcome.php.
 * Later this can return an <img class="pxl"> without changing the slot layout.
 */
function pack_icon(array $s): string
{
    $label = (string)($s[4] ?? $s[1]);
    if (empty($s[5]) && isset($s[3])) return catalog_kind_icon((string)$s[3]);
    if (preg_match('/\bseeds?\b/i', $label)) return '🌱';
    return name_emoji($label) ?: (!empty($s[5]) ? (string)$s[5] : '🎒');
}

/**
 * v2.5.49: the picture file for a village card on the Welcome page, relative to the game folder (assets/img/villages/<slugified name>.png), or '' when there is none or it is not
 * a readable PNG: the card then shows the landscape emoji instead. Never throws, never warns, so a village with an odd name or no art cannot break the page.
 */
function village_card_art(string $name): string
{
    $slug = preg_replace('/[^a-z0-9-]/', '', strtolower(slugify($name)));
    if ($slug === '') return '';
    $rel = 'assets/img/villages/' . $slug . '.png';
    $abs = APP_ROOT . '/' . $rel;
    return (is_file($abs) && is_readable($abs) && filesize($abs) > 0) ? $rel : '';
}

/**
 * v2.4.96: welcome-flow item slots. $names = true puts the short name under each slot (the basket);
 * $max cuts the list (the step-3 cards show the first 5). Slot = 46 px box, icon centred, "×N" badge bottom-right.
 */
function pack_slots(array $list, bool $names = false, ?int $max = null): string
{
    $out = '';
    foreach ($max === null ? $list : array_slice($list, 0, $max) as $s) {
        $label = (string)($s[4] ?? $s[1]);
        $n = (int)$s[2];
        $slot = '<span class="slot" role="img" title="' . e($label) . '" aria-label="' . e($label) . ', ' . $n . '"><span class="ico">' . pack_icon($s) . '</span><i class="badge">×' . $n . '</i></span>';
        $out .= $names ? '<span class="witem">' . $slot . '<small>' . e($label) . '</small></span>' : $slot;
    }
    return $out;
}

/** v2.4.96: a 44 px square colour tile for the hat / beard rows. The colour is an SVG fill (no inline style); the name is on title and aria-label. */
function swatch_tile(string $name, string $value, string $color, string $label, bool $checked, string $part): string
{
    return '<label class="sw" title="' . e($label) . '"><input type="radio" name="' . e($name) . '" value="' . e($value) . '" data-part="' . e($part) . '" aria-label="' . e($label) . '"' . ($checked ? ' checked' : '') . '>'
        . '<svg width="40" height="40" viewBox="0 0 40 40" aria-hidden="true"><rect width="40" height="40" fill="' . e($color) . '"/></svg><b class="tick" aria-hidden="true">✓</b></label>';
}

function swatch(string $color, int $r = 11): string
{
    return '<svg width="' . ($r * 2) . '" height="' . ($r * 2) . '" viewBox="0 0 ' . ($r * 2) . ' ' . ($r * 2) . '" aria-hidden="true">'
        . '<circle cx="' . $r . '" cy="' . $r . '" r="' . ($r - 1) . '" fill="' . e($color) . '" stroke="#4a2c1a" stroke-width="1"/></svg>';
}


/** The rework's welcome: the opening picture, then one screen. Everything is filled in already, so "Off we go" always works. */
function welcome5(array $u): void
{
    $uid = (int)$u['id'];
    $hat = (string)array_key_first(HAT_COLORS); $beard = (string)array_key_first(BEARD_COLORS);
    $name = ONBOARD_FIRST[random_int(0, count(ONBOARD_FIRST) - 1)] . ' ' . ONBOARD_LAST[random_int(0, count(ONBOARD_LAST) - 1)];
    $err = '';
    if (is_post()) {
        csrf_check();
        $name = trim((string)preg_replace('/\s+/u', ' ', (string)($_POST['gnome_name'] ?? '')));
        if (isset(HAT_COLORS[(string)($_POST['hat'] ?? '')])) $hat = (string)$_POST['hat'];
        if (isset(BEARD_COLORS[(string)($_POST['beard'] ?? '')])) $beard = (string)$_POST['beard'];
        require_once __DIR__ . '/moderation.php';
        if ($name === '') $err = 'I have to put something. “Muddy Knees” is free, or "Framblefloot Hamperwinkle".';
        elseif (!preg_match("/^\\p{L}[\\p{L} '’.-]{0,24}$/u", $name)) $err = 'Letters, please, and no more than 25. My pen is small.';
        elseif (blocked_word($name)) $err = 'I’m not writing that. Try another. That\'s a bad word';
        if ($err === '') {
            $village = (int)q_val("SELECT id FROM locations WHERE slug = 'v-na-1-1'") ?: (int)first_village(start_region_id());
            onboard_create($uid, $name, $hat, $beard, start_region_id(), $village, $name . '’s Garden', 1);
            unset($_SESSION['welcome']);
            if (($_POST['do'] ?? '') === 'known') {
                $GLOBALS['CURRENT_USER'] = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
                tour_skip($uid);
                redirect('here.php');
            }
            redirect('tour.php');
        }
    }
    $pic = '<img class="t5-pic" src="' . e(url(tour5_place_pic(tour5_loc('v-na-1-1'), 'ruin'))) . '" alt="">';
    page_header('Welcome to the Hollow');
    if (!is_post() && !isset($_GET['up'])) {
        $two = ($_GET['s'] ?? '') === '2'; ?>
<div class="w5w w5dark"><?= $pic ?>
  <svg class="w5thread" viewBox="0 0 844 390" preserveAspectRatio="none" aria-hidden="true"><path d="M-10 352 C 120 300 170 372 290 340 S 470 296 560 330 S 740 372 860 312"/></svg>
  <a class="w5open" href="<?= e(url($two ? 'welcome.php?up=1' : 'welcome.php?s=2')) ?>"><?php foreach (WELCOME_OPENING[(int)$two] as $l): ?><p><?= e($l) ?></p><?php endforeach; ?><span class="t5-btn">Continue</span></a>
</div>
<?php   page_footer();
        return;
    }
    require_once __DIR__ . '/gnome25.php';
    $me = ['hat_color' => $hat, 'beard_color' => $beard, 'gnome_name' => $name, 'username' => $u['username']];
    $dots = function (string $field, string $title, array $all, string $on): string {
        $h = '<fieldset class="w5dots" aria-label="' . e($title) . '"><b aria-hidden="true">' . e($title) . '</b>';
        foreach ($all as $c => $label) $h .= '<label title="' . e($label) . '"><input type="radio" name="' . $field . '" value="' . e($c) . '" data-part="' . $field . '" aria-label="' . e($label . ' ' . strtolower($title)) . '"' . ($c === $on ? ' checked' : '') . '><svg viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" fill="' . e($c) . '"/></svg></label>';
        return $h . '</fieldset>';
    }; ?>
<div class="w5w"><?= $pic ?><i class="t5-shade" aria-hidden="true"></i>
  <form method="post" action="<?= e(url('welcome.php')) ?>" class="w5form" data-gnome-preview>
    <?= csrf_field() ?>
    <div class="w5gnome"><?= gnome25_avatar($me, 264) ?: gnome_avatar($me, 264) ?></div>
    <div class="w5panel">
      <div class="w5wren"><img src="<?= e(url('assets/img/welcome/wren-portrait.png')) ?>" width="56" height="56" alt="Wren"><div>
        <p>“You’re awake! Nobody has slept in that toadstool for years. I’ll have to move all my hats I've been keeping in it, you can take one!.”</p><p>“I’m Wren. I'm trying to figure out what happened, but theres been so much to repair.. not to mention the creatures started acting mean!   What’s your name?”</p><?php if ($err !== ''): ?><p class="w5err" role="alert"><?= e($err) ?></p><?php endif; ?></div></div>
      <div class="w5name"><input name="gnome_name" value="<?= e($name) ?>" maxlength="25" aria-label="Your name" autocomplete="off" spellcheck="false" enterkeyhint="done">
        <button type="button" id="w5dice" aria-label="Pick one for me" title="Pick one for me" data-first="<?= e((string)json_encode(ONBOARD_FIRST)) ?>" data-last="<?= e((string)json_encode(ONBOARD_LAST)) ?>">🎲</button></div>
      <?= $dots('hat', 'Hat', HAT_COLORS, $hat) . $dots('beard', 'Beard', BEARD_COLORS, $beard) ?>
      <div class="w5end"><button class="t5-btn" name="do" value="new">Off we go</button><button class="w5skip" name="do" value="known" title="Starts you on day 2, with the first roof mended and a hatchet.">I know my way around</button></div>
    </div>
  </form>
</div>
<script src="<?= e(url('assets/welcome5.js?v=' . APP_VERSION)) ?>"></script>
<?php page_footer();
}
