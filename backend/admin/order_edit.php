<?php
declare(strict_types=1);
// Load the app + admin check BEFORE any HTML so redirect() works after a form post.
require_once __DIR__ . '/../includes/init.php';
require_admin();

$pdo = db();
$admin_id = (int)$_SESSION['user']['user_id'];
$order_id = (int)($_GET['id'] ?? 0);

if (!$order_id) {
    flash_set('error', 'Invalid order ID.');
    redirect('admin/orders.php');
}

// Fetch order info
$stmt = $pdo->prepare("
    SELECT o.*, u.name as customer_name, u.email as customer_email, u.phone as customer_phone
    FROM orders o
    JOIN users u ON o.user_id = u.user_id
    WHERE o.order_id = ?
");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    flash_set('error', 'Order not found.');
    redirect('admin/orders.php');
}

// Text shown to the customer (notifications.message) for each new status
$status_messages = [
    'Preparing'        => 'Your order #%d is now being prepared.',
    'Out for Delivery' => 'Your order #%d is out for delivery.',
    'Delivered'        => 'Your order #%d has been delivered. Enjoy your meal!',
    'Cancelled'        => 'Your order #%d has been cancelled.',
];

// Handle status update (POST + CSRF + workflow rule)
if (is_post()) {
    verify_csrf();
    $old_status = (string)$order['status'];
    $new_status = (string)($_POST['status'] ?? '');

    if (!can_transition_order_status($old_status, $new_status)) {
        flash_set('error', "Invalid change: an order cannot go from \"$old_status\" to \"$new_status\".");
    } else {
        // Status change + customer notification + audit log: all or nothing.
        $pdo->beginTransaction();
        try {
            // "AND status = ?" makes sure two admins cannot overwrite each other.
            $update = $pdo->prepare('UPDATE orders SET status = ?, updated_at = NOW() WHERE order_id = ? AND status = ?');
            $update->execute([$new_status, $order_id, $old_status]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Order was changed by someone else. Reload and try again.');
            }

            // 1) Tell the customer
            $pdo->prepare('INSERT INTO notifications (user_id, order_id, message) VALUES (?, ?, ?)')
                ->execute([(int)$order['user_id'], $order_id, sprintf($status_messages[$new_status], $order_id)]);

            // 2) Record it for the admin audit trail
            $pdo->prepare('INSERT INTO audit_logs (admin_id, action, target_table, target_id, details) VALUES (?, ?, ?, ?, ?)')
                ->execute([$admin_id, 'order_status_changed', 'orders', $order_id, "$old_status -> $new_status"]);

            $pdo->commit();
            flash_set('success', "Order #$order_id moved to $new_status. The customer was notified.");
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', $e instanceof RuntimeException ? $e->getMessage() : 'Could not update the order. Nothing was changed.');
        }
    }
    redirect('admin/order_edit.php?id=' . $order_id);
}

// Fetch order items
$stmt = $pdo->prepare("
    SELECT oi.*, f.name as food_name
    FROM order_items oi
    JOIN foods f ON oi.food_id = f.food_id
    WHERE oi.order_id = ?
");
$stmt->execute([$order_id]);
$items = $stmt->fetchAll();

// Only offer the steps the workflow allows from the current status
$next_options = array_values(array_filter(
    ['Preparing', 'Out for Delivery', 'Delivered', 'Cancelled'],
    fn(string $s): bool => can_transition_order_status((string)$order['status'], $s)
));

// Numbers for the receipt. orders.total is the final amount (after discount, fees and tax).
$items_subtotal = 0.0;
foreach ($items as $it) {
    $items_subtotal += (float)$it['line_total'];
}
$discount = (float)($order['discount_amount'] ?? 0);
$fees_and_tax = (float)$order['total'] - ($items_subtotal - $discount);

$page_title = 'Order Details';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    /* The receipt is hidden on screen and is the ONLY thing printed. */
    @media screen { #receipt { display: none; } }
    @media print {
        body * { visibility: hidden; }
        #receipt, #receipt * { visibility: visible; }
        #receipt { position: absolute; left: 0; top: 0; width: 100%; padding: 24px; color: #000; background: #fff; font-family: Arial, sans-serif; }
        #receipt table { width: 100%; border-collapse: collapse; margin: 12px 0; }
        #receipt th, #receipt td { padding: 6px 4px; border-bottom: 1px solid #ccc; text-align: left; }
        #receipt .num { text-align: right; }
    }
</style>

<div class="page-header">
    <div class="page-title">
        <h2>Order #<?= (int)$order['order_id'] ?></h2>
        <p>
            <span class="badge badge-<?= e(strtolower(str_replace(' ', '-', (string)$order['status']))) ?>"><?= e($order['status']) ?></span>
            placed <?= e(date('M d, Y H:i', strtotime((string)$order['created_at']))) ?>
        </p>
    </div>
    <div class="page-actions">
        <button type="button" class="btn btn-secondary" onclick="window.print()">
            <i class="fas fa-print"></i> Print Receipt
        </button>
    </div>
</div>

<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 1.5rem;">
    <!-- Order Items -->
    <div class="card">
        <div class="card-header">
            <h3 style="font-size: 1rem; font-weight: 600;">Items in Order #<?= $order['order_id'] ?></h3>
        </div>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Food Item</th>
                        <th>Price</th>
                        <th>Qty</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?= e($item['food_name']) ?></td>
                        <td><?= e(money((float)$item['unit_price'], 2)) ?></td>
                        <td><?= (int)$item['quantity'] ?></td>
                        <td><?= e(money((float)$item['line_total'], 2)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <?php if ($discount > 0): ?>
                    <tr>
                        <td colspan="3" style="text-align: right; padding: 0.75rem 1.5rem;">Discount (<?= e((string)$order['coupon_code']) ?>):</td>
                        <td>-<?= e(money($discount, 2)) ?></td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <td colspan="3" style="text-align: right; font-weight: 700; padding: 1.5rem;">Total Amount:</td>
                        <td style="font-weight: 700; font-size: 1.1rem; color: var(--primary);"><?= e(money((float)$order['total'], 2)) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Customer & Status -->
    <div style="display: flex; flex-direction: column; gap: 1.5rem;">
        <div class="card">
            <div class="card-header">
                <h3 style="font-size: 1rem; font-weight: 600;">Customer Information</h3>
            </div>
            <div style="padding: 1.5rem;">
                <div style="margin-bottom: 1rem;">
                    <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">NAME</div>
                    <div style="font-weight: 500;"><?= e($order['customer_name']) ?></div>
                </div>
                <div style="margin-bottom: 1rem;">
                    <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">EMAIL</div>
                    <div style="font-weight: 500;"><?= e($order['customer_email']) ?></div>
                </div>
                <div style="margin-bottom: 1rem;">
                    <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">PHONE</div>
                    <div style="font-weight: 500;"><?= e($order['customer_phone']) ?></div>
                </div>
                <div>
                    <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">SHIPPING ADDRESS</div>
                    <div style="font-weight: 500;"><?= nl2br(e($order['address'])) ?></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 style="font-size: 1rem; font-weight: 600;">Update Status</h3>
            </div>
            <div style="padding: 1.5rem;">
                <p style="margin-bottom: 1rem;">Current: <strong><?= e($order['status']) ?></strong></p>
                <?php if ($next_options): ?>
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="form-group">
                        <label class="form-label">Move order to</label>
                        <select name="status" class="form-control" style="margin-bottom: 1rem;">
                            <?php foreach ($next_options as $opt): ?>
                                <option value="<?= e($opt) ?>"><?= e($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width: 100%;">Update Status</button>
                </form>
                <?php elseif (in_array($order['status'], ['Delivered', 'Cancelled', 'Completed'], true)): ?>
                    <p style="color: var(--text-muted);">This order is finished, so its status can no longer be changed.</p>
                <?php else: ?>
                    <p style="color: var(--text-muted);">Waiting for the customer's payment. It can be prepared once it becomes "Pending".</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="no-print" style="margin-top: 2rem;">
    <a href="<?= e(url('admin/orders.php')) ?>" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to Orders
    </a>
</div>

<!-- Printable receipt (only visible when printing) -->
<div id="receipt">
    <h2 style="margin: 0;"><?= e(APP_NAME) ?></h2>
    <p style="margin: 4px 0 12px;">Receipt for order #<?= (int)$order['order_id'] ?></p>
    <p style="margin: 0;">Date: <?= e(date('d M Y, H:i', strtotime((string)$order['created_at']))) ?></p>
    <p style="margin: 0;">Status: <?= e($order['status']) ?><?= !empty($order['payment_method']) ? ' | Payment: ' . e((string)$order['payment_method']) : '' ?></p>
    <p style="margin: 8px 0 0;">Customer: <?= e($order['customer_name']) ?> (<?= e($order['customer_phone']) ?>)</p>
    <p style="margin: 0;">Deliver to: <?= e(preg_replace('/\s+/', ' ', (string)$order['address'])) ?></p>

    <table>
        <thead>
            <tr><th>Item</th><th class="num">Price</th><th class="num">Qty</th><th class="num">Total</th></tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
            <tr>
                <td><?= e($item['food_name']) ?></td>
                <td class="num"><?= e(money((float)$item['unit_price'], 2)) ?></td>
                <td class="num"><?= (int)$item['quantity'] ?></td>
                <td class="num"><?= e(money((float)$item['line_total'], 2)) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <p class="num" style="margin: 2px 0;">Subtotal: <?= e(money($items_subtotal, 2)) ?></p>
    <?php if ($discount > 0): ?>
        <p class="num" style="margin: 2px 0;">Discount (<?= e((string)$order['coupon_code']) ?>): -<?= e(money($discount, 2)) ?></p>
    <?php endif; ?>
    <?php if (abs($fees_and_tax) > 0.005): ?>
        <p class="num" style="margin: 2px 0;">Delivery, service fee &amp; tax: <?= e(money($fees_and_tax, 2)) ?></p>
    <?php endif; ?>
    <p class="num" style="margin: 6px 0; font-size: 1.2em;"><strong>Total: <?= e(money((float)$order['total'], 2)) ?></strong></p>
    <p style="margin-top: 16px; text-align: center;">Thank you for your order!</p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
