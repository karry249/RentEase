<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$error = '';
$name = '';
$description = '';
$price = '';
$weeklyPrice = '';
$securityDeposit = '';
$replacementCost = '';
$category = 'Other';
$conditionLabel = 'Good condition';
$pickupAddress = '';
$dropoffPreference = 'Return to pickup point';
$suburbCity = '';
$availableFrom = '';
$availableUntil = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $weeklyPrice = trim($_POST['weekly_price'] ?? '');
    $securityDeposit = trim($_POST['security_deposit'] ?? '');
    $replacementCost = trim($_POST['replacement_cost'] ?? '');
    $category = trim($_POST['category'] ?? 'Other');
    $conditionLabel = trim($_POST['condition_label'] ?? 'Good condition');
    $pickupAddress = trim($_POST['pickup_address'] ?? '');
    $dropoffPreference = trim($_POST['dropoff_preference'] ?? 'Return to pickup point');
    $suburbCity = trim($_POST['suburb_city'] ?? '');
    $availableFrom = trim($_POST['available_from'] ?? '');
    $availableUntil = trim($_POST['available_until'] ?? '');
    $numericPrice = filter_var($price, FILTER_VALIDATE_FLOAT);
    $numericWeeklyPrice = filter_var($weeklyPrice, FILTER_VALIDATE_FLOAT);
    $numericDeposit = filter_var($securityDeposit, FILTER_VALIDATE_FLOAT);
    $numericReplacement = filter_var($replacementCost, FILTER_VALIDATE_FLOAT);
    $imagePath = 'assets/item_placeholder.webp';
    $categories = ['Tools', 'Electronics', 'Furniture', 'Outdoors', 'Events', 'Other'];
    $conditions = ['Like new', 'Excellent condition', 'Good condition', 'Fair condition'];
    $dropoffOptions = ['Return to pickup point', 'Flexible meetup', 'Drop-off available'];
    $fromDate = $availableFrom === '' ? null : valid_date($availableFrom);
    $untilDate = $availableUntil === '' ? null : valid_date($availableUntil);

    if (strlen($name) < 3 || strlen($name) > 100) {
        $error = 'Item name must contain between 3 and 100 characters.';
    } elseif (strlen($description) < 15 || strlen($description) > 1200) {
        $error = 'Please provide a description between 15 and 1200 characters.';
    } elseif ($numericPrice === false || $numericPrice <= 0 || $numericPrice > 10000) {
        $error = 'Enter a valid daily price greater than zero.';
    } elseif ($numericWeeklyPrice === false || $numericWeeklyPrice <= 0 || $numericWeeklyPrice > 70000) {
        $error = 'Enter a valid weekly price greater than zero.';
    } elseif ($numericDeposit === false || $numericDeposit < 0 || $numericDeposit > 50000) {
        $error = 'Enter a valid refundable security amount.';
    } elseif ($numericReplacement === false || $numericReplacement < $numericDeposit || $numericReplacement > 100000) {
        $error = 'Replacement cost must be at least the security amount.';
    } elseif (!in_array($category, $categories, true) || !in_array($conditionLabel, $conditions, true)) {
        $error = 'Choose a valid category and item condition.';
    } elseif (strlen($pickupAddress) < 5 || strlen($pickupAddress) > 255 || strlen($suburbCity) > 100 || !in_array($dropoffPreference, $dropoffOptions, true)) {
        $error = 'Enter valid pickup and drop-off details.';
    } elseif (($availableFrom !== '' && !$fromDate) || ($availableUntil !== '' && !$untilDate) || ($fromDate && $untilDate && $untilDate < $fromDate)) {
        $error = 'Choose a valid availability period.';
    }

    $uploadedImages = [];
    if ($error === '') {
        $uploadedImages = save_uploaded_item_images('image_files', $error);
        if ($uploadedImages) {
            $imagePath = $uploadedImages[0];
        }
    }

    if ($error === '') {
        $ownerId = (int)$_SESSION['user_id'];
        $status = 'active';
        $startValue = $fromDate ? $fromDate->format('Y-m-d') : null;
        $endValue = $untilDate ? $untilDate->format('Y-m-d') : null;
        $insert = $conn->prepare(
            'INSERT INTO items (owner_id, name, category, condition_label, description, price, weekly_price, security_deposit, replacement_cost, available_from, available_until, image, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->bind_param('issssddddssss', $ownerId, $name, $category, $conditionLabel, $description, $numericPrice, $numericWeeklyPrice, $numericDeposit, $numericReplacement, $startValue, $endValue, $imagePath, $status);
        $insert->execute();
        $itemId = (int)$conn->insert_id;
        $location = $conn->prepare('INSERT INTO item_locations (item_id, pickup_address, dropoff_preference, suburb_city) VALUES (?, ?, ?, ?)');
        $location->bind_param('isss', $itemId, $pickupAddress, $dropoffPreference, $suburbCity);
        $location->execute();
        $images = $uploadedImages ?: [$imagePath];
        $imageInsert = $conn->prepare('INSERT INTO item_images (item_id, image_path, is_primary) VALUES (?, ?, ?)');
        foreach ($images as $index => $path) {
            $primary = $index === 0 ? 1 : 0;
            $imageInsert->bind_param('isi', $itemId, $path, $primary);
            $imageInsert->execute();
        }
        set_flash('Your listing is live and available for rental requests.');
        redirect('dashboard.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>List an Item | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header">
    <nav class="navbar">
        <a href="index.php" class="logo-box"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a>
        <ul class="nav-links">
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="index.php">Home</a></li>
            <li><a href="index.php#items">Marketplace</a></li>
            <li><form class="nav-form" action="logout.php" method="post"><?php echo csrf_field(); ?><button type="submit">Log out</button></form></li>
        </ul>
    </nav>
</header>
<main class="listing-page">
    <section class="listing-layout">
        <div class="listing-copy">
            <span class="eyebrow">Share your equipment</span>
            <h1>List an item for rent</h1>
            <p>Add clear information and a helpful image. Your listing will appear in the marketplace immediately.</p>
            <div class="preview-frame"><img id="imagePreview" src="assets/item_placeholder.webp" alt="Selected item preview"></div>
        </div>
        <div class="form-container listing-card">
            <h2>Item details</h2>
            <?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
            <form method="post" enctype="multipart/form-data" novalidate>
                <?php echo csrf_field(); ?>
                <label for="name">Item name</label>
                <input id="name" type="text" name="name" maxlength="100" value="<?php echo e($name); ?>" placeholder="Example: DSLR Camera" required>
                <label for="description">Description</label>
                <textarea id="description" name="description" maxlength="1200" placeholder="Condition, included accessories and suitable uses" required><?php echo e($description); ?></textarea>
                <div class="field-row">
                    <div>
                        <label for="category">Category</label>
                        <select id="category" name="category" required>
                            <?php foreach (['Tools', 'Electronics', 'Furniture', 'Outdoors', 'Events', 'Other'] as $option): ?>
                                <option value="<?php echo e($option); ?>" <?php echo $category === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="condition_label">Condition</label>
                        <select id="condition_label" name="condition_label" required>
                            <?php foreach (['Like new', 'Excellent condition', 'Good condition', 'Fair condition'] as $option): ?>
                                <option value="<?php echo e($option); ?>" <?php echo $conditionLabel === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="field-row">
                    <div><label for="price">Daily price ($)</label><input id="price" type="number" name="price" min="0.01" max="10000" step="0.01" value="<?php echo e($price); ?>" placeholder="25.00" required></div>
                    <div><label for="weekly_price">Weekly price ($)</label><input id="weekly_price" type="number" name="weekly_price" min="0.01" max="70000" step="0.01" value="<?php echo e($weeklyPrice); ?>" placeholder="145.00" required></div>
                </div>
                <label for="security_deposit">Refundable security deposit ($)</label>
                <input id="security_deposit" type="number" name="security_deposit" min="0" max="50000" step="0.01" value="<?php echo e($securityDeposit); ?>" placeholder="100.00" required>
                <p class="field-help">Shown during checkout as a separate refundable hold amount.</p>
                <label for="replacement_cost">Full replacement cost ($)</label>
                <input id="replacement_cost" type="number" name="replacement_cost" min="0" max="100000" step="0.01" value="<?php echo e($replacementCost); ?>" placeholder="500.00" required>
                <div class="form-divider"><span>Availability and pickup</span></div>
                <div class="field-row">
                    <div><label for="available_from">Available from</label><input id="available_from" type="date" name="available_from" value="<?php echo e($availableFrom); ?>"></div>
                    <div><label for="available_until">Available until</label><input id="available_until" type="date" name="available_until" value="<?php echo e($availableUntil); ?>"></div>
                </div>
                <label for="suburb_city">Public suburb / city <small>(shown on listings, optional)</small></label>
                <input id="suburb_city" type="text" name="suburb_city" maxlength="100" value="<?php echo e($suburbCity); ?>" placeholder="Example: Parramatta">
                <label for="pickup_address">Private pickup address <small>(not shown publicly)</small></label>
                <input id="pickup_address" type="text" name="pickup_address" maxlength="255" value="<?php echo e($pickupAddress); ?>" placeholder="Pickup instructions kept private" required>
                <label for="dropoff_preference">Drop-off preference</label>
                <select id="dropoff_preference" name="dropoff_preference" required>
                    <?php foreach (['Return to pickup point', 'Flexible meetup', 'Drop-off available'] as $option): ?>
                        <option value="<?php echo e($option); ?>" <?php echo $dropoffPreference === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="imageFiles">Item images <small>(up to 5 JPG, PNG, WEBP or GIF images, maximum 3 MB each)</small></label>
                <input id="imageFiles" type="file" name="image_files[]" multiple accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif">
                <button type="submit">Publish listing</button>
            </form>
        </div>
    </section>
</main>
<script src="script.js?v=20260528-2"></script>
</body>
</html>
