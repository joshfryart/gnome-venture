<?php
declare(strict_types=1);
/**
 * Jeff's Piece Stall in Mossbottom (a tab of the Puzzle box page, puzzlebox.php?t=stall): one Polish a game day for Petals. The stall is open from anywhere, like the other Mossbottom counters.
 * Finished puzzles give a Polish too (pfight_puzzle_reward); what a Polish does is in pfdeck.php (pfd_polish_*).
 */
require_once __DIR__ . '/games.php';
require_once __DIR__ . '/pfight_game.php';
require_once __DIR__ . '/pfdeck.php';

function stall_price(array $u): int { return 100 + 20 * max(1, (int)$u['level']); }

/** Has today's Polish been sold? */
function stall_sold(int $uid): bool { return isset(pfd_grants($uid)['stall:' . game_day()]); }

/** Why the gnome cannot buy now, or null. */
function stall_why(array $u): ?string
{
    if (stall_sold((int)$u['id'])) return 'One a day. Come back tomorrow.';
    if (count(pfight_offers((int)$u['id'])) >= PF_OFFER_BANK) return 'You have ' . PF_OFFER_BANK . ' waiting. Use one first.';
    if ((int)$u['coins'] < stall_price($u)) return 'You need ' . money(stall_price($u)) . '.';
    return null;
}

/** Buy today's Polish. Returns [ok, message]. */
function stall_buy(array $u): array
{
    $uid = (int)$u['id'];
    if ($why = stall_why($u)) return [false, $why];
    $day = game_day(); $mark = 'stall:' . $day;
    db()->beginTransaction();
    try {
        q("DELETE FROM pf_grants WHERE user_id = ? AND piece_key LIKE 'stall:%' AND piece_key <> ?", [$uid, $mark]);
        $ok = pfd_mark($uid, $mark, 'stall') && take_petals($uid, stall_price($u), 'piece stall') && pfd_polish_give($uid, $mark, 1);
        if ($ok) db()->commit(); else db()->rollBack();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
    return $ok ? [true, 'Sold. Which piece shall we do?'] : [false, 'Jeff has dropped it. Try once more.'];
}
