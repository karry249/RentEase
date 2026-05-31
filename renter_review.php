<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$bookingId = (int)($_POST['booking_id'] ?? $_GET['booking_id'] ?? 0);
$ownerId = (int)$_SESSION['user_id'];
$error = '';
$bookingStatement = $conn->prepare(
    "SELECT b.id, b.user_id, b.status, b.return_condition, i.name AS item_name, u.name AS renter_name
     FROM bookings b JOIN items i ON i.id = b.item_id JOIN users u ON u.id = b.user_id
     WHERE b.id = ? AND i.owner_id = ? AND b.status = 'returned' LIMIT 1"
);
$bookingStatement->bind_param('ii', $bookingId, $ownerId);
$bookingStatement->execute();
$booking = $bookingStatement->get_result()->fetch_assoc();

if (!$booking) {
    set_flash('Renter feedback is available only after one of your rentals has been returned.', 'error');
    redirect('dashboard.php#lister-dashboard');
}

$existingStatement = $conn->prepare('SELECT id FROM renter_reviews WHERE booking_id = ? LIMIT 1');
$existingStatement->bind_param('i', $bookingId);
$existingStatement->execute();
if ($existingStatement->get_result()->fetch_assoc()) {
    set_flash('You have already reviewed this renter for this booking.', 'error');
    redirect('dashboard.php#lister-dashboard');
}

$conditionOptions = [
    'returned_safely' => 'Returned safely',
    'minor_damage' => 'Minor damage',
    'major_damage' => 'Major damage',
    'lost_item' => 'Lost item'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rating = (int)($_POST['rating'] ?? 0);
    $writtenReview = trim($_POST['written_review'] ?? '');
    $behaviourFeedback = trim($_POST['behaviour_feedback'] ?? '');
    $returnCondition = $_POST['return_condition'] ?? '';

    if ($rating < 1 || $rating > 5) {
        $error = 'Choose a star rating from 1 to 5.';
    } elseif (strlen($writtenReview) < 10 || strlen($writtenReview) > 1000) {
        $error = 'Write a renter review between 10 and 1000 characters.';
    } elseif (strlen($behaviourFeedback) < 10 || strlen($behaviourFeedback) > 1000) {
        $error = 'Add communication or behaviour feedback between 10 and 1000 characters.';
    } elseif (!isset($conditionOptions[$returnCondition])) {
        $error = 'Select the item return condition.';
    } else {
        $renterId = (int)$booking['user_id'];
        $save = $conn->prepare(
            'INSERT INTO renter_reviews (booking_id, owner_id, renter_id, rating, written_review, behaviour_feedback, return_condition)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $save->bind_param('iiiisss', $bookingId, $ownerId, $renterId, $rating, $writtenReview, $behaviourFeedback, $returnCondition);
        $save->execute();
        notify_user((int)$booking['user_id'], 'Private lister feedback was added for your rental of ' . $booking['item_name'] . '.', 'dashboard.php#customer-dashboard');
        set_flash('Your private renter review has been saved.');
        redirect('dashboard.php#lister-dashboard');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Renter | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header"><nav class="navbar">
    <a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a>
    <ul class="nav-links"><li><a href="dashboard.php">Dashboard</a></li><li><a href="index.php#items">Browse Items</a></li></ul>
</nav></header>
<main class="auth-page renter-review-page">
    <section class="auth-panel">
        <div class="form-container review-renter-form">
            <div class="form-icon"><i class="fa-solid fa-user-check"></i></div>
            <span class="eyebrow">Private Lister Feedback</span>
            <h1>Review Renter</h1>
            <p class="form-subtitle"><?php echo e($booking['renter_name']); ?> &middot; <?php echo e($booking['item_name']); ?></p>
            <p class="privacy-note"><i class="fa-solid fa-lock"></i> This feedback is shown privately in the renter&apos;s dashboard.</p>
            <?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
            <form method="post">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="booking_id" value="<?php echo (int)$bookingId; ?>">
                <label for="rating">Star rating</label>
                <select id="rating" name="rating" required>
                    <option value="">Select stars</option>
                    <?php for ($stars = 5; $stars >= 1; $stars--): ?><option value="<?php echo $stars; ?>"><?php echo $stars; ?> star<?php echo $stars === 1 ? '' : 's'; ?></option><?php endfor; ?>
                </select>
                <label for="writtenReview">Written review</label>
                <textarea id="writtenReview" name="written_review" maxlength="1000" placeholder="How reliably was the rental handled?" required><?php echo e($_POST['written_review'] ?? ''); ?></textarea>
                <label for="behaviourFeedback">Behaviour and communication feedback</label>
                <textarea id="behaviourFeedback" name="behaviour_feedback" maxlength="1000" placeholder="Describe communication, punctuality and care." required><?php echo e($_POST['behaviour_feedback'] ?? ''); ?></textarea>
                <label for="returnCondition">Item return condition</label>
                <select id="returnCondition" name="return_condition" required>
                    <?php foreach ($conditionOptions as $value => $label): ?>
                        <option value="<?php echo e($value); ?>" <?php echo ($_POST['return_condition'] ?? $booking['return_condition']) === $value ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit">Submit Private Review</button>
            </form>
        </div>
    </section>
</main>
</body>
</html>
