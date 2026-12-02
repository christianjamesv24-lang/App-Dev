<?php
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (is_string($path) && preg_match('#^/api/products/([0-9]+)/image$#', $path, $matches)) {
    $_GET['id'] = $matches[1];
    require __DIR__ . '/product-image.php';
    return true;
}

return false;
