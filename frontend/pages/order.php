<?php
declare(strict_types=1);

// Old URL kept for backwards compatibility: the order page lives in orders.php?order_id=N
require_once __DIR__ . '/../bootstrap.php';
require_once APP_ROOT . '/backend/includes/init.php';

$orderId = int_from_request($_GET, 'order_id', 0);
redirect($orderId > 0 ? 'orders.php?order_id=' . $orderId : 'orders.php');
