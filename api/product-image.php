<?php
require_once dirname(__DIR__) . '/includes/functions.php';
/** @var mysqli $conn */
$conn = $GLOBALS['conn'];

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$productId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($productId === false || $productId < 1) {
    http_response_code(404);
    exit();
}

try {
    $stmt = $conn->prepare('SELECT image_blob, image_mime_type, updated_at FROM products WHERE id = ?');
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
} catch (Throwable $error) {
    error_log('Product image lookup failed: ' . $error->getMessage());
    http_response_code(404);
    exit();
}

if (!$product || !is_string($product['image_blob']) || $product['image_blob'] === ''
    || !in_array($product['image_mime_type'], getAllowedProductImageMimeTypes(), true)) {
    http_response_code(404);
    exit();
}

$blob = $product['image_blob'];
$mimeType = $product['image_mime_type'];
$etag = '"' . hash('sha256', $blob) . '"';
$updatedAt = !empty($product['updated_at']) ? strtotime($product['updated_at']) : false;

header('Content-Type: ' . $mimeType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-cache, must-revalidate, max-age=0');
header('ETag: ' . $etag);
if ($updatedAt !== false) {
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $updatedAt) . ' GMT');
}
header('Accept-Ranges: none');

$ifNoneMatch = isset($_SERVER['HTTP_IF_NONE_MATCH'])
    ? array_map('trim', explode(',', $_SERVER['HTTP_IF_NONE_MATCH']))
    : [];
if (in_array($etag, $ifNoneMatch, true)) {
    http_response_code(304);
    exit();
}

header('Content-Length: ' . strlen($blob));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    echo $blob;
}
