<?php
declare(strict_types=1);
// Load the app + admin check BEFORE any HTML so redirect() works after a form post.
require_once __DIR__ . '/../includes/init.php';
require_admin();

$pdo = db();
$admin_id = (int)$_SESSION['user']['user_id'];
$food_id = (int)($_GET['id'] ?? 0);
$food = null;
$page_title = 'Edit Food Item';

// Where uploaded images go (falls back to /uploads/foods if config.php does not define it).
$upload_dir = defined('FOOD_UPLOAD_DIR') ? FOOD_UPLOAD_DIR : APP_ROOT . '/uploads/foods';

if ($food_id) {
    $stmt = $pdo->prepare("SELECT * FROM foods WHERE food_id = ?");
    $stmt->execute([$food_id]);
    $food = $stmt->fetch();
    if (!$food) {
        flash_set('error', 'Food item not found.');
        redirect('admin/foods.php');
    }
} else {
    $page_title = 'Add New Food';
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $name = trim($_POST['name'] ?? '');
    $category_id = (int)($_POST['category_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $status = (int)($_POST['status'] ?? 1) === 1 ? 1 : 0;              // 1 active, 0 deleted
    $is_available = (int)($_POST['is_available'] ?? 1) === 1 ? 1 : 0;  // 1 in stock, 0 Out of Stock

    // Validation
    if (!$name || !$category_id || $price <= 0) {
        flash_set('error', 'Please fill in all required fields.');
    } else {
        $image_name = $food['image'] ?? '';

        // Handle Image Upload
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
            $file_ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));

            if (in_array($file_ext, $allowed_exts)) {
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0775, true);
                }
                $new_image_name = uniqid('food_') . '.' . $file_ext;
                $upload_path = rtrim($upload_dir, '/\\') . DIRECTORY_SEPARATOR . $new_image_name;

                if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_path)) {
                    // Delete old image if it exists
                    $oldPath = rtrim($upload_dir, '/\\') . DIRECTORY_SEPARATOR . $image_name;
                    if ($image_name && is_file($oldPath)) {
                        unlink($oldPath);
                    }
                    $image_name = $new_image_name;
                }
            } else {
                flash_set('warning', 'Invalid image format. Supported: JPG, PNG, WEBP.');
            }
        }

        if ($food_id) {
            // Update. Food row + audit log + customer notifications succeed or fail together.
            $old_price = (float)$food['price'];
            $price_changed = abs($old_price - $price) > 0.004;

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("UPDATE foods SET category_id = ?, name = ?, price = ?, description = ?, image = ?, status = ?, is_available = ? WHERE food_id = ?");
                $stmt->execute([$category_id, $name, $price, $description, $image_name, $status, $is_available, $food_id]);

                if ($price_changed) {
                    $details = sprintf('%s: price %.2f -> %.2f', $name, $old_price, $price);

                    // Audit record for the admin
                    $pdo->prepare('INSERT INTO audit_logs (admin_id, action, target_table, target_id, details) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$admin_id, 'food_price_changed', 'foods', $food_id, $details]);

                    // Notify every customer who saved this dish as a favourite (order_id is NULL: not about an order)
                    $message = sprintf('Price update: %s now costs %s%.2f (was %s%.2f).', $name, currency_symbol(), $price, currency_symbol(), $old_price);
                    $pdo->prepare('INSERT INTO notifications (user_id, order_id, message) SELECT user_id, NULL, ? FROM favorites WHERE food_id = ?')
                        ->execute([$message, $food_id]);
                }
                if ((int)$food['is_available'] !== $is_available) {
                    $pdo->prepare('INSERT INTO audit_logs (admin_id, action, target_table, target_id, details) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$admin_id, 'food_availability_changed', 'foods', $food_id,
                            $name . ': ' . ($is_available ? 'Out of Stock -> Available' : 'Available -> Out of Stock')]);
                }
                $pdo->commit();
                flash_set('success', 'Food item updated.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Could not update the food item. Nothing was saved.');
            }
        } else {
            // Insert
            $stmt = $pdo->prepare("INSERT INTO foods (category_id, name, price, description, image, status, is_available) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$category_id, $name, $price, $description, $image_name, $status, $is_available]);
            flash_set('success', 'New food item added.');
        }
        redirect('admin/foods.php');
    }
}

$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
require_once __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div class="page-title">
        <h2><?= $food_id ? 'Edit Food' : 'Add New Food' ?></h2>
        <p><?= $food_id ? 'Update food details, pricing, and availability.' : 'Create a new item for your cafe menu.' ?></p>
    </div>
    <div class="page-actions">
        <a href="<?= e(url('admin/foods.php')) ?>" class="btn btn-secondary">
            <i class="fas fa-arrow-left"></i> Back to Menu
        </a>
    </div>
</div>

<div class="card" style="max-width: 800px; margin: 0 auto;">
    <div class="card-header">
        <h3>Food Details</h3>
    </div>
    <div style="padding: 2rem;">
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
                <div class="form-group">
                    <label class="form-label">Food Name *</label>
                    <input type="text" name="name" class="form-control" value="<?= e($_POST['name'] ?? $food['name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Category *</label>
                    <select name="category_id" class="form-control" required>
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['category_id'] ?>" <?= (isset($food['category_id']) && $food['category_id'] == $cat['category_id']) ? 'selected' : '' ?>>
                                <?= e($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1.5rem;">
                <div class="form-group">
                    <label class="form-label">Price (<?= e(currency_symbol()) ?>) *</label>
                    <input type="number" step="0.01" name="price" class="form-control" value="<?= e((string)($food['price'] ?? '')) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control">
                        <option value="1" <?= (!isset($food['status']) || (int)$food['status'] === 1) ? 'selected' : '' ?>>Active</option>
                        <option value="0" <?= (isset($food['status']) && (int)$food['status'] === 0) ? 'selected' : '' ?>>Deleted (hidden)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Availability</label>
                    <select name="is_available" class="form-control">
                        <option value="1" <?= (!isset($food['is_available']) || (int)$food['is_available'] === 1) ? 'selected' : '' ?>>Available</option>
                        <option value="0" <?= (isset($food['is_available']) && (int)$food['is_available'] === 0) ? 'selected' : '' ?>>Out of Stock</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-control" rows="4"><?= e($_POST['description'] ?? $food['description'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Food Image</label>
                <?php if (isset($food['image']) && $food['image']): ?>
                    <div style="margin-bottom: 1rem;">
                        <img src="<?= e(get_food_image_url((string)$food['image'])) ?>" alt="" style="width: 120px; height: 120px; object-fit: cover; border-radius: 0.75rem; border: 1px solid var(--border);">
                    </div>
                <?php endif; ?>
                <input type="file" name="image" class="form-control">
                <small style="color: var(--text-muted);">Leave empty to keep current image (if editing).</small>
            </div>

            <div style="margin-top: 2rem; display: flex; gap: 1rem;">
                <button type="submit" class="btn btn-primary">Save Food Item</button>
                <a href="<?= e(url('admin/foods.php')) ?>" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
