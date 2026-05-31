<?php
require_once __DIR__ . '/includes/db.php';

$schemaReady = app_schema_ready();
$items = [];
$pageError = '';

try {
    if ($schemaReady) {
        $statement = $conn->prepare(
            "SELECT i.id, i.name, i.description, i.category, i.price, i.weekly_price, i.security_deposit, i.image, u.name AS owner_name,
                    l.suburb_city, l.dropoff_preference,
                    COALESCE(ROUND(AVG(r.rating), 1), 0) AS average_rating, COUNT(r.id) AS review_count
             FROM items i
             LEFT JOIN users u ON u.id = i.owner_id
             LEFT JOIN item_locations l ON l.item_id = i.id
             LEFT JOIN reviews r ON r.item_id = i.id
             WHERE i.status = 'active'
             GROUP BY i.id, i.name, i.description, i.category, i.price, i.weekly_price, i.security_deposit, i.image, u.name, l.suburb_city, l.dropoff_preference
             ORDER BY i.created_at DESC, i.id DESC"
        );
    } else {
        $statement = $conn->prepare(
            "SELECT i.id, i.name, i.description, '' AS category, i.price, i.price * 6 AS weekly_price, 0 AS security_deposit, i.image,
                    '' AS suburb_city, '' AS dropoff_preference,
                    u.name AS owner_name, COALESCE(ROUND(AVG(r.rating), 1), 0) AS average_rating, COUNT(r.id) AS review_count
             FROM items i
             LEFT JOIN users u ON u.id = i.owner_id
             LEFT JOIN reviews r ON r.item_id = i.id
             WHERE i.status = 'active'
             GROUP BY i.id, i.name, i.description, i.price, i.image, u.name
             ORDER BY i.id DESC"
        );
    }
    $statement->execute();
    $items = $statement->get_result()->fetch_all(MYSQLI_ASSOC);

    if (!$schemaReady) {
        $legacyImages = [
            'dslr camera' => 'assets/camera_listing.webp',
            'cordless drill' => 'assets/drill_listing.webp',
            'projector' => 'assets/projector_listing.webp',
            'portable projector' => 'assets/projector_listing.webp'
        ];
        foreach ($items as &$legacyItem) {
            $key = strtolower($legacyItem['name']);
            if (isset($legacyImages[$key])) {
                $legacyItem['image'] = $legacyImages[$key];
            }
        }
        unset($legacyItem);
    }
} catch (mysqli_sql_exception $exception) {
    $pageError = 'Listings are temporarily unavailable. Please check the database setup.';
}

$popularItems = array_slice($items, 0, 3);
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RentEase | Share More, Waste Less</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header">
    <nav class="navbar">
        <a href="index.php" class="logo-box"><img src="assets/logo.png" alt="RentEase logo" class="logo"><span>RentEase</span></a>
        <button class="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false"><i class="fa-solid fa-bars"></i></button>
        <ul class="nav-links">
            <li><a href="index.php">Home</a></li>
            <li><a href="index.php#items">Listings</a></li>
            <?php if (is_logged_in()): ?>
                <li><a href="<?php echo is_admin() ? 'admin/dashboard.php' : 'dashboard.php'; ?>">Dashboard</a></li>
                <li><form class="nav-form" action="logout.php" method="post"><?php echo csrf_field(); ?><button class="register-btn" type="submit">Log out</button></form></li>
            <?php else: ?>
                <li><a href="login.php">Log in</a></li>
                <li><a href="register.php" class="register-btn">Join now</a></li>
            <?php endif; ?>
        </ul>
    </nav>
</header>
<?php if ($flash): ?><div class="site-alert alert <?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div><?php endif; ?>
<?php if (!$schemaReady): ?><div class="site-alert alert error">Database update required for full features. Import <strong>database.sql</strong> in phpMyAdmin. The home page remains available in preview mode.</div><?php endif; ?>
<?php if ($pageError): ?><div class="site-alert alert error"><?php echo e($pageError); ?></div><?php endif; ?>
<main>
    <section class="hero-section">
        <div class="hero-left reveal">
            <span class="eyebrow">Community rental marketplace</span>
            <h1>Rent more.<br>Waste less.</h1>
            <p>Borrow practical items from your neighbourhood or earn from things you already own. RentEase makes sustainable sharing straightforward.</p>
            <div class="hero-buttons"><a href="index.php#items" class="main-btn">Browse items</a><a href="<?php echo is_logged_in() ? 'list_item.php' : 'register.php'; ?>" class="second-btn">List an item</a></div>
        </div>
        <div class="hero-right reveal"><img src="assets/hero.png" alt="RentEase community sharing illustration"></div>
    </section>
    <section class="items-section popular-section">
        <div class="section-title"><span class="eyebrow">Featured rentals</span><h2>Popular items</h2><p>Ready-to-book favourites from the RentEase community.</p></div>
        <div class="item-grid">
        <?php foreach ($popularItems as $item): ?>
            <article class="item-card reveal">
                <img src="<?php echo e(item_image_path($item['image'])); ?>" alt="<?php echo e($item['name']); ?>">
                <div class="item-content">
                    <p class="owner">Listed by <?php echo e($item['owner_name'] ?: 'RentEase'); ?></p>
                    <h3><?php echo e($item['name']); ?></h3>
                    <?php if ($item['suburb_city']): ?><p class="location-chip"><i class="fa-solid fa-location-dot"></i> <?php echo e($item['suburb_city']); ?></p><?php endif; ?>
                    <p><?php echo e($item['description']); ?></p>
                    <div class="rating"><span><?php echo str_repeat('&#9733;', (int)round((float)$item['average_rating'])); ?><?php echo str_repeat('&#9734;', 5 - (int)round((float)$item['average_rating'])); ?></span> <?php echo (int)$item['review_count']; ?> review(s)</div>
                    <?php if ($schemaReady): ?><p class="security-note">Refundable security deposit: $<?php echo number_format((float)$item['security_deposit'], 2); ?></p><?php endif; ?>
                    <p class="weekly-note">$<?php echo number_format((float)$item['weekly_price'], 2); ?> / week</p>
                    <div class="price-book"><strong>$<?php echo number_format((float)$item['price'], 2); ?><small>/day</small></strong><a href="<?php echo $schemaReady ? 'item.php?item_id=' . (int)$item['id'] : 'login.php'; ?>">View item</a></div>
                </div>
            </article>
        <?php endforeach; ?>
        <?php if (!$popularItems): ?><div class="empty-listing"><h3>No listings yet</h3><p>Community rentals will appear here as members share items.</p></div><?php endif; ?>
        </div>
    </section>
    <section class="items-section community-section" id="items">
        <div class="section-title"><span class="eyebrow">Marketplace</span><h2>Community listings</h2><p>Search and filter active rental items.</p></div>
        <div class="market-controls">
            <label class="search-box" for="searchInput"><i class="fa-solid fa-magnifying-glass"></i><input id="searchInput" type="search" placeholder="Search item, owner or description..."></label>
            <select id="categoryFilter" class="filter-select" aria-label="Filter by category">
                <option value="">All categories</option>
                <option value="tools">Tools</option>
                <option value="electronics">Electronics</option>
                <option value="furniture">Furniture</option>
                <option value="outdoors">Outdoors</option>
                <option value="events">Events</option>
                <option value="other">Other</option>
            </select>
        </div>
        <div class="item-grid" id="listingGrid">
        <?php foreach ($items as $item): ?>
            <article class="item-card" data-search="<?php echo e(strtolower($item['name'] . ' ' . $item['owner_name'] . ' ' . $item['description'] . ' ' . $item['suburb_city'])); ?>" data-category="<?php echo e(strtolower($item['category'])); ?>">
                <img src="<?php echo e(item_image_path($item['image'])); ?>" alt="<?php echo e($item['name']); ?>">
                <div class="item-content">
                    <p class="owner">Listed by <?php echo e($item['owner_name'] ?: 'RentEase'); ?></p>
                    <h3><?php echo e($item['name']); ?></h3>
                    <?php if ($item['suburb_city']): ?><p class="location-chip"><i class="fa-solid fa-location-dot"></i> <?php echo e($item['suburb_city']); ?></p><?php endif; ?>
                    <p><?php echo e($item['description']); ?></p>
                    <?php if ($schemaReady): ?><p class="security-note">Refundable security deposit: $<?php echo number_format((float)$item['security_deposit'], 2); ?></p><?php endif; ?>
                    <p class="weekly-note">$<?php echo number_format((float)$item['weekly_price'], 2); ?> / week</p>
                    <div class="price-book"><strong>$<?php echo number_format((float)$item['price'], 2); ?><small>/day</small></strong><a href="<?php echo $schemaReady ? 'item.php?item_id=' . (int)$item['id'] : 'login.php'; ?>">View item</a></div>
                </div>
            </article>
        <?php endforeach; ?>
        <?php if (!$items): ?><div class="empty-listing"><h3>No listings yet</h3><p>There are currently no active community items available.</p></div><?php endif; ?>
        </div>
        <p id="noResults" class="no-results" hidden>No items match those filters.</p>
    </section>
</main>
<footer class="main-footer">
    <div class="footer-content compact-footer"><img src="assets/logo.png" class="footer-logo" alt="RentEase logo"><h2>RentEase</h2></div>
    <div class="footer-bottom">&copy; 2026 RentEase</div>
</footer>
<script src="script.js?v=20260528-2"></script>
</body>
</html>
