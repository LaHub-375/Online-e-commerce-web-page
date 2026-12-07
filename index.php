<?php
session_start();
require 'db.php';

function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// One query: every active product with its category name, grouped by category
$sql = "SELECT p.id, p.name, p.description, p.price, p.stock, p.image_url,
               c.name AS category
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE p.active
        ORDER BY c.name, p.name";
$result = pg_query($conn, $sql);

// Build ['Cooking' => [product, product, ...], 'Gaming' => [...], ...]
$byCategory = [];
while ($row = pg_fetch_assoc($result)) {
    $byCategory[$row['category']][] = $row;
}

// Cart is stored as [product_id => quantity] in the session (built in step 4)
$cartCount = array_sum($_SESSION['cart'] ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shop</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="topbar">
    <button class="filter-btn" type="button">Filter</button>
    <input class="search" type="search" placeholder="Search products">
    <a class="cart-link" href="cart.php">Cart <span class="badge"><?= $cartCount ?></span></a>
</header>

<main>
<?php foreach ($byCategory as $category => $products): ?>
    <section class="category-row">
        <h2><?= e($category) ?></h2>
        <div class="cards">
        <?php foreach ($products as $p): ?>
            <?php $out = ((int)$p['stock'] === 0); ?>
            <div class="card<?= $out ? ' out-of-stock' : '' ?>">
                <img class="card-image"
                     src="<?= e($p['image_url'] ?: 'https://placehold.co/400x300?text=No+image') ?>"
                     alt="<?= e($p['name']) ?>">
                <div class="card-body">
                    <h3><?= e($p['name']) ?></h3>
                    <p class="desc"><?= e($p['description']) ?></p>
                    <p class="price">$<?= number_format((float)$p['price'], 2) ?></p>
                    <p class="stock"><?= $out ? 'Out of stock' : 'Stock: ' . (int)$p['stock'] ?></p>
                    <form method="post" action="cart.php">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                        <button type="submit" <?= $out ? 'disabled' : '' ?>>Add to cart</button>
                    </form>
                </div>
                <div class="desc-full"><?= e($p['description']) ?></div>
            </div>
        <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
</main>

<footer>
    <a href="admin.php">Admin login</a>
</footer>

</body>
</html>
