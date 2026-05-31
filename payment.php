<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$bookingId = (int)($_POST['booking_id'] ?? $_GET['booking_id'] ?? 0);
$userId = (int)$_SESSION['user_id'];
$error = '';

$checkoutStatement = $conn->prepare(
    "SELECT b.*, i.owner_id, i.name, i.image, i.replacement_cost, i.status AS item_status
     FROM bookings b JOIN items i ON i.id = b.item_id
     WHERE b.id = ? AND b.user_id = ? AND b.status = 'approved' LIMIT 1"
);
$checkoutStatement->bind_param('ii', $bookingId, $userId);
$checkoutStatement->execute();
$checkout = $checkoutStatement->get_result()->fetch_assoc();

if (!$checkout) {
    set_flash('Payment is available after the lister approves your rental request.', 'error');
    redirect('dashboard.php#customer-dashboard');
}

$itemId = (int)$checkout['item_id'];
$item = $checkout;
if ($item['item_status'] !== 'active') {
    set_flash('That item is no longer available.', 'error');
    redirect('dashboard.php#customer-dashboard');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $cardName = trim($_POST['card_name'] ?? '');
    $cardInput = trim($_POST['card_number'] ?? '');
    $cardDigits = str_replace(' ', '', $cardInput);
    $expiry = trim($_POST['expiry'] ?? '');
    $cvv = trim($_POST['cvv'] ?? '');

    if (strlen($cardName) < 2 || strlen($cardName) > 100) {
        $error = 'Enter the name shown on the card.';
    } elseif (!preg_match('/^[0-9 ]+$/', $cardInput) || !preg_match('/^\d{12,16}$/', $cardDigits)) {
        $error = 'Enter a numeric card number containing 12 to 16 digits.';
    } elseif (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $expiry, $matches)) {
        $error = 'Enter expiry in MM/YY format.';
    } elseif (new DateTime('20' . $matches[2] . '-' . $matches[1] . '-01') < new DateTime(date('Y-m-01'))) {
        $error = 'The card expiry date has passed.';
    } elseif (!preg_match('/^\d{3,4}$/', $cvv)) {
        $error = 'Enter a valid CVV.';
    } elseif (!isset($_POST['agreement'])) {
        $error = 'Please agree to the rental terms before payment.';
    } else {
        $startDate = $checkout['start_date'];
        $endDate = $checkout['end_date'];
        $reference = 'RE-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $lastFour = substr($cardDigits, -4);

        try {
            $conn->begin_transaction();
            $lockBooking = $conn->prepare(
                "SELECT b.id, b.status AS booking_status, i.owner_id, i.status AS item_status
                 FROM bookings b JOIN items i ON i.id = b.item_id
                 WHERE b.id = ? AND b.user_id = ? FOR UPDATE"
            );
            $lockBooking->bind_param('ii', $bookingId, $userId);
            $lockBooking->execute();
            $approvedBooking = $lockBooking->get_result()->fetch_assoc();

            if (!$approvedBooking || $approvedBooking['booking_status'] !== 'approved') {
                throw new RuntimeException('This rental request is no longer awaiting payment.');
            }
            if ($approvedBooking['item_status'] !== 'active') {
                throw new RuntimeException('This item is no longer available.');
            }

            $conflict = $conn->prepare(
                "SELECT id FROM bookings WHERE item_id = ? AND id <> ? AND status IN ('active', 'damage_reported')
                 AND start_date <= ? AND end_date >= ? LIMIT 1"
            );
            $conflict->bind_param('iiss', $itemId, $bookingId, $endDate, $startDate);
            $conflict->execute();
            if ($conflict->get_result()->fetch_assoc()) {
                throw new RuntimeException('These dates have just become unavailable. Please select another rental period.');
            }

            $status = 'active';
            $checkoutTotal = (float)$checkout['rental_cost'];
            $confirmBooking = $conn->prepare('UPDATE bookings SET status = ? WHERE id = ? AND user_id = ?');
            $confirmBooking->bind_param('sii', $status, $bookingId, $userId);
            $confirmBooking->execute();

            $paymentStatus = 'successful';
            $payment = $conn->prepare(
                'INSERT INTO payments (booking_id, user_id, amount, payment_reference, card_last_four, status) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $payment->bind_param('iidsss', $bookingId, $userId, $checkoutTotal, $reference, $lastFour, $paymentStatus);
            $payment->execute();
            record_booking_status($bookingId, $status, $userId);
            record_sustainability_impact($bookingId);
            notify_user($userId, 'Your rental for ' . $item['name'] . ' is active.', 'confirmation.php?booking_id=' . $bookingId);
            notify_user((int)$approvedBooking['owner_id'], 'Checkout completed and rental active for ' . $item['name'] . '.', 'dashboard.php#lister-dashboard');
            $conn->commit();
            redirect('confirmation.php?booking_id=' . $bookingId);
        } catch (Throwable $exception) {
            $conn->rollback();
            $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Payment could not be completed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Payment | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header"><nav class="navbar">
    <a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a>
    <ul class="nav-links"><li><a href="index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li></ul>
</nav></header>
<main class="payment-section">
    <nav class="booking-steps payment-progress" aria-label="Booking progress">
        <span class="booking-step complete"><i class="fa-solid fa-check"></i><strong>Request sent</strong></span>
        <span class="booking-step complete"><i class="fa-solid fa-check"></i><strong>Approved</strong></span>
        <span class="booking-step active"><i>3</i><strong>Payment</strong></span>
    </nav>
    <section class="payment-box">
        <div class="form-icon"><i class="fa-solid fa-credit-card"></i></div>
        <span class="eyebrow">Secure Payment</span>
        <h1>Payment Details</h1>
        <p class="booking-note"><i class="fa-solid fa-lock"></i> Full card details and CVV are never displayed or stored after checkout. Only a masked payment reference is retained.</p>
        <?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
        <h2 class="summary-title">Booking Summary</h2>
        <div class="payment-summary">
            <div><span>Item</span><strong><?php echo e($item['name']); ?></strong></div>
            <div><span>Dates</span><strong><?php echo e($checkout['start_date']); ?> to <?php echo e($checkout['end_date']); ?></strong></div>
            <div><span>Duration</span><strong><?php echo (int)$checkout['days']; ?> day(s)</strong></div>
        </div>
        <h2 class="summary-title">Billing Summary</h2>
        <div class="payment-summary billing-summary">
            <div><span>Daily price</span><strong>$<?php echo number_format((float)$checkout['daily_price'], 2); ?></strong></div>
            <div><span>Rental cost</span><strong>$<?php echo number_format((float)$checkout['rental_cost'], 2); ?></strong></div>
            <div class="deposit-row"><span>Refundable Security Deposit</span><strong>$<?php echo number_format((float)$checkout['security_amount'], 2); ?> held separately</strong></div>
            <div class="total"><span>Total charged today</span><strong>$<?php echo number_format((float)$checkout['rental_cost'], 2); ?></strong></div>
        </div>
        <form id="paymentForm" method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="booking_id" value="<?php echo (int)$bookingId; ?>">
            <h2 class="summary-title">Checkout</h2>
            <label for="cardName">Cardholder name</label>
            <input id="cardName" type="text" name="card_name" maxlength="100" autocomplete="cc-name" required>
            <label for="cardNumber">Card number</label>
            <input id="cardNumber" type="text" name="card_number" minlength="12" maxlength="19" inputmode="numeric" autocomplete="cc-number" placeholder="Card number" aria-describedby="cardHelp cardNumberError" pattern="[0-9 ]{12,19}" required>
            <small class="input-help" id="cardHelp">Enter 12 to 16 digits. Spacing is added automatically.</small>
            <span class="inline-error card-error" id="cardNumberError" role="alert"></span>
            <div class="field-row">
                <div><label for="expiry">Expiry</label><input id="expiry" type="text" name="expiry" inputmode="numeric" maxlength="5" placeholder="MM/YY" required></div>
                <div><label for="cvv">CVV</label><input id="cvv" type="password" name="cvv" inputmode="numeric" maxlength="4" placeholder="123" required></div>
            </div>
            <div class="terms-consent">
                <button class="terms-open" type="button" data-modal-open="termsModal"><i class="fa-solid fa-file-shield"></i> Review terms and conditions</button>
                <label class="agreement-check"><input id="agreement" type="checkbox" name="agreement" required><span>I have read and agree to these rental terms and charges.</span></label>
            </div>
            <button id="payButton" type="submit" disabled>Confirm Secure Payment - $<?php echo number_format((float)$checkout['rental_cost'], 2); ?></button>
        </form>
    </section>
</main>
<div class="modal-backdrop" id="termsModal" hidden role="dialog" aria-modal="true" aria-labelledby="termsTitle">
    <section class="terms-modal">
        <button class="modal-close" type="button" data-modal-close aria-label="Close terms"><i class="fa-solid fa-xmark"></i></button>
        <h2 id="termsTitle"><i class="fa-solid fa-file-shield"></i> Terms and Conditions</h2>
        <p>You agree to return the rented item on time and in the condition in which it was received.</p>
        <p>The refundable security deposit of <strong>$<?php echo number_format((float)$checkout['security_amount'], 2); ?></strong> is held separately and is not included in today&apos;s rental payment.</p>
        <p>If the item is damaged, lost or not returned, the lister may confirm the return condition and apply the guarantee amount to the saved masked payment method record. Applicable late charges or replacement cost may also be recorded.</p>
        <button class="modal-accept" type="button" data-modal-close>Close and continue</button>
    </section>
</div>
<script src="script.js?v=20260528-2"></script>
</body>
</html>
