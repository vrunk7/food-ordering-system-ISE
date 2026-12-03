<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once APP_ROOT . '/backend/includes/init.php';

require_login();

$orderId = int_from_request($_GET, 'order_id', 0);
redirect($orderId > 0 ? 'profile/order_view.php?id=' . $orderId : 'profile/orders.php');

// "Cancel Order" / "Re-order" buttons post back to this page (list or single order).
if (is_post()) {
    order_handle_post($orderId > 0 ? 'orders.php?order_id=' . $orderId : 'orders.php');
}

$user = current_user();

// ---------- No order_id: show the customer's order list ----------
if ($orderId <= 0) {
    $stmtList = db()->prepare('SELECT order_id, total, status, created_at FROM orders WHERE user_id = ? ORDER BY created_at DESC, order_id DESC');
    $stmtList->execute([(int) $user['user_id']]);
    $orders = $stmtList->fetchAll();

    $page_title = 'My Orders - ' . APP_NAME;
    require APP_ROOT . '/backend/includes/layout_top.php';
    ?>
    <div class="container" style="padding-bottom: 3rem;">
    <h1 style="margin:0 0 24px; font-size: 2.2rem;"><i class="ph ph-receipt"></i> My Orders</h1>

    <?php if (!$orders): ?>
        <div class="card" style="padding: 40px; text-align:center;">
            <p class="muted">You have not placed any orders yet.</p>
            <a class="btn btn-primary" href="<?= e(url('food.php')) ?>">Browse Menu</a>
        </div>
    <?php else: ?>
        <div style="display:flex; flex-direction:column; gap:16px;">
            <?php foreach ($orders as $o): ?>
                <div class="card" style="padding:20px; display:flex; flex-wrap:wrap; gap:16px; align-items:center; justify-content:space-between;">
                    <div style="min-width:160px;">
                        <div style="font-weight:700; font-size:1.1rem;">Order #<?= (int) $o['order_id'] ?></div>
                        <div class="muted" style="font-size:0.9rem;"><?= e(date('d M Y, H:i', strtotime((string) $o['created_at']))) ?></div>
                    </div>
                    <div>
                        <div class="muted" style="font-size:0.75rem; text-transform:uppercase;">Status</div>
                        <div style="font-weight:600;"><?= e((string) $o['status']) ?></div>
                    </div>
                    <div>
                        <div class="muted" style="font-size:0.75rem; text-transform:uppercase;">Total</div>
                        <div style="font-weight:700;">₹<?= number_format((float) $o['total'], 2) ?></div>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a class="btn btn-outline" href="<?= e(url('orders.php?order_id=' . (int) $o['order_id'])) ?>">View</a>

                        <?php if ($o['status'] === 'Pending'): ?>
                            <form method="post" onsubmit="return confirm('Cancel this order?');" style="margin:0;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="cancel_order">
                                <input type="hidden" name="order_id" value="<?= (int) $o['order_id'] ?>">
                                <button type="submit" class="btn btn-outline" style="color:var(--danger); border-color:var(--danger);">Cancel</button>
                            </form>
                        <?php endif; ?>

                        <form method="post" style="margin:0;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reorder">
                            <input type="hidden" name="order_id" value="<?= (int) $o['order_id'] ?>">
                            <button type="submit" class="btn btn-primary">Re-order</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>
    <?php
    require APP_ROOT . '/backend/includes/layout_bottom.php';
    exit;
}

// ---------- order_id given: show that one order ----------

if (is_admin()) {
    $stmt = db()->prepare('SELECT o.*, u.name AS customer_name, u.email AS customer_email
                           FROM orders o JOIN users u ON u.user_id = o.user_id
                           WHERE o.order_id = ?');
    $stmt->execute([$orderId]);
} else {
    $stmt = db()->prepare('SELECT * FROM orders WHERE order_id = ? AND user_id = ?');
    $stmt->execute([$orderId, (int) $user['user_id']]);
}
$order = $stmt->fetch();
if (!$order) {
    flash_set('error', 'Order not found.');
    redirect('orders.php');
}

$stmtItems = db()->prepare('SELECT oi.quantity, oi.unit_price, oi.line_total, f.name
                            FROM order_items oi
                            JOIN foods f ON f.food_id = oi.food_id
                            WHERE oi.order_id = ?
                            ORDER BY oi.order_item_id');
$stmtItems->execute([$orderId]);
$items = $stmtItems->fetchAll();

require APP_ROOT . '/backend/includes/layout_top.php';
?>
<div class="container" style="padding-bottom: 3rem;">
<?php
$status = (string) $order['status'];
$statusColor = '#6b7280';
if ($status === 'Pending' || $status === 'Pending Payment') {
    $statusColor = '#b7791f';
} elseif ($status === 'Preparing' || $status === 'Out for Delivery') {
    $statusColor = '#2563eb';
} elseif ($status === 'Delivered' || $status === 'Completed') {
    $statusColor = '#16a34a';
} elseif ($status === 'Cancelled') {
    $statusColor = '#dc2626';
}

// Price breakdown: items -> discount -> fees & tax -> total
$itemsSubtotal = 0.0;
foreach ($items as $it) {
    $itemsSubtotal += (float) $it['line_total'];
}
$discountAmount = (float) ($order['discount_amount'] ?? 0);
$feesAndTax = max(0.0, round((float) $order['total'] - ($itemsSubtotal - $discountAmount), 2));
?>

<style>
    .order-page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; margin-bottom: 24px; }
    .order-page-head h1 { margin: 0 0 10px; font-size: 2.2rem; display: flex; align-items: center; gap: 12px; }
    .order-status-pill { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; background: rgba(0, 0, 0, 0.05); padding: 4px 12px; border-radius: 999px; font-size: 0.85rem; }
    .order-status-pill i { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
    .order-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
    .order-layout { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); gap: 24px; align-items: start; }
    .order-card-title { margin: 0; padding: 22px 24px 14px; font-size: 1.35rem; display: flex; align-items: center; gap: 8px; }
    .order-table { width: 100%; border-collapse: collapse; margin: 0; }
    .order-table th { padding: 12px 24px; text-align: left; background: var(--bg-secondary); border-bottom: 1px solid var(--border-light); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.04em; }
    .order-table td { padding: 16px 24px; border: none; border-bottom: 1px solid var(--border-light); background: transparent; }
    .order-table .num { text-align: right; white-space: nowrap; }
    .order-table .qty { text-align: center; }
    .order-summary { padding: 20px 24px; background: var(--bg-secondary); border-top: 1px solid var(--border-light); }
    .order-summary .line { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 6px 0; color: var(--text-secondary); }
    .order-summary .line strong { color: var(--text-primary); }
    .order-summary .line.discount strong { color: var(--success); }
    .order-summary .line.grand { margin-top: 8px; padding-top: 14px; border-top: 1px solid var(--border-light); color: var(--text-primary); font-size: 1.1rem; }
    .order-summary .line.grand strong { font-family: 'Outfit', sans-serif; font-size: 1.8rem; font-weight: 800; }
    .order-details-card { padding: 28px; }
    .order-details-box { background: var(--bg-secondary); border-radius: 12px; padding: 20px; margin-bottom: 20px; }
    .order-details-box .block { margin-bottom: 16px; padding-bottom: 16px; border-bottom: 1px solid var(--border-light); }
    .order-details-box .block:last-child { margin-bottom: 0; padding-bottom: 0; border-bottom: none; }
    .order-details-box .label { font-size: 0.8rem; margin-bottom: 6px; text-transform: uppercase; letter-spacing: 0.05em; }
    @media (max-width: 900px) {
        .order-layout { grid-template-columns: minmax(0, 1fr); }
        .order-page-head h1 { font-size: 1.7rem; }
    }
</style>

<div class="order-page-head">
    <div>
        <h1><i class="ph ph-receipt"></i> Order #<?= (int) $order['order_id'] ?></h1>
        <div class="muted" style="display:flex; align-items:center; gap:8px;">
            Status:
            <span class="order-status-pill" style="color:<?= e($statusColor) ?>;"><i></i><?= e($status) ?></span>
        </div>
    </div>

    <?php if (is_admin()): ?>
        <div class="order-actions">
            <a class="btn btn-primary" href="<?= e(url('admin/order_edit.php?id=' . (int) $order['order_id'])) ?>"><i class="ph ph-pencil-simple"></i> Admin: Update Status</a>
        </div>
    <?php else: ?>
        <div class="order-actions">
            <?php if ($status === 'Pending Payment'): ?>
                <a class="btn btn-primary"
                    href="<?= e(url('payment.php?order_id=' . (int) $order['order_id'] . '&method=' . urlencode((string) ($order['payment_method'] ?? 'telebirr')))) ?>">Pay Now</a>
            <?php endif; ?>

            <?php if ($status === 'Pending'): ?>
                <form method="post" onsubmit="return confirm('Cancel this order?');" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel_order">
                    <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                    <button type="submit" class="btn btn-outline" style="color:var(--danger); border-color:var(--danger);"><i class="ph ph-x-circle"></i> Cancel Order</button>
                </form>
            <?php endif; ?>

            <form method="post" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reorder">
                <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                <button type="submit" class="btn btn-primary"><i class="ph ph-arrow-counter-clockwise"></i> Re-order</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<div class="order-layout">
    <div class="card" style="padding: 0; overflow: hidden;">
        <h2 class="order-card-title"><i class="ph ph-list-dashes" style="color:var(--brand-primary);"></i> Items</h2>
        <div style="overflow-x:auto;">
            <table class="order-table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th class="qty">Qty</th>
                        <th class="num">Unit</th>
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td style="font-weight:500;"><?= e((string) $it['name']) ?></td>
                            <td class="qty"><?= (int) $it['quantity'] ?></td>
                            <td class="num"><?= e(money((float) $it['unit_price'])) ?></td>
                            <td class="num" style="font-weight:700;"><?= e(money((float) $it['line_total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="order-summary">
            <div class="line"><span>Subtotal</span><strong><?= e(money($itemsSubtotal)) ?></strong></div>
            <?php if ($discountAmount > 0): ?>
                <div class="line discount">
                    <span>Promo code <strong><?= e((string) ($order['coupon_code'] ?? '')) ?></strong></span>
                    <strong>- <?= e(money($discountAmount)) ?></strong>
                </div>
            <?php endif; ?>
            <?php if ($feesAndTax > 0): ?>
                <div class="line"><span>Service fee &amp; tax</span><strong><?= e(money($feesAndTax)) ?></strong></div>
            <?php endif; ?>
            <div class="line grand"><span>Total Amount</span><strong><?= e(money((float) $order['total'])) ?></strong></div>
        </div>
    </div>

    <div class="card order-details-card">
        <h2 style="margin: 0 0 20px; font-size: 1.35rem; display:flex; align-items:center; gap:8px;">
            <i class="ph ph-map-pin-line" style="color:var(--brand-secondary);"></i> Delivery Details
        </h2>

        <div class="order-details-box">
            <?php if (isset($order['customer_name'])): ?>
                <div class="block">
                    <div class="muted label">Customer</div>
                    <div style="font-weight:600; font-size:1.05rem;"><i class="ph ph-user"></i> <?= e((string) $order['customer_name']) ?></div>
                    <div class="muted" style="font-size:0.95rem; margin-top:4px;"><i class="ph ph-envelope"></i> <?= e((string) $order['customer_email']) ?></div>
                </div>
            <?php endif; ?>

            <div class="block">
                <div class="muted label">Shipping Address</div>
                <div style="line-height:1.6;"><i class="ph ph-house"></i> <?= nl2br(e((string) $order['address'])) ?></div>
            </div>

            <?php if (!empty($order['payment_method'])): ?>
                <div class="block">
                    <div class="muted label">Payment Method</div>
                    <div style="font-weight:500; display:flex; align-items:center; gap:8px;">
                        <?php if ($order['payment_method'] === 'cod'): ?>
                            <i class="ph ph-money"></i> Cash on Delivery
                        <?php elseif ($order['payment_method'] === 'telebirr'): ?>
                            <img src="<?= e(url('assets/img/telebirr-logo.svg')) ?>" alt="TeleBirr" style="height:24px; width:auto;"> TeleBirr
                        <?php elseif ($order['payment_method'] === 'chapa'): ?>
                            <img src="<?= e(url('assets/img/chapa-logo.svg')) ?>" alt="Chapa" style="height:24px; width:auto;"> Chapa
                        <?php else: ?>
                            <i class="ph ph-credit-card"></i> <?= e(ucfirst((string) $order['payment_method'])) ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="block">
                <div class="muted label">Order Placed</div>
                <div style="font-weight:500;"><i class="ph ph-calendar-blank"></i> <?= e(date('d M Y, H:i', strtotime((string) $order['created_at']))) ?></div>
            </div>
        </div>

        <a class="btn btn-outline" href="<?= e(url('orders.php')) ?>" style="width:100%; justify-content:center;"><i class="ph ph-arrow-left"></i> Back to All Orders</a>
    </div>
</div>

</div>
<?php require APP_ROOT . '/backend/includes/layout_bottom.php'; ?>