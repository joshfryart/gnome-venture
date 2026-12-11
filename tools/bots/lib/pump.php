<?php
// Included at the TOP LEVEL of a main script that has set $gvb_gen (a Generator yielding request arrays and receiving result arrays).
// The child includes the game page here, at the top level, so the page's variables are globals exactly as under the web server.
while ($gvb_gen->valid()) {
    $gvb_req = $gvb_gen->current();
    [$gvb_pid, $gvb_sock] = gvb_fork();
    if ($gvb_pid === 0) {
        $gvb_file = gvb_child_setup($gvb_req, $gvb_sock);
        unset($gvb_gen, $gvb_pid, $gvb_req);
        if (isset($GLOBALS['GVB_REQ']['eval'])) { require dirname($gvb_file) . '/includes/bootstrap.php'; $GLOBALS['GVB_EVAL_RESULT'] = ($GLOBALS['GVB_REQ']['eval'])($GLOBALS['GVB_REQ']); exit(0); }
        include $gvb_file;
        exit(0);
    }
    $gvb_gen->send(gvb_collect($gvb_pid, $gvb_sock, $gvb_req));
}
