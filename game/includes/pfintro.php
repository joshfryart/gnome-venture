<?php
declare(strict_types=1);
/**
 * 2.7.57 Puzzle combat intro: a short card of 4 steps, shown the first time a player opens the Puzzle box or starts a puzzle fight (whichever comes first),
 * and the same text on the Puzzle box's "How it works" tab. Seen flag per player on the server: table pf_intro (made on first use, SQLite and MySQL).
 * No inline script or style (CSP): assets/pfintro.js steps through the card and sends the "seen" form; without script the steps show one under the other
 * and the form posts to puzzlebox.php (do=pfi_seen). CSS: the .pfi block in assets/pfv1.css.
 * In the five regions no card comes before the board: the first fight itself is the lesson (the script at the end of this file) and the card only opens from Help.
 */

function pfi_ensure(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try { db()->exec('CREATE TABLE IF NOT EXISTS pf_intro (user_id INTEGER NOT NULL PRIMARY KEY, seen_at VARCHAR(20) NULL)'); return $ok = true; }
    catch (Throwable $e) { return $ok = false; }
}

/** Has this player closed the intro? (true when the table cannot be made: never nag on a broken install) */
function pfi_seen(int $uid): bool
{
    if (!pfi_ensure()) return true;
    try { return (bool)q_val('SELECT 1 FROM pf_intro WHERE user_id = ?', [$uid]); } catch (Throwable $e) { return true; }
}

function pfi_mark(int $uid): void
{
    if (!pfi_ensure() || pfi_seen($uid)) return;
    try { db_insert('pf_intro', ['user_id' => $uid, 'seen_at' => gmdate('Y-m-d H:i:s')]); } catch (Throwable $e) { /* a second tab got there first */ }
}

/** The four steps: [key, title, icon (assets/img/...), lines]. Plain words, short sentences. */
function pfi_steps(): array
{
    if (rw_on()) return pfi_steps5();
    return [
        ['box', 'Your Puzzle box', 'ico/ico-jigsaw-box.png', [
            'The Puzzle box holds the pieces you take into a fight.',
            'Kit: your own pieces. Each one hurts, guards, heals, charms or plays a trick. You choose which ones come along.',
            'Belt: tools you carry. A tool adds a piece and wears down as you use it.',
            'Pals: friends who come with you. Each pal adds a piece of its own.',
        ]],
        ['fight', 'How a fight works', 'ico/ico-link.png', [
            'You and the creature take turns placing jigsaw pieces on the board.',
            'When two edges fit, the pieces link into a chain.',
            'Place a piece and its chain fires: it hurts the creature, guards you, heals you or charms it.',
            'Weather pieces, like sun, rain and bramble, also land on the board. They change what a chain does.',
            'The creature has a guard meter. Its guard soaks up your hits first.',
            'Hurt and charm fill its Yield bar. When the bar is full, you win. More charm than hurt and you win it over.',
        ]],
        ['codex', 'The Creature Codex', 'ico/ico-book-open.png', [
            'The Codex is a tab in the Puzzle box. It lists every creature.',
            'A creature shows up once you meet it in a fight.',
            'Its pieces fill in as it plays them on the board.',
            'Win once and you learn what it is.',
        ]],
        ['deck', 'Change your deck', 'ico/ico-pencil.png', [
            'Open the Puzzle box from the menu (Hobbies) or from My Gnome.',
            'Tap a piece to pack it or take it out.',
            'Before a fight you can swap pieces too, unless Auto deck is on.',
            'Your deck is locked while a fight is on.',
        ]],
    ];
}

/** The steps as list items (shared by the card and the tab). */
function pfi_steps_html(bool $card): string
{
    $h = ''; $n = count(pfi_steps());
    foreach (pfi_steps() as $i => [$k, $title, $icon, $lines]) {
        $h .= '<li class="pfi-step" data-step="' . $i . '" id="pfi-' . ($card ? 'c' : 't') . '-' . $k . '"><div class="pfi-ic"><img src="' . e(url('assets/img/' . $icon)) . '" width="48" height="48" alt="" decoding="async"></div>'
            . '<div class="pfi-tx"><h3>' . ($card ? '<span class="pfi-n">' . ($i + 1) . ' of ' . $n . '</span>' : '') . e($title) . '</h3>';
        if ($k === 'fight') $h .= '<p class="pfi-types" aria-hidden="true">' . implode('', array_map(fn($t) => '<img src="' . e(url('assets/img/pfight/ico-' . $t . '-s.png')) . '" width="24" height="24" alt="">', ['hurt', 'guard', 'heal', 'charm'])) . '<img src="' . e(url('assets/img/ico/ico-sun-rain.png')) . '" width="24" height="24" alt=""></p>';
        $h .= '<ul>' . implode('', array_map(fn($l) => '<li>' . e($l) . '</li>', $lines)) . '</ul></div></li>';
    }
    return $h;
}

/**
 * The first-time card ('' once seen, for a guest, or when the table is missing). $back: where the no-script form returns to (puzzlebox | adventure).
 * $keep = true: once seen, the card is still sent, hidden (the fight's help sheet opens it again).
 * Not modal for the page under it: a close (Skip, Done, Esc, a tap outside) hides it and the page goes on as it was.
 */
function pfi_card_html(array $u, string $back = 'puzzlebox', bool $keep = false): string
{
    if (is_guest($u)) return '';
    $seen = rw_on() || setting('pfight_intro') === '0' || pfi_seen((int)$u['id']);   // the admin switch: Off = it never opens by itself
    if ($seen && !$keep) return '';   // $keep: a fight page carries the card hidden, so the help sheet can open it again in place
    $n = count(pfi_steps());
    return '<div class="pfi" id="pfi" data-n="' . $n . '"' . ($seen ? ' data-seen="1" hidden' : '') . '><div class="pfi-bg" data-pfi-x="1" aria-hidden="true"></div>'
        . '<section class="pfi-card" role="dialog" aria-modal="false" aria-labelledby="pfi-h" tabindex="-1">'
        . '<div class="pfi-head"><span class="pfi-chest" aria-hidden="true"><img src="' . e(url('assets/img/chest-body.png')) . '" width="40" height="40" alt=""><img src="' . e(url('assets/img/chest-lid.png')) . '" width="40" height="40" alt=""></span><h2 id="pfi-h">Puzzle combat in 4 steps</h2></div>'
        . '<ol class="pfi-steps">' . pfi_steps_html(true) . '</ol>'
        . '<p class="pfi-dots" aria-hidden="true">' . str_repeat('<i></i>', $n) . '</p>'
        . '<form method="post" action="' . e(url('puzzlebox.php')) . '" class="pfi-act" data-noajax="1">' . csrf_field() . '<input type="hidden" name="do" value="pfi_seen"><input type="hidden" name="back" value="' . e($back === 'adventure' ? 'adventure' : 'puzzlebox') . '">'
        . '<button type="submit" class="btn ghost pfi-skip" name="skip" value="1">Skip</button><button type="button" class="btn ghost pfi-prev" hidden>Back</button><button type="button" class="btn primary pfi-next" hidden>Next</button><button type="submit" class="btn primary pfi-done">Got it</button></form>'
        . '<p class="pfi-foot">Read it again any time: Puzzle box, <a href="' . e(url('puzzlebox.php?t=how')) . '">How it works</a>.</p>'
        . '</section></div><script src="' . e(url('assets/pfintro.js?v=' . APP_VERSION)) . '" data-rerun defer></script>';
}

/** The "How it works" tab of the Puzzle box: the same text, all steps open. */
function pfi_tab_html(): string
{
    return '<section class="pfi-page" aria-labelledby="pfi-th"><h3 id="pfi-th" class="pfi-title' . (rw_on() ? ' visually-hidden' : '') . '">How puzzle combat works</h3><ol class="pfi-steps pfi-all">' . pfi_steps_html(false) . '</ol></section>';
}

/** The same four steps in the rules of the five regions. */
function pfi_steps5(): array
{
    return [
        ['fight', 'How a fight works', 'ico/ico-link.png', [
            'You place one piece a turn. Then it goes. Then the sky.',
            'A knob clicks into a hole of the same shape. Linked pieces fire together.',
            'Three or more in a chain hit harder. Then they are used up.',
            'The ghost shows its next move. Fill that spot to block it.',
            'Hurt and Charm both empty its Temper. At 0 you win.',
            'More Charm than Hurt and it is Calmed, which pays better.',
        ]],
        ['sky', 'What the sky drops', 'ico/ico-sun-rain.png', [
            'Sun doubles the chain it is in. Rain guards you, Spring heals you.',
            'Bramble hurts the other side. Tremor knocks its pieces off.',
            'Thorns hurt whoever links them. Mud makes its neighbours weaker.',
            'Wind pushes one piece along.',
            'These work for the creature too, when its chain runs through them.',
        ]],
        ['box', 'Your Puzzle box', 'ico/ico-jigsaw-box.png', [
            'Kit: your own pieces. You choose which ones come along.',
            'Belt: tools you carry. Each adds a piece and wears as you play it.',
            'Pals: friends who come with you. Each adds a piece of its own.',
        ]],
        ['deck', 'Change your deck', 'ico/ico-pencil.png', [
            'Tap a piece to pack it or take it out.',
            'New pieces come from mended places and from creatures you calm.',
            'Your deck is locked while a fight is on.',
        ]],
        ['codex', 'Creatures', 'ico/ico-book-open.png', [
            'The Mending Book keeps a page for every creature you meet.',
            'Its pieces fill in as it plays them on the board.',
        ]],
    ];
}

/* ---------------- the scripted first fight: the puzzle, taught one idea a turn ---------------- */

/**
 * The lesson, turn by turn: the hand, the cell your piece goes to, the words before and after it is placed, and where the creature's Nip lands next (its answer when that cell is taken).
 * It runs on the real rules and the real edges; only the draw and the creature's choices are fixed. A turn with no cell is the player's own.
 */
const PFI_SCRIPT = [
    1 => ['hand' => ['Swing'], 'cell' => [1, 1], 'text' => 'Tap Swing. Put it here.', 'put' => 'Good. Now end your turn.', 'foe' => [0, 1]],
    2 => ['hand' => ['Charm'], 'cell' => [2, 1], 'text' => 'Purple knob, purple hole. Link them and both fire.', 'put' => 'Click! Both will fire.', 'foe' => [1, 0]],
    3 => ['hand' => ['Dodge'], 'cell' => [0, 0], 'text' => 'See its ghost? Its {n} lands there next. Put Dodge on it.', 'put' => 'Blocked! It has to think again.', 'foe' => [0, 0], 'alt' => [0, 2]],
    4 => ['hand' => ['Charm', 'Swing', 'Rest', 'Dodge', 'Jab'], 'cell' => null, 'text' => 'Your turn, all yours. Link three! Charm calms it, Swing sees it off.', 'put' => '', 'foe' => [2, 2]],
];
const PFI_NIP = 2;          // what the snail's Nip takes in the first fight
const PFI_HP_FLOOR = 10;    // your health never goes under this in the first fight
const PFI_TEMPER = 30;      // so the first chain of three ends it, whichever way

/** Set the table for the lesson: called once, on the new state of the fixed first fight. */
function pfi_script_deal(array &$s): void
{
    $s['script'] = 1;
    foreach ($s['pcs'] as $p) pfb_discard($s, $p);   // an empty table: the first piece is yours
    $s['pcs'] = []; $s['cell'] = [];
    $s['pool'] = [];   // one of each piece of the first kit, the right way up: the lesson deals from these
    foreach (['hand', 'draw', 'discard'] as $z) foreach ($s['me'][$z] as $t) $s['pool'][(string)$t['n']] ??= $t;
    foreach (['Swing', 'Charm'] as $n) if (isset($s['pool'][$n])) $s['pool'][$n] = ['v' => 6, 'life' => 5] + $s['pool'][$n];   // the same for every gnome, and on the table until the last lesson
    $s['fh']['max'] = $s['bar']['max'] = (float)PFI_TEMPER;
    $s['w'] = $s['h'] = 3; $s['ter'] = []; $s['v1']['life'] = 1; $s['v1']['kinds'] = 0;   // life: a piece may have its own number of rounds; kinds: no family rule yet
    $flat = ['L' => ['flat', null], 'R' => ['flat', null], 'T' => ['flat', null], 'B' => ['flat', null]];
    foreach (['hand', 'draw', 'discard'] as $z) foreach ($s['foe'][$z] as $i => $t) {
        if ($t['t'] === 'hurt') $s['foe'][$z][$i]['v'] = PFI_NIP;
        $s['foe'][$z][$i] = ['ed' => $flat, 'tag' => ''] + $s['foe'][$z][$i];   // flat sides fit anywhere and never join your chain
    }
    pfi_script_turn($s);
}

/** Deal the hand of this step and set what the creature will do. False when the kit has not got the pieces (then the fight just goes on). */
function pfi_script_turn(array &$s): bool
{
    $st = PFI_SCRIPT[(int)$s['script']]; $hand = [];
    foreach ($st['hand'] as $n) if (isset($s['pool'][$n])) $hand[] = $s['pool'][$n];
    if (!$hand || $hand[0]['n'] !== $st['hand'][0]) return false;
    $s['me']['draw'] = array_merge($s['me']['draw'], $s['me']['hand']); $s['me']['hand'] = $hand;
    $all = array_merge($s['foe']['hand'], $s['foe']['draw'], $s['foe']['discard']); $s['foe']['discard'] = []; $nip = $alt = null;
    foreach ($all as $i => $t) { if ($nip === null && $t['t'] === 'hurt') $nip = $i; elseif ($alt === null && $t['t'] !== 'hurt') $alt = $i; }
    if ($nip === null) return false;
    $aim = fn(array $t, array $at) => array_intersect_key($t, ['k' => 1, 'n' => 1, 't' => 1, 'v' => 1, 'tag' => 1]) + ['x' => $at[0], 'y' => $at[1]];
    $s['foe']['hand'] = [$all[$nip]]; $s['foe']['plan'] = $aim($all[$nip], $st['foe']); $s['foe']['intent'] = 'hurt';
    if (isset($st['alt']) && $alt !== null) { $s['foe']['hand'][] = $all[$alt]; $s['foe']['plan']['alt'] = $aim($all[$alt], $st['alt']); }
    unset($all[$nip], $all[$alt ?? -1]); $s['foe']['draw'] = array_values($all);
    $s['foe']['plan']['tot'] = pfb_aim_total($s);
    return true;
}

/** After a turn of the first fight: the next lesson, or free play when the player went their own way. It cannot be lost. $move: [hand index, x, y] or null (a pass). */
function pfi_script_next(array &$s, ?array $move, string $piece): void
{
    if (in_array($s['over'], ['defeat', 'stall'], true)) $s['over'] = 'seen_off';
    $s['me']['hp'] = max(min(PFI_HP_FLOOR, (int)$s['me']['max']), (int)$s['me']['hp']);
    if (empty($s['script'])) return;
    $st = PFI_SCRIPT[(int)$s['script']]; $ok = !$s['over'] && $st['cell'] && $move && [(int)$move[1], (int)$move[2]] === $st['cell'] && $piece === $st['hand'][0];
    if ($ok) { $s['script']++; if (pfi_script_turn($s)) return; }
    unset($s['script'], $s['pool']);
}

/** The coaching of this turn for the page ({text, put, i, cell, step}), or null. A turn of the player's own has text only. */
function pfi_script_guide(array $s): ?array
{
    if (empty($s['script']) || !empty($s['over'])) return null;
    $st = PFI_SCRIPT[(int)$s['script']];
    return ['step' => (int)$s['script'], 'of' => count(PFI_SCRIPT), 'text' => str_replace('{n}', (string)($s['foe']['plan']['n'] ?? 'piece'), $st['text']), 'put' => $st['put'], 'cell' => $st['cell'], 'i' => $st['cell'] ? 0 : null];
}

/** Fights 2 to 6: one new idea each, said on the first turn ('' = nothing new). */
function pfi_tip(int $fights, int $turn): string
{
    if ($turn > 1) return '';
    return [1 => 'The star links to anything. Put a piece on any side of it.', 2 => 'Tap a piece twice to flip it. Top and bottom swap.', 3 => 'It hits at full strength now. Block the ghost when its number is big.',
        4 => 'Link the sun into your chain and it counts double.', 5 => 'Used-up pieces leave their cells free. Save a chain of three for when the board is full.'][$fights] ?? '';
}
