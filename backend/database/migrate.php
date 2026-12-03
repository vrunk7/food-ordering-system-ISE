<?php
declare(strict_types=1);

/**
 * One-time (and safe to re-run) database migration for the shared changes.
 * Run from the project root:   php backend/database/migrate.php
 *
 * It adds ONLY what is missing, so every teammate can run it on their own
 * database and end up with the same structure:
 *   foods.is_available, orders.coupon_code, orders.discount_amount,
 *   tables: coupons, notifications (id, user_id, order_id, message, ...), audit_logs
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this from the command line: php backend/database/migrate.php');
}

require_once __DIR__ . '/../config/db.php';
$pdo = db();

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

function step(string $message, callable $fn): void
{
    try {
        $fn();
        echo "  [OK]   $message\n";
    } catch (Throwable $e) {
        echo "  [FAIL] $message\n         " . $e->getMessage() . "\n";
    }
}

echo "Running migration on database: " . DB_NAME . "\n\n";

// ---- foods.is_available -------------------------------------------------
if (!column_exists($pdo, 'foods', 'is_available')) {
    step('foods.is_available added', fn() => $pdo->exec('ALTER TABLE foods ADD COLUMN is_available TINYINT(1) NOT NULL DEFAULT 1'));
} else {
    echo "  [skip] foods.is_available already exists\n";
}

// ---- users.status / avatar / bio (profile + customer management) ---------
if (!column_exists($pdo, 'users', 'status')) {
    step('users.status added (1 = active, 0 = suspended)', fn() => $pdo->exec('ALTER TABLE users ADD COLUMN status TINYINT(1) NOT NULL DEFAULT 1'));
} else {
    echo "  [skip] users.status already exists\n";
}
if (!column_exists($pdo, 'users', 'avatar')) {
    step('users.avatar added', fn() => $pdo->exec('ALTER TABLE users ADD COLUMN avatar VARCHAR(255) NULL'));
} else {
    echo "  [skip] users.avatar already exists\n";
}
if (!column_exists($pdo, 'users', 'bio')) {
    step('users.bio added', fn() => $pdo->exec('ALTER TABLE users ADD COLUMN bio TEXT NULL'));
} else {
    echo "  [skip] users.bio already exists\n";
}

// ---- profile tables: addresses, favorites, login_activity -----------------
step('addresses table ready', fn() => $pdo->exec(
    'CREATE TABLE IF NOT EXISTS addresses (
        address_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        label VARCHAR(50) NOT NULL DEFAULT \'Home\',
        address_line TEXT NOT NULL,
        city VARCHAR(100) NOT NULL,
        is_default TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_address_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
));
step('favorites table ready', fn() => $pdo->exec(
    'CREATE TABLE IF NOT EXISTS favorites (
        favorite_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        food_id INT UNSIGNED NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_user_food (user_id, food_id),
        CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
        CONSTRAINT fk_fav_food FOREIGN KEY (food_id) REFERENCES foods(food_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
));
step('login_activity table ready', fn() => $pdo->exec(
    'CREATE TABLE IF NOT EXISTS login_activity (
        activity_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        ip_address VARCHAR(45) NOT NULL,
        user_agent TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
));

// ---- settings (admin > settings) -------------------------------------------
step('settings table ready', fn() => $pdo->exec(
    'CREATE TABLE IF NOT EXISTS settings (
        setting_key VARCHAR(50) NOT NULL,
        setting_value TEXT NOT NULL,
        PRIMARY KEY (setting_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
));
// INSERT IGNORE: never overwrites a value the admin already saved
step('default settings added where missing', fn() => $pdo->exec(
    "INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
        ('site_name', 'Food Ordering System'),
        ('contact_email', 'admin@example.com'),
        ('currency_symbol', '₹'),
        ('min_order', '0.00')"
));

// ---- orders.coupon_code / discount_amount ------------------------------
if (!column_exists($pdo, 'orders', 'coupon_code')) {
    step('orders.coupon_code added', fn() => $pdo->exec('ALTER TABLE orders ADD COLUMN coupon_code VARCHAR(50) NULL'));
} else {
    echo "  [skip] orders.coupon_code already exists\n";
}
if (!column_exists($pdo, 'orders', 'discount_amount')) {
    step('orders.discount_amount added', fn() => $pdo->exec('ALTER TABLE orders ADD COLUMN discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00'));
} else {
    echo "  [skip] orders.discount_amount already exists\n";
}

// ---- coupons --------------------------------------------------------------
step('coupons table ready', fn() => $pdo->exec(
    'CREATE TABLE IF NOT EXISTS coupons (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        code VARCHAR(50) NOT NULL,
        discount_percent DECIMAL(5,2) NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        expires_at DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_coupons_code (code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
));
if ((int)$pdo->query('SELECT COUNT(*) FROM coupons')->fetchColumn() === 0) {
    step('sample coupons WELCOME10 (10%) and SAVE20 (20%) added', fn() => $pdo->exec(
        "INSERT INTO coupons (code, discount_percent, is_active, expires_at) VALUES
            ('WELCOME10', 10.00, 1, NULL),
            ('SAVE20',    20.00, 1, NULL)"
    ));
}

// ---- notifications --------------------------------------------------------
if (!table_exists($pdo, 'notifications')) {
    step('notifications table created', fn() => $pdo->exec(
        'CREATE TABLE notifications (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            order_id INT UNSIGNED NULL,
            message TEXT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_notifications_user (user_id, is_read)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    ));
} else {
    // Old layout from user_schema.sql: notification_id, title, type  ->  id, order_id
    if (column_exists($pdo, 'notifications', 'notification_id') && !column_exists($pdo, 'notifications', 'id')) {
        step('notifications.notification_id renamed to id', fn() => $pdo->exec(
            'ALTER TABLE notifications CHANGE notification_id id INT UNSIGNED NOT NULL AUTO_INCREMENT'
        ));
    }
    if (!column_exists($pdo, 'notifications', 'order_id')) {
        step('notifications.order_id added', fn() => $pdo->exec('ALTER TABLE notifications ADD COLUMN order_id INT UNSIGNED NULL AFTER user_id'));
    }
    foreach (['title', 'type'] as $old) {
        if (column_exists($pdo, 'notifications', $old)) {
            step("notifications.$old dropped (not in the shared layout)", fn() => $pdo->exec("ALTER TABLE notifications DROP COLUMN $old"));
        }
    }
    echo "  [ok]   notifications table matches the shared layout\n";
}

// ---- audit_logs -----------------------------------------------------------
step('audit_logs table ready', fn() => $pdo->exec(
    'CREATE TABLE IF NOT EXISTS audit_logs (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        admin_id INT UNSIGNED NOT NULL,
        action VARCHAR(100) NOT NULL,
        target_table VARCHAR(100) NULL,
        target_id INT UNSIGNED NULL,
        details TEXT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_audit_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
));

echo "\nDone. Re-running this script is safe.\n";
