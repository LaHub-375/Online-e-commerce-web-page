<?php
// Shared helpers used by index.php, cart.php and (later) checkout.php

const TAX_RATE = 0.06625;   // New Jersey sales tax, 6.625%

// Escape anything before printing it into HTML
function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// Money is handled in whole cents (ints) so there are no rounding surprises
function to_cents($price) {
    return (int)round((float)$price * 100);
}

function money($cents) {
    return '$' . number_format($cents / 100, 2);
}

// Turns the session cart [product_id => qty] into full lines from the database.
// Also cleans the session: drops products that were removed or sold out,
// and lowers quantities that are now above the current stock.
function load_cart_lines($conn) {
    $cart = $_SESSION['cart'] ?? [];
    if (!$cart) {
        return [];
    }

    // Product IDs are ints, so building the {1,2,3} array literal is safe
    $ids = '{' . implode(',', array_map('intval', array_keys($cart))) . '}';
    $result = pg_query_params(
        $conn,
        'SELECT id, name, price, stock, image_url
         FROM products
         WHERE id = ANY($1) AND active',
        [$ids]
    );

    $lines = [];
    while ($p = pg_fetch_assoc($result)) {
        $id    = (int)$p['id'];
        $stock = (int)$p['stock'];
        $qty   = min($cart[$id], $stock);

        if ($qty <= 0) {
            continue;
        }
        $unit = to_cents($p['price']);
        $lines[$id] = [
            'id'         => $id,
            'name'       => $p['name'],
            'image_url'  => $p['image_url'],
            'stock'      => $stock,
            'qty'        => $qty,
            'unit_cents' => $unit,
            'line_cents' => $unit * $qty,
        ];
    }

    // Keep the session in sync with what's actually available
    $_SESSION['cart'] = array_map(fn($l) => $l['qty'], $lines);
    return $lines;
}

function cart_totals($lines) {
    $subtotal = array_sum(array_column($lines, 'line_cents'));
    $tax      = (int)round($subtotal * TAX_RATE);
    return [
        'subtotal' => $subtotal,
        'tax'      => $tax,
        'total'    => $subtotal + $tax,
    ];
}
