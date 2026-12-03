<?php
declare(strict_types=1);

// TEMPLATE: copy this file to config.php and fill in your own values.
//   Windows:      copy backend\config\config.example.php backend\config\config.php
//   macOS/Linux:  cp backend/config/config.example.php backend/config/config.php
// config.php is ignored by git, so your real password is never pushed.

// --- Database ---
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'food_ordering');
define('DB_USER', getenv('DB_USER') ?: 'your_db_username');
define('DB_PASS', getenv('DB_PASS') ?: 'your_db_password');
define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');

// --- App settings ---
define('APP_NAME', 'Food Ordering System');
define('APP_TIMEZONE', 'Asia/Kolkata');
