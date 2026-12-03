<?php
declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once APP_ROOT . '/backend/includes/init.php';

require_login();
require_once APP_ROOT . '/backend/includes/pricing_helper.php';

if (is_admin()) {
    flash_set('error', 'Admin accounts cannot place orders.');
    redirect('index.php');
}

// Coupon box (separate small form in the sidebar). Handled first, then redirect back.
if (is_post() && in_array($_POST['action'] ?? '', ['apply_coupon', 'remove_coupon'], true)) {
    verify_csrf();
    if ($_POST['action'] === 'apply_coupon') {
        [$ok, $message] = pricing_apply_coupon((string) ($_POST['coupon_code'] ?? ''));
        flash_set($ok ? 'success' : 'error', $message);
    } else {
        pricing_remove_coupon();
        flash_set('success', 'Promo code removed.');
    }
    redirect('checkout.php');
}

$cart = cart_items();
if (!$cart) {
    flash_set('error', 'Your cart is empty.');
    redirect('cart.php');
}

// Same calculation as the cart page (backend/includes/pricing_helper.php).
$summary = pricing_cart_summary($cart);
$coupon = $summary['coupon'];
$totals = $summary['totals'];
$items = array_values(array_filter($summary['lines'], static fn(array $line): bool => $line['available']));

if (!$items) {
    flash_set('error', 'No available items in your cart.');
    cart_clear();
    redirect('cart.php');
}

$fullName = '';
$phone = '';
$country = 'India';
$addressLine = '';
$paymentMethod = 'cod'; // College project: Cash on Delivery is the only payment method.
$errors = [];

// Pre-fill the form from the customer's profile and default saved address (Profile > Saved Addresses).
if (!is_post()) {
    $profileUser = current_user();
    $fullName = (string) ($profileUser['name'] ?? '');
    $phone = (string) ($profileUser['phone'] ?? '');
    try {
        $addrStmt = db()->prepare('SELECT address_line, city FROM addresses WHERE user_id = ? ORDER BY is_default DESC, address_id DESC LIMIT 1');
        $addrStmt->execute([(int) ($profileUser['user_id'] ?? 0)]);
        if ($savedAddress = $addrStmt->fetch()) {
            $addressLine = trim((string) $savedAddress['address_line'] . ', ' . (string) $savedAddress['city'], ' ,');
        }
    } catch (Throwable $e) {
        // addresses table missing: leave the form empty
    }
}

if (is_post()) {
    verify_csrf();
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $country = trim((string) ($_POST['country'] ?? ''));
    $addressLine = trim((string) ($_POST['address_line'] ?? ''));

    $address = $fullName . "\n" . $phone . "\n" . $country . "\n" . $addressLine;

    if ($fullName === '' || $phone === '' || $country === '' || $addressLine === '') {
        $errors[] = 'All delivery address fields are required.';
    }

    // Minimum order amount set by the admin (Admin > Settings). 0 means no minimum.
    $minOrder = (float) site_setting('min_order', '0');
    if ($minOrder > 0 && $totals['subtotal'] < $minOrder) {
        $errors[] = 'The minimum order amount is ' . money($minOrder) . '. Please add more items.';
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $user = current_user();
            // Cash on Delivery: nothing to pay online, so the order starts as `Pending`
            // (the status admins process and customers are allowed to cancel).
            // `total` is the final amount after discount, service fee and tax.
            $stmtOrder = $pdo->prepare('INSERT INTO orders (user_id, total, status, address, payment_method, coupon_code, discount_amount, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
            $stmtOrder->execute([
                (int) $user['user_id'],
                $totals['total'],
                'Pending',
                $address,
                $paymentMethod,
                $coupon !== null ? (string) $coupon['code'] : null,
                $totals['discount_amount'],
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $stmtItem = $pdo->prepare('INSERT INTO order_items (order_id, food_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)');
            foreach ($items as $it) {
                $stmtItem->execute([$orderId, $it['food_id'], $it['quantity'], $it['unit_price'], $it['line_total']]);
            }

            $pdo->commit();
            pricing_remove_coupon();
            cart_clear();
            flash_set('success', 'Order #' . $orderId . ' placed! Please keep cash ready for delivery.');
            redirect('profile/order_view.php?id=' . $orderId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Failed to place order. Please try again.';
        }
    }
}

$page_title = 'Secure Checkout - ' . APP_NAME;
require APP_ROOT . '/backend/includes/layout_top.php';
?>

<!-- Enhanced Checkout Hero -->
<section class="checkout-hero">
    <div class="checkout-hero-bg">
        <div class="checkout-hero-pattern"></div>
    </div>
    <div class="container checkout-hero__inner">
        <div class="checkout-hero-content">
            <div class="checkout-breadcrumb">
                <a href="cart.php" class="breadcrumb-link">
                    <i class="fas fa-arrow-left"></i>
                    Back to Cart
                </a>
            </div>

            <div class="checkout-hero-text">
                <span class="checkout-eyebrow">Secure Checkout</span>
                <h1 class="checkout-title">Complete Your Order</h1>
                <p class="checkout-subtitle">Confirm your delivery details. You pay in cash when the order arrives.</p>

                <div class="checkout-trust-indicators">
                    <div class="trust-item">
                        <i class="fas fa-shield-alt"></i>
                        <span>SSL Secured</span>
                    </div>
                    <div class="trust-item">
                        <i class="fas fa-clock"></i>
                        <span>Reliable delivery</span>
                    </div>
                    <div class="trust-item">
                        <i class="fas fa-utensils"></i>
                        <span>Order tracking</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="checkout-progress-wrapper">
            <div class="checkout-progress">
                <div class="progress-step active completed">
                    <div class="step-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div class="step-content">
                        <span class="step-number">1</span>
                        <span class="step-title">Cart</span>
                        <span class="step-desc">Items selected</span>
                    </div>
                </div>

                <div class="progress-connector active"></div>

                <div class="progress-step active">
                    <div class="step-icon">
                        <i class="fas fa-map-marker-alt"></i>
                    </div>
                    <div class="step-content">
                        <span class="step-number">2</span>
                        <span class="step-title">Checkout</span>
                        <span class="step-desc">Delivery details</span>
                    </div>
                </div>

                <div class="progress-connector"></div>

                <div class="progress-step">
                    <div class="step-icon">
                        <i class="fas fa-credit-card"></i>
                    </div>
                    <div class="step-content">
                        <span class="step-number">3</span>
                        <span class="step-title">Payment</span>
                        <span class="step-desc">Cash on delivery</span>
                    </div>
                </div>

                <div class="progress-connector"></div>

                <div class="progress-step">
                    <div class="step-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="step-content">
                        <span class="step-number">4</span>
                        <span class="step-title">Complete</span>
                        <span class="step-desc">Order confirmed</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="container checkout-layout">
    <main class="checkout-main">
        <!-- Delivery Information Card -->
        <div class="checkout-section-card">
            <div class="section-header">
                <div class="section-header-content">
                    <div class="section-icon">
                        <i class="fas fa-truck"></i>
                    </div>
                    <div>
                        <h2 class="section-title">Delivery Information</h2>
                        <p class="section-subtitle">Where should we deliver your order?</p>
                    </div>
                </div>
                <div class="section-badge">
                    <i class="fas fa-clock"></i>
                    <span>30-45 min</span>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="checkout-alert checkout-alert--error">
                    <div class="alert-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="alert-content">
                        <h4>Please fix the following errors:</h4>
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li>
                                    <?= e($error) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <form method="post" class="checkout-form" id="checkoutForm">
                <?= csrf_field() ?>

                <div class="form-section">
                    <h3 class="form-section-title">
                        <i class="fas fa-user"></i>
                        Personal Details
                    </h3>

                    <div class="form-grid">
                        <div class="form-group">
                            <label for="full_name" class="form-label">
                                Full Name <span class="required">*</span>
                            </label>
                            <div class="input-wrapper">
                                <i class="fas fa-user input-icon"></i>
                                <input type="text" id="full_name" name="full_name" class="form-input"
                                    placeholder="Enter your full name" value="<?= e($fullName) ?>" required />
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="phone" class="form-label">
                                Phone Number <span class="required">*</span>
                            </label>
                            <div class="input-wrapper">
                                <i class="fas fa-phone input-icon"></i>
                                <input type="tel" id="phone" name="phone" class="form-input"
                                    placeholder="+91 98765 43210" value="<?= e($phone) ?>" required />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h3 class="form-section-title">
                        <i class="fas fa-map-marker-alt"></i>
                        Delivery Address
                    </h3>

                    <div class="form-grid">
                        <div class="form-group">
                            <label for="country" class="form-label">
                                Country/Region <span class="required">*</span>
                            </label>
                            <div class="input-wrapper">
                                <i class="fas fa-globe input-icon"></i>
                                <input type="text" id="country" name="country" class="form-input" placeholder="India"
                                    value="<?= e($country) ?>" required />
                            </div>
                        </div>

                        <div class="form-group form-group--full">
                            <label for="address_line" class="form-label">
                                Street Address <span class="required">*</span>
                            </label>
                            <div class="input-wrapper">
                                <i class="fas fa-home input-icon"></i>
                                <input type="text" id="address_line" name="address_line" class="form-input"
                                    placeholder="House number, street name, landmark, city"
                                    value="<?= e($addressLine) ?>" required />
                            </div>
                            <small class="form-help">Include specific details to help our delivery partner find you
                                easily</small>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h3 class="form-section-title">
                        <i class="fas fa-credit-card"></i>
                        Payment Method
                    </h3>

                    <div class="payment-methods">
                        <div class="payment-method-card active">
                            <div class="payment-method-content">
                                <div class="payment-method-header">
                                    <div class="payment-method-logo">
                                        <i class="fas fa-money-bill-wave" style="font-size:1.8rem;"></i>
                                    </div>
                                    <div class="payment-method-info">
                                        <h4>Cash on Delivery</h4>
                                        <p>Pay in cash when your order arrives</p>
                                    </div>
                                </div>
                            </div>
                            <div class="payment-checkmark">
                                <i class="fas fa-check"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary btn-large" id="submitBtn">
                        <span class="btn-text">
                            <i class="fas fa-check-circle"></i>
                            Place Order (Cash on Delivery)
                        </span>
                        <span class="btn-loading" style="display: none;">
                            <i class="fas fa-spinner fa-spin"></i>
                            Processing...
                        </span>
                    </button>

                    <a href="cart.php" class="btn btn-secondary btn-large">
                        <i class="fas fa-arrow-left"></i>
                        Back to Cart
                    </a>
                </div>
            </form>
        </div>
    </main>

    <!-- Enhanced Order Summary Sidebar -->
    <aside class="checkout-sidebar">
        <div class="order-summary-card">
            <div class="summary-header">
                <div class="summary-icon">
                    <i class="fas fa-receipt"></i>
                </div>
                <div>
                    <h3 class="summary-title">Order Summary</h3>
                    <p class="summary-subtitle">
                        <?= count($items) ?> item
                        <?= count($items) === 1 ? '' : 's' ?> in your cart
                    </p>
                </div>
            </div>

            <div class="order-items">
                <?php foreach ($items as $item): ?>
                    <div class="order-item">
                        <div class="item-info">
                            <h4 class="item-name">
                                <?= e($item['name']) ?>
                            </h4>
                            <span class="item-quantity">Qty:
                                <?= (int) $item['quantity'] ?>
                            </span>
                        </div>
                        <div class="item-price">
                            <span class="price-amount"><?= e(money((float) $item['line_total'], 2)) ?>
                            </span>
                            <span class="price-unit"><?= e(money((float) $item['unit_price'], 2)) ?> each
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="order-breakdown">
                <div class="breakdown-row">
                    <span class="breakdown-label">Subtotal</span>
                    <span class="breakdown-value"><?= e(money($totals['subtotal'], 2)) ?>
                    </span>
                </div>

                <?php if ($coupon !== null): ?>
                    <div class="breakdown-row">
                        <span class="breakdown-label">Discount (<?= e((string) $coupon['code']) ?>)</span>
                        <span class="breakdown-value" style="color:#16a34a;">-
                            <?= e(money($totals['discount_amount'], 2)) ?>
                        </span>
                    </div>
                <?php endif; ?>

                <div class="breakdown-row">
                    <span class="breakdown-label">Delivery Fee</span>
                    <span class="breakdown-value free">FREE</span>
                </div>

                <div class="breakdown-row">
                    <span class="breakdown-label">Service Fee
                        (<?= (int) round(PRICING_SERVICE_FEE_RATE * 100) ?>%)</span>
                    <span class="breakdown-value"><?= e(money($totals['service_fee'], 2)) ?>
                    </span>
                </div>

                <div class="breakdown-row">
                    <span class="breakdown-label">Tax (<?= (int) round(PRICING_TAX_RATE * 100) ?>%)</span>
                    <span class="breakdown-value"><?= e(money($totals['tax'], 2)) ?>
                    </span>
                </div>

                <div class="breakdown-divider"></div>

                <div class="breakdown-row breakdown-total">
                    <span class="breakdown-label">Total</span>
                    <span class="breakdown-value"><?= e(money($totals['total'], 2)) ?>
                    </span>
                </div>
            </div>

            <!-- Promo code (separate form, so it does not submit the address form) -->
            <div class="promo-section" style="padding: 0 0 16px;">
                <?php if ($coupon !== null): ?>
                    <form method="post" style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="remove_coupon">
                        <span><i class="fas fa-tag"></i> <strong><?= e((string) $coupon['code']) ?></strong> applied</span>
                        <button type="submit" class="btn btn-outline">Remove</button>
                    </form>
                <?php else: ?>
                    <form method="post" style="display:flex; gap:8px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="apply_coupon">
                        <input type="text" name="coupon_code" placeholder="Enter promo code" maxlength="50"
                            class="form-input" style="flex:1;" autocomplete="off">
                        <button type="submit" class="btn btn-outline">Apply</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="order-benefits">
                <div class="benefit-item">
                    <i class="fas fa-shipping-fast"></i>
                    <span>Free delivery within 45 minutes</span>
                </div>
                <div class="benefit-item">
                    <i class="fas fa-shield-alt"></i>
                    <span>Pay cash on delivery</span>
                </div>
                <div class="benefit-item">
                    <i class="fas fa-undo-alt"></i>
                    <span>Clear order status</span>
                </div>
            </div>
        </div>

        <!-- Order Preview -->
        <div class="order-preview-card">
            <div class="preview-header">
                <i class="fas fa-eye"></i>
                <h4>Order Preview</h4>
            </div>

            <div class="preview-content">
                <div class="preview-item">
                    <span class="preview-label">Estimated Delivery:</span>
                    <span class="preview-value">30-45 minutes</span>
                </div>
                <div class="preview-item">
                    <span class="preview-label">Payment Method:</span>
                    <span class="preview-value payment-method-display">
                        Cash on Delivery
                    </span>
                </div>
                <div class="preview-item">
                    <span class="preview-label">Order Type:</span>
                    <span class="preview-value">Delivery</span>
                </div>
            </div>
        </div>
    </aside>
</div>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay" style="display: none;">
    <div class="loading-content">
        <div class="loading-spinner"></div>
        <h3>Processing Your Order</h3>
        <p>Please wait while we place your order...</p>
    </div>
</div>

<script>
    // Form submission handling
    document.getElementById('checkoutForm').addEventListener('submit', function (e) {
        const submitBtn = document.getElementById('submitBtn');
        const btnText = submitBtn.querySelector('.btn-text');
        const btnLoading = submitBtn.querySelector('.btn-loading');
        const loadingOverlay = document.getElementById('loadingOverlay');

        // Show loading state
        submitBtn.disabled = true;
        btnText.style.display = 'none';
        btnLoading.style.display = 'inline-flex';
        loadingOverlay.style.display = 'flex';

        // Add loading class to body for additional styling
        document.body.classList.add('loading');
    });

    // Form validation enhancement
    document.querySelectorAll('.form-input').forEach(input => {
        input.addEventListener('blur', function () {
            if (this.value.trim() !== '') {
                this.classList.add('has-value');
            } else {
                this.classList.remove('has-value');
            }
        });

        // Set initial state
        if (input.value.trim() !== '') {
            input.classList.add('has-value');
        }
    });
</script>

<?php require APP_ROOT . '/backend/includes/layout_bottom.php'; ?>