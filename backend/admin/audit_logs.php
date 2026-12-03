<?php
declare(strict_types=1);
$page_title = 'Audit Logs';
require_once __DIR__ . '/includes/header.php'; // loads init.php and calls require_admin()

$pdo = db();

$per_page = 25;
$page = max(1, int_from_request($_GET, 'page', 1));
$offset = ($page - 1) * $per_page;
$action_filter = trim((string)($_GET['action'] ?? ''));

// Actions that exist in the table (for the filter dropdown)
$actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

// Optional filter (always a prepared statement)
$where = '';
$params = [];
if ($action_filter !== '') {
    $where = 'WHERE l.action = ?';
    $params[] = $action_filter;
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs l $where");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetchColumn();
$total_pages = max(1, (int)ceil($total / $per_page));

// $per_page and $offset are integers we computed ourselves, so they are safe to inline.
$stmt = $pdo->prepare("
    SELECT l.id, l.action, l.target_table, l.target_id, l.details, l.created_at,
           u.name AS admin_name
    FROM audit_logs l
    LEFT JOIN users u ON u.user_id = l.admin_id
    $where
    ORDER BY l.created_at DESC, l.id DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

function audit_page_url(int $page, string $action): string
{
    $query = ['page' => $page];
    if ($action !== '') {
        $query['action'] = $action;
    }
    return $_SERVER['PHP_SELF'] . '?' . http_build_query($query);}
?>

<div class="page-header">
    <div class="page-title">
        <h2>Audit Logs</h2>
        <p>Recent admin actions (<?= $total ?> total).</p>
    </div>
</div>

<div class="card" style="margin-bottom: 2rem;">
    <div style="padding: 1.5rem;">
        <form method="GET" style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
            <div class="form-group" style="margin-bottom: 0; min-width: 220px;">
                <label class="form-label">Action</label>
                <select name="action" class="form-control">
                    <option value="">All actions</option>
                    <?php foreach ($actions as $a): ?>
                        <option value="<?= e((string)$a) ?>" <?= $action_filter === $a ? 'selected' : '' ?>><?= e((string)$a) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e($_SERVER['PHP_SELF']) ?>" class="btn btn-secondary">Reset</a>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>When</th>
                    <th>Admin</th>
                    <th>Action</th>
                    <th>Target</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 2rem; color: var(--text-muted);">No audit log entries found.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= e(date('M d, Y H:i', strtotime((string)$log['created_at']))) ?></td>
                        <td><?= e($log['admin_name'] ?? 'Unknown admin') ?></td>
                        <td><?= e($log['action']) ?></td>
                        <td><?= e((string)$log['target_table']) ?> #<?= (int)$log['target_id'] ?></td>
                        <td><?= e((string)$log['details']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($total_pages > 1): ?>
    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 1.5rem;">
        <?php if ($page > 1): ?>
            <a href="<?= e(audit_page_url($page - 1, $action_filter)) ?>" class="btn btn-secondary btn-sm">&larr; Newer</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>

        <span style="color: var(--text-muted); font-size: 0.875rem;">Page <?= $page ?> of <?= $total_pages ?></span>

        <?php if ($page < $total_pages): ?>
            <a href="<?= e(audit_page_url($page + 1, $action_filter)) ?>" class="btn btn-secondary btn-sm">Older &rarr;</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
