<?php
declare(strict_types=1);
// Load the app + admin check BEFORE any HTML so the CSV download can send its own headers.
require_once __DIR__ . '/../includes/init.php';
require_admin();

$pdo = db();

// ---- Filters (same ones are used by the page AND the CSV export) ---------------
$valid_date = static function (string $d): string {
    return (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) ? $d : '';
};
$date_from = $valid_date(trim((string) ($_GET['from'] ?? '')));
$date_to = $valid_date(trim((string) ($_GET['to'] ?? '')));
$status_filter = trim((string) ($_GET['status'] ?? ''));

$all_statuses = ['Pending Payment', 'Pending', 'Preparing', 'Out for Delivery', 'Delivered', 'Cancelled', 'Completed'];
$revenue_statuses = ['Delivered', 'Completed']; // only finished orders count as sales

$query = "
    SELECT o.order_id, o.created_at, o.status, o.payment_method, o.coupon_code,
           o.discount_amount, o.total, u.name AS customer_name, u.email AS customer_email
    FROM orders o
    JOIN users u ON o.user_id = u.user_id
    WHERE 1=1
";
$params = [];
if ($date_from !== '') {
    $query .= ' AND o.created_at >= ?';
    $params[] = $date_from . ' 00:00:00';
}
if ($date_to !== '') {
    $query .= ' AND o.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $date_to;
}
if (in_array($status_filter, $all_statuses, true)) {
    $query .= ' AND o.status = ?';
    $params[] = $status_filter;
}
$query .= ' ORDER BY o.created_at DESC';

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ---- Export Sales CSV (native fputcsv) -----------------------------------------
if (($_GET['export'] ?? '') === 'csv') {
    // Stop Excel from running a cell as a formula (e.g. a name that starts with "=").
    $safe = static function ($v): string {
        $v = (string) $v;
        return ($v !== '' && strpos('=+-@', $v[0]) !== false) ? "'" . $v : $v;
    };

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales_report_' . date('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows names correctly
    fputcsv($out, ['Order ID', 'Date', 'Customer', 'Email', 'Payment Method', 'Status', 'Coupon', 'Discount', 'Total'], ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['order_id'],
            ' ' . date('Y-m-d H:i', strtotime((string) $r['created_at'])),
            $safe($r['customer_name']),
            $safe($r['customer_email']),
            $safe($r['payment_method']),
            $r['status'],
            $safe($r['coupon_code']),
            number_format((float) $r['discount_amount'], 2, '.', ''),
            number_format((float) $r['total'], 2, '.', ''),
        ], ',', '"', '');
    }
    fclose($out);
    exit;
}

// ---- Summary numbers for the page ----------------------------------------------
$revenue = 0.0;
$discounts = 0.0;
$delivered = 0;
$cancelled = 0;
foreach ($rows as $r) {
    if (in_array($r['status'], $revenue_statuses, true)) {
        $revenue += (float) $r['total'];
        $discounts += (float) $r['discount_amount'];
        $delivered++;
    } elseif ($r['status'] === 'Cancelled') {
        $cancelled++;
    }
}
$avg_order = $delivered > 0 ? $revenue / $delivered : 0.0;

$export_url = url('admin/reports.php') . '?' . http_build_query([
    'export' => 'csv',
    'from' => $date_from,
    'to' => $date_to,
    'status' => $status_filter,
]);

$page_title = 'Sales Reports';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div class="page-title">
        <h2>Sales Reports</h2>
        <p>Revenue counts delivered orders only.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e($export_url) ?>" class="btn btn-primary">
            <i class="fas fa-file-csv"></i> Export Sales CSV
        </a>
    </div>
</div>

<div class="card" style="margin-bottom: 2rem;">
    <div class="card-header">
        <h3 style="font-size: 1rem; font-weight: 600;">Filters</h3>
    </div>
    <div style="padding: 1.5rem;">
        <form method="GET" style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">From</label>
                <input type="date" name="from" class="form-control" value="<?= e($date_from) ?>">
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label class="form-label">To</label>
                <input type="date" name="to" class="form-control" value="<?= e($date_to) ?>">
            </div>
            <div class="form-group" style="margin-bottom: 0; min-width: 150px;">
                <label class="form-label">Status</label>
                <select name="status" class="form-control">
                    <option value="">All Status</option>
                    <?php foreach ($all_statuses as $st): ?>
                        <option value="<?= e($st) ?>" <?= $status_filter === $st ? 'selected' : '' ?>>
                            <?= e($st === 'Completed' ? 'Completed (old)' : $st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="<?= e(url('admin/reports.php')) ?>" class="btn btn-secondary">Reset</a>
        </form>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-title">Revenue</div>
        <div class="stat-card-value"><?= e(money($revenue, 2)) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-title">Delivered Orders</div>
        <div class="stat-card-value"><?= $delivered ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-title">Average Order</div>
        <div class="stat-card-value"><?= e(money($avg_order, 2)) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-title">Discounts Given</div>
        <div class="stat-card-value"><?= e(money($discounts, 2)) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-title">Cancelled</div>
        <div class="stat-card-value"><?= $cancelled ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Orders in this report (<?= count($rows) ?>)</h3>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Date</th>
                    <th>Customer</th>
                    <th>Status</th>
                    <th>Coupon</th>
                    <th>Discount</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 2rem; color: var(--text-muted);">No orders match
                            these filters.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><a
                                href="<?= e(url('admin/order_edit.php?id=' . (int) $r['order_id'])) ?>">#<?= (int) $r['order_id'] ?></a>
                        </td>
                        <td><?= e(date('M d, Y H:i', strtotime((string) $r['created_at']))) ?></td>
                        <td><?= e($r['customer_name']) ?></td>
                        <td>
                            <span
                                class="badge badge-<?= e(strtolower(str_replace(' ', '-', (string) $r['status']))) ?>"><?= e($r['status']) ?></span>
                        </td>
                        <td><?= e((string) ($r['coupon_code'] ?? '')) ?: '&mdash;' ?></td>
                        <td><?= e(money((float) $r['discount_amount'], 2)) ?></td>
                        <td><?= e(money((float) $r['total'], 2)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>