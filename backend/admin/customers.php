<?php
declare(strict_types=1);
$page_title = 'Customer Management';
require_once __DIR__ . '/includes/header.php';

$pdo = db();
$search = $_GET['search'] ?? '';

// Handle status toggle (POST + CSRF; an admin link must never change data by itself)
if (is_post() && ($_POST['action'] ?? '') === 'toggle_status') {
    require_csrf();
    $target_id = (int)($_POST['user_id'] ?? 0);

    $stmt = $pdo->prepare("UPDATE users SET status = 1 - status WHERE user_id = ? AND role = 'customer'");
    $stmt->execute([$target_id]);

    if ($stmt->rowCount() === 1) {
        $now = $pdo->prepare('SELECT name, status FROM users WHERE user_id = ?');
        $now->execute([$target_id]);
        $row = $now->fetch();
        $state = ((int)$row['status'] === 1) ? 'activated' : 'suspended';

        // Audit trail for the admin record
        $pdo->prepare('INSERT INTO audit_logs (admin_id, action, target_table, target_id, details) VALUES (?, ?, ?, ?, ?)')
            ->execute([(int)current_user()['user_id'], 'customer_status_changed', 'users', $target_id, 'Customer ' . $row['name'] . ' ' . $state]);

        flash_set('success', 'Customer ' . $state . '.');
    } else {
        flash_set('error', 'Customer not found.');
    }
    redirect('admin/customers.php');
}

$query = "SELECT * FROM users WHERE role = 'customer'";
$params = [];

if ($search) {
    $query .= " AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$query .= " ORDER BY created_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$customers = $stmt->fetchAll();
?>
<div class="page-header">
    <div class="page-title">
        <h2>Customer Management</h2>
        <p>View and manage your registered customer base.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 2rem;">
    <div style="padding: 1.5rem;">
        <form method="GET" style="display: flex; gap: 1rem; align-items: flex-end;">
            <div class="form-group" style="margin-bottom: 0; flex: 1;">
                <label class="form-label">Search Customer</label>
                <input type="text" name="search" class="form-control" placeholder="Name, email or phone..." value="<?= e($search) ?>">
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="<?= e(url('admin/customers.php')) ?>" class="btn btn-secondary">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Customer Accounts</h3>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Joined At</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($customers)): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 2rem; color: var(--text-muted);">No customers found.</td>
                </tr>
                <?php endif; ?>
                <?php foreach ($customers as $customer): ?>
                <tr>
                    <td style="font-weight: 600;"><?= e($customer['name']) ?></td>
                    <td><?= e($customer['email']) ?></td>
                    <td><?= e((string)$customer['phone']) ?></td>
                    <td><?= e(date('M d, Y', strtotime((string)$customer['created_at']))) ?></td>
                    <td>
                        <?php $is_active = (int)($customer['status'] ?? 1) === 1; ?>
                        <span class="badge badge-<?= $is_active ? 'completed' : 'cancelled' ?>">
                            <?= $is_active ? 'Active' : 'Suspended' ?>
                        </span>
                    </td>
                    <td>
                        <div style="display: flex; gap: 0.5rem;">
                            <form method="POST" style="margin: 0;" onsubmit="return confirm('<?= $is_active ? 'Suspend' : 'Activate' ?> this customer?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="user_id" value="<?= (int)$customer['user_id'] ?>">
                                <button type="submit" class="btn btn-secondary btn-sm" title="<?= $is_active ? 'Suspend' : 'Activate' ?>">
                                    <i class="fas fa-power-off"></i>
                                </button>
                            </form>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="alert('View History feature coming soon!')">
                                <i class="fas fa-history"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
