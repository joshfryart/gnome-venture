<?php
declare(strict_types=1);

/* One player, no internet: pages and links that need other players are out of the way. (stub: W1-14 makes it real) */

/** Called by require_login() on every page while solo_app is 1: redirect() away from a hidden page. */
function solo_gate(): void
{
}

/** Is this page link, card or feature hidden in the app? */
function solo_hide(string $key): bool
{
    return false;
}

/** The dock menus of this gnome. */
function rwh_nav__solo(array $groups, array $u): array
{
    return $groups;
}
