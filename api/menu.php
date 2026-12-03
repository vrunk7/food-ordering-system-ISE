<?php
declare(strict_types=1);

// Read-only JSON API:  GET /api/menu.php            -> all active menu items
//                      GET /api/menu.php?category_id=3  -> only one category
require_once __DIR__ . '/../backend/includes/init.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Method not allowed. This endpoint is read-only.']);
    exit;
}

try {
    $sql = '
        SELECT f.food_id, f.name, f.description, f.price, f.image, c.name AS category
        FROM foods f
        JOIN categories c ON c.category_id = f.category_id
        WHERE f.status = 1 AND f.is_available = 1 AND c.status = 1
    ';
    $params = [];

    $category_id = int_from_request($_GET, 'category_id', 0);
    if ($category_id > 0) {
        $sql .= ' AND f.category_id = ?';
        $params[] = $category_id;
    }

    $sql .= ' ORDER BY c.name, f.name';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $items[] = [
            'id'          => (int)$row['food_id'],
            'name'        => $row['name'],
            'description' => $row['description'],
            'price'       => (float)$row['price'],
            'category'    => $row['category'],
            'image_url'   => get_food_image_url($row['image']),
        ];
    }

    echo json_encode(
        ['count' => count($items), 'items' => $items],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $e) {
    // Do not leak SQL or file paths to API clients.
    http_response_code(500);
    echo json_encode(['error' => 'Could not load the menu.']);
}