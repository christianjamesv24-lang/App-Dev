<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$ssl = filter_var(getenv('DB_SSL') ?: 'false', FILTER_VALIDATE_BOOLEAN);
$conn = mysqli_init();
$conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
if ($ssl) {
    $ca = getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
    $conn->ssl_set(null, null, $ca, null, null);
}
$connected = $conn->real_connect(
    getenv('DB_HOST') ?: '127.0.0.1',
    getenv('DB_USER') ?: 'root',
    getenv('DB_PASS') ?: '',
    getenv('DB_NAME') ?: 'baketrack',
    (int) (getenv('DB_PORT') ?: 3306),
    null,
    $ssl ? MYSQLI_CLIENT_SSL : 0
);
if (!$connected) {
    throw new RuntimeException('Unable to connect to the database for migrations.');
}
$conn->set_charset('utf8mb4');

function hasColumn(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare(
        'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $exists;
}

function hasIndex(mysqli $conn, string $table, string $index): bool
{
    $stmt = $conn->prepare(
        'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?'
    );
    $stmt->bind_param('ss', $table, $index);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $exists;
}

function clearLegacyProductImagePath(mysqli $conn, int $id): void
{
    $stmt = $conn->prepare('UPDATE products SET image = NULL WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
}

function importLegacyProductImage(mysqli $conn, int $id, string $path): void
{
    $bytes = @file_get_contents($path);
    $mimeType = $bytes === false ? false : (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $allowed = ['image/jpeg', 'image/png', 'image/webp'];

    if ($bytes === false || $bytes === '' || !in_array($mimeType, $allowed, true)) {
        clearLegacyProductImagePath($conn, $id);
        fwrite(STDOUT, "Cleared unusable legacy image for product {$id}\n");
        return;
    }

    $nullBlob = null;
    $stmt = $conn->prepare(
        'UPDATE products SET image_blob = ?, image_mime_type = ?, image = NULL, updated_at = NOW()
         WHERE id = ? AND image_blob IS NULL'
    );
    $stmt->bind_param('bsi', $nullBlob, $mimeType, $id);
    $stmt->send_long_data(0, $bytes);
    $stmt->execute();
    $imported = $stmt->affected_rows;
    $stmt->close();

    if ($imported > 0) {
        fwrite(STDOUT, "Imported legacy image for product {$id}\n");
    } else {
        clearLegacyProductImagePath($conn, $id);
        fwrite(STDOUT, "Kept existing database image for product {$id}\n");
    }
}

$conn->begin_transaction();
try {
    if (!hasColumn($conn, 'users', 'is_active')) {
        $conn->query('ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1');
        fwrite(STDOUT, "Added users.is_active\n");
    }

    if (!hasColumn($conn, 'orders', 'idempotency_key')) {
        $conn->query('ALTER TABLE orders ADD COLUMN idempotency_key CHAR(64) NULL');
        fwrite(STDOUT, "Added orders.idempotency_key\n");
    }
    if (!hasIndex($conn, 'orders', 'idempotency_key')) {
        $conn->query('ALTER TABLE orders ADD UNIQUE KEY idempotency_key (idempotency_key)');
        fwrite(STDOUT, "Added orders.idempotency_key index\n");
    }
    if (!hasIndex($conn, 'orders', 'status_order_date')) {
        $conn->query('ALTER TABLE orders ADD KEY status_order_date (status, order_date, id)');
        fwrite(STDOUT, "Added orders.status_order_date index\n");
    }
    if (!hasIndex($conn, 'orders', 'user_status_order_date')) {
        $conn->query('ALTER TABLE orders ADD KEY user_status_order_date (user_id, status, order_date, id)');
        fwrite(STDOUT, "Added orders.user_status_order_date index\n");
    }
    if (!hasIndex($conn, 'transactions', 'transaction_date_id')) {
        $conn->query('ALTER TABLE transactions ADD KEY transaction_date_id (transaction_date, id)');
        fwrite(STDOUT, "Added transactions.transaction_date_id index\n");
    }

    if (!hasColumn($conn, 'products', 'image_blob')) {
        $conn->query('ALTER TABLE products ADD COLUMN image_blob LONGBLOB NULL AFTER image');
        fwrite(STDOUT, "Added products.image_blob\n");
    }
    if (!hasColumn($conn, 'products', 'image_mime_type')) {
        $conn->query('ALTER TABLE products ADD COLUMN image_mime_type VARCHAR(100) NULL AFTER image_blob');
        fwrite(STDOUT, "Added products.image_mime_type\n");
    }
    if (!hasColumn($conn, 'products', 'updated_at')) {
        $conn->query('ALTER TABLE products ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER date_added');
        fwrite(STDOUT, "Added products.updated_at\n");
    }

    $legacy = $conn->query("SELECT id, image FROM products WHERE image IS NOT NULL AND image <> ''");
    $legacyProducts = [];
    while ($row = $legacy->fetch_assoc()) {
        $legacyProducts[] = $row;
    }
    foreach ($legacyProducts as $row) {
        $id = (int) $row['id'];
        $pathValue = trim($row['image']);
        if ($pathValue === 'default.svg' || filter_var($pathValue, FILTER_VALIDATE_URL) !== false) {
            clearLegacyProductImagePath($conn, $id);
            continue;
        }
        $filename = basename($pathValue);
        $path = dirname(__DIR__) . '/uploads/products/' . $filename;
        if (is_file($path)) {
            importLegacyProductImage($conn, $id, $path);
        } else {
            clearLegacyProductImagePath($conn, $id);
            fwrite(STDOUT, "Cleared missing legacy image for product {$id}\n");
        }
    }

    $conn->commit();
} catch (Throwable $error) {
    $conn->rollback();
    throw $error;
}

fwrite(STDOUT, "Database schema is up to date.\n");
