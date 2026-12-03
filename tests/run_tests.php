<?php
declare(strict_types=1);

/**
 * Tiny test runner (no PHPUnit).   Run with:  php tests/run_tests.php
 *
 * It tests two pure functions that the team agreed to put in
 * backend/includes/functions.php (no database needed):
 *
 *   calculate_discount(float $subtotal, float $percent): float
 *       -> money amount to subtract, rounded to 2 decimals
 *
 *   can_transition_order_status(string $from, string $to): bool
 *       -> true if an order may move from $from to $to
 *
 * If a function has not been merged yet, its tests are reported as SKIPPED
 * (not failed), so this script is safe to run at any point during the project.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line: php tests/run_tests.php');
}

// ---------------------------------------------------------------- mini framework
class SkipTest extends Exception
{
}

$results = ['passed' => 0, 'failed' => 0, 'skipped' => 0];

function test(string $name, callable $fn): void
{
    global $results;
    try {
        $fn();
        $results['passed']++;
        echo "  [PASS] $name\n";
    } catch (SkipTest $e) {
        $results['skipped']++;
        echo "  [SKIP] $name - " . $e->getMessage() . "\n";
    } catch (Throwable $e) {
        $results['failed']++;
        echo "  [FAIL] $name\n         " . $e->getMessage() . "\n";
    }
}

function assert_same($expected, $actual, string $label = ''): void
{
    if ($expected !== $actual) {
        throw new Exception(
            ($label !== '' ? "$label: " : '') .
            'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function assert_money(float $expected, float $actual, string $label = ''): void
{
    if (abs($expected - $actual) > 0.005) {
        throw new Exception(
            ($label !== '' ? "$label: " : '') . "expected $expected, got $actual"
        );
    }
}

function require_function(string $name): void
{
    if (!function_exists($name)) {
        throw new SkipTest("$name() not found yet (merge the teammate's code, then re-run)");
    }
}

// ---------------------------------------------------------------- load the code under test
try {
    require_once __DIR__ . '/../backend/includes/functions.php';
} catch (Throwable $e) {
    echo 'Could not load backend/includes/functions.php: ' . $e->getMessage() . "\n";
    echo "(The project uses PHP 8 features, so run the tests with PHP 8.1 or newer.)\n";
    exit(1);
}

// ---------------------------------------------------------------- coupon discount tests
echo "\nCoupon discount math\n";

test('10% of 200.00 is 20.00', function () {
    require_function('calculate_discount');
    assert_money(20.00, calculate_discount(200.00, 10.0));
});

test('15% of 99.99 rounds to 15.00', function () {
    require_function('calculate_discount');
    assert_money(15.00, calculate_discount(99.99, 15.0));
});

test('0% gives no discount', function () {
    require_function('calculate_discount');
    assert_money(0.00, calculate_discount(150.00, 0.0));
});

test('100% discounts the whole subtotal', function () {
    require_function('calculate_discount');
    assert_money(80.00, calculate_discount(80.00, 100.0));
});

test('final total = subtotal - discount', function () {
    require_function('calculate_discount');
    $subtotal = 250.00;
    $discount = calculate_discount($subtotal, 20.0);
    assert_money(200.00, $subtotal - $discount);
});

test('discount is never negative and never above the subtotal (bad percents)', function () {
    require_function('calculate_discount');
    foreach ([-10.0, 150.0, 1000.0] as $bad_percent) {
        $d = calculate_discount(100.00, $bad_percent);
        if ($d < 0 || $d > 100.00) {
            throw new Exception("percent $bad_percent produced discount $d");
        }
    }
});

// ---------------------------------------------------------------- order status tests
// Rules (Person 2's workflow): Pending -> Preparing -> Out for Delivery -> Delivered,
// and an order may be Cancelled before it leaves the kitchen. Delivered and Cancelled are final.
echo "\nOrder status transitions\n";

$transitions = [
    // from,               to,                 allowed?
    ['Pending',            'Preparing',        true],
    ['Preparing',          'Out for Delivery', true],
    ['Out for Delivery',   'Delivered',        true],
    ['Pending',            'Cancelled',        true],
    ['Pending',            'Delivered',        false], // cannot skip steps
    ['Pending',            'Out for Delivery', false], // cannot skip steps
    ['Preparing',          'Pending',          false], // cannot go backwards
    ['Delivered',          'Pending',          false], // final state
    ['Delivered',          'Cancelled',        false], // final state
    ['Cancelled',          'Pending',          false], // final state
    ['Cancelled',          'Preparing',        false], // final state
    ['Pending',            'Pending',          false], // no-op is not a transition
    ['Pending',            'Shipped??',        false], // unknown status
    ['Nonsense',           'Delivered',        false], // unknown status
];

foreach ($transitions as [$from, $to, $expected]) {
    $label = "$from -> $to is " . ($expected ? 'allowed' : 'blocked');
    test($label, function () use ($from, $to, $expected) {
        require_function('can_transition_order_status');
        assert_same($expected, can_transition_order_status($from, $to));
    });
}

// ---------------------------------------------------------------- summary
echo "\n----------------------------------------\n";
echo "Passed: {$results['passed']}   Failed: {$results['failed']}   Skipped: {$results['skipped']}\n";

exit($results['failed'] > 0 ? 1 : 0);
