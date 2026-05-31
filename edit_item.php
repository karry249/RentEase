<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$itemId = (int)($_POST['item_id'] ?? $_GET['item_id'] ?? 0);
$userId = (int)$_SESSION['user_id'];
$statement = $conn->prepare(
    'SELECT i.*, l.pickup_address, l.dropoff_preference, l.suburb_city
     FROM items i LEFT JOIN item_locations l ON l.item_id = i.id
     WHERE i.id = ? AND i.owner_id = ? LIMIT 1'
);
$statement->bind_param('ii', $itemId, $userId);
$statement->execute();
$item = $statement->get_result()->fetch_assoc();

if (!$item) {
    set_flash('Listing not found or you do not own that item.', 'error');
    redirect('dashboard.php#lister-dashboard');
}

$error = '';
$allowedCategories = ['Tools', 'Electronics', 'Furniture', 'Outdoors', 'Events', 'Other'];
$allowedConditions = ['Like new', 'Excellent condition', 'Good condition', 'Fair condition'];
$dropoffOptions = ['Return to pickup point', 'Flexible meetup', 'Drop-off available'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $condition = trim($_POST['condition_label'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = filter_var($_POST['price'] ?? '', FILTER_VALIDATE_FLOAT);
    $weeklyPrice = filter_var($_POST['weekly_price'] ?? '', FILTER_VALIDATE_FLOAT);
    $deposit = filter_var($_POST['security_deposit'] ?? '', FILTER_VALIDATE_FLOAT);
    $replacement = filter_var($_POST['replacement_cost'] ?? '', FILTER_VALIDATE_FLOAT);
    $pickupAddress = trim($_POST['pickup_address'] ?? '');
    $dropoffPreference = trim($_POST['dropoff_preference'] ?? '');
    $suburbCity = trim($_POST['suburb_city'] ?? '');
    $availableFrom = trim($_POST['available_from'] ?? '');
    $availableUntil = trim($_POST['available_until'] ?? '');
    $fromDate = $availableFrom === '' ? null : valid_date($availableFrom);
    $untilDate = $availableUntil === '' ? null : valid_date($availableUntil);
    $imagePath = $item['image'];

    if (strlen($name) < 3 || strlen($name) > 100 || strlen($description) < 15 || strlen($description) > 1200) {
        $error = 'Enter a valid item name and a description of at least 15 characters.';
    } elseif (!in_array($category, $allowedCategories, true) || !in_array($condition, $allowedConditions, true)) {
        $error = 'Choose a valid category and condition.';
    } elseif ($price === false || $price <= 0 || $weeklyPrice === false || $weeklyPrice <= 0 || $deposit === false || $deposit < 0 || $replacement === false || $replacement < $deposit) {
        $error = 'Check your daily and weekly prices, security guarantee and replacement cost.';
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
        $status = 'active';
        $startValue = $fromDate ? $fromDate->format('Y-m-d') : null;
        $endValue = $untilDate ? $untilDate->format('Y-m-d') : null;
        $update = $conn->prepare(
            'UPDATE items SET name = ?, category = ?, condition_label = ?, description = ?, price = ?, weekly_price = ?, security_deposit = ?, replacement_cost = ?, available_from = ?, available_until = ?, image = ?, status = ?
             WHERE id = ? AND owner_id = ?'
        );
        $update->bind_param('ssssddddssssii', $name, $category, $condition, $description, $price, $weeklyPrice, $deposit, $replacement, $startValue, $endValue, $imagePath, $status, $itemId, $userId);
        $update->execute();

        $location = $conn->prepare(
            'INSERT INTO item_locations (item_id, pickup_address, dropoff_preference, suburb_city) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE pickup_address = VALUES(pickup_address), dropoff_preference = VALUES(dropoff_preference), suburb_city = VALUES(suburb_city)'
        );
        $location->bind_param('isss', $itemId, $pickupAddress, $dropoffPreference, $suburbCity);
        $location->execute();

        if ($uploadedImages) {
            $unmark = $conn->prepare('UPDATE item_images SET is_primary = 0 WHERE item_id = ?');
            $unmark->bind_param('i', $itemId);
            $unmark->execute();
            $imageInsert = $conn->prepare('INSERT INTO item_images (item_id, image_path, is_primary) VALUES (?, ?, ?)');
            foreach ($uploadedImages as $index => $path) {
                $primary = $index === 0 ? 1 : 0;
                $imageInsert->bind_param('isi', $itemId, $path, $primary);
                $imageInsert->execute();
            }
        }

        set_flash('Your listing changes are live.');
        redirect('dashboard.php#lister-dashboard');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Edit Item | RentEase</title><link rel="stylesheet" href="style.css?v=20260528-2"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"></head>
<body>
<header class="main-header"><nav class="navbar"><a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a><ul class="nav-links"><li><a href="index.php">Home</a></li><li><a href="dashboard.php#lister-dashboard">Lister area</a></li></ul></nav></header>
<main class="listing-page"><section class="listing-layout">
    <div class="listing-copy"><span class="eyebrow">Manage listing</span><h1>Edit your item</h1><p>Update prices, availability and private pickup coordination details.</p><div class="preview-frame"><img id="imagePreview" src="<?php echo e(item_image_path($item['image'])); ?>" alt="<?php echo e($item['name']); ?>"></div></div>
    <div class="form-container listing-card"><h2>Update details</h2><?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data"><?php echo csrf_field(); ?><input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>">
            <label for="name">Item name</label><input id="name" name="name" maxlength="100" value="<?php echo e($_POST['name'] ?? $item['name']); ?>" required>
            <label for="description">Description</label><textarea id="description" name="description" maxlength="1200" required><?php echo e($_POST['description'] ?? $item['description']); ?></textarea>
            <div class="field-row">
                <div><label for="category">Category</label><select id="category" name="category"><?php foreach ($allowedCategories as $option): ?><option <?php echo ($_POST['category'] ?? $item['category']) === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option><?php endforeach; ?></select></div>
                <div><label for="condition">Condition</label><select id="condition" name="condition_label"><?php foreach ($allowedConditions as $option): ?><option <?php echo ($_POST['condition_label'] ?? $item['condition_label']) === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="field-row">
                <div><label for="price">Daily price ($)</label><input id="price" name="price" type="number" min="0.01" step="0.01" value="<?php echo e($_POST['price'] ?? $item['price']); ?>" required></div>
                <div><label for="weekly_price">Weekly price ($)</label><input id="weekly_price" name="weekly_price" type="number" min="0.01" step="0.01" value="<?php echo e($_POST['weekly_price'] ?? $item['weekly_price']); ?>" required></div>
            </div>
            <label for="security">Refundable security deposit ($)</label><input id="security" name="security_deposit" type="number" min="0" step="0.01" value="<?php echo e($_POST['security_deposit'] ?? $item['security_deposit']); ?>" required>
            <label for="replacement">Replacement cost ($)</label><input id="replacement" name="replacement_cost" type="number" min="0" step="0.01" value="<?php echo e($_POST['replacement_cost'] ?? $item['replacement_cost']); ?>" required>
            <div class="form-divider"><span>Availability and pickup</span></div>
            <div class="field-row">
                <div><label for="available_from">Available from</label><input id="available_from" name="available_from" type="date" value="<?php echo e($_POST['available_from'] ?? $item['available_from']); ?>"></div>
                <div><label for="available_until">Available until</label><input id="available_until" name="available_until" type="date" value="<?php echo e($_POST['available_until'] ?? $item['available_until']); ?>"></div>
            </div>
            <label for="suburb_city">Public suburb / city</label><input id="suburb_city" name="suburb_city" maxlength="100" value="<?php echo e($_POST['suburb_city'] ?? $item['suburb_city']); ?>">
            <label for="pickup_address">Private pickup address</label><input id="pickup_address" name="pickup_address" maxlength="255" value="<?php echo e($_POST['pickup_address'] ?? $item['pickup_address']); ?>" required>
            <label for="dropoff_preference">Drop-off preference</label><select id="dropoff_preference" name="dropoff_preference"><?php foreach ($dropoffOptions as $option): ?><option <?php echo ($_POST['dropoff_preference'] ?? $item['dropoff_preference']) === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option><?php endforeach; ?></select>
            <label for="imageFiles">Add gallery images <small>(up to 5 images per upload)</small></label><input id="imageFiles" type="file" name="image_files[]" multiple accept=".jpg,.jpeg,.png,.webp,.gif">
            <button type="submit">Save changes</button>
        </form>
    </div>
</section></main><script src="script.js?v=20260528-2"></script></body></html>
