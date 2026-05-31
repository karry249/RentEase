<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_current_admin_schema();
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $reportId = (int)($_POST['report_id'] ?? 0);
    $status = $_POST['action'] === 'resolve' ? 'resolved' : 'reviewing';
    $amount = filter_var($_POST['charge_amount'] ?? 0, FILTER_VALIDATE_FLOAT);
    $amount = $amount === false || $amount < 0 ? 0 : $amount;
    $limitStatement = $conn->prepare(
        'SELECT i.replacement_cost FROM damage_reports d JOIN bookings b ON b.id = d.booking_id JOIN items i ON i.id = b.item_id WHERE d.id = ? LIMIT 1'
    );
    $limitStatement->bind_param('i', $reportId);
    $limitStatement->execute();
    $limit = $limitStatement->get_result()->fetch_assoc();
    if ($limit) {
        $amount = min($amount, (float)$limit['replacement_cost']);
    }
    $update = $conn->prepare('UPDATE damage_reports SET status = ?, charge_amount = ? WHERE id = ?');
    $update->bind_param('sdi', $status, $amount, $reportId);
    $update->execute();
    $message = 'Damage report updated.';
}
$statement = $conn->prepare(
    'SELECT d.*, b.item_id, i.name AS item_name, u.name AS reporter
     FROM damage_reports d JOIN bookings b ON b.id = d.booking_id JOIN items i ON i.id = b.item_id JOIN users u ON u.id = d.reported_by
     ORDER BY d.created_at DESC'
);
$statement->execute();
$reports = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Damage Reports | RentEase Admin</title><link rel="stylesheet" href="../style.css?v=20260528-2"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"></head><body>
<header class="main-header admin-header"><nav class="navbar"><a href="../index.php" class="logo-box"><img src="../assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase Admin</span></a><ul class="nav-links"><li><a href="../index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li><li><a href="bookings.php">Bookings</a></li><li><a href="reviews.php">Reviews</a></li></ul></nav></header>
<main class="admin-page inner"><section class="page-title"><span class="eyebrow">Claims</span><h1>Damage reports</h1><p>Review submitted evidence. Deposit charges are applied only by the lister from booking management.</p></section><?php if ($message): ?><div class="alert success"><?php echo e($message); ?></div><?php endif; ?><section class="admin-table-card"><div class="responsive-table"><table><thead><tr><th>Booking</th><th>Item</th><th>Reporter</th><th>Description</th><th>Assessment</th><th>Status</th><th>Action</th></tr></thead><tbody><?php foreach ($reports as $report): ?><tr><td>#<?php echo (int)$report['booking_id']; ?></td><td><?php echo e($report['item_name']); ?></td><td><?php echo e($report['reporter']); ?></td><td class="comment-cell"><?php echo e($report['description']); ?></td><td>$<?php echo number_format((float)$report['charge_amount'], 2); ?></td><td><span class="status <?php echo e($report['status']); ?>"><?php echo e(ucfirst($report['status'])); ?></span></td><td><form class="action-buttons report-actions" method="post"><?php echo csrf_field(); ?><input type="hidden" name="report_id" value="<?php echo (int)$report['id']; ?>"><input type="number" name="charge_amount" min="0" step="0.01" value="<?php echo e($report['charge_amount']); ?>"><button name="action" value="review">Review</button><button name="action" value="resolve">Resolve</button></form></td></tr><?php endforeach; ?><?php if (!$reports): ?><tr><td colspan="7">No damage reports submitted.</td></tr><?php endif; ?></tbody></table></div></section></main></body></html>
