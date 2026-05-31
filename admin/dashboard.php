<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_current_admin_schema();

$counts = [];
foreach (['users', 'items', 'bookings', 'reviews', 'damage_reports'] as $table) {
    $countStatement = $conn->prepare('SELECT COUNT(*) AS total FROM ' . $table);
    $countStatement->execute();
    $counts[$table] = (int)$countStatement->get_result()->fetch_assoc()['total'];
}
$activeStatement = $conn->prepare("SELECT COUNT(*) AS total FROM items WHERE status = 'active'");
$activeStatement->execute();
$activeItems = (int)$activeStatement->get_result()->fetch_assoc()['total'];
$activeRentalStatement = $conn->prepare("SELECT COUNT(*) AS total FROM bookings WHERE status = 'active'");
$activeRentalStatement->execute();
$activeRentals = (int)$activeRentalStatement->get_result()->fetch_assoc()['total'];
$recentStatement = $conn->prepare(
    'SELECT b.id, b.status, b.rental_cost, b.late_penalty, COALESCE(gc.amount, 0) AS guarantee_charge, i.name AS item_name, u.name AS renter
     FROM bookings b JOIN items i ON i.id = b.item_id JOIN users u ON u.id = b.user_id
     LEFT JOIN guarantee_charges gc ON gc.booking_id = b.id
     ORDER BY b.created_at DESC LIMIT 5'
);
$recentStatement->execute();
$recentBookings = $recentStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | RentEase</title>
    <link rel="stylesheet" href="../style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header admin-header">
    <nav class="navbar">
        <a href="../index.php" class="logo-box"><img src="../assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase Admin</span></a>
        <ul class="nav-links">
            <li><a href="../index.php">Home</a></li>
            <li><a href="../index.php#items">Marketplace</a></li>
            <li><form class="nav-form" method="post" action="../logout.php"><?php echo csrf_field(); ?><button type="submit">Log out</button></form></li>
        </ul>
    </nav>
</header>
<main class="admin-page">
    <section class="admin-hero-panel">
        <span class="eyebrow">Administration</span>
        <h1>Marketplace control centre</h1>
        <p>Welcome, <?php echo e($_SESSION['user_name']); ?>. Monitor the RentEase community and booking activity.</p>
    </section>
    <?php if ($flash): ?><div class="alert <?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div><?php endif; ?>
    <section class="admin-metrics">
        <article><i class="fa-solid fa-users"></i><strong><?php echo $counts['users']; ?></strong><span>Users</span></article>
        <article><i class="fa-solid fa-box-open"></i><strong><?php echo $counts['items']; ?></strong><span>Items (<?php echo $activeItems; ?> live)</span></article>
        <article><i class="fa-solid fa-calendar-check"></i><strong><?php echo $counts['bookings']; ?></strong><span>Bookings (<?php echo $activeRentals; ?> active)</span></article>
        <article><i class="fa-solid fa-triangle-exclamation"></i><strong><?php echo $counts['damage_reports']; ?></strong><span>Damage reports</span></article>
    </section>
    <section class="admin-actions">
        <a href="users.php" class="admin-action-card"><i class="fa-solid fa-users"></i><h2>Users</h2><p>View registered members and roles.</p></a>
        <a href="products.php" class="admin-action-card"><i class="fa-solid fa-box-open"></i><h2>Items</h2><p>View or deactivate listings.</p></a>
        <a href="bookings.php" class="admin-action-card"><i class="fa-solid fa-calendar-days"></i><h2>Bookings</h2><p>Track booking and payment progress.</p></a>
        <a href="reviews.php" class="admin-action-card"><i class="fa-solid fa-comments"></i><h2>Reviews</h2><p>Inspect community feedback.</p></a>
        <a href="damage_reports.php" class="admin-action-card"><i class="fa-solid fa-file-circle-exclamation"></i><h2>Reports</h2><p>Resolve damage and security claims.</p></a>
    </section>
    <section class="admin-table-card">
        <div class="section-heading"><h2>Recent bookings</h2><a class="text-link" href="bookings.php">View all</a></div>
        <div class="responsive-table">
            <table>
                <thead><tr><th>Booking</th><th>Item</th><th>Renter</th><th>Payable total</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($recentBookings as $booking): ?>
                    <tr><td>#<?php echo (int)$booking['id']; ?></td><td><?php echo e($booking['item_name']); ?></td><td><?php echo e($booking['renter']); ?></td><td>$<?php echo number_format((float)$booking['rental_cost'] + (float)$booking['late_penalty'] + (float)$booking['guarantee_charge'], 2); ?></td><td><span class="status <?php echo e($booking['status']); ?>"><?php echo e(ucwords(str_replace('_', ' ', $booking['status']))); ?></span></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>
