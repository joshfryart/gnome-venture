<?php
declare(strict_types=1);
require_once __DIR__ . '/pfight_data.php';

/** 2.7.01: round() as PHP 8.0-8.3 does it (half away from zero, pre-rounded to 15 significant digits). PHP 8.4 changed round(), which made the PHP engine disagree with the JS port (tools/pfengine.js) on CI's latest PHP. Same steps as the JS round(). */
function pf_round(float $value, int $places = 0): float
{
    if (!is_finite($value) || $value == 0.0) return $value;
    $half = static fn(float $v): float => $v >= 0 ? floor($v + 0.5) : ceil($v - 0.5);
    $pp = 14 - (int)floor(log10(abs($value)));
    $f1 = 10.0 ** abs($places);
    if ($pp > $places && $pp - 15 < $places) {
        $use = $pp < -60 ? -60 : $pp;
        $tmp = $use >= 0 ? $value * (10.0 ** $use) : $value / (10.0 ** -$use);
        $tmp = $half($tmp);
        $use = $places - $use; if ($use < -60) $use = -60;
        $tmp = $tmp / (10.0 ** abs($use));
    } else {
        $tmp = $places >= 0 ? $value * $f1 : $value / $f1;
        if (abs($tmp) >= 1e15) return $value;
    }
    $tmp = $half($tmp);
    return $places > 0 ? $tmp / $f1 : $tmp * $f1;
}
/**
 * Puzzle Combat engine (design: claude/plan-puzzle-combat.md). Pure PHP: no DB, no session, no clock.
 * State is a plain array (JSON-safe) so it can live in the expedition row. Seeded RNG: same seed + same moves = same fight.
 * Server authoritative: callers must never send 'draw' or the foe's 'hand' to the client (use pf_view()).
 */

const PF_HAND_CAP = 5;
const PF_DRAW = 3;
const PF_CHAIN_MAX = 4;
const PF_TURN_CAP = 24;
/** Resolve bar = pace turns x K x (base + slope x creature level); bosses use their own K. Tuned with tests/pfight_sim.php (a realistic gnome: stat modifier about (level+3)/14). */
const PF_GENTLE_HM = 0.8;   // gentle creatures: Hurt counts this much on the bar (Charm counts fully); tuned with tests/pfboard_sim.php
const PF_HOSTILE_CM = 0.8;  // hostile creatures: Charm counts this much on the charm bar (2.7.08: 0.6 -> 0.8, Josh: buff Charm; 2.6.63: was 0.4, so charming a hostile creature was only slower and riskier)
const PF_BAR_K = 1.7, PF_BAR_BOSS = 2.0, PF_BAR_BASE = 5, PF_BAR_SLOPE = 0.4;
const PF_POISON_CAP = 3;   // 2.6.74: creature poison on you: at most this many ticks waiting (each poison piece adds 2)
const PF_FOE_DMG = 1.4, PF_FOE_BOSS = 0.78;   // foe tile values scale with its damage die; bosses hit a little softer so a long fight is survivable

/** Effect type -> family of the hole on a tile's left side. Knob (right side) family is set per tile; null = flat/wild. */
const PF_HOLE = ['hurt' => 'body', 'guard' => 'body', 'heal' => 'mind', 'charm' => 'mind', 'soothe' => 'mind', 'trick' => 'craft', 'item' => 'craft'];
const PF_STAT = ['hurt' => 'grit', 'guard' => 'nimble', 'heal' => 'hardiness', 'charm' => 'charm', 'soothe' => 'charm', 'trick' => 'lore', 'item' => 'lore'];

/** Combos by "prev>next" type pair. Bonus lands on the later tile. mul = value x mul (percent), flat = +value. */
const PF_COMBOS = [
    'trick>hurt'  => ['name' => 'Ambush',      'mul' => 150, 'flat' => 'prev'],   // flat 'prev' = plus the value of the tile before
    'guard>hurt'  => ['name' => 'Riposte',     'mul' => 150, 'flat' => 0],
    'hurt>hurt'   => ['name' => 'Double Swing', 'mul' => 100, 'flat' => 2],
    'soothe>charm' => ['name' => 'Calm Charm', 'mul' => 150, 'flat' => 0],
    'charm>item'  => ['name' => 'Win Over',    'mul' => 100, 'flat' => 0, 'barPct' => 50],
    'trick>guard' => ['name' => 'Bait',        'mul' => 100, 'flat' => 'prev'],
];

/** What a tile's tag does (shown on the card). Hurt tiles differ by tactic, not just by number. */
const PF_TAGS = [
    'quick'  => ['⚡', 'Quick: draw a tile when played'],
    'heavy'  => ['🪨', 'Heavy: has to be the last tile of a chain'],
    'pierce' => ['📌', 'Pierce: ignores the creature\'s guard'],
    'poison' => ['🧪', 'Poison: keeps working for 2 more turns'],
    'trip'   => ['🪢', 'Trip: the creature plays one tile fewer next turn'],
    'bash'   => ['🛡️', 'Bash: adds the guard you built earlier in this chain to the hit'],
    'hold'   => ['⚓', 'Hold: this guard lasts through your next turn too'],
    'thorns' => ['🌵', 'Thorns: while this guard is up, a blocked hit pricks the creature'],
    'evade'  => ['💨', 'Evade: the creature\'s first Hurt next turn misses completely'],
    'mend'   => ['🩹', 'Mend: heals you 2 as well'],
    'hum'    => ['🎵', 'Hum: also calms the creature (Soothe 2)'],
    'lull'   => ['🌙', 'Lull: the creature plays one tile fewer next turn'],
    'bond'   => ['🤝', 'Bond: the creature warms to Charm for the rest of the fight'],
    'pluck'  => ['🤏', 'Pluck: a small chance to lift an item the creature could drop (Luck helps; once a fight)'],
];

/** 2.6.96: what a tag does on the v1 board, one short plain sentence each (the v1 pages read this; PF_TAGS above is the text of the strip fights and of the pages with the v1 setting off, which stay as they were). */
const PF_TAGS_V1 = [
    'keep'   => ['🧺', 'Keeper: stays in your hand until you play it'],
    'plenty' => ['🍽️', 'Plenty: next round you pick from 6 pieces'],
    'simmer' => ['🍵', 'Simmer: heals you 2 as each of your next 2 turns starts'],
    'quick'  => ['⚡', 'Quick: fires first in its chain (so a later Hurt of yours gets Double Swing)'],   // 2.7.06 (was: no effect on this board)
    'heavy'  => ['🪨', 'Heavy: fires last in its chain, then falls away'],   // 2.7.06 (was: nothing extra on this board; PF_TAGS is the strip game)
    'pierce' => ['📌', 'Pierce: ignores the creature\'s guard'],
    'poison' => ['🧪', 'Poison: a part of the hit works again on each of the next 2 turns'],
    'trip'   => ['🪢', 'Trip: when you place it, the creature skips its next turn'],   // pfb_foe_len = 1 - slow: on the board it plays one piece a turn, so one fewer is none
    'bash'   => ['🛡️', 'Bash: adds your guard to the hit, using it up'],
    'hold'   => ['⚓', 'Hold: this guard stays up one more turn'],
    'thorns' => ['🌵', 'Thorns: a hit this guard blocks pricks the creature'],
    'evade'  => ['💨', 'Evade: its first hit misses and poison ticks do nothing'],
    'mend'   => ['🩹', 'Mend: heals you 2 as well'],
    'hum'    => ['🎵', 'Hum: also cuts its next hits by 2'],
    'lull'   => ['🌙', 'Lull: when you place it, the creature skips its next turn'],
    'bond'   => ['🤝', 'Bond: your Charm fills 10% more, up to 3 times'],
    'pluck'  => ['🤏', 'Pluck: small chance to lift its item, once a fight'],
];

/** Tags that carry no art icon of their own but still explain themselves (Snack: the item piece; pal: a pal's piece). */
const PF_SPECIAL = [
    'snack' => 'Snack: eats a food item from your satchel',
    'pal'   => 'Pal: your pal\'s piece; it knocks off the creature\'s best piece up to its value (not a boss)',   // 2.7.08 pal targeting
    'boon'  => 'Boon: your pal\'s Boon piece; it knocks off the creature\'s best piece up to its value (not a boss)',   // 2.7.06; 2.7.08 pal targeting
];

/** What each piece TYPE does for the player, in one sentence; # is the piece's number (pf_type_text). Hurt and Charm fill the creature's one Yield bar. */
const PF_TYPE_TEXT = [
    'hurt'   => 'Deals # damage, filling its Yield bar',
    'guard'  => 'Blocks # damage until your next turn',
    'heal'   => 'Heals you #',
    'charm'  => 'Fills its Yield bar with # charm',
    'soothe' => 'Cuts up to # damage from the creature next turn, then wears off',
    'trick'  => 'Boosts a Hurt or Guard fired right after it by +#',
    'item'   => 'Heals you #',
];

/** Rework: the bar is the creature's Temper and it empties. */
const PF_TYPE_TEXT5 = ['hurt' => 'Takes # off its Temper', 'charm' => 'Takes # off its Temper, the kind way'];

/** The sentence for a type with its number put in ("Soothe 4: ..." reads "Cuts up to 4 damage from the creature next turn, then wears off"); with no number the # becomes "its number". */
function pf_type_text(string $t, ?int $v = null): string
{
    return str_replace('#', $v === null ? 'its number' : (string)$v, (pf5() ? PF_TYPE_TEXT5[$t] ?? null : null) ?? PF_TYPE_TEXT[$t] ?? '');
}

/** Upgrades (secondary effects) a tile can be given by completing puzzles: key => [name, glyph, description, rarity 0-2, tile types it fits]. One per tile; permanent until removed. */
const PF_MODS = [
    'sticky'   => ['Sticky', '🧲', 'A snug fit also draws you a tile', 0, ['hurt', 'guard', 'heal', 'charm', 'soothe', 'trick', 'item']],
    'swift'    => ['Swift', '🪶', 'Does not count towards a four-tile chain (no extra foe move)', 0, ['hurt', 'guard', 'heal', 'charm', 'soothe', 'trick', 'item']],
    'hardy'    => ['Hardy', '🧱', '+2 guard', 0, ['guard']],
    'tender'   => ['Tender', '💗', 'Heals 2 more', 0, ['heal', 'item']],
    'leech'    => ['Leech', '🩸', 'Heals you a little when it hits', 1, ['hurt']],
    'spiky'    => ['Spiky', '🦔', 'Also pricks the creature for 2 when played', 1, ['guard']],
    'soft'     => ['Soft touch', '🪽', 'Also calms the creature (Soothe 2)', 1, ['charm', 'heal', 'item']],
    'warm'     => ['Warm', '🔥', 'A quarter of its damage also counts as Charm', 2, ['hurt']],
    'finisher' => ['Finisher', '🎯', '+3 when the creature is past 60% resolve', 2, ['hurt']],
    'lucky'    => ['Lucky', '🍀', 'Gives you one extra redraw this fight', 2, ['hurt', 'guard', 'heal', 'charm', 'soothe', 'trick', 'item']],
    'steady'   => ['Steady', '⚖️', 'A Heavy tile can go anywhere in the chain', 2, ['hurt']],
];

/** 2.6.96: the upgrade words the v1 pages use where the old ones name a rule that is gone or a bar that is renamed (Soothe 2, the creature's resolve, Heavy's place in a chain). */
const PF_MODS_V1 = [
    'sticky'   => 'Stays on the board one more round',
    'swift'    => 'Does not count towards a four-tile chain',
    'soft'     => 'Also soothes 2: its next hits do 2 less',
    'finisher' => '+3 once the creature is more than 60% of the way to giving in',
    'steady'   => 'Heavy can go anywhere in a chain (old fights only)',
];

/** The lines of a puzzle-combat data file (includes/data/): each a list of trimmed cells; comments and blank lines skipped; [] when the file is missing. No DB. */
function pf_data_lines(string $file): array
{
    $path = __DIR__ . '/data/' . $file; $out = [];
    if (!is_file($path)) return $out;
    foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $out[] = array_map('trim', explode('|', $line));
    }
    return $out;
}

/** The tile library as it was before 2.6.74 moved it to data/pf_pieces.txt: used when the file is missing or broken, and by the lint (the file must give exactly this). */
const PF_TILES_BUILTIN = [
        // gnome base six
        'swing'  => ['n' => 'Swing',  't' => 'hurt',   'v' => 6, 'r' => 'mind'],
        'dodge'  => ['n' => 'Dodge',  't' => 'guard',  'v' => 6, 'r' => 'body'],
        'rest'   => ['n' => 'Rest',   't' => 'heal',   'v' => 5, 'r' => 'craft'],
        'charm'  => ['n' => 'Charm',  't' => 'charm',  'v' => 6, 'r' => 'craft'],
        'snack'  => ['n' => 'Snack',  't' => 'item',   'v' => 5, 'r' => 'body', 'tag' => 'snack'],
        'hide'   => ['n' => 'Hide',   't' => 'trick',  'v' => 5, 'r' => 'body'],
        // unlock / craft later
        'soothe' => ['n' => 'Soothe', 't' => 'soothe', 'v' => 4, 'r' => 'mind'],
        'offer'  => ['n' => 'Offer',  't' => 'charm',  'v' => 6, 'r' => null],
        'taunt'  => ['n' => 'Taunt',  't' => 'trick',  'v' => 3, 'r' => 'body'],
        // Hurt tiles that play differently (unlocks: see pfight_me)
        'jab'    => ['n' => 'Jab',    't' => 'hurt',   'v' => 6, 'r' => 'craft', 'tag' => 'quick'],
        'pierce' => ['n' => 'Pierce', 't' => 'hurt',   'v' => 6, 'r' => 'mind',  'tag' => 'pierce'],
        'sting'  => ['n' => 'Sting',  't' => 'hurt',   'v' => 2, 'r' => 'body',  'tag' => 'poison'],
        'trip'   => ['n' => 'Trip',   't' => 'hurt',   'v' => 2, 'r' => 'craft', 'tag' => 'trip'],
        'bash'   => ['n' => 'Shield Bash', 't' => 'hurt', 'v' => 2, 'r' => 'mind', 'tag' => 'bash'],
        'smash'  => ['n' => 'Smash',  't' => 'hurt',   'v' => 6, 'r' => 'body',  'tag' => 'heavy'],
        // defence that works differently
        'brace'  => ['n' => 'Brace',  't' => 'guard',  'v' => 6, 'r' => 'craft', 'tag' => 'hold'],
        'roll'   => ['n' => 'Roll',   't' => 'guard',  'v' => 2, 'r' => 'body',  'tag' => 'evade'],
        'thornhide' => ['n' => 'Thorn Hide', 't' => 'guard', 'v' => 3, 'r' => 'mind', 'tag' => 'thorns'],
        'mending' => ['n' => 'Mending', 't' => 'guard', 'v' => 2, 'r' => 'craft', 'tag' => 'mend'],
        // charm that works differently
        'hum'    => ['n' => 'Hum',    't' => 'charm',  'v' => 3, 'r' => 'body',  'tag' => 'hum'],
        'lull'   => ['n' => 'Lull',   't' => 'charm',  'v' => 3, 'r' => 'craft', 'tag' => 'lull'],
        'bond'   => ['n' => 'Bond',   't' => 'charm',  'v' => 3, 'r' => 'mind',  'tag' => 'bond'],
        // stealing: a trick that may lift an item from the creature
        'pluck'  => ['n' => 'Pluck',  't' => 'trick',  'v' => 2, 'r' => 'body',  'tag' => 'pluck'],
        'breather' => ['n' => 'Breather', 't' => 'heal', 'v' => 2, 'r' => 'body'],   // stands in for Snack when there is nothing to eat
        // calling tiles (tier I; II/III raise v, see pf_calling_tile)
        'bark'   => ['n' => 'Bark Wall',   't' => 'guard',  'v' => 6, 'r' => 'body'],
        'bloom'  => ['n' => 'Bloom',       't' => 'charm',  'v' => 8, 'r' => 'mind'],
        'thorn'  => ['n' => 'Thorn Cut',   't' => 'hurt',   'v' => 7, 'r' => 'craft'],
        'sow'    => ['n' => 'Sow Doubt',   't' => 'trick',  'v' => 5, 'r' => 'mind'],
        'wayfind' => ['n' => 'Slip Past',  't' => 'trick',  'v' => 5, 'r' => 'body'],
        'brew'   => ['n' => 'Steep',       't' => 'heal',   'v' => 6, 'r' => 'craft'],
];

/** The tile library. t = type, v = base value, r = knob family of the right end (null = flat), tag = optional rule.
 *  2.6.74: read from data/pf_pieces.txt (its basic, knack and calling rows, in file order; cached). The tool, crop, craft and region pieces of the v1 deck model are in the same file: pfd_catalog() in pfdeck.php. */
function pf_tiles(): array
{
    static $T = null;
    if ($T) return $T;
    $T = [];
    foreach (pf_data_lines('pf_pieces.txt') as $r) {
        if (count($r) < 10 || !in_array($r[2], ['basic', 'knack', 'calling'], true) || !isset(PF_HOLE[$r[4]]) || (int)$r[5] < 1 || str_contains($r[3], ':')) continue;   // 2.7.08: a tier III calling piece (ref `calling:3`) is a deck-model piece, not an old tile
        $knob = explode('/', $r[6])[0];
        $t = ['n' => $r[1], 't' => $r[4], 'v' => (int)$r[5], 'r' => in_array($knob, ['body', 'mind', 'craft'], true) ? $knob : null];
        if ($r[7] !== '-' && $r[7] !== '') $t['tag'] = $r[7];
        $T[$r[0]] = $t;
    }
    foreach (PF_BASE_KEYS as $k) if (!isset($T[$k])) { $T = []; break; }
    foreach (PF_TILES_BUILTIN as $k => $_) if (!isset($T[$k])) { $T = []; break; }   // a file that lost a piece the game needs: the built-in library
    if (!$T) $T = PF_TILES_BUILTIN;
    return $T;
}

const PF_CALLING_TILE = ['rootwarden' => 'bark', 'bloomcaller' => 'bloom', 'thornblade' => 'thorn', 'seedkeeper' => 'sow', 'wayfinder' => 'wayfind', 'brewroot' => 'brew'];

/** Deterministic RNG (xorshift32); the seed lives in state['rng'] so it advances with the fight. */
function pf_rand(array &$s, int $max): int
{
    $x = (int)$s['rng'] & 0xFFFFFFFF; if ($x === 0) $x = 0x9E3779B9;
    $x ^= ($x << 13) & 0xFFFFFFFF; $x ^= $x >> 17; $x ^= ($x << 5) & 0xFFFFFFFF;
    $s['rng'] = $x;
    return $max <= 1 ? 0 : $x % $max;
}

function pf_shuffle(array &$s, array $a): array
{
    for ($i = count($a) - 1; $i > 0; $i--) { $j = pf_rand($s, $i + 1); [$a[$i], $a[$j]] = [$a[$j], $a[$i]]; }
    return $a;
}

/** Rework (design section 9): the stat modifier in a piece counts at most this + level / 10; the rank multiplies the piece (I to IV). */
const PF_STAT_CAP = 3;
const PF_RANK_MUL = [0 => 1.0, 1 => 1.0, 2 => 1.35, 3 => 1.75, 4 => 2.2];
/** The rework's fight rules for pieces and fights made now ($GLOBALS['PF5'] = tests and sims, no DB). A fight under way reads its own rule 'rw5'. */
function pf5(): bool
{
    return (bool)($GLOBALS['PF5'] ?? (function_exists('rw_on') && rw_on()));
}

/** Trip, Lull and skip counters. Rework: only the piece just placed ($root) does it; a boss, or a creature that lost its last turn, plays its next piece at half instead. */
function pf_skip(array &$s, bool $root): void
{
    if (empty($s['v1']['rw5'])) { $s['foe']['slow'] = 1; return; }
    if (!$root) return;
    if (!empty($s['boss']) || !empty($s['foe']['sklast'])) $s['foe']['half'] = 1;
    else $s['foe']['slow'] = 1;
}

/** A tile instance as stored in a deck/hand: ['k' => key, 'v' => final value, 't', 'r', 'n', 'tag']. Built once per fight. */
function pf_make_tile(string $key, array $stats, int $bonus = 0, array $over = []): array
{
    $d = (pf_tiles()[$key] ?? pf_tiles()['swing']) + ['tag' => ''];
    $d = $over + $d;
    $stat = max(0, (int)(isset($d['st']) ? ($stats[$d['st']] ?? $d['sm'] ?? 0) : ($stats[PF_STAT[$d['t']]] ?? 0)));   // a stat piece (field st) counts its OWN stat's modifier, not the type's (PF_STAT)
    $lvl = intdiv(max(1, (int)($stats['level'] ?? 1)), pf5() ? 10 : 3);
    if (pf5()) { $stat = min($stat, PF_STAT_CAP + $lvl); if (isset($d['rank'])) $bonus = (int)($d['plus'] ?? 0); }   // rework: the stat has a cap, a deck piece's rank multiplies ('plus' = a flat extra on top, never the old rank bonus)
    $val = (int)$d['v'] + $stat + $lvl;
    if (pf5()) $val = (int)pf_round($val * (PF_RANK_MUL[(int)($d['rank'] ?? 1)] ?? 1.0));
    $t = ['k' => $key, 'n' => $d['n'], 't' => $d['t'], 'v' => max(1, $val + $bonus), 'r' => $d['r'], 'tag' => (string)$d['tag'], 'm' => ''];
    if (!empty($d['mod'])) $t['m'] = (string)$d['mod'];   // 2.6.990: a built-in knack (a legendary crop piece)
    foreach (['src', 'life', 'col', 'up', 'edges', 'rank', 'tool', 'cnt', 'st'] as $k) if (isset($d[$k])) $t[$k] = $d[$k];   // cnt (2.7.08): a counter piece's creature class   // 2.6.74 (v1 board rules, see pfb_v1_tile): where the piece comes from, its life in rounds, its authored edges. No tile carries them yet
    return $t;
}

/** Player deck: gnome base six, the calling tile (tier upgrades value) and pals swapping in for gnome tiles.
 *  $pals = list of ['swap' => gnomeTileKey, 'n' => name, 't' => type, 'v' => base, 'r' => knob|null]. */
function pf_player_deck(array $stats, string $calling = '', int $tier = 1, array $pals = [], array $unlocked = [], array $typeBonus = [], bool $snack = true, ?array $box = null): array
{
    if ($box !== null) $keys = $box;   // the puzzle box the gnome packed
    else {   // no box given (tests): base six, the calling tile, and whatever is unlocked
        $keys = PF_BASE_KEYS;
        if (isset(PF_CALLING_TILE[$calling])) $keys[] = PF_CALLING_TILE[$calling];
        foreach ($unlocked as $k) if (isset(pf_tiles()[$k]) && !in_array($k, $keys, true)) $keys[] = $k;
    }
    $deck = [];
    foreach ($keys as $k) {
        if ($k === 'snack' && !$snack) $k = 'breather';   // nothing to eat: a weak Breather instead of a dead tile
        $t = pf_tiles()[$k] ?? null; if (!$t) continue;
        $b = (int)($typeBonus[$t['t']] ?? 0) + ($calling === 'bloomcaller' && in_array($t['t'], ['charm', 'soothe'], true) ? 2 : 0);   // Bloomcallers: bigger Charm and Soothe numbers
        if (in_array($k, PF_CALLING_TILE, true)) $b += max(0, $tier - 1) * 2;   // calling tile: tiers upgrade it
        $deck[] = pf_make_tile($k, $stats, $b);
    }
    foreach (array_slice($pals, 0, 2) as $p) {   // a pal replaces the gnome tile it swaps for, else another plain tile of its type; the last Hurt tile is never replaced by something else
        $hurts = count(array_filter($deck, fn($t) => $t['t'] === 'hurt'));
        $at = null;
        foreach ($deck as $i => $t) if ($t['k'] === ($p['swap'] ?? '')) { $at = $i; break; }
        if ($at === null) foreach ($deck as $i => $t) if ($t['t'] === ($p['t'] ?? '') && !in_array($t['k'], PF_CALLING_TILE, true) && !str_starts_with($t['k'], 'pal:')) { $at = $i; break; }
        if ($at === null || ($deck[$at]['t'] === 'hurt' && $hurts < 2 && ($p['t'] ?? '') !== 'hurt')) continue;
        $deck[$at] = pf_make_tile('pal:' . $p['n'], $stats, (int)($typeBonus[(string)$p['t']] ?? 0), ['n' => (string)$p['n'], 't' => (string)$p['t'], 'v' => (int)$p['v'], 'r' => $p['r'] ?? null, 'tag' => 'pal']);
    }
    return $deck;
}

/** The tiles a gnome of this level has unlocked beyond the base six (interim: levels, until the crafting hook exists). Shared by the game and the sim. */
function pf_unlocks(int $level): array
{
    $out = [];
    if (pf5() && function_exists('level_has')) {   // rework: the gate table (levels.php) says when; a starter piece has no gate
        foreach (array_keys(pf_tiles()) as $k) if (!in_array($k, [...PF_BASE_KEYS, ...PF_CALLING_TILE, 'breather'], true) && level_has(['level' => $level], 'knack:' . $k)) $out[] = $k;
        return $out;
    }
    foreach ([['soothe', 4], ['jab', 5], ['brace', 6], ['hum', 6], ['pluck', 7], ['pierce', 8], ['roll', 9], ['taunt', 10], ['lull', 10], ['trip', 11], ['offer', 12], ['thornhide', 12],
              ['sting', 13], ['bond', 13], ['bash', 14], ['mending', 15], ['smash', 16]] as [$k, $lv]) if ($level >= $lv) $out[] = $k;
    return $out;
}

/**
 * The PUZZLE BOX: the tiles a gnome brings to a fight. It only holds so many (capacity grows with level), so the gnome chooses.
 * Collection = the base six + everything unlocked + the calling tile. Capacity: 8 at level 1, +1 per 3 levels, 14 at most.
 */
const PF_BASE_KEYS = ['swing', 'dodge', 'rest', 'charm', 'snack', 'hide'];
const PF_BOX_MIN = 6;

function pf_box_capacity(int $level): int
{
    return min(14, 8 + intdiv(max(1, $level), 3));
}

/** Every tile key this gnome owns, in the order the default box fills: base six, calling tile, then unlocks. */
function pf_collection(int $level, string $calling = ''): array
{
    $keys = PF_BASE_KEYS;
    if (isset(PF_CALLING_TILE[$calling])) $keys[] = PF_CALLING_TILE[$calling];
    foreach (pf_unlocks($level) as $k) if (!in_array($k, $keys, true)) $keys[] = $k;
    return $keys;
}

/** The box actually used: the saved list cleaned up (owned tiles only, no repeats, within capacity), or the default (collection in order up to capacity). */
function pf_box(int $level, string $calling, ?array $saved): array
{
    $own = pf_collection($level, $calling); $cap = pf_box_capacity($level);
    $box = [];
    foreach ((array)$saved as $k) if (is_string($k) && in_array($k, $own, true) && !in_array($k, $box, true)) $box[] = $k;
    $box = array_slice($box, 0, $cap);
    if (pf_box_check($box, $cap) !== null) $box = array_slice($own, 0, $cap);   // nothing saved, or a saved box that no longer works: the default
    return $box;
}

/** null if the list is a legal box, else why not. */
function pf_box_check(array $keys, int $cap): ?string
{
    if (count($keys) > $cap) return 'The box only holds ' . $cap . ' tiles.';
    if (count($keys) < PF_BOX_MIN) return 'Bring at least ' . PF_BOX_MIN . ' tiles.';
    $hurt = false;
    foreach ($keys as $k) if ((pf_tiles()[$k]['t'] ?? '') === 'hurt') $hurt = true;
    if (!$hurt) return 'Bring at least one Hurt tile (the great creatures cannot be charmed).';
    return null;
}

/** Foe temperament: gentle creatures take Charm well (charm x1) and Hurt less well (x PF_GENTLE_HM = 0.8); hostile take Hurt x1 and Charm x PF_HOSTILE_CM = 0.8. */
function pf_temper(array $c): string
{
    if (!empty($c['temper'])) return (string)$c['temper'];
    return in_array((string)($c['slug'] ?? ''), PF_GENTLE, true) ? 'gentle' : 'hostile';
}

/** Archetype from size + temperament: which foe tiles it carries. */
function pf_foe_deck(array $c): array
{
    if (!empty($c['deck']) && is_array($c['deck'])) return array_values($c['deck']);   // 2.6.74 (v1 deck model): the creature row carries its layered deck (pfd_foe_row in pfdeck.php)
    $size = (string)($c['size'] ?? 'small');
    $temper = pf_temper($c);
    $boss = $size === 'boss';
    $v = max(1, (int)pf_round((((int)($c['dmg_die'] ?? 4) + 1) / 2 + (int)($c['dmg_bonus'] ?? 0)) * ($boss ? PF_FOE_BOSS : PF_FOE_DMG)));
    $mk = fn(string $k, string $n, string $t, int $val, ?string $r, string $tag = '') => ['k' => 'f:' . $k, 'n' => $n, 't' => $t, 'v' => max(1, $val), 'r' => $r, 'tag' => $tag];
    $deck = [
        $mk('hit1', 'Lunge', 'hurt', $v, 'mind'), $mk('hit2', 'Snap', 'hurt', $v, 'body'),
        $mk('guard', 'Brace', 'guard', max(1, intdiv($v * 2, 3)), 'craft'),
        $mk('feint', 'Feint', 'trick', max(1, intdiv($v, 2)), 'body'),
        $mk('rest', 'Recover', 'heal', max(1, intdiv($v, 2)), 'mind'),
    ];
    if ($temper === 'hostile') { $deck[] = $mk('hit3', 'Rend', 'hurt', $v + 1, 'craft'); }
    else { $deck[] = $mk('guard2', 'Shy Back', 'guard', max(1, intdiv($v * 2, 3)), 'body'); }
    if ($size === 'large' || $boss) { $deck[] = $mk('hit4', 'Slam', 'hurt', $v + 2, 'mind'); $deck[] = $mk('guard3', 'Bulk', 'guard', max(1, $v - 1), 'craft'); }
    if ($boss) { $deck[] = $mk('hit5', 'Crush', 'hurt', $v + 3, 'body'); $deck[] = $mk('feint2', 'Scheme', 'trick', max(1, intdiv($v, 2)), 'mind'); }
    if ($boss) {   // authored pattern: wind up, guard, strike, feint, heavy blows late. The boss plays the deck in this order.
        $order = ['f:feint', 'f:guard', 'f:hit1', 'f:feint2', 'f:hit2', 'f:guard3', 'f:hit3', 'f:hit4', 'f:rest', 'f:hit5'];
        $rank = array_flip($order);
        usort($deck, fn($a, $b) => ($rank[$a['k']] ?? 99) <=> ($rank[$b['k']] ?? 99));
    }
    foreach ((array)($c['signature'] ?? PF_SIGNATURE[(string)($c['slug'] ?? '')] ?? []) as $sig) $deck[] = $mk('sig' . count($deck), (string)$sig['n'], (string)$sig['t'], (int)$sig['v'], $sig['r'] ?? null, 'sig');
    return $deck;
}

/** Pace target in turns (design section 8): small 2-3, medium 3-4, large 4-5, boss 6-8. */
function pf_pace(string $size): float
{
    return ['small' => 2.5, 'medium' => 3.5, 'large' => 4.5, 'boss' => 7.0][$size] ?? 3.5;
}

/**
 * Start a fight. $me = ['hp','max_hp','stats'=>[...],'deck'=>tiles,'luck'=>int,'name'].
 * $c = creature row (size, level, dmg_die, dmg_bonus, slug...). Returns state.
 */
function pf_new(array $me, array $c, int $seed, array $opt = []): array
{
    $size = (string)($c['size'] ?? 'small');
    $boss = $size === 'boss';
    $temper = pf_temper($c);
    $hm = $temper === 'hostile' ? 1.0 : PF_GENTLE_HM;   // Hurt multiplier on the bar
    $cm = $temper === 'hostile' ? PF_HOSTILE_CM : 1.0;   // Charm multiplier (wary creatures are hard to win over)
    if ($boss && empty($opt['boss_charm'])) { $hm = 1.0; $cm = 0.0; }   // story bosses: see off only
    $s = ['rng' => $seed ?: 1, 'nonce' => bin2hex(random_bytes(4)), 'turn' => 1, 'over' => null, 'strip' => [], 'log' => [],
        'hm' => $hm, 'cm' => $cm, 'boss' => $boss, 'temper' => $temper, 'size' => $size,
        'me' => ['hp' => (int)$me['hp'], 'max' => (int)$me['max_hp'], 'block' => 0, 'hand' => [], 'draw' => [], 'discard' => [], 'keep' => 0, 'thorns' => false, 'evade' => 0, 'luckmod' => max(0, (int)($me['luck'] ?? 0)), 'redraws' => max(0, min(3, intdiv((int)($me['luck'] ?? 0), 3)))],   // a per-fight budget (Luck modifier / 3, at most 3)
        'plucked' => 0, 'can_pluck' => !empty($opt['can_pluck']), 'bond' => 0,
        'foe' => ['hand' => [], 'draw' => [], 'discard' => [], 'block' => 0, 'keep' => 0, 'thorns' => false, 'evade' => 0, 'agg' => 0, 'poison' => 0, 'poison_v' => 0, 'slow' => 0, 'hsize' => $boss ? 4 : 3, 'name' => (string)($c['name'] ?? 'Creature'), 'intent' => null],
        'bar' => ['now' => 0.0, 'max' => 1.0, 'hurt' => 0.0, 'charm' => 0.0],   // the charm bar (Charm only)
        'fh' => ['now' => 0.0, 'max' => 1.0],   // the creature's health: damage taken so far (Hurt only)
        'run_ok' => !$boss,
    ];
    $s['me']['draw'] = pf_shuffle($s, array_values($me['deck']));
    $foeDeck = pf_foe_deck($c);
    $s['foe']['ordered'] = $boss;
    $s['foe']['draw'] = $boss ? array_reverse($foeDeck) : pf_shuffle($s, $foeDeck);   // a boss plays its authored order (the deck list), over and over
    $s['bar']['max'] = max(6.0, pf_round(pf_pace($size) * ($boss ? PF_BAR_BOSS : PF_BAR_K) * (PF_BAR_BASE + PF_BAR_SLOPE * max(1, (int)($c['level'] ?? 1))), 1));   // sized by the creature, so your stats and level shorten fights
    $s['fh']['max'] = $s['bar']['max'];
    // turn one: player draws up to the cap, foe draws its hand
    pf_draw($s, 'me', PF_HAND_CAP);
    pf_draw($s, 'foe', $s['foe']['hsize']);
    pf_intent($s);
    return $s;
}

/** Draw up to $upTo cards total in hand (reshuffling discard into draw when empty). */
function pf_draw(array &$s, string $who, int $upTo): void
{
    $p = &$s[$who];
    while (count($p['hand']) < $upTo) {
        if (!$p['draw']) {
            if (!$p['discard']) return;
            $p['draw'] = ($who === 'foe' && !empty($p['ordered'])) ? array_reverse($p['discard']) : pf_shuffle($s, $p['discard']); $p['discard'] = [];
            $p = &$s[$who];
            $s['reshuf'][] = $who;   // for the turn's replay and the playtest harness: this side's draw pile was refilled from its discard
        }
        $p['hand'][] = array_pop($p['draw']);
    }
}

/** Does tile $b fit snugly against open end tile $a? (knob family of a = hole family of b; flat knob or flat hole = wild). */
function pf_fits(?array $a, array $b): bool
{
    if (!$a) return false;
    if ($a['r'] === null) return true;
    return $a['r'] === (PF_HOLE[$b['t']] ?? null);
}

function pf_combo(?array $a, array $b): ?array
{
    return $a ? (PF_COMBOS[$a['t'] . '>' . $b['t']] ?? null) : null;
}

/** Value of $b played after $a (a = strip's open end or earlier chain tile) including fit bonus and combo. Returns [value, fit, comboKey|null]. */
function pf_value(?array $a, array $b, bool $combo = true, bool $fitBonus = true): array
{   // $combo false = the open end is the other side's tile: it can still fit, but it cannot start your combo. $fitBonus false (board): joints always fit, so there is no extra
    $v = (float)$b['v'];
    $fit = pf_fits($a, $b);
    if ($fit && $fitBonus) $v += max(1, (int)pf_round($b['v'] * 0.25));
    $ck = null;
    $cb = $combo ? pf_combo($a, $b) : null;
    if ($cb) { $ck = $a['t'] . '>' . $b['t']; $v = $v * $cb['mul'] / 100 + ($cb['flat'] === 'prev' ? (int)$a['v'] : (int)$cb['flat']); }
    return [(int)pf_round($v), $fit, $ck];
}

/** The strip's open end: [tile, who played it] or [null, null]. */
function pf_open(array $s): array
{
    if (!$s['strip']) return [null, null];
    $x = $s['strip'][count($s['strip']) - 1];
    return [$x['tile'], $x['by']];
}

/**
 * What one tile does when it fires for $who (shared by the strip engine and the board engine). $e is its event (filled in).
 * $root: this is the tile just played (draw/steal/lucky effects only happen then, not when an older tile fires again). $seam: Riposte across the seam applies (strip only).
 */
function pf_apply(array &$s, string $who, array $tile, int $val, bool $fit, ?string $ck, ?array $prev, ?string $prevBy, array &$e, bool $root = true, bool $seam = true): void
{
    $other = $who === 'me' ? 'foe' : 'me';
    $mine = &$s[$who]; $theirs = &$s[$other];
    $m = (string)($tile['m'] ?? '');   // the upgrade on this tile, if any
    $ft = !empty($s['v1']['tags']);   // 2.6.74 (v1 deck model): creature-side tags work (pierce, poison, quick, trip, bash; evade and thorns against your hits; the class trick pieces)
    if ($m === 'finisher' && $who === 'me' && $s['fh']['now'] >= 0.6 * $s['fh']['max']) $val += 3;
    switch ($tile['t']) {
        case 'hurt':
            $dmg = $val;
            if ($who === 'me' && $tile['tag'] === 'bash') { $dmg += $mine['block']; $e['bashed'] = $mine['block']; $mine['block'] = 0; }   // Shield Bash: your guard becomes damage
            if ($ft && $who === 'foe' && ($tile['tag'] === 'bash' || !empty($mine['bashnext']))) { $dmg += $mine['block']; $e['bashed'] = $mine['block']; if ($tile['tag'] === 'bash') $mine['block'] = 0; $mine['bashnext'] = 0; }   // creature Bash: its guard goes into the hit (a Bash piece spends the guard; a Shoulder Barge before it only lends it)
            if ($who === 'foe') { $cut = min($s['foe']['agg'], $dmg); $s['foe']['agg'] -= $cut; $dmg -= $cut; $e['soothed'] = $cut; }   // Soothe cuts the foe's next Hurt by its value
            if ($who === 'foe') {   // against the player's HP
                if ($theirs['evade'] > 0) { $theirs['evade']--; $e['evaded'] = $dmg; $dmg = 0; }   // Roll: the first Hurt misses completely
                $abs = ($ft && $tile['tag'] === 'pierce') || !empty($e['ambp']) ? 0 : min($theirs['block'], $dmg); $theirs['block'] -= $abs; $dmg -= $abs;   // creature Pierce: ignores your guard (2.7.01 Ambush II too)
                if ($abs > 0 && $theirs['thorns']) { $pr = 2 * $s['hm']; $s['fh']['now'] += $pr; $e['pricked'] = pf_round($pr, 1); }   // Thorn Hide: a blocked hit pricks back
                $theirs['hp'] = max(0, $theirs['hp'] - $dmg);
                $e['dmg'] = $dmg; $e['blocked'] = $abs;
                if (!empty($s['foe']['ab'])) pfb_ab_hit($s, $e, $dmg);   // 2.7.01 Drain, Stagger
                if ($ft) {
                    if ($tile['tag'] === 'poison') { $theirs['poison'] = min(PF_POISON_CAP, (int)($theirs['poison'] ?? 0) + 2); $theirs['poison_v'] = max((int)($theirs['poison_v'] ?? 0), max(1, (int)ceil((!empty($s['v1']) ? (int)$tile['v'] : $val) / 3))); $e['poisoned'] = $theirs['poison']; }   // 2 ticks on your health, at most PF_POISON_CAP waiting
                    if ($tile['tag'] === 'trip') { $theirs['slowdraw'] = 1; $e['tripped'] = 1; }   // you draw one piece fewer next round (once a round however many trips land)
                    if ($root && $tile['tag'] === 'quick') $s['foe']['again'] = 1;   // the creature puts down one more piece this turn (once a turn)
                }
            } else {   // against the foe's bar, through its guard (Pierce ignores the guard)
                if ($ft && $theirs['evade'] > 0) { $theirs['evade']--; $e['evaded'] = $dmg; $dmg = 0; }   // the creature's Evade: your first Hurt misses
                $abs = $tile['tag'] === 'pierce' ? 0 : min($theirs['block'], $dmg); $theirs['block'] -= $abs; $dmg -= $abs;
                if ($ft && $abs > 0 && $theirs['thorns']) { $pr = max(2, (int)pf_round(0.04 * $mine['max'])); $mine['hp'] = max(0, $mine['hp'] - $pr); $e['pricked'] = $pr; }   // the creature's Thorns: a blocked hit pricks you
                $add = $dmg * $s['hm'];
                $s['fh']['now'] += $add;
                $e['dmg'] = $dmg; $e['blocked'] = $abs; $e['fh'] = pf_round($add, 1);
                if ($tile['tag'] === 'poison') { $s['foe']['poison'] = 2; $s['foe']['poison_v'] = max((int)$s['foe']['poison_v'], max(1, (int)ceil((!empty($s['v1']) ? (int)$tile['v'] : $val) / (empty($s['v1']['rw5']) ? 2 : 3)))); }
                if ($tile['tag'] === 'trip') pf_skip($s, $root);
                if ($root && $tile['tag'] === 'quick') { pf_draw($s, 'me', min(PF_HAND_CAP, count($s['me']['hand']) + 1)); $e['drew'] = 1; }
                if ($m === 'leech' && $dmg > 0) { $mine['hp'] = min($mine['max'], $mine['hp'] + 1 + intdiv($val, 6)); $e['leeched'] = 1; }
                if ($m === 'warm' && $dmg > 0) { $w = 0.25 * $dmg * $s['cm']; $s['bar']['now'] += $w; $s['bar']['charm'] += $w; }
            }
            break;
        case 'guard':
            $mine['block'] += $val + ($m === 'hardy' ? 2 : 0);
            if ($tile['tag'] === 'hold') $mine['keep'] += $val + ($m === 'hardy' ? 2 : 0);
            if ($tile['tag'] === 'thorns') $mine['thorns'] = true;
            if ($tile['tag'] === 'evade') { $mine['evade'] = 1; if ($who === 'me') $mine['evd'] = 1; }   // 2.7.01: evd = you played an Evade this round (its poison tick does nothing even after the Evade made a Hurt miss)
            if ($tile['tag'] === 'mend' && $who === 'me') $mine['hp'] = min($mine['max'], $mine['hp'] + 2);
            if ($m === 'spiky' && $who === 'me') { $pr = 2 * $s['hm']; $s['fh']['now'] += $pr; }
            if ($seam && $prev && $prev['t'] === 'hurt' && $prevBy === $other) {   // Riposte across the seam: reflect part of the hit
                $refl = intdiv($val, 2);
                $e['combo'] = $e['combo'] ?: 'Riposte';
                if ($who === 'me') { $add = $refl * $s['hm']; $s['fh']['now'] += $add; $e['bar'] = pf_round($add, 1); }
                else {   // the foe's reflect goes through your block like any other hit
                    $abs = min($theirs['block'], $refl); $theirs['block'] -= $abs; $refl -= $abs;
                    $e['reflect'] = min($refl, $theirs['hp']); $theirs['hp'] = max(0, $theirs['hp'] - $refl);
                }
            }
            break;
        case 'heal':
            if ($who === 'me') { $mine['hp'] = max($mine['hp'], min($mine['max'], $mine['hp'] + $val + ($m === 'tender' ? 2 : 0))); if ($m === 'soft') $s['foe']['agg'] += 2; }
            else $e['healed'] = pf_round(pf_foe_heal($s, (float)$val), 1);   // the creature's yield bar goes back by what it could take back (2.7.06: the amount is in the event)
            break;
        case 'charm':
            if ($who === 'me') {
                $add = $val * $s['cm']; if (!empty($s['foe']['ab']) && ($wy = pfb_ab($s, 'wary'))) $add *= (float)$wy['mult'];   // 2.7.01 Wary
                $s['bar']['now'] += $add; $s['bar']['charm'] += $add; $e['bar'] = pf_round($add, 1);
                if ($tile['tag'] === 'hum') $s['foe']['agg'] += 2;
                if ($tile['tag'] === 'lull') pf_skip($s, $root);
                if ($tile['tag'] === 'bond' && $s['cm'] > 0 && $s['bond'] < 3) { $s['bond']++; $s['cm'] = min(1.0, $s['cm'] + 0.1); $e['bonded'] = 1; }
                if ($m === 'soft') $s['foe']['agg'] += 2;
            }
            break;
        case 'soothe':
            if ($who === 'me') $s['foe']['agg'] += $val;   // pool that blunts the foe's next Hurt(s) this turn
            break;
        case 'trick':   // setup: it pays through Ambush and Bait; Pluck also tries to lift an item
            if ($ft && $who === 'foe') {   // the creature's class tricks
                if ($root && $tile['tag'] === 'quick') $s['foe']['again'] = 1;
                if ($tile['tag'] === 'evade') $mine['evade'] = 1;
                if ($tile['tag'] === 'bash') $mine['bashnext'] = 1;
                if ($tile['tag'] === 'thorns') $mine['thorns'] = true;
                if ($tile['tag'] === 'poison') { $theirs['poison'] = min(PF_POISON_CAP, (int)($theirs['poison'] ?? 0) + 2); $theirs['poison_v'] = max((int)($theirs['poison_v'] ?? 0), max(1, (int)ceil((!empty($s['v1']) ? (int)$tile['v'] : $val) / 2))); $e['poisoned'] = $theirs['poison']; }
                if ($tile['tag'] === 'trip') { $theirs['slowdraw'] = 1; $e['tripped'] = 1; }
                if ($tile['tag'] === 'heal') $e['healed'] = pf_round(pf_foe_heal($s, (float)$val), 1);
            }
            if ($root && $who === 'me' && $tile['tag'] === 'pluck') {
                if (!$s['can_pluck'] || $s['plucked']) $e['pluck'] = 'none';
                else {   // a low chance, boosted by Luck; a legendary creature is harder to rob
                    $ch = min(35, 8 + 3 * $mine['luckmod']) / ($s['boss'] ? 2 : 1);
                    if (pf_rand($s, 1000) < $ch * 10) { $s['plucked'] = 1; $e['pluck'] = 'got'; } else $e['pluck'] = 'missed';
                }
            }
            break;
        case 'item':
            if ($who === 'me') { $mine['hp'] = max($mine['hp'], min($mine['max'], $mine['hp'] + $val + ($m === 'tender' ? 2 : 0))); if ($m === 'soft') $s['foe']['agg'] += 2; }   // Snack/Item: heal; the caller consumes the real item
            break;
    }
    if ($root && $who === 'me' && $ft) { if ($tile['tag'] === 'plenty') $mine['more'] = 1; if ($tile['tag'] === 'simmer') $mine['regen'] = 2; }   // 2.6.990: Plenty (next round you hold 6 pieces), Simmer (heals 2 as each of your next 2 turns starts)
    if ($root && $who === 'me' && $m === 'sticky' && $fit && empty($s['v1']['rw5'])) pf_draw($s, 'me', min(PF_HAND_CAP, count($s['me']['hand']) + 1));
    if ($root && $who === 'me' && $m === 'lucky' && empty($s['lucky_used'][$tile['k']])) { $s['lucky_used'][$tile['k']] = 1; $mine['redraws'] = min(3, $mine['redraws'] + 1); }
    if (!empty($ck) && !empty(PF_COMBOS[$ck]['barPct']) && $who === 'me') {   // Win Over: a slice of bar
        $add = $val * PF_COMBOS[$ck]['barPct'] / 100 * $s['cm']; if (!empty($s['foe']['ab']) && ($wy = pfb_ab($s, 'wary'))) $add *= (float)$wy['mult']; $s['bar']['now'] += $add; $s['bar']['charm'] += $add; $e['bar'] = pf_round(($e['bar'] ?? 0) + $add, 1);
    }
    unset($mine, $theirs);
}

/** Resolve a list of tiles for one side onto the strip. Mutates state, returns events for the client. */
function pf_resolve(array &$s, string $who, array $tiles): array
{
    $ev = [];
    $other = $who === 'me' ? 'foe' : 'me';
    $s[$who]['block'] = $s[$who]['keep']; $s[$who]['keep'] = 0;   // your guard from last turn is spent when you act again (a Hold guard carries over once)
    $s[$who]['thorns'] = false; $s[$who]['evade'] = 0;
    foreach ($tiles as $tile) {
        if ($s['over']) { $s[$who]['discard'][] = $tile; continue; }   // the fight ended mid-chain: the rest just go to the discard
        [$prev, $prevBy] = pf_open($s);
        [$val, $fit, $ck] = pf_value($prev, $tile, $prevBy === $who);   // your combos chain off your own tiles only; a snug fit works across the seam
        $e = ['by' => $who, 'tag' => $tile['tag'], 'mod' => (string)($tile['m'] ?? ''), 'k' => $tile['k'], 'n' => $tile['n'], 't' => $tile['t'], 'v' => $val, 'fit' => $fit, 'combo' => $ck ? PF_COMBOS[$ck]['name'] : null];
        pf_apply($s, $who, $tile, $val, $fit, $ck, $prev, $prevBy, $e);
        $s['strip'][] = ['by' => $who, 'tile' => $tile];
        if (count($s['strip']) > 24) $s['strip'] = array_slice($s['strip'], -12);
        $s[$who]['discard'][] = $tile;
        $ev[] = $e;
        pf_check_end($s);
    }
    return $ev;
}

function pf_check_end(array &$s): bool
{
    if ($s['over']) return true;
    if (!empty($s['foe']['ab'])) pfb_ab_enrage($s);   // 2.7.01 Enrage: checked wherever the bars can have moved
    // 2.6.78 (v1): the bars are compared as they are SHOWN (one decimal, like the replay's barnow / fhnow and the page), so a bar that reads full always ends the fight (Josh: "the charm bar fills but the game does not end until you play another charm")
    $v1 = !empty($s['v1']); $fn = $v1 ? pf_round((float)$s['fh']['now'], 1) : $s['fh']['now']; $bn = $v1 ? pf_round((float)$s['bar']['now'], 1) : $s['bar']['now'];
    if ($v1 && !empty($s['v1']['onebar'])) {   // 2.6.95 (one shared bar): Hurt and Charm fill the same bar; the larger share names the ending (bosses are always seen off)
        if (pf_round((float)$s['fh']['now'] + (float)$s['bar']['now'], 1) >= $s['fh']['max']) { $s['over'] = ($s['cm'] > 0 && (empty($s['boss']) || !empty($s['v1']['rw5'])) && $s['bar']['now'] > $s['fh']['now']) ? 'charmed' : 'seen_off'; return true; }
        if ($s['me']['hp'] <= 0) { $s['over'] = 'defeat'; return true; }
        return false;
    }
    if ($fn >= $s['fh']['max']) { $s['over'] = 'seen_off'; return true; }   // its health is gone: it backs off
    if ($s['cm'] > 0 && $bn >= $s['bar']['max']) { $s['over'] = 'charmed'; return true; }   // the charm bar is full: won over
    if ($s['me']['hp'] <= 0) { $s['over'] = 'defeat'; return true; }
    return false;
}

/** Remove tiles from the player's hand by index list; returns the tiles in play order or null when the list is illegal. */
function pf_pick(array $s, array $idx): ?array
{
    $idx = array_values($idx);
    foreach ($idx as $i) if (!is_int($i)) return null;
    if (!$idx || count($idx) > PF_CHAIN_MAX || count($idx) !== count(array_unique($idx))) return null;
    $out = [];
    foreach ($idx as $i) {
        if (!is_int($i) || $i < 0 || $i >= count($s['me']['hand'])) return null;
        $out[] = $s['me']['hand'][$i];
    }
    return $out;
}

/**
 * The player plays a chain. $turn must equal state turn (double taps / stale clients are ignored: returns null).
 * $canPlay(tile): ?string — optional hook, a non-null return is a refusal reason (snack with no snacks).
 * Returns ['ev'=>[...], 'err'=>?string]; err set means nothing changed.
 */
function pf_play(array &$s, array $idx, int $turn, ?callable $canPlay = null): array
{
    if ($s['over']) return ['ev' => [], 'err' => 'The fight is over.'];
    if ($turn !== $s['turn']) return ['ev' => [], 'err' => 'stale'];
    $tiles = pf_pick($s, $idx);
    if ($tiles === null) return ['ev' => [], 'err' => 'Pick 1 to 4 tiles from your hand.'];
    foreach ($tiles as $i => $t) if ($t['tag'] === 'heavy' && ($t['m'] ?? '') !== 'steady' && $i !== count($tiles) - 1) return ['ev' => [], 'err' => 'A heavy tile has to go last in the chain.'];
    if ($canPlay) foreach ($tiles as $t) if (($why = $canPlay($t)) !== null) return ['ev' => [], 'err' => $why];
    $rm = $idx; rsort($rm);
    foreach ($rm as $i) array_splice($s['me']['hand'], $i, 1);
    $ev = pf_resolve($s, 'me', $tiles);
    $mine = count($tiles);
    $counted = count(array_filter($tiles, fn($t) => ($t['m'] ?? '') !== 'swift'));   // a Swift tile does not count towards the full chain that gives the foe an extra move
    if (!$s['over']) {
        $reply = pf_foe_turn($s, $counted === PF_CHAIN_MAX ? 1 : 0);
        $ev = array_merge($ev, $reply);
    }
    if (!$s['over']) pf_end_turn($s);
    $s['log'][] = ['turn' => $s['turn'], 'n' => $mine];
    return ['ev' => $ev, 'err' => null];
}

/** Foe chain length: small 1-2 tiles, others 2, boss 3; plus the +1 when you play a full chain of four. */
function pf_foe_len(array $s, int $extra): int
{
    $base = $s['size'] === 'small' ? 1 : ($s['boss'] ? 3 : 2);
    if ($s['size'] === 'small' && $s['turn'] % 2 === 0) $base = 2;
    return max(1, min(count($s['foe']['hand']), $base + $extra - (int)$s['foe']['slow']));
}

function pf_foe_turn(array &$s, int $extra): array
{
    $ev = [];
    if ($s['foe']['poison'] > 0) {   // Sting: the poison works on the creature before it acts
        $add = $s['foe']['poison_v'] * $s['hm'];
        $s['fh']['now'] += $add; $s['foe']['poison']--;
        if ($s['foe']['poison'] === 0) $s['foe']['poison_v'] = 0;
        $ev[] = ['by' => 'me', 'tag' => 'poison', 'k' => 'poison', 'n' => 'Poison', 't' => 'hurt', 'v' => (int)pf_round($add), 'fit' => false, 'combo' => null, 'tick' => true];
        if (pf_check_end($s)) return $ev;
    }
    $n = pf_foe_len($s, $extra);
    $plan = pf_foe_plan($s, $n);
    $hand = $s['foe']['hand'];
    $tiles = [];
    foreach ($plan as $i) $tiles[] = $hand[$i];
    $rm = $plan; rsort($rm);
    foreach ($rm as $i) array_splice($s['foe']['hand'], $i, 1);
    $ev = array_merge($ev, pf_resolve($s, 'foe', $tiles));
    $s['foe']['agg'] = 0;   // Soothe lasts the foe's next turn only
    $s['foe']['slow'] = 0;  // so does Trip
    return $ev;
}

/** Foe AI: best ordered chain of $n tiles from its hand, by value on the strip, weighted by how things stand. Deterministic (ties: lowest index). */
function pf_foe_plan(array $s, int $n): array
{
    $hand = $s['foe']['hand'];
    $h = count($hand);
    if ($n <= 0 || $h === 0) return [];
    $best = null; $bestScore = -1e9;
    $walk = function (array $chosen, array $used) use (&$walk, &$best, &$bestScore, $n, $h, $hand, $s) {
        if (count($chosen) === $n) {
            $sc = pf_plan_score($s, array_map(fn($i) => $hand[$i], $chosen));
            if ($sc > $bestScore + 1e-9) { $bestScore = $sc; $best = $chosen; }
            return;
        }
        for ($i = 0; $i < $h; $i++) if (!isset($used[$i])) $walk([...$chosen, $i], $used + [$i => true]);
    };
    $walk([], []);
    return $best ?? [];
}

function pf_plan_score(array $s, array $tiles): float
{
    [$prev, $prevBy] = pf_open($s);
    $ok = $prevBy === 'foe';
    $myHp = $s['me']['hp'] - $s['me']['block'];
    $barLeft = $s['fh']['max'] - $s['fh']['now'];
    $sc = 0.0; $dmg = 0.0;
    foreach ($tiles as $t) {
        [$v] = pf_value($prev, $t, $ok);
        $ok = true;
        switch ($t['t']) {
            case 'hurt': $sc += $v * 1.0; $dmg += $v; break;
            case 'guard': $sc += $v * 0.55; break;
            case 'heal': $sc += min($v, $s['fh']['now']) * ($barLeft < $s['fh']['max'] * 0.4 ? 1.2 : 0.6); break;
            case 'trick': $sc += 1.0; break;
        }
        $prev = $t;
    }
    if ($dmg >= $myHp) $sc += 20;   // lethal
    return $sc;
}

/** The creature recovers $val. 2.6.989 (one shared bar): the heal takes the Yield bar down, the Hurt part first, then the Charm part; two bars (a 2.6.94 fight): only the health bar. */
function pf_foe_heal(array &$s, float $val): float
{   // the creature takes back progress on the yield bar: damage first, then charm. Returns what it actually took back (never more than the bar held)
    if (empty($s['v1']['onebar'])) { $d = min((float)$s['fh']['now'], $val); $s['fh']['now'] = max(0.0, $s['fh']['now'] - $val); return max(0.0, $d); }
    $d = min((float)$s['fh']['now'], $val); $s['fh']['now'] -= $d; $rest = $val - $d; $c = 0.0;
    if ($rest > 0) { $c = min((float)$s['bar']['now'], $rest); $s['bar']['now'] -= $c; $s['bar']['charm'] = max(0.0, (float)$s['bar']['charm'] - $c); }
    return max(0.0, $d + $c);
}

/** After the foe's reply: player's next turn begins. Refill hands, bump turn, apply stall cap, refresh intent and redraws. */
function pf_end_turn(array &$s): void
{
    pf_draw($s, 'foe', $s['foe']['hsize']);
    $s['turn']++;
    pf_draw($s, 'me', min(PF_HAND_CAP, count($s['me']['hand']) + PF_DRAW));
    if ($s['turn'] > PF_TURN_CAP) { $s['over'] = $s['boss'] ? 'defeat' : 'stall'; return; }   // a boss is not escaped by dawdling
    pf_intent($s);
}

/** Foe intent for the icon: the type it would open with against the current open end. A tendency, not a promise: your chain can change its plan. */
function pf_intent(array &$s): void
{
    $plan = pf_foe_plan($s, pf_foe_len($s, 0));
    $s['foe']['intent'] = $plan ? $s['foe']['hand'][$plan[0]]['t'] : null;
}

/** Luck redraw: swap one hand tile for a fresh draw. Costs one of the turn's redraws. */
function pf_redraw(array &$s, int $handIdx, int $turn): bool
{
    if ($s['over'] || $turn !== $s['turn'] || $s['me']['redraws'] < 1 || $handIdx < 0 || $handIdx >= count($s['me']['hand'])) return false;
    $t = array_splice($s['me']['hand'], $handIdx, 1)[0];
    unset($t['flip'], $t['ft']);   // v1 board rules: a flipped piece goes back the right way up
    $s['me']['discard'][] = $t;
    $s['me']['redraws']--;
    pf_draw($s, 'me', count($s['me']['hand']) + 1);
    return true;
}

/** Run: always works against non-bosses (no reward, no loss). */
function pf_run(array &$s): bool
{
    if ($s['over'] || !$s['run_ok']) return false;
    $s['over'] = 'run';
    return true;
}

/** What the client may see: never the draw pile or the foe's hand (only its size and intent icon). */
function pf_view(array $s): array
{
    $strip = array_map(fn($x) => ['by' => $x['by'], 'n' => $x['tile']['n'], 't' => $x['tile']['t'], 'v' => $x['tile']['v'], 'r' => $x['tile']['r']], array_slice($s['strip'], -4));
    [$ot, $oby] = pf_open($s);
    $open = $ot['r'] ?? null;
    return [
        'turn' => $s['turn'], 'over' => $s['over'],
        'hp' => $s['me']['hp'], 'max' => $s['me']['max'], 'block' => $s['me']['block'],
        'hand' => array_map(fn($t) => ['n' => $t['n'], 't' => $t['t'], 'v' => $t['v'], 'r' => $t['r'], 'hole' => PF_HOLE[$t['t']], 'tag' => $t['tag'], 'm' => (string)($t['m'] ?? '')], $s['me']['hand']),
        'redraws' => $s['me']['redraws'],
        'bar' => ['now' => pf_round($s['bar']['now'], 1), 'max' => $s['bar']['max'], 'hurt' => 0, 'charm' => pf_round($s['bar']['charm'], 1)],
        'fh' => ['now' => pf_round($s['fh']['now'], 1), 'max' => $s['fh']['max']], 'charmable' => $s['cm'] > 0,
        'foe' => ['name' => $s['foe']['name'], 'hand' => count($s['foe']['hand']), 'intent' => $s['foe']['intent'], 'block' => $s['foe']['block'], 'calm' => $s['foe']['agg']],
        'piles' => ['draw' => count($s['me']['draw']), 'discard' => count($s['me']['discard'])], 'strip' => $strip, 'open' => $open, 'open_t' => $ot['t'] ?? null, 'open_v' => $ot['v'] ?? 0, 'open_by' => $oby, 'can_run' => $s['run_ok'], 'combos' => PF_COMBOS,
    ];
}
