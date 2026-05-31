<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_current_admin_schema();

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($action === 'cancel') {
        $lookup = $conn->prepare('SELECT b.user_id, i.name FROM bookings b JOIN items i ON i.id = b.item_id WHERE b.id = ? LIMIT 1');
        $lookup->bind_param('i', $bookingId);
        $lookup->execute();
        $cancelledBooking = $lookup->get_result()->fetch_assoc();
        $status = 'cancelled';
        $update = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ? AND status = 'active'");
        $update->bind_param('si', $status, $bookingId);
        $update->execute();
        if ($update->affected_rows > 0) {
            record_booking_status($bookingId, $status, (int)$_SESSION['user_id']);
        }
        $message = 'Booking status updated.';
        if ($cancelledBooking) {
            notify_user((int)$cancelledBooking['user_id'], 'An administrator cancelled your booking for ' . $cancelledBooking['name'] . '.', 'dashboard.php');
        }
    }
}
$statement = $conn->prepare(
    'SELECT b.*, i.name AS item_name, u.name AS renter, p.payment_reference, COALESCE(gc.amount, 0) AS guarantee_charge
     FROM bookings b JOIN items i ON i.id = b.item_id JOIN users u ON u.id = b.user_id
     LEFT JOIN payments p ON p.booking_id = b.id LEFT JOIN guarantee_charges gc ON gc.booking_id = b.id ORDER BY b.created_at DESC'
);
$statement->execute();
$bookings = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Bookings | RentEase Admin</title><link rel="stylesheet" href="../style.css?v=20260528-2"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"></head>
<body><header class="main-header admin-header"><nav class="navbar"><a href="../index.php" class="logo-box"><img src="../assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase Admin</span></a><ul class="nav-links"><li><a href="../index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li><li><a href="users.php">Users</a></li><li><a href="products.php">Items</a></li><li><a href="reviews.php">Reviews</a></li><li><a href="damage_reports.php">Reports</a></li></ul></nav></header>
<main class="admin-page inner"><section class="page-title"><span class="eyebrow">Transactions</span><h1>Bookings</h1><p>View rental status, penalties and secure payment references.</p></section><?php if ($message): ?><div class="alert success"><?php echo e($message); ?></div><?php endif; ?><section class="admin-table-card"><div class="responsive-table"><table>
<thead><tr><th>ID</th><th>Item</th><th>Renter</th><th>Dates</th><th>Rental</th><th>Refundable Deposit</th><th>Applied Charge</th><th>Penalty</th><th>Return Condition</th><th>Status</th><th>Payment</th><th>Action</th></tr></thead><tbody>
<?php foreach ($bookings as $booking): ?><tr><td>#<?php echo (int)$booking['id']; ?></td><td><?php echo e($booking['item_name']); ?></td><td><?php echo e($booking['renter']); ?></td><td><?php echo e($booking['start_date']); ?><br><small>to <?php echo e($booking['end_date']); ?></small></td><td>$<?php echo number_format((float)$booking['rental_cost'], 2); ?></td><td>$<?php echo number_format((float)$booking['security_amount'], 2); ?></td><td>$<?php echo number_format((float)$booking['guarantee_charge'], 2); ?></td><td>$<?php echo number_format((float)$booking['late_penalty'], 2); ?></td><td><?php echo e($booking['return_condition'] ? ucwords(str_replace('_', ' ', $booking['return_condition'])) : 'Pending'); ?></td><td><span class="status <?php echo e($booking['status']); ?>"><?php echo e(ucwords(str_replace('_', ' ', $booking['status']))); ?></span></td><td><?php echo e($booking['payment_reference'] ?: 'N/A'); ?></td><td><?php if ($booking['status'] === 'active'): ?><form class="action-buttons" method="post"><?php echo csrf_field(); ?><input type="hidden" name="booking_id" value="<?php echo (int)$booking['id']; ?>"><button class="muted" name="action" value="cancel">Cancel</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section></main></body></html>
