<?php
declare(strict_types=1);
// Load the app + admin check BEFORE any HTML so redirect() works after a form post.
require_once __DIR__ . '/../includes/init.php';
require_admin();

$pdo = db();
$admin_id = (int)$_SESSION['user']['user_id'];

/** Write one row to audit_logs (shared layout: admin_id, action, target_table, target_id, details). */
if (!function_exists('admin_audit')) {
    function admin_audit(PDO $pdo, int $adminId, string $action, string $table, int $targetId, string $details): void
    {
        $stmt = $pdo->prepare('INSERT INTO audit_logs (admin_id, action, target_table, target_id, details) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$adminId, $action, $table, $targetId, $details]);
    }
}

// ---- Handle actions (POST + CSRF only) ------------------------------------------
// status       = 1 active / 0 deleted (hidden from the menu, order history is kept)
// is_available = 1 in stock / 0 Out of Stock (still shown, but cannot be ordered)
if (is_post()) {
    verify_csrf();
    $action  = (string)($_POST['action'] ?? '');
    $food_id = int_from_request($_POST, 'food_id', 0);

    $stmt = $pdo->prepare('SELECT name, status, is_available FROM foods WHERE food_id = ?');
    $stmt->execute([$food_id]);
    $item = $stmt->fetch();

    if (!$item) {
        flash_set('error', 'Food item not found.');
    } elseif ($action === 'toggle_available') {
        $new = 1 - (int)$item['is_available'];
        $pdo->prepare('UPDATE foods SET is_available = ? WHERE food_id = ?')->execute([$new, $food_id]);
        admin_audit($pdo, $admin_id, 'food_availability_changed', 'foods', $food_id,
            $item['name'] . ': ' . ($new ? 'Out of Stock -> Available' : 'Available -> Out of Stock'));
        flash_set('success', $item['name'] . ' is now ' . ($new ? 'Available.' : 'marked Out of Stock.'));
    } elseif ($action === 'delete' || $action === 'restore') {
        // Soft delete: the row stays, so old orders keep working.
        $new = $action === 'restore' ? 1 : 0;
        $pdo->prepare('UPDATE foods SET status = ? WHERE food_id = ?')->execute([$new, $food_id]);
        admin_audit($pdo, $admin_id, $new ? 'food_restored' : 'food_deleted', 'foods', $food_id, (string)$item['name']);
        flash_set('success', $item['name'] . ($new ? ' restored to the menu.' : ' removed from the menu.'));
    }
    redirect('admin/foods.php');
}

$page_title = 'Food Management';
require_once __DIR__ . '/includes/header.php';

// Fetch foods with categories
$foods = $pdo->query("
    SELECT f.*, c.name as category_name
    FROM foods f
    JOIN categories c ON f.category_id = c.category_id
    ORDER BY c.name ASC, f.name ASC
")->fetchAll();
?>

<div class="page-header">
    <div class="page-title">
        <h2>Food Management</h2>
        <p>View and manage your cafe's menu items.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('admin/food_edit.php')) ?>" class="btn btn-primary">
            <i class="fas fa-plus"></i> Add New Food
        </a>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Menu Items</h3>
    </div>
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Image</th>
                    <th>Name</th>
                    <th>Category</th>
                    <th>Price</th>
                    <th>Status</th>
                    <th>Availability</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($foods as $food): ?>
                <?php $active = (int)$food['status'] === 1; $inStock = (int)$food['is_available'] === 1; ?>
                <tr>
                    <td>
                        <?php if ($food['image']): ?>
                            <img src="<?= e(get_food_image_url((string)$food['image'])) ?>" alt="" style="width: 50px; height: 50px; object-fit: cover; border-radius: 0.5rem;">
                        <?php else: ?>
                            <div style="width: 50px; height: 50px; background: #f1f5f9; border-radius: 0.5rem; display: flex; align-items: center; justify-content: center; color: #cbd5e1;">
                                <i class="fas fa-image"></i>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td style="font-weight: 600;"><?= e($food['name']) ?></td>
                    <td><span class="badge btn-secondary"><?= e($food['category_name']) ?></span></td>
                    <td><?= e(money((float)$food['price'], 2)) ?></td>
                    <td>
                        <span class="badge badge-<?= $active ? 'completed' : 'cancelled' ?>">
                            <?= $active ? 'Active' : 'Deleted' ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($active): ?>
                        <form method="POST" style="display: inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_available">
                            <input type="hidden" name="food_id" value="<?= (int)$food['food_id'] ?>">
                            <button type="submit" class="badge badge-<?= $inStock ? 'completed' : 'cancelled' ?>" style="cursor: pointer; border: 0;" title="Click to change">
                                <?= $inStock ? 'Available' : 'Out of Stock' ?>
                            </button>
                        </form>
                        <?php else: ?>
                            <span style="color: var(--text-muted);">&mdash;</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div style="display: flex; gap: 0.5rem;">
                            <a href="<?= e(url('admin/food_edit.php?id=' . $food['food_id'])) ?>" class="btn btn-secondary btn-sm" title="Edit">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form method="POST" style="display: inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="food_id" value="<?= (int)$food['food_id'] ?>">
                                <?php if ($active): ?>
                                    <input type="hidden" name="action" value="delete">
                                    <button type="submit" class="btn btn-secondary btn-sm" style="color: var(--danger);" title="Remove from menu" onclick="return confirm('Remove this item from the menu? Past orders are kept.')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                <?php else: ?>
                                    <input type="hidden" name="action" value="restore">
                                    <button type="submit" class="btn btn-secondary btn-sm" title="Restore to menu">
                                        <i class="fas fa-rotate-left"></i>
                                    </button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
