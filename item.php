<?php
require_once __DIR__ . '/includes/db.php';
require_current_schema();

$itemId = (int)($_GET['item_id'] ?? 0);
$userId = (int)($_SESSION['user_id'] ?? 0);

$statement = $conn->prepare(
    "SELECT i.*, u.name AS owner_name, l.suburb_city, l.dropoff_preference,
            COALESCE(AVG(r.rating), 0) AS average_rating, COUNT(r.id) AS review_count
     FROM items i LEFT JOIN users u ON u.id = i.owner_id LEFT JOIN item_locations l ON l.item_id = i.id LEFT JOIN reviews r ON r.item_id = i.id
     WHERE i.id = ? AND i.status = 'active'
     GROUP BY i.id, u.name, l.suburb_city, l.dropoff_preference LIMIT 1"
);
$statement->bind_param('i', $itemId);
$statement->execute();
$item = $statement->get_result()->fetch_assoc();

if (!$item) {
    set_flash('That rental item is no longer available.', 'error');
    redirect('index.php#items');
}

$reviewsStatement = $conn->prepare(
    'SELECT r.rating, r.comment, r.created_at, u.name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.item_id = ? ORDER BY r.created_at DESC'
);
$reviewsStatement->bind_param('i', $itemId);
$reviewsStatement->execute();
$reviews = $reviewsStatement->get_result()->fetch_all(MYSQLI_ASSOC);

$imagesStatement = $conn->prepare('SELECT image_path FROM item_images WHERE item_id = ? ORDER BY is_primary DESC, id ASC');
$imagesStatement->bind_param('i', $itemId);
$imagesStatement->execute();
$gallery = $imagesStatement->get_result()->fetch_all(MYSQLI_ASSOC);
if (!$gallery) {
    $gallery = [['image_path' => $item['image']]];
}

$saved = false;
if ($userId) {
    $wish = $conn->prepare('SELECT id FROM wishlist WHERE user_id = ? AND item_id = ? LIMIT 1');
    $wish->bind_param('ii', $userId, $itemId);
    $wish->execute();
    $saved = (bool)$wish->get_result()->fetch_assoc();
}
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($item['name']); ?> | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header"><nav class="navbar">
    <a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a>
    <ul class="nav-links"><li><a href="index.php">Home</a></li><li><a href="index.php#items">Browse</a></li><?php if (is_logged_in()): ?><li><a href="dashboard.php">Dashboard</a></li><?php else: ?><li><a href="login.php">Log in</a></li><?php endif; ?></ul>
</nav></header>
<?php if ($flash): ?><div class="site-alert alert <?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div><?php endif; ?>
<main class="detail-page">
    <section class="detail-layout">
        <div class="detail-media">
            <div class="detail-image"><img id="galleryMainImage" src="<?php echo e(item_image_path($gallery[0]['image_path'])); ?>" alt="<?php echo e($item['name']); ?>"></div>
            <?php if (count($gallery) > 1): ?>
                <div class="gallery-thumbs" aria-label="Item photographs">
                    <?php foreach ($gallery as $index => $picture): ?>
                        <button class="<?php echo $index === 0 ? 'active' : ''; ?>" type="button" data-gallery-image="<?php echo e(item_image_path($picture['image_path'])); ?>"><img src="<?php echo e(item_image_path($picture['image_path'])); ?>" alt=""></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <article class="detail-card">
            <span class="eyebrow"><?php echo e($item['category']); ?></span>
            <h1><?php echo e($item['name']); ?></h1>
            <p class="rating large"><?php echo str_repeat('&#9733;', (int)round((float)$item['average_rating'])); ?><?php echo str_repeat('&#9734;', 5 - (int)round((float)$item['average_rating'])); ?> <small><?php echo (int)$item['review_count']; ?> review(s)</small></p>
            <div class="detail-tabs" data-tab-group>
                <div class="tab-buttons" role="tablist" aria-label="Item information">
                    <button class="tab-button active" type="button" role="tab" aria-selected="true" data-tab-target="overview">Overview</button>
                    <button class="tab-button" type="button" role="tab" aria-selected="false" data-tab-target="pricing">Pricing</button>
                    <button class="tab-button" type="button" role="tab" aria-selected="false" data-tab-target="location">Location</button>
                    <button class="tab-button" type="button" role="tab" aria-selected="false" data-tab-target="protection">Protection</button>
                </div>
                <section class="tab-panel active" data-tab-panel="overview">
                    <p class="detail-description"><?php echo e($item['description']); ?></p>
                    <div class="overview-tags">
                        <span><i class="fa-solid fa-user"></i> <?php echo e($item['owner_name'] ?: 'RentEase'); ?></span>
                        <span><i class="fa-solid fa-circle-check"></i> <?php echo e($item['condition_label']); ?></span>
                    </div>
                </section>
                <section class="tab-panel" data-tab-panel="pricing" hidden>
                    <dl class="detail-facts">
                        <div><dt>Daily price</dt><dd>$<?php echo number_format((float)$item['price'], 2); ?></dd></div>
                        <div><dt>Weekly price</dt><dd>$<?php echo number_format((float)$item['weekly_price'], 2); ?></dd></div>
                        <div><dt>Refundable deposit</dt><dd>$<?php echo number_format((float)$item['security_deposit'], 2); ?></dd></div>
                        <div><dt>Replacement value</dt><dd>$<?php echo number_format((float)$item['replacement_cost'], 2); ?></dd></div>
                        <?php if ($item['available_from'] || $item['available_until']): ?><div><dt>Availability</dt><dd><?php echo e($item['available_from'] ?: 'Now'); ?> to <?php echo e($item['available_until'] ?: 'Ongoing'); ?></dd></div><?php endif; ?>
                    </dl>
                </section>
                <section class="tab-panel" data-tab-panel="location" hidden>
                    <div class="location-panel">
                        <p><i class="fa-solid fa-location-dot"></i> <?php echo e($item['suburb_city'] ?: 'Pickup area shared in private chat'); ?></p>
                        <p><i class="fa-solid fa-arrow-rotate-left"></i> <?php echo e($item['dropoff_preference'] ?: 'Arrange return in private chat'); ?></p>
                        <small>For privacy, exact pickup addresses are never displayed publicly.</small>
                    </div>
                </section>
                <section class="tab-panel" data-tab-panel="protection" hidden>
                    <div class="protection-callout">
                        <i class="fa-solid fa-shield-halved"></i>
                        <div>
                            <strong>Protected rental</strong>
                            <p>The refundable security deposit is held separately from rental spending and returns are tracked in your dashboard.</p>
                        </div>
                    </div>
                </section>
            </div>
            <?php if ($item['suburb_city']): ?>
                <div class="map-preview">
                    <iframe title="Map preview for <?php echo e($item['suburb_city']); ?>" loading="lazy" src="https://www.google.com/maps?q=<?php echo rawurlencode($item['suburb_city'] . ', Australia'); ?>&amp;output=embed"></iframe>
                </div>
            <?php endif; ?>
            <div class="detail-actions">
                <a class="main-btn" href="booking.php?item_id=<?php echo (int)$item['id']; ?>">Request to Rent</a>
                <?php if (is_logged_in()): ?>
                    <form method="post" action="wishlist.php"><?php echo csrf_field(); ?><input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>"><input type="hidden" name="return_to" value="item.php?item_id=<?php echo (int)$item['id']; ?>"><button class="wishlist-button <?php echo $saved ? 'saved' : ''; ?>" type="submit"><i class="<?php echo $saved ? 'fa-solid' : 'fa-regular'; ?> fa-heart"></i> <?php echo $saved ? 'Saved' : 'Save'; ?></button></form>
                <?php endif; ?>
            </div>
        </article>
    </section>
    <section class="detail-reviews">
        <div class="section-heading"><h2>Customer reviews</h2><?php if (is_logged_in()): ?><a class="text-link" href="review.php?item_id=<?php echo (int)$item['id']; ?>">Write a review</a><?php endif; ?></div>
        <div class="review-grid">
            <?php foreach ($reviews as $review): ?><article class="review-card"><div class="rating"><?php echo str_repeat('&#9733;', (int)$review['rating']); ?><?php echo str_repeat('&#9734;', 5 - (int)$review['rating']); ?></div><p><?php echo e($review['comment']); ?></p><strong><?php echo e($review['name']); ?></strong><small><?php echo e(date('d M Y', strtotime($review['created_at']))); ?></small></article><?php endforeach; ?>
            <?php if (!$reviews): ?><div class="empty-listing"><h3>No reviews yet</h3><p>This item is waiting for its first customer review.</p></div><?php endif; ?>
        </div>
    </section>
</main>
<script src="script.js?v=20260528-2"></script>
</body>
</html>
