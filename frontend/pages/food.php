<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
require_once APP_ROOT . '/backend/includes/init.php';

$pdo = db();
$user = current_user();
$userId = $user ? (int) $user['user_id'] : null;

// Handle Add to Cart
if (is_post()) {

    if (is_admin()) {
    flash_set('error', 'Admin accounts cannot add items to cart.');
    redirect('admin/index.php');
}

    verify_csrf();
    $foodId = int_from_request($_POST, 'food_id', 0);
    $quantity = max(1, int_from_request($_POST, 'quantity', 1));

    if ($foodId > 0) {
        // status = 1 (not deleted) AND is_available = 1 (in stock)
        $stmt = $pdo->prepare("SELECT food_id FROM foods WHERE food_id = ? AND status = 1 AND is_available = 1");
        $stmt->execute([$foodId]);
        if ($stmt->fetch()) {
            cart_add($foodId, $quantity);
            flash_set('success', 'Added to cart!');
        } else {
            flash_set('error', 'Sorry, that item is out of stock.');
        }
        redirect('food.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : ''));
    }
}

$categoryId = int_from_request($_GET, 'category_id', 0);
$search = trim((string) ($_GET['q'] ?? ''));
$sort = (string) ($_GET['sort'] ?? 'newest');

$categories = $pdo->query("SELECT * FROM categories WHERE status = 1 ORDER BY name")->fetchAll();

$sql = "SELECT f.*, c.name as category_name, COALESCE(AVG(r.rating), 0) AS avg_rating";
$params = [];
if ($userId !== null) {
    $sql .= ", (MAX(fav.favorite_id) IS NOT NULL) AS is_favorite";
}
$sql .= " FROM foods f JOIN categories c ON f.category_id = c.category_id LEFT JOIN food_reviews r ON r.food_id = f.food_id";
if ($userId !== null) {
    $sql .= " LEFT JOIN favorites fav ON fav.food_id = f.food_id AND fav.user_id = ?";
    $params[] = $userId;
}
$sql .= " WHERE f.status = 1";

if ($categoryId > 0) {
    $sql .= " AND f.category_id = ?";
    $params[] = $categoryId;
}
if ($search !== '') {
    $sql .= " AND (f.name LIKE ? OR f.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " GROUP BY f.food_id";
$sql .= match ($sort) {
    'price_asc' => " ORDER BY f.price ASC",
    'price_desc' => " ORDER BY f.price DESC",
    'top_rated' => " ORDER BY avg_rating DESC, f.food_id DESC",
    default => " ORDER BY f.food_id DESC",
};
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$foods = $stmt->fetchAll();

/**
 * Draw a food card. For an Out of Stock dish (is_available = 0) we reuse the shared
 * render_premium_card() and then swap its Add to Cart button for a disabled one.
 */
function render_food_card(array $food): void
{
    if ((int) ($food['is_available'] ?? 1) === 1) {
        render_premium_card($food);
        return;
    }

    ob_start();
    render_premium_card($food);
    $html = (string) ob_get_clean();

    // 1) red "Out of Stock" badge on the image
    $html = str_replace(
        '<div class="card-badges">',
        '<div class="card-badges"><span class="badge-tag" style="background:#dc2626;color:#fff;">Out of Stock</span>',
        $html
    );
    // 2) disabled Add to Cart button
    $html = preg_replace(
        '/<button class="btn-icon" onclick="addToCart\([^)]*\)">/',
        '<button class="btn-icon" disabled title="Out of Stock" style="opacity:.4;cursor:not-allowed;">',
        $html
    );
    echo $html;
}

$page_title = "Explore Menu - " . APP_NAME;
require APP_ROOT . '/backend/includes/layout_top.php';
?>

<section class="menu-page">
    <div class="container">
        <!-- Header & Search -->
        <div class="menu-header">
            <div class="fade-in">
                <h1 class="menu-title">Our Menu</h1>
                <p class="menu-subtitle">Discover a world of flavors delivered to your doorstep.</p>
            </div>
            <div class="fade-in menu-search-wrap">
                <button type="button" class="menu-sidebar-toggle" id="menuSidebarToggle" aria-controls="menuSidebar"
                    aria-expanded="false">
                    <i class="fas fa-bars"></i>
                    Categories
                </button>
                <form method="GET" class="premium-search">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" name="q" value="<?= e($search) ?>"
                        placeholder="Search for your favorite dish...">
                    <?php if ($categoryId > 0): ?>
                        <input type="hidden" name="category_id" value="<?= $categoryId ?>">
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary">Search</button>
                </form>
            </div>
        </div>

        <div class="menu-layout">
            <!-- Categories Sidebar -->
            <aside class="fade-in menu-sidebar" id="menuSidebar" aria-label="Menu categories">
                <div class="sidebar-sticky">
                    <div class="glass sidebar-card">
                        <h4 class="sidebar-title">Categories</h4>
                        <div class="category-pills">
                            <a href="<?= e(url('food.php')) ?>"
                                class="pill-item <?= $categoryId === 0 ? 'active' : '' ?>">
                                <i class="fas fa-border-all"></i> All Menu
                            </a>
                            <?php foreach ($categories as $cat): ?>
                                <a href="<?= e(url('food.php?category_id=' . $cat['category_id'])) ?>"
                                    class="pill-item <?= $categoryId === (int) $cat['category_id'] ? 'active' : '' ?>">
                                    <i class="fas fa-chevron-right"></i> <?= e($cat['name']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="promo-box-premium">
                        <div class="promo-content">
                            <span class="promo-label">Limited Offer</span>
                            <h3>First Order?</h3>
                            <p>Use code <strong>FRESH20</strong> for 20% off.</p>
                            <a href="<?= e(url('register.php')) ?>" class="btn-promo">Join Now</a>
                        </div>
                        <i class="fas fa-gift promo-icon"></i>
                    </div>
                </div>
            </aside>

            <div class="menu-sidebar-overlay" id="menuSidebarOverlay" aria-hidden="true"></div>

            <!-- Food Display -->
            <div class="fade-in">
                <!-- Filter Bar -->
                <div class="filter-bar glass">
                    <div class="filter-info">
                        Showing <strong><?= count($foods) ?></strong> items
                    </div>
                    <div class="filter-actions">
                        <form method="GET" style="margin:0;">
                            <?php if ($categoryId > 0): ?><input type="hidden" name="category_id"
                                    value="<?= $categoryId ?>"><?php endif; ?>
                            <?php if ($search !== ''): ?><input type="hidden" name="q"
                                    value="<?= e($search) ?>"><?php endif; ?>
                            <select name="sort" class="filter-select" onchange="this.form.submit()">
                                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Sort by: Newest</option>
                                <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High
                                </option>
                                <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to
                                    Low</option>
                                <option value="top_rated" <?= $sort === 'top_rated' ? 'selected' : '' ?>>Top Rated</option>
                            </select>
                        </form>
                    </div>
                </div>

                <!-- Food Grid -->
                <div class="food-grid">
                    <?php if (count($foods) > 0): ?>
                        <?php foreach ($foods as $food): ?>
                            <?php render_food_card($food); ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="text-align: center; color: var(--text-muted);">No foods found. Try adjusting your search
                            or filters.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require APP_ROOT . '/backend/includes/layout_bottom.php'; ?>