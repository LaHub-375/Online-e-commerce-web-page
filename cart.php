<?php
session_start();
require 'db.php';
require 'helpers.php';

$_SESSION['cart'] = $_SESSION['cart'] ?? [];

// ---------- Handle add / update / remove (form POSTs) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['product_id'] ?? 0);

    if ($action === 'add' || $action === 'update') {
        // Never trust the browser: look up the real stock on the server
        $result  = pg_query_params($conn,
            'SELECT stock FROM products WHERE id = $1 AND active', [$id]);
        $product = pg_fetch_assoc($result);

        if ($product) {
            $stock = (int)$product['stock'];
            $wanted = ($action === 'add')
                ? ($_SESSION['cart'][$id] ?? 0) + 1
                : (int)($_POST['quantity'] ?? 0);

            if ($wanted > $stock) {
                $_SESSION['message'] = ($stock === 0)
                    ? 'That item is out of stock.'
                    : "Only $stock left in stock.";
                $wanted = $stock;
            }

            if ($wanted > 0) {
                $_SESSION['cart'][$id] = $wanted;
            } else {
                unset($_SESSION['cart'][$id]);
            }
        }
    } elseif ($action === 'remove') {
        unset($_SESSION['cart'][$id]);
    }

    // Redirect after POST so refreshing the page doesn't resubmit the form
    header('Location: ' . ($action === 'add' ? 'index.php' : 'cart.php'));
    exit;
}

// ---------- Show the cart (normal GET request) ----------
$lines  = load_cart_lines($conn);
$totals = cart_totals($lines);

$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your cart</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="topbar">
    <a class="back-link" href="index.php">&larr; Continue shopping</a>
</header>

<main class="cart-page">
    <h1>Your cart</h1>

    <?php if ($message): ?>
        <p class="notice"><?= e($message) ?></p>
    <?php endif; ?>

    <?php if (!$lines): ?>
        <p>Your cart is empty.</p>
        <a class="button-link" href="index.php">Browse products</a>
    <?php else: ?>
        <table class="cart-table">
            <tr>
                <th>Product</th>
                <th>Price</th>
                <th>Quantity</th>
                <th>Total</th>
                <th></th>
            </tr>
            <?php foreach ($lines as $l): ?>
            <tr>
                <td class="product-cell">
                    <img src="<?= e($l['image_url'] ?: 'https://placehold.co/400x300?text=No+image') ?>"
                         alt="<?= e($l['name']) ?>">
                    <?= e($l['name']) ?>
                </td>
                <td><?= money($l['unit_cents']) ?></td>
                <td>
                    <form method="post" action="cart.php" class="qty-form">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="product_id" value="<?= $l['id'] ?>">
                        <input type="number" name="quantity" value="<?= $l['qty'] ?>"
                               min="0" max="<?= $l['stock'] ?>">
                        <button type="submit">Update</button>
                    </form>
                </td>
                <td><?= money($l['line_cents']) ?></td>
                <td>
                    <form method="post" action="cart.php">
                        <input type="hidden" name="action" value="remove">
                        <input type="hidden" name="product_id" value="<?= $l['id'] ?>">
                        <button type="submit" class="remove-btn">Remove</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>

        <div class="summary">
            <p><span>Subtotal</span> <span><?= money($totals['subtotal']) ?></span></p>
            <p><span>Tax (6.625%)</span> <span><?= money($totals['tax']) ?></span></p>
            <p class="grand-total"><span>Total</span> <span><?= money($totals['total']) ?></span></p>
            <a class="button-link" href="checkout.php">Checkout</a>
        </div>
    <?php endif; ?>
</main>

</body>
</html>
