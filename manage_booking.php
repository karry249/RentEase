<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php#lister-dashboard');
}
verify_csrf();

$bookingId = (int)($_POST['booking_id'] ?? 0);
$ownerId = (int)$_SESSION['user_id'];
$action = $_POST['action'] ?? '';
$statement = $conn->prepare(
    'SELECT b.*, i.name, i.owner_id, i.status AS item_status FROM bookings b JOIN items i ON i.id = b.item_id WHERE b.id = ? AND i.owner_id = ? LIMIT 1'
);
$statement->bind_param('ii', $bookingId, $ownerId);
$statement->execute();
$booking = $statement->get_result()->fetch_assoc();
if (!$booking) {
    set_flash('Booking request not found.', 'error');
    redirect('dashboard.php#lister-dashboard');
}

if ($action === 'approve' && $booking['status'] === 'pending' && $booking['item_status'] !== 'active') {
    set_flash('Activate this listing before approving a rental request.', 'error');
} elseif ($action === 'approve' && $booking['status'] === 'pending') {
    $status = 'approved';
    $update = $conn->prepare('UPDATE bookings SET status = ? WHERE id = ?');
    $update->bind_param('si', $status, $bookingId);
    $update->execute();
    record_booking_status($bookingId, $status, $ownerId);
    notify_user((int)$booking['user_id'], 'Your request for ' . $booking['name'] . ' was approved. Complete checkout to begin your rental.', 'payment.php?booking_id=' . $bookingId);
    set_flash('Rental request approved. The renter can now complete payment.');
} elseif ($action === 'reject' && $booking['status'] === 'pending') {
    $status = 'rejected';
    $update = $conn->prepare('UPDATE bookings SET status = ? WHERE id = ?');
    $update->bind_param('si', $status, $bookingId);
    $update->execute();
    record_booking_status($bookingId, $status, $ownerId);
    notify_user((int)$booking['user_id'], 'Your request for ' . $booking['name'] . ' was not accepted by the lister.', 'dashboard.php#customer-dashboard');
    set_flash('Rental request rejected.');
} elseif ($action === 'complete' && in_array($booking['status'], ['active', 'damage_reported'], true)) {
    $returnedDate = $_POST['returned_date'] ?? '';
    $returnCondition = $_POST['return_condition'] ?? '';
    $conditionLabels = [
        'returned_safely' => 'Returned safely',
        'minor_damage' => 'Minor damage',
        'major_damage' => 'Major damage',
        'lost_item' => 'Lost item'
    ];
    $returned = valid_date($returnedDate);
    $due = valid_date($booking['end_date']);
    if (!$returned) {
        set_flash('Choose the actual return date.', 'error');
    } elseif (!isset($conditionLabels[$returnCondition])) {
        set_flash('Select the item return condition.', 'error');
    } elseif ($returnCondition !== 'returned_safely' && !isset($_POST['confirm_guarantee_charge'])) {
        set_flash('Confirm the refundable security deposit charge before recording damage or loss.', 'error');
    } else {
        $lateDays = $returned > $due ? (int)$due->diff($returned)->days : 0;
        $penalty = $lateDays * (float)$booking['late_fee_per_day'];
        $status = 'returned';
        try {
            $conn->begin_transaction();
            $update = $conn->prepare('UPDATE bookings SET returned_date = ?, late_days = ?, late_penalty = ?, return_condition = ?, status = ? WHERE id = ?');
            $update->bind_param('sidssi', $returnedDate, $lateDays, $penalty, $returnCondition, $status, $bookingId);
            $update->execute();

            $chargeMessage = '';
            if ($returnCondition !== 'returned_safely') {
                $paymentStatement = $conn->prepare(
                    'SELECT id, payment_reference, card_last_four FROM payments WHERE booking_id = ? AND status = ? LIMIT 1'
                );
                $paymentStatus = 'successful';
                $paymentStatement->bind_param('is', $bookingId, $paymentStatus);
                $paymentStatement->execute();
                $payment = $paymentStatement->get_result()->fetch_assoc();
                if (!$payment) {
                    throw new RuntimeException('No completed payment method is available for the guarantee charge.');
                }
                $chargeAmount = (float)$booking['security_amount'];
                $charge = $conn->prepare(
                    'INSERT INTO guarantee_charges (booking_id, payment_id, charged_by, damage_status, amount, payment_reference, card_last_four)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $charge->bind_param('iiisdss', $bookingId, $payment['id'], $ownerId, $returnCondition, $chargeAmount, $payment['payment_reference'], $payment['card_last_four']);
                $charge->execute();
                record_booking_status($bookingId, 'guarantee_charge_applied', $ownerId);
                $chargeMessage = ' A guarantee charge of $' . number_format($chargeAmount, 2) . ' was applied for ' . strtolower($conditionLabels[$returnCondition]) . '.';
            }
            record_booking_status($bookingId, $status, $ownerId);
            $conn->commit();

            $message = $lateDays > 0
                ? 'Return recorded with a late fee of $' . number_format($penalty, 2) . '.'
                : 'Return recorded as ' . strtolower($conditionLabels[$returnCondition]) . '.';
            notify_user((int)$booking['user_id'], $message . $chargeMessage, 'dashboard.php#customer-dashboard');
            set_flash('Return outcome recorded successfully.' . $chargeMessage);
        } catch (Throwable $exception) {
            $conn->rollback();
            $errorText = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Return outcome could not be recorded. A guarantee charge may already exist.';
            set_flash($errorText, 'error');
        }
    }
} elseif ($action === 'cancel' && in_array($booking['status'], ['approved', 'active'], true)) {
    $status = 'cancelled';
    $update = $conn->prepare('UPDATE bookings SET status = ? WHERE id = ?');
    $update->bind_param('si', $status, $bookingId);
    $update->execute();
    record_booking_status($bookingId, $status, $ownerId);
    notify_user((int)$booking['user_id'], 'Your rental for ' . $booking['name'] . ' was cancelled by the lister.', 'dashboard.php#customer-dashboard');
    set_flash('Rental cancelled.');
}

redirect('dashboard.php#lister-dashboard');
