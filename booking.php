<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$itemId = (int)($_POST['item_id'] ?? $_GET['item_id'] ?? 0);
$error = '';
$startDate = $_POST['start_date'] ?? '';
$endDate = $_POST['end_date'] ?? '';
$initialMessage = trim($_POST['initial_message'] ?? '');

$itemStatement = $conn->prepare(
    "SELECT i.*, u.name AS owner_name, l.suburb_city, l.dropoff_preference
     FROM items i LEFT JOIN users u ON u.id = i.owner_id LEFT JOIN item_locations l ON l.item_id = i.id
     WHERE i.id = ? AND i.status = 'active' LIMIT 1"
);
$itemStatement->bind_param('i', $itemId);
$itemStatement->execute();
$item = $itemStatement->get_result()->fetch_assoc();

if (!$item) {
    set_flash('That item is not currently available for booking.', 'error');
    redirect('index.php#items');
}

if ((int)$item['owner_id'] === (int)$_SESSION['user_id']) {
    $error = 'You cannot book an item that you listed.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    verify_csrf();
    $start = valid_date($startDate);
    $end = valid_date($endDate);
    $today = new DateTime('today');

    if (!$start || !$end) {
        $error = 'Select valid start and end dates.';
    } elseif ($start < $today) {
        $error = 'The rental start date cannot be in the past.';
    } elseif ($end < $start) {
        $error = 'The end date cannot be before the start date.';
    } elseif ($item['available_from'] && $start < valid_date($item['available_from'])) {
        $error = 'This item is not yet available for your selected start date.';
    } elseif ($item['available_until'] && $end > valid_date($item['available_until'])) {
        $error = 'This item is unavailable after the listed availability date.';
    } elseif (strlen($initialMessage) > 1000) {
        $error = 'Your private message must be 1000 characters or fewer.';
    } else {
        $availability = $conn->prepare(
            "SELECT id FROM bookings
             WHERE item_id = ? AND status IN ('pending', 'approved', 'active', 'damage_reported')
             AND start_date <= ? AND end_date >= ? LIMIT 1"
        );
        $availability->bind_param('iss', $itemId, $endDate, $startDate);
        $availability->execute();

        if ($availability->get_result()->fetch_assoc()) {
            $error = 'Those dates already have a pending or active rental request. Please choose another period.';
        } else {
            $days = (int)$start->diff($end)->days + 1;
            $dailyPrice = (float)$item['price'];
            $weeklyPrice = (float)$item['weekly_price'];
            $fullWeeks = intdiv($days, 7);
            $remainingDays = $days % 7;
            $rentalCost = ($fullWeeks * $weeklyPrice) + ($remainingDays * $dailyPrice);
            $securityAmount = (float)$item['security_deposit'];
            $total = $rentalCost;
            $status = 'pending';
            $lateFee = round($dailyPrice * 0.25, 2);
            $renterId = (int)$_SESSION['user_id'];
            $request = $conn->prepare(
                'INSERT INTO bookings (item_id, user_id, start_date, end_date, days, daily_price, rental_cost, security_amount, total_price, late_fee_per_day, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $request->bind_param(
                'iissiddddds',
                $itemId,
                $renterId,
                $startDate,
                $endDate,
                $days,
                $dailyPrice,
                $rentalCost,
                $securityAmount,
                $total,
                $lateFee,
                $status
            );
            $request->execute();
            $bookingId = (int)$conn->insert_id;
            record_booking_status($bookingId, $status, $renterId);
            if ($initialMessage !== '') {
                $message = $conn->prepare('INSERT INTO chat_messages (booking_id, sender_id, message) VALUES (?, ?, ?)');
                $message->bind_param('iis', $bookingId, $renterId, $initialMessage);
                $message->execute();
            }
            notify_user($renterId, 'Your rental request for ' . $item['name'] . ' was sent to the lister.', 'dashboard.php#customer-dashboard');
            notify_user((int)$item['owner_id'], 'New rental request for ' . $item['name'] . '. Review it in your lister area.', 'booking_chat.php?booking_id=' . $bookingId);
            set_flash('Rental request sent. Continue the conversation securely while the lister reviews it.');
            redirect('booking_chat.php?booking_id=' . $bookingId);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book <?php echo e($item['name']); ?> | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header"><nav class="navbar">
    <a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a>
    <ul class="nav-links"><li><a href="index.php">Home</a></li><li><a href="index.php#items">Marketplace</a></li><li><a href="dashboard.php">Dashboard</a></li></ul>
</nav></header>
<main class="checkout-page">
    <nav class="booking-steps" aria-label="Booking progress">
        <span class="booking-step active"><i>1</i><strong>Request dates</strong></span>
        <span class="booking-step"><i>2</i><strong>Lister approval</strong></span>
        <span class="booking-step"><i>3</i><strong>Payment</strong></span>
    </nav>
    <section class="checkout-layout">
        <article class="selected-item">
            <img src="<?php echo e(item_image_path($item['image'])); ?>" alt="<?php echo e($item['name']); ?>">
            <div>
                <span class="eyebrow"><?php echo e($item['category']); ?></span>
                <h1><?php echo e($item['name']); ?></h1>
                <p><?php echo e($item['description']); ?></p>
                <p class="owner">Listed by <?php echo e($item['owner_name'] ?: 'RentEase'); ?> &middot; <?php echo e($item['condition_label']); ?></p>
                <strong class="large-price">$<?php echo number_format((float)$item['price'], 2); ?><small>/day</small></strong>
                <p class="weekly-note">$<?php echo number_format((float)$item['weekly_price'], 2); ?> / week</p>
                <p class="location-callout"><i class="fa-solid fa-location-dot"></i> <?php echo e($item['suburb_city'] ?: 'Pickup area arranged privately'); ?> &middot; <?php echo e($item['dropoff_preference'] ?: 'Coordinate in chat'); ?></p>
                <p class="guarantee-callout"><i class="fa-solid fa-shield-halved"></i> Refundable Security Deposit $<?php echo number_format((float)$item['security_deposit'], 2); ?> &middot; Replacement value $<?php echo number_format((float)$item['replacement_cost'], 2); ?></p>
            </div>
        </article>
        <div class="booking-box">
            <span class="eyebrow">Rental Request</span>
            <h2>Choose request dates</h2>
            <div class="rental-presets" aria-label="Quick rental period">
                <button type="button" data-rental-days="1">One day</button>
                <button type="button" data-rental-days="3">Weekend</button>
                <button type="button" data-rental-days="7">One week</button>
            </div>
            <?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
            <form id="bookingForm" method="post" data-daily-price="<?php echo e($item['price']); ?>" data-weekly-price="<?php echo e($item['weekly_price']); ?>" data-security-amount="<?php echo e($item['security_deposit']); ?>">
                <?php echo csrf_field(); ?><input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>">
                <div class="booking-date-fields">
                    <div>
                        <label for="startDate">Start date</label>
                        <input id="startDate" name="start_date" type="date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo e($startDate); ?>" required>
                    </div>
                    <div>
                        <label for="endDate">End date</label>
                        <input id="endDate" name="end_date" type="date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo e($endDate); ?>" required>
                    </div>
                </div>
                <div class="cost-preview">
                    <div><span>Rental cost</span><strong id="rentalCost">Select dates</strong></div>
                    <div class="deposit-held"><span>Refundable Security Deposit</span><strong>$<?php echo number_format((float)$item['security_deposit'], 2); ?> held separately</strong></div>
                    <div class="total"><span>Rental fee payable</span><strong id="bookingTotal">Select dates</strong></div>
                </div>
                <label for="initialMessage">Private message to lister <small>(optional)</small></label>
                <textarea id="initialMessage" name="initial_message" maxlength="1000" placeholder="Ask about pickup timing or item details. Do not share phone numbers or email addresses."><?php echo e($initialMessage); ?></textarea>
                <p class="privacy-note"><i class="fa-solid fa-lock"></i> Messages stay inside RentEase and are visible only to you and the lister.</p>
                <p id="bookingError" class="inline-error" role="alert"></p>
                <button type="submit" <?php echo (int)$item['owner_id'] === (int)$_SESSION['user_id'] ? 'disabled' : ''; ?>>Send Rental Request</button>
            </form>
        </div>
    </section>
</main>
<script src="script.js?v=20260528-2"></script>
</body>
</html>
