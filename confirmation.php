<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$bookingId = (int)($_GET['booking_id'] ?? 0);
$userId = (int)$_SESSION['user_id'];
$statement = $conn->prepare(
    'SELECT b.*, i.name, p.payment_reference, p.card_last_four
     FROM bookings b JOIN items i ON i.id = b.item_id JOIN payments p ON p.booking_id = b.id
     WHERE b.id = ? AND b.user_id = ? LIMIT 1'
);
$statement->bind_param('ii', $bookingId, $userId);
$statement->execute();
$booking = $statement->get_result()->fetch_assoc();
if (!$booking) {
    set_flash('Booking confirmation not found.', 'error');
    redirect('dashboard.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Payment Confirmed | RentEase</title><link rel="stylesheet" href="style.css?v=20260528-2"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"></head>
<body>
<header class="main-header"><nav class="navbar"><a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a><ul class="nav-links"><li><a href="index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li></ul></nav></header>
<main class="payment-section"><section class="payment-box payment-success">
    <div class="form-icon"><i class="fa-solid fa-check"></i></div><span class="eyebrow">Payment confirmed</span><h1>Your rental is active</h1>
    <p>Your secure checkout for <strong><?php echo e($booking['name']); ?></strong> is complete.</p>
    <div class="payment-summary">
        <div><span>Dates</span><strong><?php echo e($booking['start_date']); ?> to <?php echo e($booking['end_date']); ?></strong></div>
        <div><span>Duration</span><strong><?php echo (int)$booking['days']; ?> day(s)</strong></div>
        <div><span>Rental cost</span><strong>$<?php echo number_format((float)$booking['rental_cost'], 2); ?></strong></div>
        <div class="deposit-row"><span>Guarantee Amount Held</span><strong>$<?php echo number_format((float)$booking['security_amount'], 2); ?> refundable</strong></div>
        <div class="total"><span>Total paid</span><strong>$<?php echo number_format((float)$booking['rental_cost'], 2); ?></strong></div>
        <div><span>Reference</span><strong><?php echo e($booking['payment_reference']); ?></strong></div>
        <div><span>Card</span><strong>Ending in <?php echo e($booking['card_last_four']); ?></strong></div>
    </div>
    <div class="button-row"><a class="payment-link" href="dashboard.php">View dashboard</a><a class="outline-link" href="booking_chat.php?booking_id=<?php echo (int)$booking['id']; ?>">Private Chat</a></div>
</section></main>
</body></html>
