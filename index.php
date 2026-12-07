<?php
session_start();
require 'db.php';
require 'helpers.php';

// ---------- Read the filter / sort / search choices from the URL ----------
$categoryId = (int)($_GET['category'] ?? 0);           // 0 = all categories
$sort       = $_GET['sort'] ?? '';                       // '', 'asc' or 'desc'
$search     = trim($_GET['q'] ?? '');

// The user never sends SQL: their choice is only used to pick one of these fixed strings
$orderBy = [
    'asc'  => 'p.price ASC, p.name',
    'desc' => 'p.price DESC, p.name',
][$sort] ?? 'c.name, p.name';

$filtering = ($categoryId || isset(['asc' => 1, 'desc' => 1][$sort]) || $search !== '');

// ---------- Build one query from whichever choices were made ----------
$where  = ['p.active'];
$params = [];

if ($categoryId) {
    $params[] = $categoryId;
    $where[]  = 'p.category_id = $' . count($params);
}
if ($search !== '') {
    // Escape % and _ so they're searched for literally, not as wildcards
    $params[] = '%' . addcslashes($search, '%_\\') . '%';
    $n = count($params);
    $where[]  = "(p.name ILIKE \$$n OR p.description ILIKE \$$n)";
}

$sql = "SELECT p.id, p.name, p.description, p.price, p.stock, p.image_url,
               c.name AS category
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY $orderBy";
$result   = pg_query_params($conn, $sql, $params);
$products = pg_fetch_all($result) ?: [];

// Group by category for the normal homepage view
$byCategory = [];
foreach ($products as $p) {
    $byCategory[$p['category']][] = $p;
}

$categories = pg_fetch_all(pg_query($conn, 'SELECT id, name FROM categories ORDER BY name')) ?: [];
$categoryName = '';
foreach ($categories as $c) {
    if ((int)$c['id'] === $categoryId) {
        $categoryName = $c['name'];
    }
}

$cartCount = array_sum($_SESSION['cart'] ?? []);

// One product card, used by both the category rows and the results grid
function render_card($p) {
    $out = ((int)$p['stock'] === 0);
    ?>
    <div class="card<?= $out ? ' out-of-stock' : '' ?>">
        <img class="card-image"
             src="<?= e($p['image_url'] ?: 'https://placehold.co/400x300?text=No+image') ?>"
             alt="<?= e($p['name']) ?>">
        <div class="card-body">
            <h3><?= e($p['name']) ?></h3>
            <p class="desc"><?= e($p['description']) ?></p>
            <p class="price"><?= money(to_cents($p['price'])) ?></p>
            <p class="stock"><?= $out ? 'Out of stock' : 'Stock: ' . (int)$p['stock'] ?></p>
            <form method="post" action="cart.php">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                <button type="submit" <?= $out ? 'disabled' : '' ?>>Add to cart</button>
            </form>
        </div>
        <div class="desc-full"><?= e($p['description']) ?></div>
    </div>
    <?php
}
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
    <!-- One GET form holds the filter, sort and search, so they always combine -->
    <form method="get" action="index.php" class="search-form" id="shop-form">
        <div class="filter-wrap">
            <button class="filter-btn" type="button" id="filter-btn">Filter</button>
            <div class="filter-panel" id="filter-panel">
                <label for="category">Category</label>
                <select id="category" name="category">
                    <option value="0">All</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $categoryId ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="sort">Sort by price</label>
                <select id="sort" name="sort">
                    <option value="">None</option>
                    <option value="asc"  <?= $sort === 'asc'  ? 'selected' : '' ?>>Low to high</option>
                    <option value="desc" <?= $sort === 'desc' ? 'selected' : '' ?>>High to low</option>
                </select>
            </div>
        </div>
        <input class="search" type="search" name="q" placeholder="Search products"
               value="<?= e($search) ?>">
    </form>
    <a class="cart-link" href="cart.php">Cart <span class="badge"><?= $cartCount ?></span></a>
</header>

<main>
<?php if ($filtering): ?>
    <!-- ---------- Filtered view: one ordered list ---------- -->
    <div class="results-bar">
        <?php if ($categoryName): ?><span class="chip"><?= e($categoryName) ?></span><?php endif; ?>
        <?php if ($sort === 'asc'): ?><span class="chip">Price: low to high</span><?php endif; ?>
        <?php if ($sort === 'desc'): ?><span class="chip">Price: high to low</span><?php endif; ?>
        <?php if ($search !== ''): ?><span class="chip">"<?= e($search) ?>"</span><?php endif; ?>
        <span class="result-count"><?= count($products) ?> result<?= count($products) === 1 ? '' : 's' ?></span>
        <a class="clear-btn" href="index.php">Clear</a>
    </div>

    <?php if ($products): ?>
        <div class="cards">
            <?php foreach ($products as $p) render_card($p); ?>
        </div>
    <?php else: ?>
        <p class="empty">No products match. Try clearing a filter.</p>
    <?php endif; ?>

<?php else: ?>
    <!-- ---------- Normal view: one row per category ---------- -->
    <?php foreach ($byCategory as $category => $items): ?>
        <section class="category-row">
            <h2><?= e($category) ?></h2>
            <div class="cards">
                <?php foreach ($items as $p) render_card($p); ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
</main>

<footer>
    <a href="admin.php">Admin login</a>
</footer>

<script>
    // Open and close the filter dropdown
    const panel = document.getElementById('filter-panel');
    document.getElementById('filter-btn').addEventListener('click', () => {
        panel.classList.toggle('open');
    });
    // Picking a category or sort applies it right away
    document.getElementById('category').addEventListener('change', () => document.getElementById('shop-form').submit());
    document.getElementById('sort').addEventListener('change', () => document.getElementById('shop-form').submit());
</script>

</body>
</html>
