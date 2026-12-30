<?php
declare(strict_types=1);
/**
 * Rework: the Story page (journey_view.php sends here while rw_on()). One full screen, three faces:
 *   book.php?ch=Journey                 the chapter that is open now: its goals and one button for the next thing
 *   book.php?ch=Journey&l=all           every letter so far
 *   book.php?ch=Journey&l=p             how it began: three picture cards, swiped or tapped on
 *   book.php?ch=Journey&l=in|out&j=ID   a letter as pages of large text: a chapter's opening, Wren's page when it is done. The first page has at most 60 words and the way on
 *   book.php?ch=Journey&l=h&j=N         a torn letter from before the Quake (mend_letters())
 * A finished chapter's &j=ID opens Wren's page (that is where journey_finish() lands). Letters that were opened are kept in stop_prog, 0, 'story:read'.
 * No script: the pages turn with radio buttons. Styles: assets/journey5.css.
 */

const JOURNEY_PAGE_LINES = 9;      // what fits the smallest sideways phone (740x360) at 20px
const JOURNEY_LINE_CHARS = 43;
const JOURNEY_FIRST_WORDS = 60;    // of a letter's first page; the rest waits behind Read on
const JOURNEY_PAGES_MAX = 9;      // journey5.css has a rule for each

function journey_story(array $u): void
{
    rw_load_modules();   // mend.php
    $l = (string)($_GET['l'] ?? '');
    $ch = journey_story_chapter((int)($_GET['j'] ?? 0));
    $row = $ch ? journey_row((int)$u['id'], $ch) : null;
    if ($l === '' && $row && $row['done_at']) $l = 'out';
    if ($l === 'all') echo journey_letters_html($u);
    elseif ($l === 'p') echo journey_prologue_html($u);
    elseif ($l === 'h' && isset(mend_letters((int)$u['id'])[(int)($_GET['j'] ?? 0)])) echo journey_torn_html($u, (int)$_GET['j']);
    elseif (($l === 'in' && $row) || ($l === 'out' && $row && $row['done_at'])) echo journey_reader_html($u, $l, $ch);
    else echo journey_now_html($u);
}

function journey_story_chapter(int $id): ?array
{
    foreach (journey_chapters() as $c) if ((int)$c['id'] === $id) return $c;
    return null;
}

function journey_story_url(string $l = '', int $chapterId = 0): string
{
    return url('book.php?ch=Journey' . ($l !== '' ? '&l=' . $l : '') . ($chapterId ? '&j=' . $chapterId : ''));
}

/** Chapters of the same region: "Chapter 2 of 3"; '' for the last table, which stands alone. */
function journey_story_no(array $ch): string
{
    if ($ch['slug'] === 'the-long-table') return 'The last chapter';
    $same = array_values(array_filter(journey_chapters(), fn($c) => (int)$c['region_id'] === (int)$ch['region_id'] && $c['slug'] !== 'the-long-table'));
    return 'Chapter ' . (1 + (int)array_search((int)$ch['id'], array_map(fn($c) => (int)$c['id'], $same), true)) . ' of ' . count($same);
}

/** The place a chapter names: its region; the last one, filed under the first region, is set in Mossbottom. */
function journey_story_place(array $ch): string
{
    return $ch['slug'] === 'the-long-table' ? HUB_REGION : (string)$ch['region'];
}

/** The painted scene of the chapter's region, or ''. */
function journey_story_scene(array $ch): string
{
    $f = 'assets/img/scenes/' . ($ch['slug'] === 'the-long-table' ? 'here-town-hub' : 'banner-' . (string)q_val('SELECT code FROM regions WHERE id = ?', [$ch['region_id']])) . '.png';
    return is_file(APP_ROOT . '/' . $f) ? '<img class="scene" src="' . e(url($f)) . '" alt="">' : '';
}

function journey_story_face(string $slug): string
{
    $n = q_one('SELECT * FROM npcs WHERE slug = ?', [$slug]);
    return $n ? '<span class="face">' . npc_portrait($n, 'small') . '</span>' : '';
}

// ------------------------------------------------------------------ letters

/** @return array<string,bool> letters that were opened: "p", "in:slug", "out:slug". */
function journey_read_map(int $uid): array
{
    require_once __DIR__ . '/stops.php';
    return array_fill_keys(stop_prog_get($uid, 0, 'story:read')[1], true);
}

function journey_read_mark(int $uid, string $key): void
{
    $m = journey_read_map($uid);
    if (isset($m[$key])) return;
    $keys = array_merge(array_keys($m), [$key]);
    stop_prog_set($uid, 0, 'story:read', count($keys), $keys);
}

/** Letters this gnome has, in order: [key, l, chapter|null, title, small line]. */
function journey_letters(array $u): array
{
    $out = [['p', 'p', null, 'How it began', 'Wren’s first page']];
    foreach (journey_chapters() as $ch) {
        if (!($row = journey_row((int)$u['id'], $ch))) continue;
        $out[] = ['in:' . $ch['slug'], 'in', $ch, (string)$ch['title'], journey_story_place($ch) . ', a letter'];
        if ($row['done_at']) $out[] = ['out:' . $ch['slug'], 'out', $ch, (string)$ch['title'], journey_story_place($ch) . ($ch['slug'] === 'the-long-table' ? ', the last page' : ', mended')];
    }
    foreach (mend_letters((int)$u['id']) as $n => $h) $out[] = ['half:' . $n . ($h['whole'] ? ':2' : ''), 'h', ['id' => $n], $h['whole'] ? 'A torn letter, whole again' : 'Half a letter', 'From under the rubble'];
    return $out;
}

/** Lines a text takes on the page, an empty line between paragraphs included. */
function journey_letter_lines(string $s): int
{
    $s = (string)preg_replace('/\[\/?[ib]\]/', '', $s);
    return array_sum(array_map(fn(string $l): int => max(1, (int)ceil(mb_strlen($l) / JOURNEY_LINE_CHARS)), explode("\n", $s)));
}

/**
 * A letter cut into pages at paragraph ends, or at sentence ends when that would leave a page half empty.
 * [i] and [b] that run over a cut are closed and opened again.
 * @return string[]
 */
function journey_letter_pages(string $text, int $max = JOURNEY_PAGE_LINES, int $first = 0): array
{
    $pages = []; $cur = '';
    $fits = function (string $s) use (&$pages, $max, $first): bool { return journey_letter_lines($s) <= ($pages || !$first ? $max : $first) && ($pages || !$first || journey_words($s) <= JOURNEY_FIRST_WORDS); };
    foreach (preg_split('/\n\s*\n/', trim($text)) as $para) {
        if ($cur !== '' && $fits($cur . "\n\n" . $para)) { $cur .= "\n\n" . $para; continue; }
        if ($cur !== '' && journey_letter_lines($cur) > $max / 2 && $fits($para)) { $pages[] = $cur; $cur = $para; continue; }
        foreach (preg_split('/[.!?…]”?(?:\[\/i\])?\K\s+(?=\S)/u', $para) as $i => $part) {
            $next = $cur === '' ? $part : $cur . ($i ? ' ' : "\n\n") . $part;
            if ($cur !== '' && !$fits($next)) { $pages[] = $cur; $next = $part; }
            $cur = $next;
        }
    }
    if ($cur !== '') $pages[] = $cur;
    foreach (['i', 'b'] as $tag) {
        $open = false;
        foreach ($pages as &$p) {
            if ($open) $p = "[$tag]" . $p;
            $open = substr_count($p, "[$tag]") > substr_count($p, "[/$tag]");
            if ($open) $p .= "[/$tag]";
        }
        unset($p);
    }
    return $pages;
}

/** The pages of a letter. The first is short, and leaves room for what came with it. */
function journey_reader_pages(string $text, bool $gifts): array
{
    return journey_letter_pages($text, JOURNEY_PAGE_LINES, JOURNEY_PAGE_LINES - ($gifts ? 2 : 0));
}

function journey_words(string $s): int
{
    return count(preg_split('/\s+/u', trim((string)preg_replace('/\[\/?[ib]\]/', '', $s)), -1, PREG_SPLIT_NO_EMPTY));
}

/** What a finished chapter gave, as plain words. */
function journey_story_gifts(array $ch): array
{
    $out = [];
    if ((int)$ch['reward_xp'] > 0) $out[] = number_format((int)$ch['reward_xp']) . ' XP';
    if ((int)$ch['reward_coins'] > 0) $out[] = money_txt((int)$ch['reward_coins']);
    if ($ch['reward_item_slug'] && ($n = q_val('SELECT name FROM items WHERE slug = ?', [$ch['reward_item_slug']]))) $out[] = ((int)$ch['reward_qty'] > 1 ? (int)$ch['reward_qty'] . ' ' : '') . $n;
    if ($ch['reward_title']) $out[] = 'Title: ' . $ch['reward_title'];
    return $out;
}

/** Where the last page of a letter leads: [address, label]. */
function journey_reader_next(array $u, string $l, ?array $ch = null): array
{
    if ($ch && $l === 'out' && $ch['slug'] === 'the-long-table') return [url('villagers.php?tab=table'), 'Sit down at the table', true];
    $cur = $l !== 'in' ? journey_current($u) : null;
    if ($cur && !isset(journey_read_map((int)$u['id'])['in:' . $cur['slug']])) return [journey_story_url('in', (int)$cur['id']), $l === 'p' ? 'Read on' : 'Next: ' . $cur['title']];
    return [journey_story_url(), $l === 'in' ? 'See what needs doing' : 'Back to the story'];
}

function journey_reader_html(array $u, string $l, ?array $ch): string
{
    journey_read_mark((int)$u['id'], $l . ':' . $ch['slug']);
    $text = ($l === 'in' ? (string)$ch['intro'] : journey_v2_letter($u, $ch));
    $gifts = $l === 'out' ? journey_story_gifts($ch) : [];
    return journey_sheet_html(journey_story_scene($ch), journey_story_place($ch), (string)$ch['title'], journey_reader_pages($text, (bool)$gifts), $gifts, journey_reader_next($u, $l, $ch));
}

/** A torn letter from under the rubble. */
function journey_torn_html(array $u, int $n): string
{
    $h = mend_letters((int)$u['id'])[$n];
    journey_read_mark((int)$u['id'], 'half:' . $n . ($h['whole'] ? ':2' : ''));
    $text = $h['text'] . ($h['whole'] ? '' : "\n\n[i]Somebody still has the other half at home.[/i]");
    return journey_sheet_html('<img class="scene" src="' . e(url('assets/img/scenes/banner-NA.png')) . '" alt="">', 'From before the Quake', $h['whole'] ? 'Whole again' : 'Half a letter', journey_reader_pages($text, false), [], [journey_story_url('all'), 'Back to the letters'], false);
}

/** A letter as pages. The first carries the way on, so nobody has to read the rest; the last letter of all keeps it for its last page. $next = [address, label, keep]. */
function journey_sheet_html(string $scene, string $small, string $title, array $pages, array $gifts, array $next, bool $wren = true): string
{
    $pages = array_slice($pages, 0, JOURNEY_PAGES_MAX);
    $n = count($pages);
    [$href, $label] = $next;
    $keep = !empty($next[2]);
    $h = '<div class="st5 st5-read">';
    for ($i = 1; $i <= $n; $i++) $h .= '<input type="radio" name="lp" class="lpr" id="lp' . $i . '" aria-label="Page ' . $i . ' of ' . $n . '"' . ($i === 1 ? ' checked' : '') . '>';
    $h .= '<div class="sheet"><div class="s5side">' . $scene . ($wren ? journey_story_face('wren-thimblewick') : '') . '<h2><small>' . e($small) . '</small>' . e($title) . '</h2>'
        . '<a class="shut" href="' . e(journey_story_url()) . '" aria-label="Close the letter">' . "\u{2715}" . '</a></div>';
    foreach ($pages as $i => $p) {
        $no = $i + 1;
        $h .= '<section class="lp lp' . $no . '"><' . ($no < $n ? 'label for="lp' . ($no + 1) . '"' : 'div') . ' class="txt">' . format_text($p) . ($gifts && $no === 1 ? '<p class="gifts"><span>' . implode('</span><span>', array_map('e', $gifts)) . '</span></p>' : '') . '</' . ($no < $n ? 'label' : 'div') . '>'
            . '<div class="turn">' . ($no < $n ? '<label class="b5' . ($keep ? '' : ' plain') . '" for="lp' . ($no + 1) . '">Read on</label>' : ($n > 1 ? '<label class="b5 plain" for="lp1">From the top</label>' : '<span class="b5 none"></span>'))
            . ($n > 1 ? '<span class="dots" aria-hidden="true">' . str_repeat('<i></i>', $i) . '<i class="on"></i>' . str_repeat('<i></i>', $n - $no) . '</span>' : '')
            . ($keep && $no < $n ? '<span class="b5 none"></span>' : '<a class="b5 go" href="' . e($href) . '">' . e($label) . '</a>') . '</div></section>';
    }
    return $h . '</div></div>';
}

/** How it began, on three cards of at most 30 words: [picture, title, words]. */
function journey_prologue_cards(): array
{
    return [
        ['town', 'The Big Quake', 'Ages ago something bellowed in the depths, and an earthquake tore through every region. Roofs came down, towns scattered, and every lamp went out.'],
        ['thread', 'The Long Quiet', 'Under every road runs a glowing thread. That night it snapped. Folk stopped visiting, and got used to eating on their own, which is the saddest part of all.'],
        ['trowel', 'A clean page', 'This morning a new gnome woke up in the toadstool, with mud on both knees and a trowel. I have sharpened my pencil, because I feel hopeful again.'],
    ];
}

function journey_prologue_html(array $u): string
{
    require_once __DIR__ . '/here_view.php'; require_once __DIR__ . '/stop_art.php';
    journey_read_mark((int)$u['id'], 'p');
    [$href, $label] = journey_reader_next($u, 'p');
    $home = q_one("SELECT * FROM locations WHERE slug = 'v-na-1-1'") ?: [];
    $town = '';
    if ($home) {
        $k = here_kind($home);
        $town = 'assets/img/scenes/' . stop_art_scene((here_layout_find(here_layouts_all(), $k, (string)$home['landscape'], (string)$home['slug'], here_layout_ctx($home, $k)) ?: ['generic'])[0], 'ruin');
    }
    $img = fn(string $f, string $cls = 'back'): string => '<img class="' . $cls . '" src="' . e(url($f)) . '" alt="">';
    $pic = [
        'town' => $img($town !== '' && is_file(APP_ROOT . '/' . $town) ? $town : 'assets/img/scenes/here-town-na-ruin.png'),
        'thread' => $img('assets/img/scenes/stage-forest.png') . '<svg class="thr" viewBox="0 0 480 270" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><path class="g" d="M-10 212 C60 190 96 236 160 214 S214 196 224 206"/><path class="t" d="M-10 212 C60 190 96 236 160 214 S214 196 224 206"/><path class="d" d="M262 222 C300 236 344 196 396 210 S460 226 490 206"/>'
            . '<g class="sp"><rect x="226" y="196" width="5" height="5"/><rect x="236" y="206" width="4" height="4"/><rect x="232" y="184" width="3" height="3"/><rect x="246" y="194" width="3" height="3"/></g></svg>',
        'trowel' => $img('assets/img/scenes/here-town-hub.png') . '<span class="halo"></span>' . $img('assets/img/ph/worn-trowel.png', 'thing'),
    ];
    $cards = journey_prologue_cards(); $n = count($cards);
    $h = '<div class="st5 st5-pro"><a class="shut" href="' . e(journey_story_url()) . '" aria-label="Close">' . "\u{2715}" . '</a><div class="reel" tabindex="0" aria-label="How it began, ' . $n . ' cards">';
    foreach ($cards as $i => [$k, $title, $text]) {
        $h .= '<section class="lpc is-' . $k . '" id="pc' . ($i + 1) . '">' . $pic[$k] . '<div class="cap"><div><h2>' . e($title) . '</h2><p>' . e($text) . '</p></div>'
            . '<div class="nx"><span class="dots" aria-hidden="true">' . str_repeat('<i></i>', $i) . '<i class="on"></i>' . str_repeat('<i></i>', $n - $i - 1) . '</span>'
            . ($i + 1 < $n ? '<a class="b5 go" href="#pc' . ($i + 2) . '">Next</a>' : '<a class="b5 go" href="' . e($href) . '">' . e($label) . '</a>') . '</div></div></section>';
    }
    return $h . '</div></div>';
}

function journey_letters_html(array $u): string
{
    $read = journey_read_map((int)$u['id']);
    $h = '<div class="st5 st5-all"><div class="top"><h2>Letters from Wren</h2><a class="b5" href="' . e(journey_story_url()) . '">Back to the story</a></div><div class="list">';
    foreach (journey_letters($u) as [$key, $l, $ch, $title, $small]) {
        $h .= '<a class="let' . (isset($read[$key]) ? '' : ' new') . '" href="' . e(journey_story_url($l, $ch ? (int)$ch['id'] : 0)) . '">'
            . '<img src="' . e(url('assets/img/ico/ico-' . ($l === 'in' ? 'envelope' : ($l === 'h' ? 'scroll' : 'book-open')) . '.png')) . '" alt="" width="32" height="32"><span><b>' . e($title) . '</b><small>' . e($small) . '</small></span>' . (isset($read[$key]) ? '' : '<em>New</em>') . '</a>';
    }
    return $h . '</div></div>';
}

// ------------------------------------------------------------------ the chapter that is open now

/**
 * One goal of a chapter for the page: ['label', 'sub', 'now', 'goal', 'unit', 'done', 'do' => [action, button]|null, 'go' => [address, words]].
 * $p is the gnome's row of the step (journey_v2_progress).
 */
function journey_goal(array $u, array $ch, array $task, ?array $p): array
{
    [$t, $now, $goal, $done] = $task;
    $sp = journey_v2_spec((string)$t['spec']);
    $g = ['id' => (int)$t['id'], 'label' => (string)preg_replace('/\s*\(\d+ stages\)$/', '', (string)$t['label']), 'sub' => '', 'now' => (int)$now, 'goal' => (int)$goal,
        'unit' => isset($sp['pct']) ? '%' : '', 'done' => (bool)$done, 'do' => null, 'go' => [url('world.php'), 'Open the map']];
    if ($done) return $g;
    if ($t['kind'] === 'plant') $g['go'] = [url('garden.php'), 'To the garden'];
    if ($t['kind'] === 'mend') {
        $g['go'] = [url('mending.php'), isset($sp['lamps']) || isset($sp['great']) ? 'See how it stands' : 'Find a place to mend'];
        if (isset($sp['great']) && !mend_great_open((int)$u['id'], mend_code((int)$ch['region_id']))) $g['sub'] = 'Can start at ' . MEND_GREAT_AT . '% mended';
    }
    if ($t['kind'] === 'stage' || ($t['kind'] === 'deliver' && !journey_v2_is_hello('deliver', (string)$t['spec']))) {
        [$have, $need] = journey_goal_hands($u, (string)$t['spec']);
        if ($have < $need) $g = ['now' => $have, 'goal' => $need, 'sub' => $need > 1 ? 'Meals or feasts. A snack won’t do' : 'Cook one first', 'go' => [craft_url('cooking'), 'To the kitchen']] + $g;
        elseif ($t['kind'] === 'stage') $g['do'] = ['hand_in', 'Put them on the table'];
        elseif ($need === 1) $g['sub'] = 'You have one with you';
    }
    if ($t['kind'] !== 'stage' && ($act = journey_v2_action($u, $ch, $t, $p)) && $act['button'] !== '') $g['do'] = ['step', (string)preg_replace('/^[^\p{L}]+/u', '', $act['button'])];
    if ($t['kind'] === 'deliver' && !$g['do'] && $g['sub'] !== 'Cook one first' && ($to = (int)q_val('SELECT id FROM locations WHERE name = ?', [(string)($sp['to'] ?? '')]))) $g['go'] = [url('world.php?go=' . $to), 'Walk to the Market'];
    if ($t['kind'] === 'defeat' && isset($sp['creature']) && ($c = q_one('SELECT * FROM creatures WHERE slug = ?', [$sp['creature']]))) {
        require_once __DIR__ . '/mend_view.php';
        [$way, $to] = mend_creature_way((int)$u['id'], $c, mend_code((int)$ch['region_id']));
        if ($to) $g['go'] = [url('world.php?go=' . $to), 'Look ' . $way];
    }
    if ($t['kind'] === 'defeat' && journey_v2_alt($t)) $g['sub'] = $g['do'] ? 'You can use your dishes for this instead' : 'Or bring ' . journey_goal_alt($ch, $t);
    return $g;
}

/** Things a step asks for, in one count: [have, need]. */
function journey_goal_hands(array $u, string $spec): array
{
    $have = 0; $need = 0;
    foreach (journey_need_status($u, $spec) as [, $n, $h]) { $need += (int)$n; $have += min((int)$n, (int)$h); }
    return [$have, max(1, $need)];
}

/** The second way of a step in a few words: "2 home-cooked dishes to the Maplewold Market". */
function journey_goal_alt(array $ch, array $t): string
{
    $spec = (string)journey_v2_alt($t)[1];
    return str_replace([' × home-cooked meals', ' to The '], [' home-cooked dishes', ' to the '], journey_v2_deliver_text($ch, $spec));
}

/** @return array<int,array> the goals of a chapter in order. */
function journey_goals(array $u, array $ch, array $st): array
{
    $prog = journey_v2_progress((int)$u['id'], (int)$ch['id']);
    return array_map(fn(array $task): array => journey_goal($u, $ch, $task, $prog[(int)$task[0]['id']] ?? null), $st['tasks']);
}

/** A button that posts to journey.php. */
function journey_story_form(int $chapterId, string $do, int $task, string $label, string $cls = 'b5', string $back = ''): string
{
    return '<form method="post" action="' . e(url('journey.php')) . '">' . csrf_field() . '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="ch" value="' . $chapterId . '">'
        . '<input type="hidden" name="t" value="' . $task . '"><input type="hidden" name="back" value="' . e($back) . '"><button class="' . e($cls) . '">' . e($label) . '</button></form>';
}

function journey_goal_html(array $ch, array $g): string
{
    $count = !$g['done'] && $g['goal'] > 1 ? '<span class="cnt"><progress max="' . $g['goal'] . '" value="' . $g['now'] . '"></progress><b>' . $g['now'] . ' of ' . $g['goal'] . $g['unit'] . '</b></span>' : '';
    $in = '<span class="tick" role="img" aria-label="' . ($g['done'] ? 'Done' : 'To do') . '"></span><span class="what"><b>' . e($g['label']) . '</b>' . ($g['sub'] !== '' ? '<small>' . e($g['sub']) . '</small>' : '') . $count . '</span>';
    if ($g['done']) return '<li class="goal done">' . $in . '</li>';
    if ($g['do']) return '<li class="goal can">' . $in . journey_story_form((int)$ch['id'], $g['do'][0], $g['id'], $g['do'][1], 'b5 small') . '</li>';
    return '<li class="goal"><a href="' . e($g['go'][0]) . '" title="' . e($g['go'][1]) . '">' . $in . '<span class="arr" aria-hidden="true"></span></a></li>';
}

/** The one big button: the finish, an unread letter, or the next goal. */
function journey_now_button(array $u, array $ch, array $st, array $goals): string
{
    $id = (int)$ch['id'];
    if ($st['complete']) return journey_story_form($id, 'finish', 0, 'Open Wren’s page', 'b5 go');
    $read = journey_read_map((int)$u['id']);
    if (!isset($read['p'])) return '<a class="b5 go" href="' . e(journey_story_url('p')) . '">Read how it began</a>';
    if (!isset($read['in:' . $ch['slug']])) return '<a class="b5 go" href="' . e(journey_story_url('in', $id)) . '">Read Wren’s letter</a>';
    $open = array_values(array_filter($goals, fn($g) => !$g['done']));
    foreach ($open as $g) if ($g['do']) return journey_story_form($id, $g['do'][0], $g['id'], $g['do'][1], 'b5 go');
    return $open ? '<a class="b5 go" href="' . e($open[0]['go'][0]) . '">' . e($open[0]['go'][1]) . '</a>' : '';
}

/** Five lanterns and the table: lit when the region's lamp is, three pips for its chapters. Places not seen yet have no name. */
function journey_lamps_html(array $u): string
{
    $uid = (int)$u['id'];
    $h = '<div class="lamps">';
    foreach (R5 as $code) {
        $r = q_one('SELECT id, gnomish_name FROM regions WHERE code = ?', [$code]);
        if (!$r) continue;
        $seen = (bool)q_val('SELECT 1 FROM region_visits WHERE user_id = ? AND region_id = ?', [$uid, (int)$r['id']]);
        $lit = mend_lamp_lit($uid, $code);
        $pips = '';
        foreach (journey_chapters() as $c) if ((int)$c['region_id'] === (int)$r['id'] && $c['slug'] !== 'the-long-table') $pips .= '<i' . ((journey_row($uid, $c)['done_at'] ?? null) ? ' class="on"' : '') . '></i>';
        $name = $seen ? (string)preg_replace('/^.* /', '', (string)$r['gnomish_name']) : 'Dark';
        $h .= '<span class="lamp' . ($lit ? ' lit' : '') . ($seen ? '' : ' far') . '"><img src="' . e(url('assets/img/ph/tin-lantern.png')) . '" alt="' . ($lit ? 'Lit' : 'Not lit') . '" width="32" height="32"><span><b>' . e($name) . '</b><span class="pips">' . $pips . '</span></span></span>';
    }
    return $h . '</div>';
}

function journey_now_html(array $u): string
{
    $ch = journey_current($u);
    $new = count(array_filter(journey_letters($u), fn($l) => !isset(journey_read_map((int)$u['id'])[$l[0]])));
    $h = '<div class="st5 st5-now"><div class="s5book">' . ($ch ? journey_now_open($u, $ch) : journey_now_between($u)) . '</div><nav class="s5shelf">' . journey_lamps_html($u)
        . '<a class="b5 plain" href="' . e(journey_story_url('all')) . '">Letters' . ($new ? ' <em>' . $new . '</em>' : '') . '</a><a class="b5 plain" href="' . e(url('book.php?ch=Contents')) . '">Almanac</a></nav></div>';
    return $h;
}

function journey_now_open(array $u, array $ch): string
{
    $st = journey_v2_status($u, $ch);
    $goals = journey_goals($u, $ch, $st);
    return '<div class="s5left">' . journey_story_scene($ch) . journey_story_face((string)$ch['npc_slug']) . '<h2><small>' . e(journey_story_place($ch)) . '</small>' . e((string)$ch['title']) . '<small>' . e(journey_story_no($ch)) . '</small></h2></div>'
        . '<div class="s5right"><ul>' . implode('', array_map(fn($g) => journey_goal_html($ch, $g), $goals)) . '</ul>' . journey_now_button($u, $ch, $st, $goals) . '</div>';
}

/** No chapter is open: the next region waits, or the story is told. */
function journey_now_between(array $u): string
{
    $next = journey_next_locked($u);
    $all = journey_chapters();
    $ch = $next ?: end($all);
    $where = preg_replace('/^The /', 'the ', (string)$ch['region']);
    $h = '<div class="s5left">' . journey_story_scene($ch) . journey_story_face($next ? 'wren-thimblewick' : (string)$ch['npc_slug']) . '<h2>' . ($next ? '<small>Next</small>' . e((string)$ch['region']) : '<small>The last page</small>' . e((string)$ch['title'])) . '</h2></div><div class="s5right"><p class="say">';
    if (!$next) {
        $dark = 0;
        foreach (R5 as $code) foreach (mend_places_of($code) as $id => $loc) if (count(mend_done_map((int)$u['id'], [$id])[$id] ?? []) < mend_place($loc)['steps']) $dark++;
        return $h . 'All five lamps are lit and everybody has a chair. ' . ($dark ? ($dark === 1 ? 'One place still wants' : $dark . ' places still want') . ' a bit of mending. There is no hurry now.' : 'Every last place is mended. You can put the hammer down and have a rest.') . '</p>'
            . '<a class="b5" href="' . e(url('villagers.php?tab=table')) . '">Sit down at the Long Table</a><a class="b5 plain" href="' . e(journey_story_url('out', (int)$ch['id'])) . '">Read the last page again</a></div>';
    }
    return $h . 'The road to ' . e($where) . ' is open. Wren has gone on ahead with the book.</p>'
        . (($t = mend_town(mend_code((int)$ch['region_id']))) ? '<a class="b5 go" href="' . e(url('world.php?go=' . (int)$t['id'])) . '">Walk to ' . e($where) . '</a>' : '<a class="b5 go" href="' . e(url('world.php')) . '">Open the map</a>') . '</div>';
}

// ------------------------------------------------------------------ for the Here page and the markets

/** The story's buttons that can be pressed at this place (say hello, hand over a dish), or ''. $back = a page journey.php may return to. */
function journey_here_html(array $u, array $loc, string $back = ''): string
{
    if (!rw_on() || !journey_v2_on()) return '';
    rw_load_modules();
    if (!($ch = journey_current($u)) || (int)$ch['region_id'] !== (int)$loc['region_id']) return '';
    $h = '';
    foreach (journey_goals($u, $ch, journey_v2_status($u, $ch)) as $g) if (!$g['done'] && $g['do'] && $g['do'][0] === 'step') $h .= journey_story_form((int)$ch['id'], 'step', $g['id'], $g['do'][1], 'btn gold jhere', $back);
    return $h;
}
