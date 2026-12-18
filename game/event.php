<?php
declare(strict_types=1);
// 3.0.08: the random page-view events are gone (Josh, 2026-12-18). This page only sends an old form back home.
require __DIR__ . '/includes/bootstrap.php';
unset($_SESSION['event_pending']);
redirect('index.php');
