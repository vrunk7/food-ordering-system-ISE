<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/includes/init.php';
require_once __DIR__ . '/backend/includes/pricing_helper.php';

// Developer script: run from the command line only (php seed_demo_data.php).
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: run from CLI using php seed_demo_data.php');
}

$pdo = db();

echo "=== Seeding Demo Data for Food Ordering System ===\n\n";

// ---------------------------------------------------------------------------
// 1. Helper: Get or create category
// ---------------------------------------------------------------------------
function getOrCreateCategory(PDO $pdo, string $name): int
{
    $stmt = $pdo->prepare('SELECT category_id FROM categories WHERE name = ? LIMIT 1');
    $stmt->execute([$name]);
    $row = $stmt->fetch();
    if ($row) {
        $pdo->prepare('UPDATE categories SET status = 1 WHERE category_id = ?')->execute([(int)$row['category_id']]);
        return (int)$row['category_id'];
    }
    $stmt = $pdo->prepare('INSERT INTO categories (name, status) VALUES (?, 1)');
    $stmt->execute([$name]);
    return (int)$pdo->lastInsertId();
}

// ---------------------------------------------------------------------------
// 2. Categories & Foods (10 Categories, 45 Items with Verified Unsplash Photos)
// ---------------------------------------------------------------------------
$foods = [
    // Burgers (5)
    ['Burgers', 'Gourmet Truffle Burger', 750.00, 'Premium beef patty, truffle mayo, melted gruyere, and fresh arugula on brioche.', 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=800&q=80'],
    ['Burgers', 'Spicy Jalapeno Smash', 600.00, 'Double smash patty, pepper jack cheese, fresh jalapeños, and smoky chipotle aioli.', 'https://images.unsplash.com/photo-1551782450-a2132b4ba21d?auto=format&fit=crop&w=800&q=80'],
    ['Burgers', 'Classic BBQ Bacon', 650.00, 'Smoked bacon, crispy onion rings, aged cheddar, and sweet hickory BBQ sauce.', 'https://images.unsplash.com/photo-1550547660-d9450f859349?auto=format&fit=crop&w=800&q=80'],
    ['Burgers', 'Vegan Beyond Burger', 800.00, 'Plant-based patty, dairy-free cheddar, crisp lettuce, tomato, and herb mayo.', 'https://images.unsplash.com/photo-1520072959219-c595dc870360?auto=format&fit=crop&w=800&q=80'],
    ['Burgers', 'Chicken Katsu Burger', 600.00, 'Crispy panko-crusted chicken breast, sesame slaw, and house katsu glaze.', 'https://images.unsplash.com/photo-1615719413546-198b25453f85?auto=format&fit=crop&w=800&q=80'],

    // Pizza (5)
    ['Pizza', 'Authentic Neapolitan', 900.00, 'San Marzano tomatoes, fresh mozzarella di bufala, extra virgin olive oil, and basil.', 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=800&q=80'],
    ['Pizza', 'Spicy Pepperoni', 950.00, 'Double crispy pepperoni, mozzarella, oregano, and hot honey drizzle.', 'https://images.unsplash.com/photo-1628840042765-356cda07504e?auto=format&fit=crop&w=800&q=80'],
    ['Pizza', 'Truffle Mushroom', 1100.00, 'Roasted wild mushrooms, garlic cream base, truffle oil, and shaved parmesan.', 'https://images.unsplash.com/photo-1574071318508-1cdbab80d002?auto=format&fit=crop&w=800&q=80'],
    ['Pizza', 'Quattro Formaggi', 1050.00, 'Four-cheese blend of mozzarella, gorgonzola, parmesan, and provolone.', 'https://images.unsplash.com/photo-1593560708920-61dd98c46a4e?auto=format&fit=crop&w=800&q=80'],
    ['Pizza', 'Prosciutto e Rucola', 1200.00, 'Artisanal thin crust with prosciutto crudo, wild arugula, and balsamic glaze.', 'https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?auto=format&fit=crop&w=800&q=80'],

    // Healthy Bowls (5)
    ['Healthy Bowls', 'Mediterranean Quinoa', 700.00, 'Tri-color quinoa, cherry tomatoes, cucumber, kalamata olives, feta, lemon dressing.', 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=800&q=80'],
    ['Healthy Bowls', 'Grilled Chicken Caesar', 750.00, 'Crisp romaine, herb-grilled chicken breast, shaved parmesan, and garlic croutons.', 'https://images.unsplash.com/photo-1550304943-4f24f54ddde9?auto=format&fit=crop&w=800&q=80'],
    ['Healthy Bowls', 'Salmon Poke Bowl', 1200.00, 'Fresh Atlantic salmon, sushi rice, avocado, edamame, seaweed salad, and ponzu.', 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=800&q=80'],
    ['Healthy Bowls', 'Roasted Veggie Bowl', 650.00, 'Charred sweet potatoes, broccoli florets, spiced chickpeas, and tahini drizzle.', 'https://images.unsplash.com/photo-1490645935967-10de6ba17061?auto=format&fit=crop&w=800&q=80'],
    ['Healthy Bowls', 'Avocado Toast Deluxe', 550.00, 'Artisan sourdough toast, smashed avocado, poached egg, and crushed chili flakes.', 'https://images.unsplash.com/photo-1482049016688-2d3e1b311543?auto=format&fit=crop&w=800&q=80'],

    // Indian Classics (5)
    ['Indian Classics', 'Butter Chicken & Naan', 480.00, 'Tender tandoori chicken simmered in velvety tomato-butter gravy with garlic naan.', 'https://images.unsplash.com/photo-1565557623262-b51c2513a641?auto=format&fit=crop&w=800&q=80'],
    ['Indian Classics', 'Dal Tadka & Jeera Rice', 340.00, 'Slow-cooked yellow lentils tempered with cumin, garlic, and ghee over basmati rice.', 'https://images.unsplash.com/photo-1545093149-618ce3bcf49d?auto=format&fit=crop&w=800&q=80'],
    ['Indian Classics', 'Paneer Tikka Masala', 420.00, 'Char-grilled cottage cheese cubes in spiced onion-tomato masala gravy.', 'https://images.unsplash.com/photo-1455619452474-d2be8b1e70cd?auto=format&fit=crop&w=800&q=80'],
    ['Indian Classics', 'Hyderabadi Dum Biryani', 520.00, 'Fragrant saffron basmati rice layered with spiced chicken, caramelized onions, and raita.', 'https://images.unsplash.com/photo-1563379926898-05f4575a45d8?auto=format&fit=crop&w=800&q=80'],
    ['Indian Classics', 'Chole Bhature Combo', 320.00, 'Spiced Amritsari chickpeas served with two fluffy golden bhaturas and pickled onions.', 'https://images.unsplash.com/photo-1565557623262-b51c2513a641?auto=format&fit=crop&w=800&q=80'],

    // Pasta & Noodles (5)
    ['Pasta & Noodles', 'Penne Arrabbiata', 460.00, 'Al dente penne tossed in fiery garlic-tomato sauce with fresh basil and parmesan.', 'https://images.unsplash.com/photo-1551183053-bf91a1d81141?auto=format&fit=crop&w=800&q=80'],
    ['Pasta & Noodles', 'Creamy Pesto Fusilli', 520.00, 'Basil pesto, roasted pine nuts, cherry tomatoes, and aged parmigiano reggiano.', 'https://images.unsplash.com/photo-1473093226795-af9932fe5856?auto=format&fit=crop&w=800&q=80'],
    ['Pasta & Noodles', 'Classic Spaghetti Bolognese', 580.00, 'Slow-braised herb ragu over spaghetti, finished with extra virgin olive oil.', 'https://images.unsplash.com/photo-1621996346565-e3dbc646d9a9?auto=format&fit=crop&w=800&q=80'],
    ['Pasta & Noodles', 'Pad Thai Noodles', 490.00, 'Stir-fried rice noodles with tamarind glaze, bean sprouts, crushed peanuts, and lime.', 'https://images.unsplash.com/photo-1559339352-11d035aa65de?auto=format&fit=crop&w=800&q=80'],
    ['Pasta & Noodles', 'Hanoi Beef Pho', 540.00, 'Aromatic star-anise broth with rice noodles, tender beef slices, herbs, and lime.', 'https://images.unsplash.com/photo-1582878826629-29b7ad1cdc43?auto=format&fit=crop&w=800&q=80'],

    // Asian Bowls (4)
    ['Asian Bowls', 'Korean Bibimbap Bowl', 560.00, 'Warm rice topped with marinated beef, sautéed spinach, sprouts, fried egg, and gochujang.', 'https://images.unsplash.com/photo-1541014741259-de529411b96a?auto=format&fit=crop&w=800&q=80'],
    ['Asian Bowls', 'Teriyaki Chicken Donburi', 510.00, 'Glazed teriyaki chicken thighs, steamed rice, sesame seeds, and pickled ginger.', 'https://images.unsplash.com/photo-1540648639573-8c848de23f0a?auto=format&fit=crop&w=800&q=80'],
    ['Asian Bowls', 'Wok-Tossed Chilli Chicken', 470.00, 'Crispy chicken tossed with bell peppers, spring onions, and spicy soy-garlic glaze.', 'https://images.unsplash.com/photo-1512058564366-18510be2db19?auto=format&fit=crop&w=800&q=80'],
    ['Asian Bowls', 'Fresh Vietnamese Summer Rolls', 380.00, 'Rice paper rolls filled with prawns, vermicelli, mint, and peanut-hoisin dip.', 'https://images.unsplash.com/photo-1536510233921-8e5043fce771?auto=format&fit=crop&w=800&q=80'],

    // Tacos & Wraps (4)
    ['Tacos & Wraps', 'Baja Grilled Fish Tacos', 490.00, 'Spiced grilled white fish on warm corn tortillas with cabbage slaw and avocado.', 'https://images.unsplash.com/photo-1552332386-f8dd00dc2f85?auto=format&fit=crop&w=800&q=80'],
    ['Tacos & Wraps', 'Loaded Fajita Bowl', 520.00, 'Charred chicken strips, bell peppers, black beans, salsa fresca, and lime crema.', 'https://images.unsplash.com/photo-1543339308-43e59d6b73a6?auto=format&fit=crop&w=800&q=80'],
    ['Tacos & Wraps', 'Crispy Chicken Wrap', 390.00, 'Grilled tortilla stuffed with crispy chicken, crunchy slaw, cheddar, and ranch.', 'https://images.unsplash.com/photo-1541529086526-db283c563270?auto=format&fit=crop&w=800&q=80'],
    ['Tacos & Wraps', 'Chipotle Steak Tacos', 540.00, 'Seared flank steak, pickled red onions, cilantro, and smoky chipotle salsa.', 'https://images.unsplash.com/photo-1552332386-f8dd00dc2f85?auto=format&fit=crop&w=800&q=80'],

    // Appetizers & Sides (4)
    ['Appetizers & Sides', 'Crispy Buffalo Wings', 420.00, 'Eight crispy chicken wings tossed in tangy buffalo glaze with cooling ranch dip.', 'https://images.unsplash.com/photo-1626074353765-517a681e40be?auto=format&fit=crop&w=800&q=80'],
    ['Appetizers & Sides', 'Spiced Sweet Potato Fries', 240.00, 'Oven-crisped sweet potato wedges dusted with smoked paprika and sea salt.', 'https://images.unsplash.com/photo-1526230427044-d092040d48dc?auto=format&fit=crop&w=800&q=80'],
    ['Appetizers & Sides', 'Charcoal Chicken Skewers', 390.00, 'Tender marinated chicken skewers grilled over open flame with peanut-lime dip.', 'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=800&q=80'],
    ['Appetizers & Sides', 'Herb Steak & Fries', 690.00, 'Sliced seared sirloin with garlic-herb butter and golden shoestring fries.', 'https://images.unsplash.com/photo-1600891964092-4316c288032e?auto=format&fit=crop&w=800&q=80'],

    // Desserts (4)
    ['Desserts', 'Molten Chocolate Lava Cake', 450.00, 'Warm dark chocolate cake with a flowing ganache center and vanilla bean ice cream.', 'https://images.unsplash.com/photo-1624353365286-3f8d62daad51?auto=format&fit=crop&w=800&q=80'],
    ['Desserts', 'Classic Tiramisu', 500.00, 'Espresso-soaked ladyfingers layered with whipped mascarpone cream and cocoa.', 'https://images.unsplash.com/photo-1571115177098-24ec42ed204d?auto=format&fit=crop&w=800&q=80'],
    ['Desserts', 'New York Cheesecake', 550.00, 'Velvety baked cheesecake on a buttery biscuit crust with mixed berry compote.', 'https://images.unsplash.com/photo-1533134242443-d4fd215305ad?auto=format&fit=crop&w=800&q=80'],
    ['Desserts', 'Greek Yogurt Berry Parfait', 320.00, 'Creamy Greek yogurt layered with fresh berries, honey, and crunchy granola.', 'https://images.unsplash.com/photo-1488477181946-6428a0291777?auto=format&fit=crop&w=800&q=80'],

    // Drinks (4)
    ['Drinks', 'Artisan Iced Coffee', 300.00, 'Slow-steeped cold brew over ice with oat milk and Madagascar vanilla syrup.', 'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?auto=format&fit=crop&w=800&q=80'],
    ['Drinks', 'Fresh Strawberry Lemonade', 250.00, 'Hand-squeezed lemon juice muddled with ripe strawberries and garden mint.', 'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?auto=format&fit=crop&w=800&q=80'],
    ['Drinks', 'Berry Power Smoothie', 290.00, 'Blended wild blueberries, strawberries, almond milk, and chia seeds.', 'https://images.unsplash.com/photo-1553530979-7ee52a2670c4?auto=format&fit=crop&w=800&q=80'],
    ['Drinks', 'Tropical Mango Smoothie', 280.00, 'Alphonso mango chunks blended with chilled coconut water and banana.', 'https://images.unsplash.com/photo-1623065422902-30a2d299bbe4?auto=format&fit=crop&w=800&q=80'],

    ['Burgers', 'Classic Beef Burger', 450.00, 'Juicy beef patty with crisp lettuce, cheddar, and house sauce.', 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=800&q=80'],
    ['Pizza', 'Margherita Pizza', 800.00, 'Classic San Marzano tomato sauce, fresh mozzarella, and sweet basil.', 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=800&q=80'],
    ['Drinks', 'Fresh Mango Juice', 200.00, 'Cold-pressed Alphonso mango juice served chilled.', 'https://images.unsplash.com/photo-1623065422902-30a2d299bbe4?auto=format&fit=crop&w=800&q=80'],
    ['Desserts', 'Chocolate Brownie', 250.00, 'Rich dark chocolate brownie with a soft fudgy center.', 'https://images.unsplash.com/photo-1624353365286-3f8d62daad51?auto=format&fit=crop&w=800&q=80'],


    ];

$stmtFood = $pdo->prepare(
    'INSERT INTO foods (category_id, name, price, description, image, status, is_available)
     VALUES (?, ?, ?, ?, ?, 1, 1)
     ON DUPLICATE KEY UPDATE
       price = VALUES(price),
       description = VALUES(description),
       image = VALUES(image),
       status = 1,
       is_available = 1'
);

$foodIdsByName = [];
$seededFoods = 0;
foreach ($foods as [$catName, $foodName, $price, $desc, $imgUrl]) {
    $catId = getOrCreateCategory($pdo, $catName);
    $stmtFood->execute([$catId, $foodName, $price, $desc, $imgUrl]);

    $idStmt = $pdo->prepare('SELECT food_id FROM foods WHERE category_id = ? AND name = ? LIMIT 1');
    $idStmt->execute([$catId, $foodName]);
    $foodIdsByName[$foodName] = [
        'food_id' => (int)$idStmt->fetchColumn(),
        'price'   => $price,
    ];
    $seededFoods++;
}
echo "[OK] Seeded $seededFoods foods across 10 categories.\n";

// ---------------------------------------------------------------------------
// 3. Ensure Coupons Exist
// ---------------------------------------------------------------------------
$pdo->exec("
    INSERT IGNORE INTO coupons (code, discount_percent, is_active, expires_at) VALUES
    ('WELCOME10', 10.00, 1, NULL),
    ('SAVE20', 20.00, 1, NULL),
    ('FEAST15', 15.00, 1, NULL)
");
echo "[OK] Coupons ready (WELCOME10, SAVE20, FEAST15).\n";

// ---------------------------------------------------------------------------
// 4. Demo Users (1 Admin fallback + 12 Customers + Saved Addresses)
// ---------------------------------------------------------------------------
$adminCheck = $pdo->query("SELECT user_id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
if (!$adminCheck) {
    $adminHash = password_hash('Admin@12345', PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO users (name, email, phone, password_hash, role, status, created_at) VALUES (?, ?, ?, ?, 'admin', 1, DATE_SUB(NOW(), INTERVAL 45 DAY))")
        ->execute(['Admin', 'admin@example.com', '9800000000', $adminHash]);
    $adminId = (int)$pdo->lastInsertId();
    echo "[OK] Created default admin (admin@example.com / Admin@12345).\n";
} else {
    $adminId = (int)$adminCheck;
}

$demoCustomers = [
    ['Aarav Sharma',    'aarav.sharma@example.com',    '9820112233', 1, 28, 'Flat 402, Sea Breeze Apartments, Bandra West', 'Mumbai'],
    ['Priya Patel',     'priya.patel@example.com',     '9820223344', 1, 24, '14/B, Lotus Residency, Koramangala 4th Block', 'Bengaluru'],
    ['Rohan Mehta',     'rohan.mehta@example.com',     '9820334455', 1, 21, '201, Skyline Towers, Powai', 'Mumbai'],
    ['Ananya Iyer',     'ananya.iyer@example.com',     '9820445566', 1, 18, '88, Green Park Extension', 'New Delhi'],
    ['Kabir Verma',     'kabir.verma@example.com',     '9820556677', 1, 15, '305, Emerald Heights, Jubilee Hills', 'Hyderabad'],
    ['Sneha Nair',      'sneha.nair@example.com',      '9820667788', 1, 12, '12, Marine Drive Enclave', 'Kochi'],
    ['Vikram Singh',    'vikram.singh@example.com',    '9820778899', 1, 10, '45, Civil Lines, Near Metro Gate 2', 'Jaipur'],
    ['Meera Kulkarni',  'meera.kulkarni@example.com',  '9820889900', 1, 8,  '704, Koregaon Park Annexe', 'Pune'],
    ['Arjun Reddy',     'arjun.reddy@example.com',     '9820990011', 1, 6,  '19, Banjara Hills Road No. 12', 'Hyderabad'],
    ['Diya Joshi',      'diya.joshi@example.com',      '9811112233', 1, 5,  '502, Prahlad Nagar Orchid', 'Ahmedabad'],
    ['Siddharth Rao',   'siddharth.rao@example.com',   '9811223344', 1, 3,  '22, Indiranagar 100 Feet Road', 'Bengaluru'],
    ['Neha Kapoor',     'neha.kapoor@example.com',     '9811334455', 0, 20, '9, Hauz Khas Village', 'New Delhi'],
];

$customerPassHash = password_hash('Demo@1234', PASSWORD_DEFAULT);
$customerIds = [];

foreach ($demoCustomers as [$name, $email, $phone, $status, $daysAgo, $addrLine, $city]) {
    $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $uid = $stmt->fetchColumn();

    if (!$uid) {
        $ins = $pdo->prepare(
            "INSERT INTO users (name, email, phone, password_hash, role, status, created_at)
             VALUES (?, ?, ?, ?, 'customer', ?, DATE_SUB(NOW(), INTERVAL ? DAY))"
        );
        $ins->execute([$name, $email, $phone, $customerPassHash, $status, $daysAgo]);
        $uid = (int)$pdo->lastInsertId();

        // Add default saved address
        $pdo->prepare('INSERT INTO addresses (user_id, label, address_line, city, is_default) VALUES (?, ?, ?, ?, 1)')
            ->execute([$uid, 'Home', $addrLine, $city]);
    } else {
        $uid = (int)$uid;
    }

    $customerIds[] = [
        'user_id' => $uid,
        'name'    => $name,
        'phone'   => $phone,
        'address' => "$name\n$phone\nIndia\n$addrLine, $city",
    ];
}
echo "[OK] Seeded " . count($customerIds) . " demo customers (password: Demo@1234).\n";

// ---------------------------------------------------------------------------
// 5. Demo Orders & Order Items (spread over last 7 days for dashboard charts)
// ---------------------------------------------------------------------------
$existingOrders = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
if ($existingOrders >= 20) {
    echo "[skip] $existingOrders orders already exist; skipping order seeding.\n";
} else {
    // [customerIdx, daysAgo, hoursAgo, status, couponCode, discountPct, items: [[foodName, qty], ...]]
    $orderSpecs = [
        // Day -6
        [0, 6, 4, 'Delivered', 'WELCOME10', 10.0, [['Gourmet Truffle Burger', 2], ['Artisan Iced Coffee', 2]]],
        [1, 6, 2, 'Delivered', null, 0.0, [['Butter Chicken & Naan', 2], ['Hyderabadi Dum Biryani', 1], ['Fresh Strawberry Lemonade', 2]]],
        [2, 6, 1, 'Cancelled', null, 0.0, [['Spicy Pepperoni', 1]]],
        // Day -5
        [3, 5, 5, 'Delivered', null, 0.0, [['Salmon Poke Bowl', 1], ['Berry Power Smoothie', 1]]],
        [4, 5, 3, 'Delivered', 'SAVE20', 20.0, [['Authentic Neapolitan', 2], ['Crispy Buffalo Wings', 1], ['Classic Tiramisu', 2]]],
        [5, 5, 1, 'Delivered', null, 0.0, [['Penne Arrabbiata', 2], ['Spiced Sweet Potato Fries', 1]]],
        // Day -4
        [6, 4, 6, 'Delivered', null, 0.0, [['Hyderabadi Dum Biryani', 2], ['Paneer Tikka Masala', 1]]],
        [7, 4, 4, 'Delivered', 'FEAST15', 15.0, [['Korean Bibimbap Bowl', 2], ['Fresh Vietnamese Summer Rolls', 1], ['Tropical Mango Smoothie', 2]]],
        [8, 4, 2, 'Delivered', null, 0.0, [['Classic BBQ Bacon', 2], ['Molten Chocolate Lava Cake', 1]]],
        // Day -3
        [9, 3, 5, 'Delivered', null, 0.0, [['Truffle Mushroom', 1], ['Creamy Pesto Fusilli', 1], ['New York Cheesecake', 1]]],
        [10, 3, 3, 'Delivered', 'WELCOME10', 10.0, [['Baja Grilled Fish Tacos', 2], ['Loaded Fajita Bowl', 1]]],
        [0, 3, 1, 'Cancelled', null, 0.0, [['Vegan Beyond Burger', 1], ['Artisan Iced Coffee', 1]]],
        // Day -2
        [1, 2, 6, 'Delivered', null, 0.0, [['Herb Steak & Fries', 1], ['Mediterranean Quinoa', 1], ['Classic Tiramisu', 1]]],
        [2, 2, 4, 'Delivered', 'SAVE20', 20.0, [['Quattro Formaggi', 2], ['Crispy Buffalo Wings', 2]]],
        [3, 2, 2, 'Delivered', null, 0.0, [['Pad Thai Noodles', 2], ['Wok-Tossed Chilli Chicken', 1]]],
        // Day -1
        [4, 1, 7, 'Delivered', null, 0.0, [['Butter Chicken & Naan', 3], ['Dal Tadka & Jeera Rice', 2]]],
        [5, 1, 5, 'Delivered', 'FEAST15', 15.0, [['Prosciutto e Rucola', 1], ['Greek Yogurt Berry Parfait', 2]]],
        [6, 1, 3, 'Delivered', null, 0.0, [['Hanoi Beef Pho', 2], ['Fresh Vietnamese Summer Rolls', 1]]],
        [7, 1, 1, 'Delivered', null, 0.0, [['Chicken Katsu Burger', 2], ['Spiced Sweet Potato Fries', 2]]],
        // Today (mix of Delivered + active statuses for live dashboard)
        [8, 0, 5, 'Delivered', 'WELCOME10', 10.0, [['Teriyaki Chicken Donburi', 2], ['Berry Power Smoothie', 2]]],
        [9, 0, 4, 'Delivered', null, 0.0, [['Grilled Chicken Caesar', 1], ['Avocado Toast Deluxe', 2]]],
        [10, 0, 3, 'Out for Delivery', null, 0.0, [['Spicy Jalapeno Smash', 2], ['Crispy Buffalo Wings', 1]]],
        [0, 0, 2, 'Out for Delivery', 'SAVE20', 20.0, [['Hyderabadi Dum Biryani', 2], ['Chole Bhature Combo', 1]]],
        [1, 0, 1, 'Preparing', null, 0.0, [['Spicy Pepperoni', 1], ['Molten Chocolate Lava Cake', 2]]],
        [2, 0, 1, 'Preparing', null, 0.0, [['Chipotle Steak Tacos', 2], ['Tropical Mango Smoothie', 2]]],
        [3, 0, 0, 'Pending', 'FEAST15', 15.0, [['Paneer Tikka Masala', 2], ['Butter Chicken & Naan', 1]]],
        [4, 0, 0, 'Pending', null, 0.0, [['Classic Spaghetti Bolognese', 1], ['New York Cheesecake', 1]]],
        [5, 0, 0, 'Pending', null, 0.0, [['Roasted Veggie Bowl', 2], ['Fresh Strawberry Lemonade', 2]]],
    ];

    $stmtOrder = $pdo->prepare(
        "INSERT INTO orders (user_id, total, status, address, payment_method, coupon_code, discount_amount, created_at, updated_at)
         VALUES (?, ?, ?, ?, 'cod', ?, ?, DATE_SUB(NOW(), INTERVAL ? HOUR), DATE_SUB(NOW(), INTERVAL ? HOUR))"
    );
    $stmtOrderItem = $pdo->prepare(
        'INSERT INTO order_items (order_id, food_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)'
    );
    $stmtNotif = $pdo->prepare(
        'INSERT INTO notifications (user_id, order_id, message, is_read, created_at) VALUES (?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? HOUR))'
    );

    $createdOrders = 0;
    foreach ($orderSpecs as [$custIdx, $daysAgo, $hoursOffset, $status, $couponCode, $discountPct, $orderItems]) {
        $cust = $customerIds[$custIdx];
        $lines = [];
        foreach ($orderItems as [$fName, $qty]) {
            if (!isset($foodIdsByName[$fName])) {
                continue;
            }
            $unitPrice = (float)$foodIdsByName[$fName]['price'];
            $lines[] = [
                'food_id'    => $foodIdsByName[$fName]['food_id'],
                'quantity'   => $qty,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $qty, 2),
                'available'  => true,
            ];
        }
        if (!$lines) {
            continue;
        }

        $calc = pricing_calculate($lines, $discountPct);
        $hoursAgo = ($daysAgo * 24) + $hoursOffset;
        $updatedHoursAgo = max(0, $hoursAgo - 1);

        $stmtOrder->execute([
            $cust['user_id'],
            $calc['total'],
            $status,
            $cust['address'],
            $couponCode,
            $calc['discount_amount'],
            $hoursAgo,
            $updatedHoursAgo,
        ]);
        $orderId = (int)$pdo->lastInsertId();

        foreach ($lines as $ln) {
            $stmtOrderItem->execute([$orderId, $ln['food_id'], $ln['quantity'], $ln['unit_price'], $ln['line_total']]);
        }

        if ($status !== 'Pending') {
            $msg = match ($status) {
                'Preparing'        => "Your order #$orderId is now being prepared.",
                'Out for Delivery' => "Your order #$orderId is out for delivery.",
                'Delivered'        => "Your order #$orderId has been delivered. Enjoy your meal!",
                'Cancelled'        => "Your order #$orderId has been cancelled.",
                default            => "Your order #$orderId status updated to $status.",
            };
            $isRead = $daysAgo > 0 ? 1 : 0;
            $stmtNotif->execute([$cust['user_id'], $orderId, $msg, $isRead, $updatedHoursAgo]);
        }
        $createdOrders++;
    }
    echo "[OK] Seeded $createdOrders demo orders with order items and notifications.\n";
}

// ---------------------------------------------------------------------------
// 6. Food Reviews & Favorites
// ---------------------------------------------------------------------------
$reviewPool = [
    ['Gourmet Truffle Burger', 0, 5, 'Rich truffle mayo and perfectly melted gruyere. Arrived hot!'],
    ['Gourmet Truffle Burger', 1, 5, 'Hands down the best burger on the menu.'],
    ['Butter Chicken & Naan', 2, 5, 'Creamy gravy and soft garlic naan, generous portion.'],
    ['Hyderabadi Dum Biryani', 3, 5, 'Aromatic basmati rice and tender chicken, loved the raita.'],
    ['Authentic Neapolitan', 4, 4, 'Great wood-fired crust and fresh basil.'],
    ['Spicy Pepperoni', 5, 5, 'The hot honey drizzle with pepperoni is a must-try!'],
    ['Salmon Poke Bowl', 6, 5, 'Super fresh salmon and balanced ponzu dressing.'],
    ['Korean Bibimbap Bowl', 7, 4, 'Flavorful gochujang and crisp veggies.'],
    ['Penne Arrabbiata', 8, 5, 'Just the right amount of spice and garlic.'],
    ['Molten Chocolate Lava Cake', 9, 5, 'Warm gooey center—perfect dessert!'],
    ['Classic Tiramisu', 10, 4, 'Light mascarpone and strong espresso flavor.'],
    ['Artisan Iced Coffee', 0, 5, 'Smooth cold brew, not overly sweet.'],
    ['Baja Grilled Fish Tacos', 1, 5, 'Fresh slaw and flaky fish, great lunch option.'],
    ['Crispy Buffalo Wings', 2, 4, 'Crispy outside and tangy buffalo sauce.'],
];

$stmtRev = $pdo->prepare(
    'INSERT IGNORE INTO food_reviews (food_id, user_id, rating, comment, created_at)
     VALUES (?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? DAY))'
);
$revCount = 0;
foreach ($reviewPool as $idx => [$fName, $custIdx, $rating, $comment]) {
    if (isset($foodIdsByName[$fName], $customerIds[$custIdx])) {
        $stmtRev->execute([
            $foodIdsByName[$fName]['food_id'],
            $customerIds[$custIdx]['user_id'],
            $rating,
            $comment,
            ($idx % 6) + 1,
        ]);
        $revCount += $stmtRev->rowCount();
    }
}
echo "[OK] Seeded $revCount new food reviews.\n";

$stmtFav = $pdo->prepare('INSERT IGNORE INTO favorites (user_id, food_id) VALUES (?, ?)');
$favPairs = [
    [0, 'Gourmet Truffle Burger'], [0, 'Artisan Iced Coffee'], [0, 'Molten Chocolate Lava Cake'],
    [1, 'Butter Chicken & Naan'], [1, 'Hyderabadi Dum Biryani'], [1, 'Classic Tiramisu'],
    [2, 'Spicy Pepperoni'], [2, 'Crispy Buffalo Wings'],
    [3, 'Salmon Poke Bowl'], [3, 'Berry Power Smoothie'],
    [4, 'Korean Bibimbap Bowl'], [4, 'Pad Thai Noodles'],
];
foreach ($favPairs as [$custIdx, $fName]) {
    if (isset($foodIdsByName[$fName], $customerIds[$custIdx])) {
        $stmtFav->execute([$customerIds[$custIdx]['user_id'], $foodIdsByName[$fName]['food_id']]);
    }
}
echo "[OK] Customer favorites ready.\n";

// ---------------------------------------------------------------------------
// 7. Sample Admin Audit Logs
// ---------------------------------------------------------------------------
$auditCount = (int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
if ($auditCount === 0) {
    $stmtAudit = $pdo->prepare(
        'INSERT INTO audit_logs (admin_id, action, target_table, target_id, details, created_at)
         VALUES (?, ?, ?, ?, ?, DATE_SUB(NOW(), INTERVAL ? HOUR))'
    );
    $stmtAudit->execute([$adminId, 'order_status_changed', 'orders', 1, 'Pending -> Delivered', 120]);
    $stmtAudit->execute([$adminId, 'order_status_changed', 'orders', 4, 'Preparing -> Out for Delivery', 72]);
    $stmtAudit->execute([$adminId, 'customer_status_changed', 'users', $customerIds[11]['user_id'], 'Customer Neha Kapoor suspended', 24]);
    echo "[OK] Seeded sample admin audit logs.\n";
}

echo "\nDemo seeding complete!\n";
