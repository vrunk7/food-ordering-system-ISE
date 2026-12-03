<?php
declare(strict_types=1);

/**
 * pricing_helper.php
 *
 * ONE place for every money calculation in the customer flow.
 * cart.php and checkout.php both call these functions, so the numbers
 * on the cart page, the checkout page and the saved order always match.
 *
 * Calculation order (easy to explain in the demo):
 *   subtotal   = sum of (unit price x quantity) for available items
 *   discount   = subtotal x coupon percent / 100
 *   taxable    = subtotal - discount
 *   service    = taxable x 5%
 *   tax        = taxable x 8%
 *   total      = taxable + delivery (free) + service + tax
 */

const PRICING_SERVICE_FEE_RATE = 0.05; // 5 %
const PRICING_TAX_RATE         = 0.08; // 8 %
const PRICING_DELIVERY_FEE     = 0.00; // free delivery

/* ------------------------------------------------------------------ */
/* 1. Cart lines                                                       */
/* ------------------------------------------------------------------ */

/**
 * Turn the session cart ([food_id => qty]) into priced lines.
 * A line is "available" only when the food is active AND in stock
 * (foods.status = 1 and foods.is_available = 1).
 *
 * @return array<int, array<string, mixed>>
 */
function pricing_cart_lines(array $cart): array
{
    if (!$cart) {
        return [];
    }

    $ids = array_map('intval', array_keys($cart));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare(
        "SELECT food_id, name, price, image, status, is_available
         FROM foods
         WHERE food_id IN ($placeholders)"
    );
    $stmt->execute($ids);

    $lines = [];
    foreach ($stmt->fetchAll() as $food) {
        $foodId = (int) $food['food_id'];
        $qty = (int) ($cart[$foodId] ?? 0);
        if ($qty <= 0) {
            continue;
        }

        $unitPrice = (float) $food['price'];
        $lines[] = [
            'food_id'    => $foodId,
            'name'       => (string) $food['name'],
            'image'      => (string) ($food['image'] ?? ''),
            'unit_price' => $unitPrice,
            'quantity'   => $qty,
            'line_total' => round($unitPrice * $qty, 2),
            'available'  => ((int) $food['status'] === 1 && (int) $food['is_available'] === 1),
        ];
    }

    return $lines;
}

/* ------------------------------------------------------------------ */
/* 2. Totals                                                           */
/* ------------------------------------------------------------------ */

/**
 * Calculate every number shown in the order summary.
 * Unavailable lines are ignored.
 *
 * @return array{item_count:int, subtotal:float, discount_percent:float, discount_amount:float, delivery_fee:float, service_fee:float, tax:float, total:float}
 */
function pricing_calculate(array $lines, float $discountPercent = 0.0): array
{
    $discountPercent = max(0.0, min(100.0, $discountPercent));

    $subtotal = 0.0;
    $itemCount = 0;
    foreach ($lines as $line) {
        if (empty($line['available'])) {
            continue;
        }
        $subtotal += (float) $line['line_total'];
        $itemCount += (int) $line['quantity'];
    }
    $subtotal = round($subtotal, 2);

    $discount = calculate_discount($subtotal, $discountPercent);
    $taxable  = round($subtotal - $discount, 2);
    $service  = round($taxable * PRICING_SERVICE_FEE_RATE, 2);
    $tax      = round($taxable * PRICING_TAX_RATE, 2);
    $delivery = PRICING_DELIVERY_FEE;

    return [
        'item_count'       => $itemCount,
        'subtotal'         => $subtotal,
        'discount_percent' => $discountPercent,
        'discount_amount'  => $discount,
        'delivery_fee'     => $delivery,
        'service_fee'      => $service,
        'tax'              => $tax,
        'total'            => round($taxable + $delivery + $service + $tax, 2),
    ];
}

/**
 * Convenience wrapper used by BOTH cart.php and checkout.php:
 * lines + currently applied coupon + totals in one call.
 *
 * @return array{lines: array, coupon: ?array, totals: array}
 */
function pricing_cart_summary(array $cart): array
{
    $lines = pricing_cart_lines($cart);
    $coupon = pricing_session_coupon();
    $percent = $coupon !== null ? (float) $coupon['discount_percent'] : 0.0;

    return [
        'lines'  => $lines,
        'coupon' => $coupon,
        'totals' => pricing_calculate($lines, $percent),
    ];
}

/* ------------------------------------------------------------------ */
/* 3. Coupons                                                          */
/* ------------------------------------------------------------------ */

/**
 * Look a code up in the `coupons` table and check it is usable.
 *
 * @return array{coupon: ?array, error: ?string}
 */
function pricing_check_coupon(string $code): array
{
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['coupon' => null, 'error' => 'Please enter a promo code.'];
    }

    $stmt = db()->prepare('SELECT id, code, discount_percent, is_active, expires_at FROM coupons WHERE code = ? LIMIT 1');
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();

    if (!$coupon) {
        return ['coupon' => null, 'error' => 'That promo code does not exist.'];
    }
    if ((int) $coupon['is_active'] !== 1) {
        return ['coupon' => null, 'error' => 'That promo code is no longer active.'];
    }
    if (!empty($coupon['expires_at']) && strtotime((string) $coupon['expires_at']) < time()) {
        return ['coupon' => null, 'error' => 'That promo code has expired.'];
    }

    return ['coupon' => $coupon, 'error' => null];
}

/** Validate a code and remember it in the session. Returns [ok, message]. */
function pricing_apply_coupon(string $code): array
{
    $result = pricing_check_coupon($code);
    if ($result['coupon'] === null) {
        return [false, (string) $result['error']];
    }

    $_SESSION['coupon_code'] = (string) $result['coupon']['code'];
    $percent = rtrim(rtrim(number_format((float) $result['coupon']['discount_percent'], 2), '0'), '.');
    return [true, 'Promo code ' . $result['coupon']['code'] . ' applied: ' . $percent . '% off.'];
}

function pricing_remove_coupon(): void
{
    unset($_SESSION['coupon_code']);
}

/**
 * The coupon currently applied in this session, or null.
 * It is re-checked against the database every time, so a coupon that was
 * deactivated or expired after being applied silently stops working.
 */
function pricing_session_coupon(): ?array
{
    $code = $_SESSION['coupon_code'] ?? '';
    if (!is_string($code) || $code === '') {
        return null;
    }

    $result = pricing_check_coupon($code);
    if ($result['coupon'] === null) {
        pricing_remove_coupon();
        return null;
    }

    return $result['coupon'];
}
