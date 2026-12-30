<?php
// Fights of the five regions around the table: Shoo for small fry, twice the XP for the first calm of a species, no dead hand (includes/adventure.php, includes/pfboard.php).
// Usage: php tests/fights5.php      (thousands of hands: php tests/pf_bots.php r5soft)
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/adventure.php'; require_once APP_ROOT . '/includes/pfight_game.php'; require_once APP_ROOT . '/includes/stops.php';
q('UPDATE users SET level = 21, xp = ? WHERE id = ?', [xp_for_level(21), $uid]);
$loc = (int)q_val("SELECT id FROM locations WHERE slug = 'v-na-1-1'");
foreach (q('SELECT id FROM routes WHERE a_id = ? OR b_id = ?', [$loc, $loc])->fetchAll() as $r) if (start_expedition(rw_app_user($uid), (int)$r['id'])[0]) break;
$row = fn(): array => q_one("SELECT * FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
$cr = fn(string $slug): array => q_one('SELECT * FROM creatures WHERE slug = ?', [$slug]);
$enc = fn(array $c, int $lv = 0): array => ['type' => 'creature', 'id' => (int)$c['id'], 'lv' => $lv, 'sp' => 100, 'hpp' => 100, 'hp' => (int)$c['hp'], 'max' => (int)$c['hp'], 'bark' => 0, 'poison' => 0, 'used' => false];
$snail = $cr('garden-snail'); $me = rw_app_user($uid); $exp = $row();

// ---- who may be shooed
$e = $enc($snail);
ok('a creature five levels or more under the gnome can be shooed', fight_can_shoo($me, $exp, $e));
ok('one level nearer and it is a fight', fight_can_shoo(['level' => (int)$snail['level'] + 5] + $me, $exp, $e) && !fight_can_shoo(['level' => (int)$snail['level'] + 4] + $me, $exp, $e));
ok('not in a lair or a delve, not once the fight is on', !fight_can_shoo($me, ['kind' => 'lair'] + $exp, $e) && !fight_can_shoo($me, ['kind' => 'delve'] + $exp, $e) && !fight_can_shoo($me, $exp, $e + ['pf' => ['x' => 1]]));
$boss = q_one("SELECT * FROM creatures WHERE size = 'boss' AND level < 16 ORDER BY level LIMIT 1") ?: q_one("SELECT * FROM creatures WHERE size = 'boss' ORDER BY level LIMIT 1");
ok('never a boss', !fight_can_shoo(['level' => 100] + $me, $exp, $enc($boss)));
stop_prog_set($uid, 0, 'mend:try', $loc, ['key' => 'clear', 'kind' => 'calm', 'exp' => (int)$exp['id']]);
ok('never the one a mend is about', !fight_can_shoo($me, $exp, $e));
q("DELETE FROM stop_prog WHERE user_id = ? AND k = 'mend:try'", [$uid]);

// ---- what Shoo gives
$x0 = q_one('SELECT xp, coins FROM users WHERE id = ?', [$uid]); $grants = count(pfd_grants($uid)); $drops = 0;
for ($i = 0; $i < 30; $i++) { $x = $row(); $x['encounter'] = json_encode($e); $n = (int)q_val('SELECT SUM(qty) FROM user_items WHERE user_id = ?', [$uid]); $gone = fight_shoo($me, $x) && $x['encounter'] === null && $x['status'] === 'active' && empty($x['_won']); $drops += (int)q_val('SELECT SUM(qty) FROM user_items WHERE user_id = ?', [$uid]) - $n; if (!$gone) break; }
ok('it is gone and the walk goes on', $gone);
ok("it drops things ($drops from 30)", $drops > 0);
ok('no XP, no Petals, nothing for the trophies', q_one('SELECT xp, coins FROM users WHERE id = ?', [$uid]) == $x0 && count(pfd_grants($uid)) === $grants);
$x = $row(); $x['encounter'] = json_encode($e); $did = fight_stand($me, $x);
ok('Fight: the same creature, no second question', $did && !fight_can_shoo($me, $x, json_decode($x['encounter'], true)) && json_decode($x['encounter'], true)['id'] === (int)$snail['id']);
ok('the card says who and offers both', str_contains($h = fight_shoo_html($me, $e, fn(string $do, string $i, string $t, string $s = '', $b = '', string $c = ''): string => "[$do:$t:$s]"), 'Garden Snail') && str_contains($h, '[shoo:') && str_contains($h, '[stand:Fight:First one you calm'));

// ---- the first calm of a species
$xp = function (bool $calm) use ($uid, $snail, $row): int { $x = $row(); $a = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]); win_fight(rw_app_user($uid), $x, $snail, $calm, $calm); return (int)$_SESSION['fight_result']['xp']; };
$off = $xp(false); $one = $xp(true); $first = $_SESSION['fight_result']['first']; $two = $xp(true);
ok("seen off $off, first calm $one, second calm $two", $one === 2 * $two && $two > $off && $first === true && $_SESSION['fight_result']['first'] === false);

// ---- no dead hand
$foe = pfd_foe_row($snail, 'NA'); $deck = pfd_start_fight($me, ['level' => 21] + array_fill_keys(['grit', 'nimble', 'hardiness', 'charm', 'lore', 'luck', 'sense'], 0), [], true);
$temper = fn(array $h): int => count(array_filter($h, fn($t) => in_array($t['t'], PFB_TEMPER_T, true))); $low = 9;
$guard = array_values(array_filter($deck, fn($t) => !in_array($t['t'], PFB_TEMPER_T, true))); $hurt = array_values(array_filter($deck, fn($t) => $t['t'] === 'hurt'));
$thin = array_merge($guard, $guard, array_slice($hurt, 0, 2));   // two Hurt pieces in a pile of guard
for ($i = 1; $i <= 60; $i++) $low = min($low, $temper(pfb_new(['hp' => 90, 'max_hp' => 90, 'stats' => ['level' => 21], 'deck' => $thin, 'luck' => 0], $foe, $i, ['blank' => true, 'v1' => true])['me']['hand']));
ok('a new hand always holds two pieces that lower Temper', $low === 2, "lowest $low of " . count($thin));
$s = pfb_new(['hp' => 90, 'max_hp' => 90, 'stats' => ['level' => 21], 'deck' => $deck, 'luck' => 0], $foe, 5, ['blank' => true, 'v1' => true]); unset($s['start']);
$n = count($s['me']['hand']) + count($s['me']['draw']) + count($s['me']['discard']); $odd = ['L' => ['knob', 'moss'], 'R' => ['knob', 'moss'], 'T' => ['knob', 'moss'], 'B' => ['knob', 'moss']];
foreach ($s['pcs'] as $k => $p) $s['pcs'][$k]['tile'] = ['k' => 'odd', 'ed' => $odd] + $p['tile'];   // nothing in the box fits this
pfb_deal_fair($s); $i = $s['me']['smooth'] ?? -1; $t = $s['me']['hand'][$i] ?? [];
ok('when nothing fits, the strongest such piece gets smooth sides and fits', isset($t['ed0']) && pfb_cells($s, $t, 'me') && $t['v'] === max(array_column(array_filter($s['me']['hand'], fn($q) => in_array($q['t'], PFB_TEMPER_T, true)), 'v')));
ok('the table says so', str_contains((string)(pfb_view($s)['guide']['text'] ?? ''), (string)($t['n'] ?? '?')));
$was = $t['ed0'] ?? null; foreach ($s['pcs'] as $k => $p) $s['pcs'][$k]['tile'] = ['k' => 'blank', 'n' => 'Blank', 't' => 'blank', 'v' => 0, 'tag' => '', 'r' => null];
pfb_deal_fair($s);
ok('next round it has its own sides again, and no piece is lost', !isset($s['me']['smooth']) && $s['me']['hand'][$i]['ed'] === $was && count($s['me']['hand']) + count($s['me']['draw']) + count($s['me']['discard']) === $n);
rw_app_end();
