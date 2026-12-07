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

// Sends the order notification to the site owner through SendGrid's API.
// Returns true on success. A failed email does NOT undo the order.
function send_order_email($orderId, $name, $email, $lines, $totals) {
    $apiKey = getenv('SENDGRID_API_KEY');
    $from   = getenv('FROM_EMAIL');
    $admin  = getenv('ADMIN_EMAIL');
    if (!$apiKey || !$from || !$admin) {
        error_log('Order email skipped: SendGrid environment variables are missing');
        return false;
    }

    // Plain-text body
    $body  = "New order #$orderId\n\n";
    $body .= "Customer: $name <$email>\n";
    $body .= 'Placed: ' . date('M j, Y g:i A T') . "\n\n";
    foreach ($lines as $l) {
        $body .= sprintf("%d x %s @ %s = %s\n",
            $l['qty'], $l['name'], money($l['unit_cents']), money($l['line_cents']));
    }
    $body .= "\nSubtotal: " . money($totals['subtotal']);
    $body .= "\nTax:      " . money($totals['tax']);
    $body .= "\nTotal:    " . money($totals['total']) . "\n";

    $payload = [
        'personalizations' => [['to' => [['email' => $admin]]]],
        'from'             => ['email' => $from],
        'reply_to'         => ['email' => $email, 'name' => $name],
        'subject'          => "New order #$orderId",
        'content'          => [['type' => 'text/plain', 'value' => $body]],
    ];

    $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $response = curl_exec($ch);
    $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($status !== 202) {   // SendGrid answers 202 Accepted on success
        error_log("SendGrid error ($status): $response");
        return false;
    }
    return true;
}

// Runs a query and throws if it fails, so a failed INSERT inside a
// transaction jumps to the ROLLBACK instead of being silently ignored
function db_query($conn, $sql, $params = []) {
    $result = @pg_query_params($conn, $sql, $params);
    if ($result === false) {
        throw new Exception(pg_last_error($conn));
    }
    return $result;
}
