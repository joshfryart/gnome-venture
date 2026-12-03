<?php
// Edge cases for the puzzle table's layout test (tests/pftable_layout.js, LONG=1): bends the fight under way of the test gnome (sprout) into shapes play rarely shows.
// php tests/pftable_edge_seed.php GAME key=value ...     (after pbox_v1_seed.php GAME fight ... and midfight ...)
//   hand=N        the hand holds N pieces (0 to 9: cut, or the first pieces again)
//   hp=N max=N    your health and its maximum          guard=N   your guard          fguard=N   the creature's guard
//   bar=N barmax=N   the creature's Yield bar (now / max)
//   hist=N        the Played list holds N rows (0 = none; more = the rows again)
//   noenv=1       no environment pieces waiting (the legend has only its label, help and speed)
//   piece=long    the first hand piece has a very long name
//   name=TEXT     the creature's name in this fight (the creatures row is NOT changed; pass the text with _ for spaces)
// Looks only: the state may not be one the rules can reach. Never used by the game.
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/adventure.php';
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$exp = active_expedition((int)$u['id']);
if (!$exp || !$exp['encounter']) { fwrite(STDERR, "no fight under way\n"); exit(1); }
$enc = json_decode((string)$exp['encounter'], true);
if (empty($enc['pf'])) { fwrite(STDERR, "the fight is not dealt\n"); exit(1); }
$s = &$enc['pf']; $did = [];
foreach (array_slice($argv, 2) as $a) {
    [$k, $v] = array_pad(explode('=', $a, 2), 2, '1');
    switch ($k) {
        case 'hand':
            $n = max(0, min(9, (int)$v)); $h = array_values((array)$s['me']['hand']); $src = $h ?: array_values((array)($s['me']['draw'] ?? []));
            while (count($h) < $n && $src) $h[] = $src[count($h) % count($src)];
            $s['me']['hand'] = array_slice($h, 0, $n); break;
        case 'hp': $s['me']['hp'] = (int)$v; $exp['hp'] = (int)$v; $enc['hp'] = $enc['hp'] ?? 0; break;
        case 'max': $s['me']['max'] = (int)$v; $exp['max_hp'] = (int)$v; break;
        case 'guard': $s['me']['block'] = (int)$v; break;
        case 'fguard': $s['foe']['block'] = (int)$v; break;
        case 'bar': $s['bar']['now'] = (float)$v; if (isset($s['fh'])) $s['fh']['now'] = (float)$v; $s['bar']['hurt'] = (float)$v; break;
        case 'barmax': $s['bar']['max'] = (float)$v; if (isset($s['fh'])) $s['fh']['max'] = (float)$v; break;
        case 'hist':
            $n = max(0, (int)$v); $h = array_values((array)($enc['hist'] ?? [])); $src = $h;
            while (count($h) < $n && $src) $h[] = $src[count($h) % count($src)];
            $enc['hist'] = array_slice($h, 0, $n); break;
        case 'noenv': if (isset($s['env']['draw'])) $s['env']['draw'] = []; $s['envs'] = []; break;
        case 'piece': if (!empty($s['me']['hand'][0])) $s['me']['hand'][0]['n'] = 'Grandmother Thistledown\'s Exceedingly Long-Handled Twice-Mended Garden Hoe'; break;
        case 'name': $s['foe']['name'] = str_replace('_', ' ', $v); break;
        default: fwrite(STDERR, "unknown: $k\n"); exit(1);
    }
    $did[] = $k;
}
unset($s);
$exp['encounter'] = json_encode($enc);
q('UPDATE expeditions SET encounter = ?, hp = ?, max_hp = ? WHERE id = ?', [$exp['encounter'], (int)$exp['hp'], (int)$exp['max_hp'], (int)$exp['id']]);
echo 'edge: ' . implode(' ', $did) . "\n";
