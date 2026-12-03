<?php
declare(strict_types=1);

// Load the app and check login BEFORE printing any HTML,
// so we are still allowed to redirect after handling a form.
require_once __DIR__ . '/../bootstrap.php';
require_once APP_ROOT . '/backend/includes/init.php';
require_login();

$pdo = db();
$user_id = (int)$_SESSION['user']['user_id'];

// --- Handle "Mark as Read" (POST + CSRF, scoped to the logged-in user) ---
if (is_post()) {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'mark_read') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([int_from_request($_POST, 'id'), $user_id]);
    } elseif ($action === 'mark_all_read') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$user_id]);
    }

    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

$page_title = 'Notifications';
require_once __DIR__ . '/includes/header.php'; // sets $user and $notif_count

// --- Load this user's notifications (newest first) ---
$stmt = $pdo->prepare(
    'SELECT id, order_id, message, is_read, created_at
     FROM notifications
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 100'
);
$stmt->execute([$user_id]);
$notifications = $stmt->fetchAll();
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
    <div>
        <h3 style="font-weight: 700; margin-bottom: 0.25rem;">Notification Center</h3>
        <p style="color: var(--text-muted); font-size: 0.875rem;">Stay updated with your orders and account activity.</p>
    </div>
    <?php if ($notif_count > 0): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-secondary btn-sm">Mark all as read</button>
        </form>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-body" style="padding: 0;">
        <?php if (empty($notifications)): ?>
            <div style="padding: 4rem; text-align: center;">
                <div style="font-size: 3rem; color: var(--border); margin-bottom: 1rem;"><i class="fas fa-bell-slash"></i></div>
                <p style="color: var(--text-muted);">You're all caught up! No notifications yet.</p>
            </div>
        <?php else: ?>
            <?php foreach ($notifications as $notif): ?>
                <?php $unread = !(int)$notif['is_read']; ?>
                <div style="padding: 1.5rem 2rem; border-bottom: 1px solid var(--border); display: flex; gap: 1.5rem; background: <?= $unread ? 'rgba(79, 70, 229, 0.03)' : 'transparent' ?>;">
                    <div style="width: 40px; height: 40px; border-radius: 10px; background: <?= $unread ? 'var(--primary-soft)' : 'var(--bg-main)' ?>; color: <?= $unread ? 'var(--primary)' : 'var(--text-muted)' ?>; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fas <?= $unread ? 'fa-envelope' : 'fa-envelope-open' ?>"></i>
                    </div>
                    <div style="flex: 1;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 0.5rem;">
                            <h4 style="font-weight: 700; font-size: 1rem; color: <?= $unread ? 'var(--text-main)' : 'var(--text-muted)' ?>;">
                                <?= $notif['order_id'] ? 'Order #' . (int)$notif['order_id'] : 'Notification' ?>
                            </h4>
                            <span style="font-size: 0.75rem; color: var(--text-muted);"><?= e(date('M d, H:i', strtotime((string)$notif['created_at']))) ?></span>
                        </div>
                        <p style="font-size: 0.875rem; color: var(--text-muted); line-height: 1.5; margin-bottom: 1rem;"><?= e($notif['message']) ?></p>

                        <div style="display: flex; gap: 0.75rem; align-items: center;">
                            <?php if ($notif['order_id']): ?>
                                <a href="<?= e(url('profile/order_view.php?id=' . (int)$notif['order_id'])) ?>" class="btn btn-secondary btn-sm">View order</a>
                            <?php endif; ?>
                            <?php if ($unread): ?>
                                <form method="post" style="display: inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="mark_read">
                                    <input type="hidden" name="id" value="<?= (int)$notif['id'] ?>">
                                    <button type="submit" class="btn btn-primary btn-sm">Mark as Read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
