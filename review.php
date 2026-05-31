<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$itemId = (int)($_POST['item_id'] ?? $_GET['item_id'] ?? 0);
$userId = (int)$_SESSION['user_id'];
$error = '';
$success = '';

$itemStatement = $conn->prepare('SELECT id, owner_id, name, image FROM items WHERE id = ? LIMIT 1');
$itemStatement->bind_param('i', $itemId);
$itemStatement->execute();
$item = $itemStatement->get_result()->fetch_assoc();

if (!$item) {
    set_flash('Select an item before leaving a review.', 'error');
    redirect('index.php#items');
}

$eligibleStatement = $conn->prepare(
    "SELECT id FROM bookings WHERE item_id = ? AND user_id = ? AND status = 'returned' LIMIT 1"
);
$eligibleStatement->bind_param('ii', $itemId, $userId);
$eligibleStatement->execute();
$canReview = (bool)$eligibleStatement->get_result()->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rating = (int)($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');

    if ((int)$item['owner_id'] === $userId) {
        $error = 'You cannot review your own listing.';
    } elseif (!$canReview) {
        $error = 'Reviews are available after your rental has been returned.';
    } elseif ($rating < 1 || $rating > 5) {
        $error = 'Select a rating between 1 and 5 stars.';
    } elseif (strlen($comment) < 10 || strlen($comment) > 1000) {
        $error = 'Your review must contain between 10 and 1000 characters.';
    } else {
        $save = $conn->prepare(
            'INSERT INTO reviews (item_id, user_id, rating, comment) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = CURRENT_TIMESTAMP'
        );
        $save->bind_param('iiis', $itemId, $userId, $rating, $comment);
        $save->execute();
        notify_user((int)$item['owner_id'], 'A new review was posted for ' . $item['name'] . '.', 'review.php?item_id=' . $itemId);
        $success = 'Thank you. Your review has been saved.';
    }
}

$reviewsStatement = $conn->prepare(
    'SELECT r.rating, r.comment, r.created_at, u.name FROM reviews r JOIN users u ON u.id = r.user_id
     WHERE r.item_id = ? ORDER BY r.created_at DESC'
);
$reviewsStatement->bind_param('i', $itemId);
$reviewsStatement->execute();
$reviews = $reviewsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$averageRating = 0;
foreach ($reviews as $review) {
    $averageRating += (int)$review['rating'];
}
$averageRating = count($reviews) ? $averageRating / count($reviews) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reviews for <?php echo e($item['name']); ?> | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header">
    <nav class="navbar">
        <a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a>
        <ul class="nav-links"><li><a href="index.php">Home</a></li><li><a href="index.php#items">Marketplace</a></li><li><a href="dashboard.php">Dashboard</a></li></ul>
    </nav>
</header>
<main class="reviews-page">
    <section class="review-header">
        <img src="<?php echo e(item_image_path($item['image'])); ?>" alt="<?php echo e($item['name']); ?>">
        <div><span class="eyebrow">Community ratings</span><h1><?php echo e($item['name']); ?></h1><p class="rating large"><?php echo str_repeat('&#9733;', (int)round($averageRating)); ?><?php echo str_repeat('&#9734;', 5 - (int)round($averageRating)); ?> <small><?php echo number_format($averageRating, 1); ?> from <?php echo count($reviews); ?> review(s)</small></p></div>
    </section>
    <section class="review-layout">
        <div class="form-container review-form">
            <h2>Leave a review</h2>
            <?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
            <?php if ($success): ?><div class="alert success"><?php echo e($success); ?></div><?php endif; ?>
            <?php if (!$canReview): ?><p class="form-subtitle">You can review this item after completing and returning a rental.</p><?php endif; ?>
            <form method="post" <?php echo $canReview ? '' : 'hidden'; ?>>
                <?php echo csrf_field(); ?><input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>">
                <label for="rating">Rating</label>
                <select id="rating" name="rating" required>
                    <option value="">Select stars</option>
                    <?php for ($stars = 5; $stars >= 1; $stars--): ?><option value="<?php echo $stars; ?>"><?php echo $stars; ?> star<?php echo $stars === 1 ? '' : 's'; ?></option><?php endfor; ?>
                </select>
                <label for="comment">Your comments</label>
                <textarea id="comment" name="comment" maxlength="1000" placeholder="Describe your rental experience..." required></textarea>
                <button type="submit">Save review</button>
            </form>
        </div>
        <div class="review-list">
            <?php foreach ($reviews as $review): ?>
                <article class="review-card">
                    <div class="rating"><?php echo str_repeat('&#9733;', (int)$review['rating']); ?><?php echo str_repeat('&#9734;', 5 - (int)$review['rating']); ?></div>
                    <p><?php echo e($review['comment']); ?></p>
                    <strong><?php echo e($review['name']); ?></strong>
                    <small><?php echo e(date('d M Y', strtotime($review['created_at']))); ?></small>
                </article>
            <?php endforeach; ?>
            <?php if (!$reviews): ?><div class="empty-listing"><h3>No reviews yet</h3><p>Be the first member to share an experience.</p></div><?php endif; ?>
        </div>
    </section>
</main>
</body>
</html>
