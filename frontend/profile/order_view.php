<?php
declare(strict_types=1);
$page_title = 'Track Order';

// Cancel / Re-order buttons post back here. Handled BEFORE header.php prints any HTML,
// otherwise the redirect would fail ("headers already sent").
require_once __DIR__ . '/../bootstrap.php';
require_once APP_ROOT . '/backend/includes/init.php';
if (is_post()) {
    require_login();
    order_handle_post('profile/order_view.php?id=' . (int) ($_GET['id'] ?? 0));
}

require_once __DIR__ . '/includes/header.php';

$pdo = db();
$user_id = (int) $user['user_id'];
$order_id = (int) ($_GET['id'] ?? 0);

if (!$order_id) {
    flash_set('error', 'Invalid order ID.');
    redirect('profile/orders.php');
}

// Fetch order
$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = ? AND user_id = ?");
$stmt->execute([$order_id, $user_id]);
$order = $stmt->fetch();

if (!$order) {
    flash_set('error', 'Order not found.');
    redirect('profile/orders.php');
}

// Fetch order items
$stmt = $pdo->prepare("
    SELECT oi.*, f.name as food_name, f.image as food_image 
    FROM order_items oi 
    JOIN foods f ON oi.food_id = f.food_id 
    WHERE oi.order_id = ?
");
$stmt->execute([$order_id]);
$items = $stmt->fetchAll();

// Timeline stages
$stages = [
    'Pending' => 1,
    'Preparing' => 2,
    'Delivering' => 3,
    'Out for Delivery' => 3,
    'Completed' => 4,
    'Delivered' => 4,
    'Cancelled' => -1
];
$current_stage = $stages[$order['status']] ?? 1;
?>

<div style="margin-bottom: 2rem;">
    <a href="<?= e(url('profile/orders.php')) ?>"
        style="color: var(--text-muted); text-decoration: none; font-weight: 600; font-size: 0.875rem;">
        <i class="fas fa-arrow-left"></i> Back to History
    </a>
</div>

<div class="profile-2col">
    <!-- Main Tracking Info -->
    <div>
        <!-- Timeline Card -->
        <div class="card">
            <div class="card-header">
                <h3 style="font-weight: 700; font-size: 1.125rem;">Order Tracking</h3>
                <span class="badge badge-warning">ID #<?= $order['order_id'] ?></span>
            </div>
            <div class="card-body">
                <?php if ($current_stage === -1): ?>
                    <div style="text-align: center; padding: 1rem;">
                        <div style="font-size: 3rem; color: var(--danger); margin-bottom: 1rem;"><i
                                class="fas fa-times-circle"></i></div>
                        <h4 style="font-weight: 700; color: var(--danger);">Order Cancelled</h4>
                        <p style="color: var(--text-muted);">This order was cancelled. Please contact support for more
                            information.</p>
                    </div>
                <?php else: ?>
                    <div style="display: flex; justify-content: space-between; position: relative; padding: 2rem 0;">
                        <!-- Progress Line -->
                        <div
                            style="position: absolute; top: 50%; left: 10%; right: 10%; height: 4px; background: var(--border); transform: translateY(-50%); z-index: 1;">
                            <div
                                style="width: <?= (($current_stage - 1) / 3) * 100 ?>%; height: 100%; background: var(--success); transition: width 0.5s ease;">
                            </div>
                        </div>

                        <?php
                        $steps = [
                            ['label' => 'Placed', 'icon' => 'fa-receipt'],
                            ['label' => 'Preparing', 'icon' => 'fa-fire-burner'],
                            ['label' => 'On Way', 'icon' => 'fa-motorcycle'],
                            ['label' => 'Delivered', 'icon' => 'fa-home-check']
                        ];
                        foreach ($steps as $i => $step):
                            $isActive = ($current_stage > $i);
                            $isCurrent = ($current_stage === $i + 1);
                            ?>
                            <div style="position: relative; z-index: 2; text-align: center; width: 80px;">
                                <div
                                    style="width: 48px; height: 48px; border-radius: 50%; background: <?= $isActive ? 'var(--success)' : 'var(--bg-card)' ?>; border: 4px solid <?= $isActive ? 'var(--success)' : 'var(--border)' ?>; color: <?= $isActive ? '#fff' : 'var(--text-muted)' ?>; display: flex; align-items: center; justify-content: center; margin: 0 auto 0.75rem; transition: all 0.3s;">
                                    <i class="fas <?= $step['icon'] ?>"></i>
                                </div>
                                <div
                                    style="font-size: 0.75rem; font-weight: <?= $isActive ? '700' : '500' ?>; color: <?= $isActive ? 'var(--text-main)' : 'var(--text-muted)' ?>;">
                                    <?= $step['label'] ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Order Items -->
        <div class="card">
            <div class="card-header">
                <h3 style="font-weight: 700; font-size: 1rem;">Order Items</h3>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Price</th>
                            <th>Qty</th>
                            <th style="text-align: right;">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 1rem;">
                                        <?php if ($item['food_image']): ?>
                                            <img src="<?= e(get_food_image_url($item['food_image'] ?? '')) ?>"
                                                onerror="this.onerror=null;this.src='<?= e(url('assets/img/food-placeholder.svg')) ?>';"
                                                alt=""
                                                style="width: 40px; height: 40px; border-radius: 8px; object-fit: cover;">
                                        <?php endif; ?>
                                        <span style="font-weight: 600;"><?= e($item['food_name']) ?></span>
                                    </div>
                                </td>
                                <td><?= e(money((float) $item['unit_price'], 2)) ?></td>
                                <td>x <?= $item['quantity'] ?></td>
                                <td style="text-align: right; font-weight: 700;">
                                    <?= e(money((float) $item['line_total'], 2)) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <?php if ((float) ($order['discount_amount'] ?? 0) > 0): ?>
                            <tr>
                                <td colspan="3" style="text-align: right; padding: 1rem 1.5rem 0;">Promo code
                                    <strong><?= e((string) ($order['coupon_code'] ?? '')) ?></strong>
                                </td>
                                <td
                                    style="text-align: right; font-weight: 700; color: var(--success); padding: 1rem 1.5rem 0;">
                                    - <?= e(money((float) $order['discount_amount'], 2)) ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr>
                            <td colspan="3" style="text-align: right; font-weight: 700; padding: 1.5rem;">Grand Total
                            </td>
                            <td
                                style="text-align: right; font-weight: 800; font-size: 1.25rem; color: var(--brand-primary); padding: 1.5rem;">
                                <?= e(money((float) $order['total'], 2)) ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Side Details -->
    <div>
        <div class="card">
            <div class="card-header">
                <h4 style="font-weight: 700; font-size: 1rem;">Delivery Details</h4>
            </div>
            <div class="card-body">
                <div style="margin-bottom: 1.5rem;">
                    <div
                        style="font-size: 0.75rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; margin-bottom: 0.5rem;">
                        Delivery Address</div>
                    <div style="font-size: 0.9375rem; font-weight: 500; line-height: 1.5; color: var(--text-main);">
                        <?= nl2br(e($order['address'])) ?>
                    </div>
                </div>
                <div style="margin-bottom: 1.5rem;">
                    <div
                        style="font-size: 0.75rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; margin-bottom: 0.5rem;">
                        Payment Method</div>
                    <div style="display: flex; align-items: center; gap: 0.5rem; font-weight: 600;">
                        <i class="fas fa-money-bill-wave" style="color: var(--brand-secondary);"></i> Cash on Delivery
                    </div>
                </div>
                <button type="button" onclick="window.print()" class="btn btn-secondary"
                    style="width: 100%; justify-content: center; font-size: 0.875rem;">
                    <i class="fas fa-download"></i> Download Receipt
                </button>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h4 style="font-weight: 700; font-size: 1rem;">Order Actions</h4>
            </div>
            <div class="card-body" style="display: flex; flex-direction: column; gap: 0.75rem;">
                <?php if ($order['status'] === 'Pending'): ?>
                    <form method="post" onsubmit="return confirm('Cancel this order?');" style="margin: 0;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="cancel_order">
                        <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                        <button type="submit" class="btn btn-secondary"
                            style="width: 100%; justify-content: center; color: var(--danger);">
                            <i class="fas fa-times-circle"></i> Cancel Order
                        </button>
                    </form>
                <?php endif; ?>
                <form method="post" style="margin: 0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reorder">
                    <input type="hidden" name="order_id" value="<?= (int) $order['order_id'] ?>">
                    <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;">
                        <i class="fas fa-redo"></i> Re-order
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body" style="text-align: center;">
                <p style="font-size: 0.875rem; color: var(--text-muted); margin-bottom: 1rem;">Something wrong with your
                    order?</p>
                <a href="<?= e(url('contact.php')) ?>" class="btn btn-secondary"
                    style="width: 100%; justify-content: center;">Report Issue</a>
            </div>
        </div>
    </div>
</div>
<style>
    @media screen {
        #receipt {
            display: none;
        }
    }

    @media print {
        body * {
            visibility: hidden;
        }

        #receipt,
        #receipt * {
            visibility: visible;
        }

        #receipt {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
            padding: 24px;
            color: #000;
            background: #fff;
            font-family: Arial, sans-serif;
        }

        #receipt table {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0;
        }

        #receipt th,
        #receipt td {
            padding: 6px 4px;
            border-bottom: 1px solid #ccc;
            text-align: left;
        }

        #receipt .num {
            text-align: right;
        }
    }
</style>

<div id="receipt">
    <h2><?= e(APP_NAME) ?> — Order Receipt</h2>
    <p>
        <strong>Order #<?= (int) $order['order_id'] ?></strong><br>
        Date: <?= e(date('M d, Y H:i', strtotime((string) $order['created_at']))) ?><br>
        Status: <?= e((string) $order['status']) ?><br>
        Customer: <?= e((string) ($user['name'] ?? '')) ?> (<?= e((string) ($user['email'] ?? '')) ?>)
    </p>
    <p><strong>Delivery Address:</strong><br><?= nl2br(e((string) $order['address'])) ?></p>
    <table>
        <thead>
            <tr>
                <th>Item</th>
                <th class="num">Qty</th>
                <th class="num">Price</th>
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e((string) $item['food_name']) ?></td>
                    <td class="num"><?= (int) $item['quantity'] ?></td>
                    <td class="num"><?= e(money((float) $item['unit_price'], 2)) ?></td>
                    <td class="num"><?= e(money((float) $item['line_total'], 2)) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <?php if ((float) ($order['discount_amount'] ?? 0) > 0): ?>
                <tr>
                    <td colspan="3" class="num">Discount (<?= e((string) ($order['coupon_code'] ?? '')) ?>)</td>
                    <td class="num">- <?= e(money((float) $order['discount_amount'], 2)) ?></td>
                </tr>
            <?php endif; ?>
            <tr>
                <td colspan="3" class="num"><strong>Grand Total</strong></td>
                <td class="num"><strong><?= e(money((float) $order['total'], 2)) ?></strong></td>
            </tr>
        </tfoot>
    </table>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>