<?php
declare(strict_types=1);

/*
 * The Morning card on Today (rework): what grew, what was mended, what is new, the weather, and one next step with a button.
 * A sleep writes its part of the night into the sleep report of the new day ('morning' => mended lines, new level things, the state to compare with tomorrow);
 * everything else on the card is read fresh, so it stays true all day. The goal, the week line, the weather pick of the last lamp and the garden round live here too.
 */

/** What Wren says on the card. A line comes round again after every other one of its kind. */
const MORNING_WREN = [
    'any' => ['I sharpened the pencil. That’s me done till lunch.', 'Somebody left a pie on my cart. No note. I’ve eaten the evidence.', 'I measured the plank at Mossbottom. It’s a very good plank. I’ll be sorry to see it go.',
        'A snail overtook me while I was drawing. It never even looked.', 'I counted eleven chimneys from the hill and eight had smoke. Last month most of them were cold.', 'You were up before the birds. I asked them. They’re a bit put out.'],
    'rain' => ['It’s raining on the garden for you. Stay in and have a biscuit.'],
    'fog' => ['Fog today. I drew it, and the page is still blank.'],
    'snow' => ['Snow. Two sets of boot prints go to the mill and one comes back. Somebody stayed for a visit!'],
    'sun' => ['Sun. Everybody’s put their blankets out at once. It looks like a very soft invasion.'],
    'ripe' => ['Something’s ripe. I could smell it from the road, and I’ve got a cold.'],
    'home' => ['There was a light in %s until very late. Nobody was working. They had a lot to catch up on.'],
    'goods' => ['%s asked after you. Well, they asked after %s. But they asked nicely.'],
];
/** What a finished step looks like the morning after. %s = the place. */
const MORNING_MENDED = ['clear' => '%s: way in is clear', 'build' => '%s: roof is back on', 'stock' => '%s: larder is full', 'home' => '%s: a neighbour is home'];
const MORNING_SERVICE = ['shelf' => 'the seed shelf is open', 'mill' => 'the mill turns', 'inn' => 'the inn has its hearth lit', 'workshop' => 'the workshop is open', 'road' => 'the road is safer', 'tailor' => 'the tailor is back'];
/** The button that takes the gnome to a service place, while more than one is asking. */
const MORNING_ASK = ['shelf' => 'The seed shelf', 'mill' => 'The mill', 'inn' => 'The inn', 'workshop' => 'The workshop', 'road' => 'The road', 'tailor' => 'The tailor'];
const MORNING_PICKS = ['sun' => '☀️', 'rain' => '🌧️', 'fog' => '🌫️', 'snow' => '❄️'];
const MORNING_PICK_EVERY = 7;      // sleeps between two weather picks
const MORNING_ASK_HEARTS = 20;     // friendship points of the week's ask: twice a present they like
const MORNING_WISH_EVERY = 7;      // once all is mended somebody asks every day, and every so many wishes a thank-you comes for the garden
const MORNING_WISH_GIFTS = ['koi-pond', 'carved-heron', 'butterfly-house', 'gilded-sundial', 'tea-shrine', 'stained-glass-arbor', 'dragon-topiary', 'marble-cascade', 'gnome-bandstand', 'lantern-tree'];

// ======================= The night =======================

/** The finished steps of the open regions as [place id => [step, ...]], and the lamps: what the next morning is compared with. */
function morning_snap(int $uid): array
{
    $snap = ['m' => [], 'lamps' => [], 'lv' => (int)q_val('SELECT level FROM users WHERE id = ?', [$uid])];
    foreach (R5 as $code) {
        if (!mend_region_open($uid, $code)) break;
        foreach (mend_done_map($uid, array_keys(mend_places_of($code))) as $id => $keys) $snap['m'][$id] = $keys;
        if (mend_lamp_lit($uid, $code)) $snap['lamps'][] = $code;
    }
    return $snap;
}

/** The sleep report's part of the card for a game day; [] when there is none. */
function morning_note(int $uid, int $day): array
{
    require_once __DIR__ . '/pal_crew.php';
    $r = pcrew_latest_report($uid);
    return $r && $r[0] === $day ? (array)($r[1]['morning'] ?? []) : [];
}

/** Add to the sleep report's part of the card. */
function morning_note_add(int $uid, int $day, array $more): void
{
    pcrew_save_report($uid, $day, ['morning' => $more + morning_note($uid, $day)]);
}

/** After a sleep, when the garden has moved on: keep what was mended and what the levels gave, and let the picked weather come. */
function rwh_slept__morning(mixed $result, int $uid = 0): mixed
{
    if ($uid < 1 || !rw_on() || !mend_on()) return $result;
    try {
        require_once __DIR__ . '/pal_crew.php';
        $day = (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]);
        $was = (array)(json_decode((string)q_val('SELECT body FROM sleep_report WHERE user_id = ? AND game_day < ? ORDER BY game_day DESC LIMIT 1', [$uid, $day]), true)['morning']['snap'] ?? []);
        $now = morning_snap($uid);
        pcrew_save_report($uid, $day, ['morning' => ['snap' => $now, 'mended' => morning_mended($was, $now), 'home' => morning_came_home($was, $now), 'from' => (int)($was['lv'] ?? 1), 'to' => $now['lv']]]);
        morning_weather_turn($day);
    } catch (Throwable $e) { error_log('morning: ' . $e->getMessage()); }   // the sleep itself never fails over a card
    return $result;
}

/** What was mended between two mornings, one line a place with its newest step. */
function morning_mended(array $was, array $now): array
{
    $out = [];
    foreach (array_diff($now['lamps'], (array)($was['lamps'] ?? [])) as $code) $out[] = 'The lamp of ' . mend_region_name($code) . ' is lit';
    foreach ($now['m'] as $id => $keys) {
        $new = array_values(array_diff($keys, (array)($was['m'][$id] ?? [])));
        if (!$new || !($loc = q_one('SELECT slug, name, region_id FROM locations WHERE id = ?', [$id]))) continue;
        $key = end($new);
        $service = array_search((string)$loc['slug'], R5_SERVICE[mend_code((int)$loc['region_id'])] ?? [], true);
        $out[] = $key === 'build' && $service ? $loc['name'] . ': ' . MORNING_SERVICE[$service] : sprintf(MORNING_MENDED[$key], $loc['name']);
    }
    return $out;
}

/** The place somebody came home to between two mornings, ''. */
function morning_came_home(array $was, array $now): string
{
    foreach ($now['m'] as $id => $keys) if (in_array('home', $keys, true) && !in_array('home', (array)($was['m'][$id] ?? []), true)) return (string)q_val('SELECT name FROM locations WHERE id = ?', [$id]);
    return '';
}

// ======================= The garden =======================

/** ['ripe' => [slug => n], 'soon' => crops ripe after the next sleep, 'dry', 'pest', 'ready' => animals and heaps, 'empty' => beds, 'due' => is a round worth it]. */
function morning_garden(int $uid): array
{
    $o = ['ripe' => [], 'soon' => 0, 'dry' => 0, 'pest' => 0, 'ready' => 0, 'empty' => 0, 'due' => false];
    $g = rw_fn('g5_state') ? g5_state($uid) : ['tiles' => [], 'objs' => []];
    foreach ($g['tiles'] as $t) {
        if ($t['state'] === 'ripe') $o['ripe'][(string)$t['crop']] = ($o['ripe'][(string)$t['crop']] ?? 0) + 1;
        elseif ($t['state'] === 'dry' || $t['state'] === 'pest') $o[$t['state']]++;
        elseif ($t['state'] === 'ready') $o['empty']++;
        if (in_array($t['state'], ['planted', 'dry'], true) && (int)$t['sleeps'] === 1) $o['soon']++;
    }
    foreach ($g['objs'] as $b) $o['ready'] += $b['ready'] ? 1 : 0;
    $o['due'] = (bool)($o['ripe'] || $o['dry'] || $o['pest'] || $o['ready']);
    return $o;
}

/** The round from the card (gnome.php, do=round). What it did is shown on the card once; a second press replants. */
function morning_round_post(int $uid, string $replant): void
{
    $r = g5_round($uid, in_array($replant, ['same', 'turn'], true) ? $replant : '0');
    $_SESSION['mc_round'] = ['uid' => $uid, 'day' => (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]), 'ok' => $r['ok'], 'msgs' => array_column($r['msgs'], 'text'), 'harvest' => $r['harvest'], 'replant' => $r['replant']];
}

/** The friend at the fence: ['name', 'img', 'line'] or null. Quiet until the garden has one. */
function morning_friend(int $uid): ?array
{
    if (!rw_fn('g5_friend')) return null;
    try {
        $f = g5_friend($uid, (int)active_plot_id($uid));
        return $f && empty($f['done']) ? $f : null;
    } catch (Throwable $e) { return null; }
}

// ======================= The one goal =======================

/** The region the gnome is mending: the furthest open one whose lamp is dark, else the first with something left, else ''. */
function morning_region(int $uid): string
{
    $left = '';
    foreach (R5 as $code) {
        if (!mend_region_open($uid, $code)) break;
        if (!mend_lamp_lit($uid, $code)) return $code;
        if ($left === '' && mend_region_steps($uid, $code) < 26) $left = $code;
    }
    return $left;
}

/**
 * The one next step: ['title', 'line', 'pic' => scene file, 'cls' => its look, 'needs' => [[slug, qty, have, where], ...], 'btns' => [[label, address, post fields or null], ...], 'loc' => id, 'goods' => ''].
 * The first button is the one that moves the goal on.
 */
function morning_goal(array $u): array
{
    require_once __DIR__ . '/adventure.php';
    $uid = (int)$u['id'];
    if ($supper = morning_goal_supper($u)) return $supper;
    $code = morning_region($uid);
    if ($code === '') return morning_goal_after($u);
    $places = mend_places_of($code);
    $done = mend_done_map($uid, array_keys($places));
    $going = $fresh = [];
    foreach ($places as $id => $loc) {
        $p = mend_place($loc); $n = min(count($done[$id] ?? []), $p['steps']);
        if ($n >= $p['steps']) continue;
        if ($n > 0) $going[$id] = $loc; else $fresh[$id] = $loc;
    }
    $tired = mend_blocks_left($uid) < 1;
    $states = [];
    if (!mend_lamp_lit($uid, $code) && mend_great_open($uid, $code) && ($lm = mend_great_lm($code)) && ($g = q_one('SELECT * FROM locations WHERE id = ?', [(int)$lm['location_id']]))) $states[] = [$g, mend_state($uid, (int)$g['id'])];
    foreach ($going as $id => $loc) $states[] = [$loc, mend_state($uid, $id)];
    // a step that can be done now; the place the gnome stands in goes first
    $here = (int)(player_node($u)['id'] ?? 0);
    usort($states, fn($a, $b) => ((int)$b[0]['id'] === $here) <=> ((int)$a[0]['id'] === $here));
    foreach ($states as [$loc, $s]) if ($s['next'] && $s['next']['ready'] && !($tired && $s['next']['block'])) return morning_goal_step($u, $loc, $s['next']);
    // the first two places are the way into the story, one at a time; after them two may ask at once
    $first = array_slice(array_keys($places), 0, 2);
    $start = array_filter($first, fn($id) => !in_array('build', $done[$id] ?? [], true));
    if (!$tired && $fresh && !($start && $states)) {
        $ids = array_keys($fresh);
        if (!$start && $code === R5[0] && count($ids) > 1 && !$states && ($two = morning_goal_two($u, $fresh[$ids[0]], $fresh[$ids[1]]))) return $two;
        if ($start && isset($fresh[reset($start)])) $ids = [reset($start)];
        else $ids = [morning_first_open($u, $ids)];
        if ($s = mend_state($uid, $ids[0])['next']) return morning_goal_step($u, $fresh[$ids[0]], $s);
    }
    foreach ($states as [$loc, $s]) if ($s['next'] && !$s['next']['ready']) return morning_goal_goods($u, $loc, $s['next']);
    return morning_goal_row('Three good goes at the heavy work', 'You’ve worked hard. Put the hammer down till morning.', [['To the garden', url('garden.php'), null]], morning_scene($uid, array_values($going ?: $places)[0]));
}

/** All five lamps burn and the last supper has not been held: that comes before the odds and ends. */
function morning_goal_supper(array $u): ?array
{
    if (!mend_lamp_lit((int)$u['id'], R5[count(R5) - 1])) return null;
    require_once __DIR__ . '/journey.php';
    require_once __DIR__ . '/journey_story.php';
    require_once __DIR__ . '/here_schema.php';
    $ch = journey_current($u);
    if (!$ch || $ch['slug'] !== 'the-long-table') return null;
    [$have, $need] = journey_goal_hands($u, 'meal:5');
    return morning_goal_row('Supper at the Long Table', $have < $need ? 'Five dishes, one for each lamp. You have ' . $have . '.' : 'Five dishes, and everybody is on the road to Mossbottom. It is time.',
        $have < $need ? [['To the kitchen', craft_url('cooking'), null], ['Read the letter', journey_story_url(), null]] : [['Lay the Long Table', journey_story_url(), null]], ['pic' => 'assets/img/scenes/here-town-hub.png']);
}

/** Every place is mended: one wish a day, then a guardian who wants another game, then the rest of the day off. */
function morning_goal_after(array $u): array
{
    $uid = (int)$u['id'];
    if ($a = morning_ask($u)) {
        $who = strtok((string)$a['npc']['name'], ' '); $crop = (string)$a['item']['name'];
        $home = q_one('SELECT * FROM locations WHERE id = ?', [(int)$a['npc']['home_location_id']]);
        $left = MORNING_WISH_EVERY - morning_wishes($uid) % MORNING_WISH_EVERY;
        return morning_goal_row($who . '’s wish: ' . $crop, ($left === 1 ? 'After this one' : 'After ' . $left . ' wishes') . ' a gift comes back for your garden.',
            [$a['have'] ? ['Send one with Wren', url('gnome.php'), ['do' => 'mc_ask']] : ['To the garden', url('garden.php'), null]], ['wish' => true] + morning_scene($uid, $home));
    }
    if ($g = morning_rematch($u)) return morning_goal_row('The ' . $g['name'] . ' wants another game', 'It’s just for fun now. ' . ucfirst($g['way']) . '.', [$g['btn']], ['rematch' => true] + morning_scene($uid, $g['loc']));
    return morning_goal_row('Every place is mended', 'The Hollow can look after itself till tomorrow. Have a good rest.', [['To the garden', url('garden.php'), null]], morning_scene($uid, array_values(mend_places_of(R5[0]))[0]));
}

/** Wishes sent since all was mended. */
function morning_wishes(int $uid): int
{
    require_once __DIR__ . '/stops.php';
    return stop_prog_get($uid, 0, 'morning:wishes')[0];
}

/** One wish more; the name of the thank-you when one is due, else ''. */
function morning_wish_done(int $uid): string
{
    $n = morning_wishes($uid) + 1;
    stop_prog_set($uid, 0, 'morning:wishes', $n);
    if ($n % MORNING_WISH_EVERY) return '';
    $item = (int)item_id_by_slug(MORNING_WISH_GIFTS[(intdiv($n, MORNING_WISH_EVERY) - 1) % count(MORNING_WISH_GIFTS)]);
    return $item && give_item($uid, $item, 1) ? (string)q_val('SELECT name FROM items WHERE id = ?', [$item]) : '';
}

/** Today's guardian for another game, one with an open road: ['name', 'loc' => row, 'btn', 'way'], null when one was met today. */
function morning_rematch(array $u): ?array
{
    require_once __DIR__ . '/landmarks.php';
    $found = null;
    for ($i = 0; $i < count(R5); $i++) {
        $slug = R5_BOSS[R5[((int)$u['game_day'] + $i) % count(R5)]];
        $loc = q_one('SELECT * FROM locations WHERE slug = ?', [substr($slug, 5)]);
        $lm = $loc ? (int)q_val("SELECT id FROM landmarks WHERE kind = 'lair' AND location_id = ?", [$loc['id']]) : 0;
        if ($lm && landmark_done_today((int)$u['id'], $lm, 'lair')) return null;
        if (!$lm || $found) continue;
        [$btn, $way] = morning_way($u, $loc, 'Go in');
        if ($btn[1] !== url('world.php')) $found = ['slug' => $slug, 'loc' => $loc, 'btn' => $btn, 'way' => $way];
    }
    if (!$found) return null;
    ['slug' => $slug, 'loc' => $loc, 'btn' => $btn, 'way' => $way] = $found;
    return ['name' => (string)q_val('SELECT name FROM creatures WHERE slug = ?', [$slug]), 'loc' => $loc, 'btn' => $btn, 'way' => $way];
}

function morning_goal_row(string $title, string $line, array $btns, array $more = []): array
{
    return $more + ['title' => $title, 'line' => $line, 'btns' => $btns, 'pic' => '', 'cls' => '', 'needs' => [], 'loc' => 0, 'goods' => ''];
}

/** The picture of a place as it looks now: ['pic' => scene file, 'cls' => classes]. */
function morning_scene(int $uid, array $loc): array
{
    require_once __DIR__ . '/here_view.php';
    require_once __DIR__ . '/stop_art.php';
    $kind = here_kind($loc);
    $L = here_layout_find(here_layouts_all(), $kind, (string)($loc['landscape'] ?? ''), (string)($loc['slug'] ?? ''), here_layout_ctx($loc, $kind));
    if (!$L || !is_file(APP_ROOT . '/assets/img/scenes/' . here_layout_file($L[0]))) return ['pic' => '', 'cls' => ''];
    $state = in_array($kind, ['stop', 'haven'], true) ? stop_art_state_here($uid, $loc) : 'fixed';
    $file = stop_art_scene((string)$L[0], $state);
    return ['pic' => art_path('assets/img/scenes/' . $file), 'cls' => stop_art_cls($file, $state)];
}

/** The first of these places whose road is open today, so the goal is never behind a shut gate while another is not. */
function morning_first_open(array $u, array $ids): int
{
    require_once __DIR__ . '/destination.php';
    foreach (array_slice($ids, 0, 10) as $id) if (($plan = dest_plan($u, $id)) && $plan['stops'] && $plan['closed_at'] === null) return $id;
    return $ids[0];
}

/** The way to a place as a button: [label, address, post] and a few words about the walk. */
function morning_way(array $u, array $loc, string $at = 'Get to work'): array
{
    require_once __DIR__ . '/destination.php';
    $id = (int)$loc['id'];
    if (active_expedition((int)$u['id'])) return [['Back to the road', url('adventure.php'), null], 'You are out on the road'];
    if ((int)(player_node($u)['id'] ?? 0) === $id) return [[$at, url('here.php' . ($at === 'Get to work' ? '?mend=1' : '')), null], 'You are there now'];
    $plan = dest_plan($u, $id);
    if (!$plan || !$plan['stops'] || $plan['closed_at'] !== null) return [['Look at the map', url('world.php'), null], ($shut = $plan && $plan['closed_at'] !== null ? (string)($plan['stops'][$plan['closed_at']]['closed']['short'] ?? '') : '') !== '' ? 'The road there: ' . lcfirst($shut) : 'The way there is still to be found'];
    $steps = array_sum(array_column($plan['stops'], 'steps')); $e = array_sum(array_column($plan['stops'], 'energy'));
    return [['Set off', url('adventure.php'), ['do' => 'start', 'dest' => $id, 'dest_auto' => 1]], $steps . ' steps to walk, ' . $e . ' energy'];
}

/** A step that can be done. */
function morning_goal_step(array $u, array $loc, array $s): array
{
    $uid = (int)$u['id'];
    $to = $s['to'] ? (q_one('SELECT * FROM locations WHERE id = ?', [$s['to'][0]]) ?: $loc) : $loc;
    [$btn, $way] = morning_way($u, $to);
    $line = $s['opens'] ? match ($s['key']) { 'build' => 'Opens ' . $s['opens'][0] . '. ', 'stock' => 'Brings ' . $s['opens'][0] . '. ', default => '' } : '';
    if ($s['key'] === 'home' && $s['to']) $line = $s['to'][2] . ' has the other half of this. ';
    return morning_goal_row($loc['name'] . ': ' . lcfirst_plain((string)$s['title']), $line . $way . '.', [$btn], ['needs' => $s['needs'], 'loc' => (int)$loc['id']] + morning_scene($uid, $loc));
}

/** "Fill the larder" inside a sentence: "fill the larder". */
function lcfirst_plain(string $s): string
{
    return mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

/** A step that waits for goods: the button goes where the first missing thing comes from. */
function morning_goal_goods(array $u, array $loc, array $s): array
{
    $uid = (int)$u['id'];
    $miss = array_values(array_filter($s['needs'], fn($n) => $n[2] < $n[1]))[0] ?? null;
    [$way] = morning_way($u, $loc);
    $title = $loc['name'] . ': ' . lcfirst_plain((string)$s['title']);
    if (!$miss) {
        $short = max(0, (int)$s['petals'] - (int)($s['jar'][0] ?? $u['coins']));
        return morning_goal_row($title, 'You need ' . $short . ' more Petals before it can go ahead. Crops sell well.', [['To the garden', url('garden.php'), null], $way], ['loc' => (int)$loc['id'], 'goods' => 'Petals'] + morning_scene($uid, $loc));
    }
    [$slug, $qty, $have, $where] = $miss;
    $name = mend_need_name($slug); $n = $qty - $have;
    require_once __DIR__ . '/here_schema.php';
    require_once __DIR__ . '/mend_view.php';
    [$line, $btn] = match (true) {
        str_starts_with($where, 'grow') => ['It still needs ' . $n . ' ' . $name . '. Plant a bed or two.', ($sd = mend_seed_btn($uid, $slug)) ? [$sd[1], $sd[0], null] : ['To the garden', url('garden.php'), null]],
        str_starts_with($where, 'cook') => ['All it needs is something warm to eat. Cook at any hearth.', ['Cook', craft_url('cooking'), null]],
        str_starts_with($where, 'craft') => ['You need ' . $n . ' ' . $name . ' for this. You can make it yourself.', ['To the workbench', craft_url(), null]],
        str_contains($where, 'trail') => ['It needs ' . $n . ' ' . $name . '. Have a look on ' . (string)preg_replace('/^an? (uncommon|rare) find of the trail/', 'any trail', $where) . '.', ['Go and gather', url('world.php?tab=gather'), null]],
        default => ['You’re short of ' . $n . ' ' . $name . '. A shop may have it.', ['To the shops', url('world.php?tab=markets'), null]],
    };
    return morning_goal_row($title, $line, [$btn, $way], ['needs' => $s['needs'], 'loc' => (int)$loc['id'], 'goods' => $name] + morning_scene($uid, $loc));
}

/** Two places ask at once: the player picks. null when one of them has no service to be named after. */
function morning_goal_two(array $u, array $a, array $b): ?array
{
    $uid = (int)$u['id'];
    $btns = []; $says = [];
    foreach ([$a, $b] as $loc) {
        $service = array_search((string)$loc['slug'], R5_SERVICE[mend_code((int)$loc['region_id'])] ?? [], true);
        if (!$service) return null;
        [$btn] = morning_way($u, $loc);
        $btns[] = [MORNING_ASK[$service], $btn[1], $btn[2]];
        $says[] = $loc['name'] . ' has ' . lcfirst_plain(MORNING_ASK[$service]) . '.';
    }
    return morning_goal_row('Two more places need your help', implode(' ', $says) . ' The other one is happy to wait for you.', $btns, ['loc' => (int)$a['id'], 'two' => true] + morning_scene($uid, $a));
}

// ======================= The week =======================

/** Monday 1 to Sunday 7, from the gnome's own calendar. */
function morning_weekday(int $add = 0): int
{
    return (int)gmdate('N', strtotime(hollow_date_add(gclock_my_date(), $add) . ' 12:00:00 UTC'));
}

/** Day 3's ask (every day's once all is mended): ['npc' => row, 'item' => row, 'have' => n], or null when it is another day or it is done. A crop the gnome has grown or holds, else a first one. */
function morning_ask(array $u): ?array
{
    $uid = (int)$u['id']; $day = (int)$u['game_day'];
    if (!empty(morning_note($uid, $day)['asked'])) return null;
    $code = morning_region($uid);
    if ($code === '') return morning_ask_free($uid, $day);
    if (morning_weekday() !== 3) return null;
    $folk = q('SELECT n.* FROM npcs n JOIN locations l ON l.id = n.home_location_id JOIN regions r ON r.id = l.region_id WHERE n.active = 1 AND r.code = ? ORDER BY n.id', [$code])->fetchAll();
    $crops = q("SELECT i.*, COALESCE(ui.qty, 0) AS have FROM plants p JOIN items i ON i.id = p.produce_item_id LEFT JOIN user_items ui ON ui.item_id = i.id AND ui.user_id = ? WHERE p.kind NOT IN ('flower', 'cover') AND (ui.qty > 0 OR p.slug = 'radish')
        ORDER BY (ui.qty > 0) DESC, i.base_price DESC, i.id LIMIT 4", [$uid])->fetchAll();
    if (!$folk || !$crops) return null;
    $pick = fn(array $rows, string $seed): array => $rows[(int)floor(hollow_unit($seed . '|' . $uid . '|' . $day) * count($rows))];
    $held = array_values(array_filter($crops, fn($c) => (int)$c['have'] > 0)) ?: $crops;
    $item = $pick($held, 'mcrop');
    return ['npc' => $pick($folk, 'mfolk'), 'item' => $item, 'have' => (int)$item['have']];
}

/** The wish of a day with nothing left to mend: somebody of the five regions whose hearts are not full yet, and a crop the gnome holds. */
function morning_ask_free(int $uid, int $day): ?array
{
    $folk = q('SELECT n.*, COALESCE(f.points, 0) AS pts FROM npcs n JOIN locations l ON l.id = n.home_location_id JOIN regions r ON r.id = l.region_id LEFT JOIN npc_friends f ON f.npc_id = n.id AND f.user_id = ?
        WHERE n.active = 1 AND r.code IN (' . implode(',', array_fill(0, count(R5), '?')) . ')', [$uid, ...R5])->fetchAll();
    $folk = array_filter($folk, fn($n) => (int)$n['pts'] < FRIEND_HEARTS[4]) ?: $folk;
    $crops = q("SELECT i.*, COALESCE(ui.qty, 0) AS have FROM plants p JOIN items i ON i.id = p.produce_item_id LEFT JOIN user_items ui ON ui.item_id = i.id AND ui.user_id = ? WHERE p.kind NOT IN ('flower', 'cover') AND (ui.qty > 0 OR p.slug = 'radish')", [$uid])->fetchAll();
    $crops = array_filter($crops, fn($c) => (int)$c['have'] > 0) ?: $crops;
    if (!$folk || !$crops) return null;
    // the lowest lot wins, so the wish stays the same while the satchel changes
    $draw = function (array $rows) use ($uid, $day): array { usort($rows, fn($a, $b) => crc32($a['slug'] . '|' . $uid . '|' . $day) <=> crc32($b['slug'] . '|' . $uid . '|' . $day)); return $rows[0]; };
    $item = $draw($crops);
    return ['npc' => $draw($folk), 'item' => $item, 'have' => (int)$item['have']];
}

/** Send the crop with Wren. [ok, line]. */
function morning_ask_post(array $u): array
{
    $uid = (int)$u['id'];
    require_once __DIR__ . '/friends.php';
    return db_tx(function () use ($u, $uid): array {
        q('UPDATE users SET game_day = game_day WHERE id = ?', [$uid]);   // two taps wait for each other here
        if (!$a = morning_ask($u)) return [false, 'Too late, Wren has already left with the cart.'];
        if (!give_item($uid, (int)$a['item']['id'], -1)) return [false, 'You have no ' . $a['item']['name'] . ' to send.'];
        friend_add($uid, (int)$a['npc']['id'], MORNING_ASK_HEARTS);
        morning_note_add($uid, (int)$u['game_day'], ['asked' => true]);
        $gift = morning_region($uid) === '' ? morning_wish_done($uid) : '';
        return [true, 'Wren takes the ' . $a['item']['name'] . ' along. ' . strtok((string)$a['npc']['name'], ' ') . ' will be very pleased.' . ($gift !== '' ? ' And look what came back, from everybody: a ' . $gift . '. It is in your satchel.' : '')];
    });
}

/** Day 5's sighting: ['slug', 'name', 'near' => place] or null. */
function morning_sighting(array $u): ?array
{
    if (morning_weekday() !== 5 || !rw_fn('pfd_roster')) return null;
    $uid = (int)$u['id']; $code = morning_region($uid) ?: R5[0]; $lv = (int)$u['level'];
    $all = array_values(array_filter(pfd_roster(), fn($c) => $c['region'] === $code && !in_array($c['slug'], R5_BOSS, true)));
    usort($all, fn($a, $b) => abs($a['level'] - $lv) <=> abs($b['level'] - $lv));
    if (!$all) return null;
    $c = $all[(int)floor(hollow_unit('msight|' . $uid . '|' . (int)$u['game_day']) * min(4, count($all)))];
    $lands = array_map('trim', explode(',', $c['lands']));
    $near = '';
    foreach (mend_places_of($code) as $l) if (in_array((string)$l['landscape'], $lands, true)) { $near = (string)$l['name']; break; }
    $name = (string)q_val('SELECT name FROM creatures WHERE slug = ?', [$c['slug']]);
    return $name === '' ? null : ['slug' => $c['slug'], 'name' => $name, 'near' => $near, 'land' => str_replace('_', ' ', $lands[0])];
}

/** The seen creature is worth its experience twice on its day. */
function rwh_fight_won__morning(array $value, int $uid = 0, array $creature = [], bool $calmed = false): array
{
    try {
        $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        if ($u && ($s = morning_sighting($u)) && $s['slug'] === ($creature['slug'] ?? '') && empty(morning_note($uid, (int)$u['game_day'])['seen']) && ($xp = (int)($creature['xp'] ?? 0)) > 0) {
            morning_note_add($uid, (int)$u['game_day'], ['seen' => true]);
            give_xp($uid, $xp, 'sighting');
            flash('Wren was hoping you’d meet this one. +' . $xp . ' XP more.');
        }
    } catch (Throwable $e) { error_log('morning: ' . $e->getMessage()); }
    return $value;
}

/** What a day of the week has: [icon, line], [] for a plain one. $add = days from today. */
function morning_day_line(array $u, int $add = 0): array
{
    $d = morning_weekday($add);
    if ($d === 7) return ['🎪', $add ? 'market and show' : 'Market day and the show today'];
    if ($add) return match ($d) { 3 => ['🧺', 'somebody will ask for a crop'], 5 => ['🔭', 'Wren goes looking for a creature'], default => [] };
    if ($d === 3 && ($a = morning_ask($u))) return ['🧺', strtok((string)$a['npc']['name'], ' ') . ' is asking for a crop today'];
    if ($d === 5 && ($s = morning_sighting($u))) return ['🔭', (preg_match('/^[aeiou]/i', $s['name']) ? 'An ' : 'A ') . $s['name'] . ' was seen ' . ($s['near'] !== '' ? 'near ' . $s['near'] : 'on a ' . $s['land'] . ' trail') . '. Double XP today.'];
    return [];
}

// ======================= Tomorrow's weather (the lamp of the last region) =======================

/** ['day' => the game day it is for, 'w' => weather, 'at' => the day it was picked, 'on' => it is out now] or []. */
function morning_pick(): array
{
    return (array)(json_decode(setting('morning_pick') ?: '[]', true) ?: []);
}

/** Sleeps until the next pick; 0 = now; -1 = not this gnome's to pick. */
function morning_pick_wait(array $u): int
{
    if (!lamp_power((int)$u['id'], 'SA')) return -1;
    $p = morning_pick();
    return $p ? max(0, MORNING_PICK_EVERY - ((int)$u['game_day'] - (int)$p['at'])) : 0;
}

/** Pick tomorrow's weather. [ok, line]. */
function morning_pick_post(array $u, string $w): array
{
    if (!isset(MORNING_PICKS[$w]) || morning_pick_wait($u) !== 0) return [false, 'The clouds are busy. Ask again another morning.'];
    set_setting('morning_pick', (string)json_encode(['day' => (int)$u['game_day'] + 1, 'w' => $w, 'at' => (int)$u['game_day'], 'on' => false, 'date' => hollow_date_add(gclock_my_date(), 1)]));
    return [true, 'Done. The clouds know what to bring. Tomorrow: ' . strtolower((string)hollow_weather_info($w)['label']) . '.'];
}

/** A new day: the picked weather comes, or goes again. */
function morning_weather_turn(int $day): void
{
    if (!$p = morning_pick()) return;
    if ((int)$p['day'] === $day) { set_setting('weather_force', (string)$p['w']); set_setting('morning_pick', (string)json_encode(['on' => true] + $p)); }
    elseif (!empty($p['on']) && (int)$p['day'] < $day) { set_setting('weather_force', ''); set_setting('morning_pick', (string)json_encode(['on' => false] + $p)); }
}

// ======================= The card =======================

/** Wren's line of the day: one that fits, else any. $c = ['w' => weather, 'ripe' => bool, 'home' => place, 'place', 'goods']. */
function morning_wren(int $uid, int $day, array $c): string
{
    if (($c['home'] ?? '') !== '') return sprintf(MORNING_WREN['home'][0], $c['home']);
    $turn = $day % 7;   // each kind has its own days, so a week never hears a line twice
    if ($turn === 1 && !empty($c['ripe'])) return MORNING_WREN['ripe'][0];
    if ($turn === 3 && isset(MORNING_WREN[$c['w']])) return MORNING_WREN[$c['w']][0];
    if ($turn === 5 && ($c['goods'] ?? '') !== '' && ($c['place'] ?? '') !== '') return sprintf(MORNING_WREN['goods'][0], $c['place'], $c['goods']);
    return MORNING_WREN['any'][$day % count(MORNING_WREN['any'])];
}

/** One button of the card: a link, or a small form when it does something. */
function morning_btn(array $b, string $cls): string
{
    [$label, $href, $post] = $b;
    if ($post === null) return '<a class="btn ' . $cls . '" href="' . e($href) . '">' . e($label) . '</a>';
    $h = '<form method="post" action="' . e($href) . '">' . csrf_field();
    foreach ($post as $k => $v) $h .= '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$v) . '">';
    return $h . '<button class="btn ' . $cls . '">' . e($label) . '</button></form>';
}

/** One chip of the night: picture or icon, words. */
function morning_chip(string $pic, string $text, string $cls = '', string $href = ''): string
{
    $t = $href !== '' ? 'a href="' . e($href) . '"' : 'span';
    return '<li><' . $t . ' class="mc-chip' . ($cls !== '' ? ' ' . $cls : '') . '">' . $pic . '<span>' . e($text) . '</span></' . strtok($t, ' ') . '></li>';
}

/** What the night did, as chips: grew, mended, new. */
function morning_chips(array $u, array $gd, array $note): string
{
    require_once __DIR__ . '/crop_art.php';
    $ico = fn(string $i): string => '<i aria-hidden="true">' . e($i) . '</i>';
    $h = '';
    if ($gd['ripe']) {
        $pics = ''; $says = [];
        foreach (array_slice($gd['ripe'], 0, 3) as $slug => $n) {
            if (($art = crop_art((string)$slug, 4)) !== '') $pics .= '<img src="' . e(url($art)) . '" alt="" width="32" height="32">';
            $says[] = $n . ' ' . g5_many((string)q_val('SELECT name FROM plants WHERE slug = ?', [$slug]), $n);
        }
        $h .= morning_chip($pics ?: $ico('🌱'), implode(', ', $says) . (count($gd['ripe']) > 3 ? ' and more' : '') . ' ripe', 'grew');
    }
    if (!$gd['ripe'] && $gd['soon']) $h .= morning_chip($ico('🌱'), $gd['soon'] . ' ripe after one more sleep' . ($gd['dry'] ? ', once watered' : ''), 'grew');
    if ($gd['pest']) $h .= morning_chip($ico('🐛'), 'Pests on ' . $gd['pest'] . ' bed' . ($gd['pest'] === 1 ? '' : 's'), 'grew');
    $m = (array)($note['mended'] ?? []);
    foreach (array_slice($m, 0, 2) as $line) $h .= morning_chip($ico('🔨'), (string)$line, 'mended');
    if (count($m) > 2) $h .= morning_chip($ico('🔨'), 'and ' . (count($m) - 2) . ' more mended', 'mended');
    if (($to = (int)($note['to'] ?? 0)) > ($from = (int)($note['from'] ?? $to))) {
        $rows = [];
        foreach (level_unlocks_between($from, $to) as $l) foreach ($l as $r) $rows[] = [level_row_icon((string)$r[0]), level_row_text($r, $u)];
        $h .= count($rows) === 1 ? morning_chip($ico($rows[0][0]), $rows[0][1], 'new', $rows[0][1] === 'You can choose a calling' ? url('gnome.php?tab=calling') : '') : morning_chip($ico('✨'), 'Level ' . $to . ($rows ? ': ' . count($rows) . ' new things' : ''), 'new', url('gnome.php?tab=gnome'));
    }
    return $h === '' ? '' : '<ul class="mc-chips">' . $h . '</ul>';
}

/** What the round just did, shown once, with the beds to fill again. '' when there was none. */
function morning_round_html(int $uid, int $day): string
{
    $r = $_SESSION['mc_round'] ?? null;
    unset($_SESSION['mc_round']);
    if (!is_array($r) || $r['uid'] !== $uid || $r['day'] !== $day) return '';
    require_once __DIR__ . '/crop_art.php';
    $h = '';
    foreach (array_slice((array)$r['harvest'], 0, 4) as $row) {
        $slug = (string)($row['crop'] ?? ''); $art = crop_art($slug, 4);
        $h .= morning_chip($art !== '' ? '<img src="' . e(url($art)) . '" alt="" width="32" height="32">' : '', '+' . (int)($row['n'] ?? 0) . ' ' . g5_many((string)(q_val('SELECT name FROM plants WHERE slug = ?', [$slug]) ?: $slug), (int)($row['n'] ?? 0)), 'grew');
    }
    $h = $h === '' ? '' : '<ul class="mc-chips">' . $h . '</ul>';
    $lv = '/^You are level \d+ now!$/';
    $says = (array)$r['msgs'];
    usort($says, fn($a, $b) => preg_match($lv, (string)$b) <=> preg_match($lv, (string)$a));   // a new level before everything else
    foreach (array_slice($says, 0, 3) as $m) $h .= preg_match($lv, (string)$m) ? '<p><b>🎩 ' . e((string)$m) . '</b></p>' : '<p>' . e((string)$m) . '</p>';
    $btns = '';
    if (isset($r['replant']['same'])) $btns .= morning_btn(['Same again', url('gnome.php'), ['do' => 'round', 'replant' => 'same']], 'alt');
    if (isset($r['replant']['turn'])) $btns .= morning_btn(['Turn the beds', url('gnome.php'), ['do' => 'round', 'replant' => 'turn']], 'alt');
    return '<div class="mc-did" role="status">' . $h . ($btns !== '' ? '<div class="mc-btns"><span>Plant again?</span>' . $btns . '</div>' : '') . '</div>';
}

/** The seven days as stones on a string; market, ask and sighting days have their picture. */
function morning_week_html(array $u): string
{
    $d = morning_weekday();
    $h = '<ol class="mc-week" aria-label="Day ' . $d . ' of the week">';
    for ($i = 1; $i <= 7; $i++) $h .= '<li class="' . ($i < $d ? 'past' : ($i === $d ? 'now' : '')) . '">' . ([3 => '🧺', 5 => '🔭', 7 => '🎪'][$i] ?? $i) . '</li>';
    $h .= '</ol>';
    $t = morning_day_line($u); $m = morning_day_line($u, 1);
    $line = trim(($t ? rtrim($t[1], '.') . '. ' : '') . ($m ? 'Tomorrow: ' . $m[1] . '.' : ''));
    if ($line === '') { $n = (7 - $d); $line = $n . ' sleeps to market and show.'; }
    return $h . '<p class="mc-wline">' . e($line) . '</p>';
}

/** The card as HTML, '' when there is none. */
function morning_card(int $uid): string
{
    $u = $uid > 0 ? q_one('SELECT * FROM users WHERE id = ?', [$uid]) : null;
    if (!$u || !rw_on() || !mend_on() || (int)($u['onboarded'] ?? 1) !== 1) return '';
    require_once __DIR__ . '/home_slim.php';
    require_once __DIR__ . '/adventure.php';
    require_once __DIR__ . '/stop_art.php';
    $day = (int)$u['game_day'];
    $note = morning_note($uid, $day);
    $gd = morning_garden($uid);
    $goal = morning_goal($u);
    $s = gclock_state($u);
    $region = hollow_user_region($u);
    $now = hollow_now($region, null, $s);
    $pick = morning_pick();
    $tom = $pick && (int)$pick['day'] === $day + 1 ? hollow_weather_info((string)$pick['w']) : null;
    if (!$tom) { $f = hollow_forecast($region, 2)[1] ?? null; $tom = $f ? ['emoji' => $f['emoji'], 'label' => $f['wlabel']] : null; }
    $hello = $s['hour'] < 12 ? 'Good morning' : ($s['hour'] < 18 ? 'Good afternoon' : 'Good evening');
    $wren = morning_wren($uid, $day, ['w' => (string)$now['weather'], 'ripe' => (bool)$gd['ripe'], 'home' => (string)($note['home'] ?? ''), 'goods' => $goal['goods'],
        'place' => $goal['loc'] ? (string)q_val('SELECT name FROM locations WHERE id = ?', [$goal['loc']]) : '']);

    $h = '<section class="mc-card" aria-labelledby="mc-h"><header class="mc-head"><img class="mc-wren" src="' . e(url('assets/img/ph/npc-wren-thimblewick.png')) . '" alt="Wren" width="56" height="56">'
        . '<h2 id="mc-h">' . e($hello . ', ' . strtok(gnome_name($u), ' ')) . '</h2>'
        . '<p class="mc-wx"><b>Day ' . ($day + 1) . '</b><span><i aria-hidden="true">' . e((string)$now['weather_emoji']) . '</i> ' . e((string)$now['weather_label']) . '</span>'
        . ($tom ? '<small>then <i aria-hidden="true">' . e((string)$tom['emoji']) . '</i> ' . e((string)$tom['label']) . '</small>' : '') . '</p><p class="mc-say">“' . e($wren) . '”</p></header>';

    $did = morning_round_html($uid, $day);
    $h .= $did !== '' ? $did : morning_chips($u, $gd, $note);

    // the one goal; the round is the gold button while the garden needs it
    $round = $gd['due'] && $did === '';
    $h .= '<div class="mc-goal">' . ($goal['pic'] !== '' ? '<img class="mc-pic ' . e($goal['cls']) . '" src="' . e(url($goal['pic'])) . '" alt="" width="480" height="270">' : '')
        . '<div class="mc-gt"><h3>' . e($goal['title']) . '</h3><p>' . e($goal['line']) . '</p>';
    if ($goal['needs']) {
        require_once __DIR__ . '/items.php';
        $h .= '<ul class="mc-needs">';
        foreach (array_slice($goal['needs'], 0, 4) as [$slug, $qty, $have]) {
            $it = q_one('SELECT * FROM items WHERE slug = ?', [$slug]);
            $h .= '<li class="' . ($have >= $qty ? 'ok' : 'no') . '" title="' . e(ucfirst(mend_need_name((string)$slug))) . '">' . ($it ? item_icon($it, 'xs') : '📦') . ' <b>' . min($have, $qty) . '/' . $qty . '</b> <span>' . e(mend_need_name((string)$slug)) . '</span></li>';
        }
        $h .= '</ul>';
    }
    $h .= '</div></div><div class="mc-btns main">';
    if ($round) $h .= morning_btn(['Morning round', url('gnome.php'), ['do' => 'round']], 'gold');
    foreach ($goal['btns'] as $i => $b) $h .= morning_btn($b, !$round && ($i === 0 || !empty($goal['two'])) ? 'gold' : 'alt');
    $h .= '</div>';

    if ($f = morning_friend($uid)) $h .= '<a class="mc-row" href="' . e(url('garden.php')) . '"><img src="' . e(url((string)$f['img'])) . '" alt="" width="32" height="32"><span>' . e((string)$f['line']) . '</span></a>';
    if (empty($goal['wish']) && ($a = morning_ask($u))) {
        $h .= '<div class="mc-row"><i aria-hidden="true">🧺</i><span>' . e(strtok((string)$a['npc']['name'], ' ') . ' has asked for ' . $a['item']['name'] . '. Double hearts today.') . '</span>'
            . ($a['have'] ? morning_btn(['Send one', url('gnome.php'), ['do' => 'mc_ask']], 'alt small') : '') . '</div>';
    }
    if (!empty($goal['wish']) && ($g = morning_rematch($u))) $h .= '<div class="mc-row"><i aria-hidden="true">⚔️</i><span>' . e('The ' . $g['name'] . ' wants another game.') . '</span>' . morning_btn($g['btn'], 'alt small') . '</div>';
    $h .= solo_morning_rows($u);   // last week's show, today's lost letter
    if (morning_pick_wait($u) === 0) {
        $h .= '<div class="mc-row"><span>Tomorrow’s sky is yours to pick</span><form method="post" action="' . e(url('gnome.php')) . '" class="mc-sky">' . csrf_field() . '<input type="hidden" name="do" value="mc_sky">';
        foreach (MORNING_PICKS as $w => $i) $h .= '<button class="btn alt small" name="w" value="' . $w . '" aria-label="' . e((string)hollow_weather_info($w)['label']) . '">' . $i . '</button>';
        $h .= '</form></div>';
    }
    $w = '';
    foreach (array_slice(morning_waits($u), 0, 4) as [$i, $t, , $href]) $w .= morning_chip('<i aria-hidden="true">' . e((string)$i) . '</i>', (string)$t, 'waits', (string)$href);
    return $h . ($w !== '' ? '<ul class="mc-chips">' . $w . '</ul>' : '') . '</section>';
}

/** What waits elsewhere (pots, jars, pals back), without what the card says itself. */
function morning_waits(array $u): array
{
    return array_values(array_filter(home_slim_needs($u)['need'], function (array $n): bool {
        $href = (string)($n[3] ?? '');
        return $href !== '' && !preg_match('/(garden|back|firstweek|festival|daily|world|here|adventure|gnome)\.php/', $href) && !in_array((string)$n[1], ['Today', 'First Week', 'Welcome back!'], true);
    }));
}
