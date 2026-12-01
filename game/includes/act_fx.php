<?php
declare(strict_types=1);
/**
 * 2.9.90 rebuild the area: act animations, the server half (claude/plan-rebuild-final.md sections 4 and 8).
 * A request-level collector: whatever a request does (a stop act, a latch, a crate, a Rebuild milestone, a town act) notes its effect here with
 * act_fx_note(); the reply takes it once with act_fx_take() (flash() of functions.php for the full-page path, here_do_reply() / spot_card_reply()
 * for the JSON path). assets/actfx.js plays it (window.gvActFx).
 *
 * Payload (section 4): {k: kind or act slug, r: win|near|miss|done, i: icon, latch: ''|repairs|larder|cheer, ms: 0|15|34|50|75|100, crate: 0|1}
 *   k   stop act kinds (check craft tend contest pick power collect lore rest buy snack swap seedswap gossip thread), the named acts
 *       (mend_board tidy_yard fill_shelf hang_lanterns), town square acts: 'town' (r win = done, miss = failed), 'read' (library read),
 *       'quiz' (r win = right, miss = wrong); 'crate' for a crate hand-in. Anything else plays the plain recipe (icon pop).
 *   a   optional, only with a milestone: the area's region code in lower case (na, mena ...), so actfx.js can show its drawn keepsake at 100
 *       (claude/art-wiring-contract.md 2). Left out of the payload when empty.
 * Notes merge: a later k / r / i replaces the earlier; latch keeps the first; ms keeps the highest; crate is sticky.
 * Every call is guarded by core (rb_fx_note, rb_fx_ready): with act_fx_on 0 or Lasting marks off nothing is kept and take gives null.
 */

const ACT_FX_R = ['win', 'near', 'miss', 'done'];
const ACT_FX_LATCH = ['repairs', 'larder', 'cheer'];
const ACT_FX_MS = [0, 15, 34, 50, 75, 100];

/** The switch: act_fx_on 1 and Lasting marks on. */
function act_fx_on(): bool
{
    return setting('act_fx_on') === '1' && setting('stop_marks_open') === '1';
}

/** @internal the pending note of this request (null = none). */
function &act_fx_slot(): ?array
{
    static $slot = null;
    return $slot;
}

/** One clean payload with every key (unknown or bad values dropped to their empty value). */
function act_fx_clean(array $fx): array
{
    $k = strtolower((string)($fx['k'] ?? ''));
    $r = (string)($fx['r'] ?? '');
    $i = trim((string)($fx['i'] ?? ''));
    $latch = (string)($fx['latch'] ?? '');
    $ms = (int)($fx['ms'] ?? 0);
    $area = strtolower((string)($fx['a'] ?? ''));
    return [
        'k' => preg_match('/^[a-z0-9_]{1,40}$/', $k) ? $k : '',
        'r' => in_array($r, ACT_FX_R, true) ? $r : '',
        'i' => ($i !== '' && !preg_match('/[<>&"\'\\\\]/', $i)) ? mb_substr($i, 0, 8) : '',
        'latch' => in_array($latch, ACT_FX_LATCH, true) ? $latch : '',
        'ms' => in_array($ms, ACT_FX_MS, true) ? $ms : 0,
        'crate' => !empty($fx['crate']) ? 1 : 0,
    ] + (preg_match('/^[a-z]{2,4}$/', $area) ? ['a' => $area] : []);
}

/** Has the payload anything to play? */
function act_fx_any(array $fx): bool
{
    return ($fx['k'] ?? '') !== '' || ($fx['latch'] ?? '') !== '' || (int)($fx['ms'] ?? 0) > 0 || !empty($fx['crate']);
}

/** Merge $b into $a (both clean): see the file comment. */
function act_fx_merge(array $a, array $b): array
{
    if ($b['k'] !== '') { $a['k'] = $b['k']; $a['r'] = $b['r']; $a['i'] = $b['i'] !== '' ? $b['i'] : $a['i']; }
    elseif ($b['i'] !== '' && $a['i'] === '') $a['i'] = $b['i'];
    if ($a['latch'] === '') $a['latch'] = $b['latch'];
    $a['ms'] = max($a['ms'], $b['ms']);
    $a['crate'] = $a['crate'] || $b['crate'] ? 1 : 0;
    if (isset($b['a'])) $a['a'] = $b['a'];
    return $a;
}

/** Note an effect for this request. Nothing while the switch is off. */
function act_fx_note(array $fx): void
{
    if (!act_fx_on()) return;
    $c = act_fx_clean($fx);
    if (!act_fx_any($c)) return;
    $slot = &act_fx_slot();
    $slot = $slot === null ? $c : act_fx_merge($slot, $c);
}

/** Take the pending effect (and empty the collector). Null when there is none, or when the switch is off. */
function act_fx_take(): ?array
{
    $slot = &act_fx_slot();
    $fx = $slot;
    $slot = null;
    if (!act_fx_on() || $fx === null || !act_fx_any($fx)) return null;
    return $fx;
}

/**
 * For a JSON reply (here_do_reply, spot_card_reply): the pending effect plus any that a flash made during the request carried onto a toast
 * (take_toasts). The toasts lose their fx (one effect per act, played by the reply's own handler). Null = no fx key.
 * @param list<array> $toasts
 */
function act_fx_reply(array &$toasts): ?array
{
    $fx = null;
    foreach ($toasts as &$t) {
        if (isset($t['fx']) && is_array($t['fx'])) {
            $c = act_fx_clean($t['fx']);
            $fx = $fx === null ? $c : act_fx_merge($fx, $c);
        }
        unset($t['fx']);
    }
    unset($t);
    $now = act_fx_take();
    if ($now !== null) $fx = $fx === null ? $now : act_fx_merge($fx, $now);
    if (!act_fx_on() || $fx === null || !act_fx_any($fx)) return null;
    return $fx;
}
