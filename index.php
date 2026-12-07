<?php
require 'db.php';
$result = pg_query($conn, 'SELECT count(*) FROM products');
$count = pg_fetch_result($result, 0, 0);
echo "Connected — $count products in the database";
