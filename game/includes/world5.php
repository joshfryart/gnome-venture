<?php
declare(strict_types=1);

/* The world cut to five regions. (stub: W1-1 makes it real. It must set world5_done to 1 as its last write, and be safe to call again.) */

/** Remove the nine closed regions and set the levels and ruin flags, once. Called by first_run.php, and by bootstrap.php as a safety net while world5_done is not 1. */
function world5_prune(): void
{
}

/** The five Great Repairs in ruins, the five mend havens not. */
function world5_ruins_fix(): void
{
}
