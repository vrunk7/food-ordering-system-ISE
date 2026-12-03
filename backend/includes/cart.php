<?php
declare(strict_types=1);

/**
 * Cart helpers.
 *
 * The SESSION cart ($_SESSION['cart'] = [food_id => quantity]) is what the pages
 * read. For logged-in users every change is ALSO written to the `cart` table, and
 * the saved rows are merged back into the session the first time we see the user.
 * Guests keep using the session only.
 */

/* ------------------------------------------------------------------ */
/* Session cart (public API unchanged)                                 */
/* ------------------------------------------------------------------ */

function cart_items(): array
{
    cart_sync_from_db();
    $cart = $_SESSION['cart'] ?? [];
    return is_array($cart) ? $cart : [];
}

function cart_count(): int
{
    return (int)array_sum(cart_items());
}

function cart_add(int $foodId, int $quantity): bool
{
    if ($foodId <= 0 || $quantity <= 0) {
        return false;
    }

    // Server-side check: an inactive or out-of-stock dish can never enter the cart,
    // even if someone posts the form by hand.
    $stmt = db()->prepare('SELECT 1 FROM foods WHERE food_id = ? AND status = 1 AND is_available = 1');
    $stmt->execute([$foodId]);
    if (!$stmt->fetchColumn()) {
        return false;
    }
    $cart = cart_items();
    $cart[$foodId] = (int)($cart[$foodId] ?? 0) + $quantity;
    $_SESSION['cart'] = $cart;
    cart_db_save($foodId, $cart[$foodId]);
    return true;
}

function cart_set(int $foodId, int $quantity): void
{
    if ($foodId <= 0) {
        return;
    }
    $cart = cart_items();
    if ($quantity <= 0) {
        unset($cart[$foodId]);
    } else {
        $cart[$foodId] = $quantity;
    }
    $_SESSION['cart'] = $cart;
    cart_db_save($foodId, $quantity);
}

function cart_clear(): void
{
    $_SESSION['cart'] = [];

    $userId = cart_user_id();
    if ($userId === null) {
        return;
    }
    try {
        db()->prepare('DELETE FROM cart WHERE user_id = ?')->execute([$userId]);
    } catch (PDOException $e) {
        error_log('cart_clear: ' . $e->getMessage());
    }
}

/* ------------------------------------------------------------------ */
/* Persistent cart (session <-> `cart` table)                          */
/* ------------------------------------------------------------------ */

/** The logged-in user's id, or null for guests. */
function cart_user_id(): ?int
{
    return is_logged_in() ? (int)$_SESSION['user']['user_id'] : null;
}

/**
 * Save one line to the database (quantity <= 0 deletes it).
 * Guests are skipped. A database problem is logged but never breaks the
 * session cart, so the shop keeps working.
 */
function cart_db_save(int $foodId, int $quantity): void
{
    $userId = cart_user_id();
    if ($userId === null) {
        return;
    }

    try {
        if ($quantity <= 0) {
            $stmt = db()->prepare('DELETE FROM cart WHERE user_id = ? AND food_id = ?');
            $stmt->execute([$userId, $foodId]);
            return;
        }

        // UNIQUE (user_id, food_id) makes this an "insert or update".
        $stmt = db()->prepare(
            'INSERT INTO cart (user_id, food_id, quantity, created_at)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE quantity = ?, updated_at = NOW()'
        );
        $stmt->execute([$userId, $foodId, $quantity, $quantity]);
    } catch (PDOException $e) {
        error_log('cart_db_save: ' . $e->getMessage());
    }
}

/**
 * Once per login session: merge the saved cart (database) with whatever the
 * user added as a guest (session). Quantities are added together, then the
 * merged cart is written back so the database matches the session.
 */
function cart_sync_from_db(): void
{
    $userId = cart_user_id();
    if ($userId === null) {
        return;
    }
    if (($_SESSION['cart_synced_user'] ?? null) === $userId) {
        return; // already merged for this user in this session
    }
    $_SESSION['cart_synced_user'] = $userId; // set first: no repeats, no recursion

    try {
        $stmt = db()->prepare('SELECT food_id, quantity FROM cart WHERE user_id = ?');
        $stmt->execute([$userId]);

        $cart = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
        foreach ($stmt->fetchAll() as $row) {
            $foodId = (int)$row['food_id'];
            $cart[$foodId] = (int)($cart[$foodId] ?? 0) + (int)$row['quantity'];
        }
        $_SESSION['cart'] = $cart;
    } catch (PDOException $e) {
        error_log('cart_sync_from_db: ' . $e->getMessage());
        return;
    }

    foreach ($_SESSION['cart'] as $foodId => $quantity) {
        cart_db_save((int)$foodId, (int)$quantity);
    }
}

/* ------------------------------------------------------------------ */
/* Customer order actions (shared by the 3 order pages)                */
/* ------------------------------------------------------------------ */

/**
 * Cancel an order. Allowed ONLY while the status is 'Pending'.
 * The status check is inside the UPDATE itself, so it is safe even if two
 * requests arrive at once, and a user can only touch their own order.
 */
function order_cancel(int $orderId, int $userId): bool
{
    $stmt = db()->prepare(
        "UPDATE orders SET status = 'Cancelled', updated_at = NOW()
         WHERE order_id = ? AND user_id = ? AND status = 'Pending'"
    );
    $stmt->execute([$orderId, $userId]);
    return $stmt->rowCount() === 1;
}

/**
 * Copy the items of a past order into the cart. Foods that are no longer
 * available are skipped.
 *
 * @return array{added:int, skipped:int}  both 0 when the order is not the user's
 */
function order_reorder(int $orderId, int $userId): array
{
    $stmt = db()->prepare(
        'SELECT oi.food_id, oi.quantity, (f.status = 1 AND f.is_available = 1) AS available
         FROM order_items oi
         JOIN orders o ON o.order_id = oi.order_id
         JOIN foods f  ON f.food_id  = oi.food_id
         WHERE oi.order_id = ? AND o.user_id = ?'
    );
    $stmt->execute([$orderId, $userId]);

    $added = 0;
    $skipped = 0;
    foreach ($stmt->fetchAll() as $row) {
        if ((int)$row['available'] === 1) {
            cart_add((int)$row['food_id'], (int)$row['quantity']);
            $added++;
        } else {
            $skipped++;
        }
    }
    return ['added' => $added, 'skipped' => $skipped];
}

/**
 * Handle the "Cancel Order" / "Re-order" form posts. Every order page calls
 * this at the very top (before any HTML) so the redirect works.
 * $backTo is a fixed path chosen by the calling page, never user input.
 */
function order_handle_post(string $backTo): void
{
    verify_csrf();

    $userId = cart_user_id();
    if ($userId === null) {
        redirect('login.php');
    }

    $action  = (string)($_POST['action'] ?? '');
    $orderId = int_from_request($_POST, 'order_id', 0);

    if ($action === 'cancel_order' && $orderId > 0) {
        if (order_cancel($orderId, $userId)) {
            flash_set('success', 'Order #' . $orderId . ' has been cancelled.');
        } else {
            flash_set('error', 'Only orders with status "Pending" can be cancelled.');
        }
        redirect($backTo);
    }

    if ($action === 'reorder' && $orderId > 0) {
        $result = order_reorder($orderId, $userId);
        if ($result['added'] === 0) {
            flash_set('error', 'None of the items from that order are available right now.');
            redirect($backTo);
        }
        $msg = $result['added'] . ' item(s) added to your cart.';
        if ($result['skipped'] > 0) {
            $msg .= ' ' . $result['skipped'] . ' unavailable item(s) were skipped.';
        }
        flash_set('success', $msg);
        redirect('cart.php');
    }

    redirect($backTo);
}