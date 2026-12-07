<?php
session_start();
require 'db.php';
require 'helpers.php';

$errors = [];
$name   = '';
$email  = '';

// ---------- Place the order (form POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if ($name === '') {
        $errors[] = 'Enter your name.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if (empty($_SESSION['cart'])) {
        header('Location: cart.php');
        exit;
    }

    if (!$errors) {
        $cart = $_SESSION['cart'];   // [product_id => qty]

        // Everything between BEGIN and COMMIT happens all-or-nothing
        pg_query($conn, 'BEGIN');
        try {
            // 1. Take the stock. The "stock >= $2" condition makes this safe when two
            //    people buy the last item at once: only one UPDATE can succeed.
            $lines = [];
            foreach ($cart as $id => $qty) {
                $result = db_query($conn,
                    'UPDATE products
                     SET stock = stock - $2
                     WHERE id = $1 AND active AND stock >= $2
                     RETURNING id, name, price',
                    [(int)$id, (int)$qty]);
                $p = pg_fetch_assoc($result);
                if (!$p) {
                    throw new RuntimeException('Sorry, one of your items just sold out or is no longer available. Check your cart and try again.');
                }
                $unit = to_cents($p['price']);
                $lines[] = [
                    'id'         => (int)$p['id'],
                    'name'       => $p['name'],
                    'qty'        => (int)$qty,
                    'unit_cents' => $unit,
                    'line_cents' => $unit * (int)$qty,
                ];
            }
            $totals = cart_totals($lines);

            // 2. Save the order (the receipt's top and bottom)
            $result = db_query($conn,
                'INSERT INTO orders (customer_name, customer_email, subtotal, tax, total)
                 VALUES ($1, $2, $3, $4, $5)
                 RETURNING id',
                [$name, $email,
                 $totals['subtotal'] / 100, $totals['tax'] / 100, $totals['total'] / 100]);
            $orderId = (int)pg_fetch_result($result, 0, 0);

            // 3. Save each line, with the price frozen at checkout
            foreach ($lines as $l) {
                db_query($conn,
                    'INSERT INTO order_items (order_id, product_id, quantity, unit_price)
                     VALUES ($1, $2, $3, $4)',
                    [$orderId, $l['id'], $l['qty'], $l['unit_cents'] / 100]);
            }

            pg_query($conn, 'COMMIT');
        } catch (Throwable $ex) {
            pg_query($conn, 'ROLLBACK');   // undo the stock changes
            $_SESSION['message'] = ($ex instanceof RuntimeException)
                ? $ex->getMessage()
                : 'Something went wrong placing your order. Please try again.';
            error_log('Checkout failed: ' . $ex->getMessage());
            header('Location: cart.php');
            exit;
        }

        // The order is saved. Empty the cart, then notify the owner.
        $_SESSION['cart'] = [];
        send_order_email($orderId, $name, $email, $lines, $totals);

        $_SESSION['last_order'] = $orderId;
        header('Location: checkout.php?done=1');
        exit;
    }
}

// ---------- Confirmation page ----------
if (isset($_GET['done']) && isset($_SESSION['last_order'])) {
    $orderId = (int)$_SESSION['last_order'];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order placed</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="cart-page">
    <h1>Thanks for your order</h1>
    <p>Your order number is <strong>#<?= $orderId ?></strong>.</p>
    <a class="button-link" href="index.php">Keep shopping</a>
</main>
</body>
</html>
    <?php
    exit;
}

// ---------- Checkout form (normal GET request) ----------
$lines = load_cart_lines($conn);
if (!$lines) {
    header('Location: cart.php');
    exit;
}
$totals = cart_totals($lines);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checkout</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="topbar">
    <a class="back-link" href="cart.php">&larr; Back to cart</a>
</header>

<main class="cart-page">
    <h1>Checkout</h1>

    <?php foreach ($errors as $err): ?>
        <p class="notice"><?= e($err) ?></p>
    <?php endforeach; ?>

    <div class="checkout-layout">
        <form method="post" action="checkout.php" class="checkout-form">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" value="<?= e($name) ?>" required>

            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>" required>

            <button type="submit" class="button-link">Place order</button>
        </form>

        <div class="summary">
            <?php foreach ($lines as $l): ?>
                <p><span><?= $l['qty'] ?> &times; <?= e($l['name']) ?></span>
                   <span><?= money($l['line_cents']) ?></span></p>
            <?php endforeach; ?>
            <p class="grand-total"><span>Subtotal</span> <span><?= money($totals['subtotal']) ?></span></p>
            <p><span>Tax (6.625%)</span> <span><?= money($totals['tax']) ?></span></p>
            <p class="grand-total"><span>Total</span> <span><?= money($totals['total']) ?></span></p>
        </div>
    </div>
</main>

</body>
</html>
