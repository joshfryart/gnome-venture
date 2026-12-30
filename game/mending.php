<?php
declare(strict_types=1);
/** Mending now (the rail's Mend button): the place you stand in, every place in work, the Great Repair's jar, and the way to Story, Tasks and the Puzzle box. */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (!rw_on()) redirect('here.php');
rw_load_modules();
require_once __DIR__ . '/includes/mend_now.php';
page_header('Mending now');
echo mend_now_html($u);
page_footer();
