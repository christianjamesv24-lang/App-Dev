<?php
/** @var mysqli $conn */
$conn = $GLOBALS['conn'];
$uploadsProducts = $conn->query("SELECT " . PRODUCT_COLUMNS . " FROM products ORDER BY date_added DESC");
?>
<?php while ($product = $uploadsProducts->fetch_assoc()): ?>
<div class="upload-card" data-product-id="<?= (int) $product['id'] ?>">
    <img <?= productImageAttributes($product) ?>
    <div class="upload-info">
        <h4><?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?></h4>
        <p>₱<?= number_format($product['price'], 2) ?></p>
        <p>Qty: <?= (int) $product['quantity'] ?></p>
        <span class="status <?= $product['status'] === 'available' ? 'available' : 'unavailable' ?>">
            <?= ucfirst($product['status']) ?>
        </span>
        <div class="upload-actions">
            <button class="btn-edit" onclick='editProduct(<?= (int) $product['id'] ?>, <?= htmlspecialchars(json_encode($product['name'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>, <?= json_encode((float) $product['price']) ?>, <?= (int) $product['quantity'] ?>, <?= htmlspecialchars(json_encode($product['description'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode(getProductImageUrl($product) ?? '', JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>)'>
                <i class="fas fa-edit"></i>
            </button>
            <button class="btn-delete" onclick="deleteProduct(<?= (int) $product['id'] ?>)">
                <i class="fas fa-trash"></i>
            </button>
        </div>
    </div>
</div>
<?php endwhile; ?>
