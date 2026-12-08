<?php
session_start();
require 'db.php';
require 'helpers.php';

// One admin account, with credentials kept in Render's environment variables
$ADMIN_USER = getenv('ADMIN_USERNAME');
$ADMIN_PASS = getenv('ADMIN_PASSWORD');

// A random token tied to this session. Every admin form sends it back,
// so another website can't trick a logged-in admin's browser into
// submitting one of these forms (a "CSRF" attack).
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$isAdmin = !empty($_SESSION['is_admin']);
$errors  = [];

// ---------- Handle form submissions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Login is the only action allowed before signing in
    if ($action === 'login') {
        $user = $_POST['username'] ?? '';
        $pass = $_POST['password'] ?? '';
        if ($ADMIN_USER && $ADMIN_PASS
            && hash_equals($ADMIN_USER, $user)
            && hash_equals($ADMIN_PASS, $pass)) {
            session_regenerate_id(true);   // new session ID after login
            $_SESSION['is_admin'] = true;
            header('Location: admin.php');
            exit;
        }
        $errors[] = 'Wrong username or password.';
    }

    elseif ($isAdmin && hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {

        if ($action === 'logout') {
            session_unset();
            session_destroy();
            header('Location: index.php');
            exit;
        }

        if ($action === 'add_product') {
            $name   = trim($_POST['name'] ?? '');
            $desc   = trim($_POST['description'] ?? '');
            $price  = $_POST['price'] ?? '';
            $stock  = $_POST['stock'] ?? '';
            $catId  = (int)($_POST['category_id'] ?? 0);
            $image  = trim($_POST['image_url'] ?? '');

            if ($name === '' || mb_strlen($name) > 80)       $errors[] = 'Name is required (80 characters max).';
            if ($desc === '' || mb_strlen($desc) > 500)      $errors[] = 'Description is required (500 characters max).';
            if (!is_numeric($price) || $price <= 0)          $errors[] = 'Price must be a number above 0.';
            if (filter_var($stock, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false)
                                                             $errors[] = 'Stock must be a whole number, 0 or more.';
            if ($image !== '' && !preg_match('#^(https?://|/images/)#i', $image))
                                                             $errors[] = 'Image URL must start with http:// or https://';

            if (!$errors) {
                $ok = @pg_query_params($conn,
                    'INSERT INTO products (category_id, name, description, price, stock, image_url)
                     VALUES ($1, $2, $3, $4, $5, $6)',
                    [$catId, $name, $desc, round((float)$price, 2), (int)$stock, $image ?: null]);
                if ($ok) {
                    $_SESSION['message'] = "Added \"$name\".";
                    header('Location: admin.php');
                    exit;
                }
                $errors[] = 'Could not add the product. Check the category.';
            }
        }

        if ($action === 'set_active') {
            pg_query_params($conn, 'UPDATE products SET active = $2 WHERE id = $1',
                [(int)$_POST['product_id'], $_POST['active'] === '1' ? 't' : 'f']);
            header('Location: admin.php');
            exit;
        }

        if ($action === 'set_stock') {
            $stock = filter_var($_POST['stock'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($stock !== false) {
                pg_query_params($conn, 'UPDATE products SET stock = $2 WHERE id = $1',
                    [(int)$_POST['product_id'], $stock]);
            }
            header('Location: admin.php');
            exit;
        }

        if ($action === 'add_category') {
            $catName = trim($_POST['category_name'] ?? '');
            if ($catName !== '') {
                $ok = @pg_query_params($conn, 'INSERT INTO categories (name) VALUES ($1)', [$catName]);
                if ($ok) {
                    $_SESSION['message'] = "Added category \"$catName\".";
                } else {
                    $_SESSION['error'] = "Category \"$catName\" already exists.";
                }
            }
            header('Location: admin.php');
            exit;
        }
    }
}

$message = $_SESSION['message'] ?? '';
if (!empty($_SESSION['error'])) {
    $errors[] = $_SESSION['error'];
}
unset($_SESSION['message'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="topbar">
    <a class="back-link" href="index.php">&larr; View store</a>
    <?php if ($isAdmin): ?>
        <form method="post" action="admin.php" style="margin-left:auto">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <button type="submit" class="filter-btn">Log out</button>
        </form>
    <?php endif; ?>
</header>

<main class="cart-page">

<?php foreach ($errors as $err): ?>
    <p class="notice"><?= e($err) ?></p>
<?php endforeach; ?>
<?php if ($message): ?>
    <p class="notice success"><?= e($message) ?></p>
<?php endif; ?>

<?php if (!$isAdmin): ?>
    <!-- ---------- Login form ---------- -->
    <h1>Admin login</h1>
    <form method="post" action="admin.php" class="checkout-form admin-login">
        <input type="hidden" name="action" value="login">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" required>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>
        <button type="submit" class="button-link">Log in</button>
    </form>

<?php else: ?>
    <?php
    $categories = pg_fetch_all(pg_query($conn, 'SELECT id, name FROM categories ORDER BY name')) ?: [];
    $products   = pg_fetch_all(pg_query($conn,
        'SELECT p.id, p.name, p.price, p.stock, p.active, c.name AS category
         FROM products p JOIN categories c ON c.id = p.category_id
         ORDER BY p.active DESC, c.name, p.name')) ?: [];
    $csrf = e($_SESSION['csrf']);
    ?>
    <h1>Admin</h1>

    <!-- ---------- Product list ---------- -->
    <h2>Products</h2>
    <table class="cart-table">
        <tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Status</th></tr>
        <?php foreach ($products as $p): $active = ($p['active'] === 't'); ?>
        <tr class="<?= $active ? '' : 'inactive-row' ?>">
            <td><?= e($p['name']) ?></td>
            <td><?= e($p['category']) ?></td>
            <td><?= money(to_cents($p['price'])) ?></td>
            <td>
                <form method="post" action="admin.php" class="qty-form">
                    <input type="hidden" name="action" value="set_stock">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                    <input type="number" name="stock" value="<?= (int)$p['stock'] ?>" min="0">
                    <button type="submit">Save</button>
                </form>
            </td>
            <td>
                <form method="post" action="admin.php">
                    <input type="hidden" name="action" value="set_active">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                    <input type="hidden" name="active" value="<?= $active ? '0' : '1' ?>">
                    <?php if ($active): ?>
                        <button type="submit" class="remove-btn">Remove</button>
                    <?php else: ?>
                        <button type="submit" class="restore-btn">Restore</button>
                    <?php endif; ?>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    <!-- ---------- Add product ---------- -->
    <h2>Add a product</h2>
    <form method="post" action="admin.php" class="checkout-form">
        <input type="hidden" name="action" value="add_product">
        <input type="hidden" name="csrf" value="<?= $csrf ?>">

        <label for="category_id">Category</label>
        <select id="category_id" name="category_id" required>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label for="name">Name</label>
        <input type="text" id="name" name="name" maxlength="80" required>

        <label for="description">Description</label>
        <textarea id="description" name="description" maxlength="500" rows="3" required></textarea>

        <label for="price">Price</label>
        <input type="number" id="price" name="price" step="0.01" min="0.01" required>

        <label for="stock">Stock</label>
        <input type="number" id="stock" name="stock" min="0" value="0" required>

        <label for="image_url">Image URL (optional)</label>
        <input type="url" id="image_url" name="image_url" placeholder="https://...">

        <button type="submit" class="button-link">Add product</button>
    </form>

    <!-- ---------- Add category ---------- -->
    <h2>Add a category</h2>
    <form method="post" action="admin.php" class="checkout-form admin-inline">
        <input type="hidden" name="action" value="add_category">
        <input type="hidden" name="csrf" value="<?= $csrf ?>">
        <input type="text" name="category_name" placeholder="Category name" required>
        <button type="submit" class="button-link">Add category</button>
    </form>
<?php endif; ?>

</main>
</body>
</html>
