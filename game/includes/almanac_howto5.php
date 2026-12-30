<?php
declare(strict_types=1);
/**
 * How to play, in the Mending Book: 12 short pages (90 words at most, tests/almanac_pages.sh counts) and the word list (glossary.php).
 * A page opens when it starts to matter. Nothing is stored and nothing counts it: help is free.
 */

/** key => [icon, title, when it opens ('' = from the start), text]. Blank line = new paragraph, [b]..[/b] = the words to look for. */
const MBK_HOWTO = [
    'day' => ['☀️', 'Your first day', '', "Clear the rubble at your first village. It cannot go wrong.\n\nPlant your radishes, water them once, and go to bed. Pick them in the morning.\n\nThen put a roof on something. This book always opens at [b]Mending[/b]: it shows the next repair, and what that opens."],
    'plant' => ['🌱', 'Planting and water', '', "Pick a seed, then draw a finger across the beds.\n\nThe seed card says how many [b]sleeps[/b] a crop takes. Nothing you do makes it slower.\n\nOne press waters every dry bed, and costs nothing. A dry crop waits for you. It does not die, it only looks at you."],
    'soil' => ['🤎', 'Soil hearts', 'harvest', "Every bed has up to five [b]hearts[/b]. Three give one more crop. Five give two.\n\nThe same family twice in a row tires a bed. A different family is easier on it. Peas, beans and clover heal it.\n\nCompost gives a heart back, once a sleep."],
    'links' => ['🧺', 'Harvest and links', 'harvest', "Some plants like their neighbours. Hold a seed and the [b]links[/b] light up: one more crop, one sleep less, or no pests.\n\nTwo links count for each crop. A bed that [b]glows[/b] in the morning gives three more, if you pick it yourself.\n\nCorn, a bean and a pumpkin, all touching, are the best of friends. There is a song about it. It is long."],
    'mend' => ['🏮', 'Mending a place', '', "[b]Clear[/b] the rubble. [b]Build[/b] with wood, stone and Petals. [b]Stock[/b] the larder with things you grew. [b]Bring home[/b] whoever is missing.\n\nThree work blocks a day are plenty.\n\nEach step opens something. At 70% the region’s [b]Great Repair[/b] can begin, and at the end of that there is a lamp."],
    'energy' => ['🥣', 'Energy, food and sleep', 'tired', "Walking and mending use [b]energy[/b]. Planting, watering and picking do not.\n\nA snack gives a little, a meal more, a feast half the bar. Three filling meals a day, then you are full.\n\nA bed gives everything back, and a cooked [b]supper[/b] after six gives a bit extra. Camping gives half. At two in the night you fall asleep wherever you are. It’s rarely comfortable."],
    'walk' => ['🥾', 'Walking and finding', 'walk', "Roads go through villages, one leg at a time. Between them, look about: herbs, shells, stones, and now and then something with eyes.\n\nThe right tool finds more. Put your tools on your belt.\n\nA small thing well under your level can be [b]shooed[/b] instead of fought.\n\nOff the road there are hamlets, [b]wonders[/b] and [b]delves[/b]. The map marks what you have found."],
    'board' => ['🧩', 'Puzzle fights: the board', 'fight', "You place [b]one piece[/b] a turn, then the creature does. Its next piece shows as a ghost, so you can block it.\n\nKnob in hole of the same colour makes a [b]link[/b]. A new piece sets off every piece it is linked to.\n\nEmpty its [b]Temper[/b] bar. Charm calms it, Hurt sees it off. Calm pays better."],
    'pieces' => ['🃏', 'Your pieces, and theirs', 'fight', "You start with a few pieces. More come from crops, tools, friends and [b]mended places[/b]. The Puzzle box says where each one is. A [b]Polish[/b] makes one stronger: finish a puzzle, or ask at Jeff’s stall.\n\nA chain of three or more is used up, and hits harder.\n\nFrom round six or so a small creature turns [b]restless[/b] and hits harder too. So do not dawdle."],
    'make' => ['🍲', 'Making and selling', 'craft', "Pick a recipe, and the bench says what is missing.\n\nCook at a hearth: a mended inn has one until you do. Wood and stone become planks and blocks for repairs.\n\nShops pay for nearly anything, but a [b]larder[/b] pays in open roads. Look at what a Stock wants before you sell the lot."],
    'folk' => ['🫖', 'Folk', 'folk', "Say hello. Folk remember it.\n\nEverybody has one thing they [b]love[/b] and a few things they like. Try, and it is written down for you.\n\nFriends give gifts, tell you things, and lend you a bed. Neighbours you bring home stay home, and are seen about."],
    'season' => ['🍂', 'Seasons', 'season', "A week is seven sleeps, and a [b]season[/b] is two weeks.\n\nMost crops like a season best. Out of it they take one sleep more, and the card tells you before you plant.\n\nRye, barley, lentils and kale do not mind winter. Kale does not mind anything."],
];

const MBK_HOWTO_WHEN = [
    'harvest' => 'Opens with your first harvest.', 'tired' => 'Opens when you have slept once.', 'walk' => 'Opens on your first walk.', 'fight' => 'Opens when something with eyes finds you.',
    'craft' => 'Opens when you make something, or have the makings.', 'folk' => 'Opens when you meet somebody.', 'season' => 'Opens in your second week.',
];

/** Has what a page is about begun to matter? */
function mbk_howto_open(array $u, string $when): bool
{
    $uid = (int)$u['id'];
    return match ($when) {
        '' => true,
        'harvest' => (bool)q_val('SELECT 1 FROM user_plant_knowledge WHERE user_id = ? AND knowledge > 0 LIMIT 1', [$uid]),
        'tired' => (int)$u['game_day'] > 1,
        'walk' => (bool)q_val('SELECT 1 FROM expeditions WHERE user_id = ? LIMIT 1', [$uid]),
        'fight' => almanac5_met($uid) !== [],
        'craft' => (bool)q_val('SELECT 1 FROM user_recipes WHERE user_id = ? LIMIT 1', [$uid]),
        'folk' => mbk_folk_met($uid) !== [],
        'season' => (int)$u['game_day'] > 7,
        default => true,
    };
}

function mbk_how(array $u, array $a): array
{
    if ($a['s'] === 'words') return mbk_words($u, max(1, (int)$a['p']));
    $sel = isset(MBK_HOWTO[$a['e']]) ? $a['e'] : 'day';
    $h = '';
    foreach (MBK_HOWTO as $k => [$ic, $t, $when]) {
        $h .= '<a class="mbk-how' . ($k === $sel ? ' on' : '') . (mbk_howto_open($u, $when) ? '' : ' off') . '" href="' . e(mbk_url('how', ['e' => $k])) . '"' . ($k === $sel ? ' aria-current="true"' : '') . '><i aria-hidden="true">' . $ic . '</i><span>' . e($t) . '</span></a>';
    }
    [$ic, $t, $when, $text] = MBK_HOWTO[$sel];
    $r = mbk_head($t) . (mbk_howto_open($u, $when) ? '<div class="mbk-text">' . mbk_paras($text) . '</div>'
        : '<div class="mbk-plate off"><i class="mbk-ico">' . $ic . '</i></div><p class="mbk-p cap">' . e(MBK_HOWTO_WHEN[$when]) . ' No need to read ahead.</p>');
    [$prev, $next] = mbk_around(array_keys(MBK_HOWTO), $sel);
    return ['l' => mbk_head('How to play') . '<div class="mbk-hows">' . $h . '</div>', 'r' => $r . ($sel === 'day' ? mbk_btn(mbk_url('how', ['s' => 'words']), 'Words, A to Z', 'q') : ''),
        'prev' => $prev !== '' ? mbk_url('how', ['e' => $prev]) : '', 'next' => $next !== '' ? mbk_url('how', ['e' => $next]) : mbk_url('how', ['s' => 'words'])];
}

/** Paragraphs with [b] marks as html. */
function mbk_paras(string $text): string
{
    $h = '';
    foreach (preg_split('/\n\s*\n/', trim($text)) as $p) $h .= '<p>' . strtr(nl2br(e(trim($p))), ['[b]' => '<b>', '[/b]' => '</b>', '[i]' => '<i>', '[/i]' => '</i>']) . '</p>';
    return $h;
}

/** The word list, cut into pages by how many lines the words take on a 740 px wide phone. */
function mbk_words(array $u, int $p): array
{
    require_once __DIR__ . '/glossary.php';
    $words = GLOSSARY;
    ksort($words, SORT_NATURAL | SORT_FLAG_CASE);
    $pages = [[]];
    $len = 0;
    foreach ($words as $w => $t) {
        $n = 1.3 + ceil(mb_strlen($t) / 46);
        if ($len + $n > 14) { $pages[] = []; $len = 0; }
        $pages[count($pages) - 1][] = [(string)$w, e($t)];
        $len += $n;
    }
    $spreads = (int)ceil(count($pages) / 2);
    $p = min($p, $spreads);
    $page = fn(int $i): string => isset($pages[$i]) ? mbk_head(implode(' to ', array_unique([mb_substr($pages[$i][0][0], 0, 1), mb_substr(end($pages[$i])[0], 0, 1)]))) . '<dl class="mbk-words">' . implode('', array_map(fn(array $w): string => '<dt>' . e($w[0]) . '</dt><dd>' . $w[1] . '</dd>', $pages[$i])) . '</dl>' : mbk_head('Blank') . '<p class="mbk-p">For words nobody has needed yet.</p>';
    return ['l' => $page(2 * $p - 2), 'r' => $page(2 * $p - 1), 'prev' => $p > 1 ? mbk_url('how', ['s' => 'words', 'p' => $p - 1]) : mbk_url('how', ['e' => 'season']), 'next' => $p < $spreads ? mbk_url('how', ['s' => 'words', 'p' => $p + 1]) : '', 'up' => mbk_url('how')];
}
