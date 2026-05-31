<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$userId = (int)$_SESSION['user_id'];
$bookingsStatement = $conn->prepare(
    'SELECT b.*, i.id AS item_id, i.name, i.image, p.status AS payment_status,
            COALESCE(gc.amount, 0) AS guarantee_charge, gc.damage_status AS guarantee_damage_status, gc.card_last_four AS guarantee_card_last_four
     FROM bookings b JOIN items i ON i.id = b.item_id LEFT JOIN payments p ON p.booking_id = b.id
     LEFT JOIN guarantee_charges gc ON gc.booking_id = b.id
     WHERE b.user_id = ? ORDER BY b.created_at DESC'
);
$bookingsStatement->bind_param('i', $userId);
$bookingsStatement->execute();
$myBookings = $bookingsStatement->get_result()->fetch_all(MYSQLI_ASSOC);

$itemsStatement = $conn->prepare(
    'SELECT i.*, l.suburb_city FROM items i LEFT JOIN item_locations l ON l.item_id = i.id
     WHERE i.owner_id = ? ORDER BY i.created_at DESC'
);
$itemsStatement->bind_param('i', $userId);
$itemsStatement->execute();
$myItems = $itemsStatement->get_result()->fetch_all(MYSQLI_ASSOC);

$receivedStatement = $conn->prepare(
    'SELECT b.*, i.name AS item_name, u.name AS customer_name,
            COALESCE(gc.amount, 0) AS guarantee_charge, gc.damage_status AS guarantee_damage_status,
            rr.id AS renter_review_id
     FROM bookings b JOIN items i ON i.id = b.item_id JOIN users u ON u.id = b.user_id
     LEFT JOIN guarantee_charges gc ON gc.booking_id = b.id
     LEFT JOIN renter_reviews rr ON rr.booking_id = b.id
     WHERE i.owner_id = ? ORDER BY b.created_at DESC'
);
$receivedStatement->bind_param('i', $userId);
$receivedStatement->execute();
$receivedBookings = $receivedStatement->get_result()->fetch_all(MYSQLI_ASSOC);

$wishCountStatement = $conn->prepare(
    "SELECT COUNT(*) AS total FROM wishlist w JOIN items i ON i.id = w.item_id
     WHERE w.user_id = ? AND i.status = 'active'"
);
$wishCountStatement->bind_param('i', $userId);
$wishCountStatement->execute();
$savedItemsCount = (int)$wishCountStatement->get_result()->fetch_assoc()['total'];

$wishStatement = $conn->prepare(
    "SELECT i.id, i.name, i.price, i.image FROM wishlist w JOIN items i ON i.id = w.item_id
     WHERE w.user_id = ? AND i.status = 'active' ORDER BY w.created_at DESC LIMIT 4"
);
$wishStatement->bind_param('i', $userId);
$wishStatement->execute();
$wishlist = $wishStatement->get_result()->fetch_all(MYSQLI_ASSOC);

$noteStatement = $conn->prepare('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0');
$noteStatement->bind_param('i', $userId);
$noteStatement->execute();
$unreadNotifications = (int)$noteStatement->get_result()->fetch_assoc()['total'];

$activityStatement = $conn->prepare(
    'SELECT message, link, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 4'
);
$activityStatement->bind_param('i', $userId);
$activityStatement->execute();
$recentActivity = $activityStatement->get_result()->fetch_all(MYSQLI_ASSOC);

$feedbackStatement = $conn->prepare(
    'SELECT rr.*, i.name AS item_name, u.name AS owner_name
     FROM renter_reviews rr JOIN bookings b ON b.id = rr.booking_id
     JOIN items i ON i.id = b.item_id JOIN users u ON u.id = rr.owner_id
     WHERE rr.renter_id = ? ORDER BY rr.created_at DESC'
);
$feedbackStatement->bind_param('i', $userId);
$feedbackStatement->execute();
$renterFeedback = $feedbackStatement->get_result()->fetch_all(MYSQLI_ASSOC);

$customerHistory = 0;
$customerPaid = 0.0;
$guaranteeHeld = 0.0;
foreach ($myBookings as $booking) {
    if (in_array($booking['status'], ['active', 'returned', 'damage_reported'], true)) {
        $customerHistory++;
        $customerPaid += (float)$booking['rental_cost'] + (float)$booking['late_penalty'] + (float)$booking['guarantee_charge'];
    }
    if (in_array($booking['status'], ['active', 'damage_reported'], true) && (float)$booking['guarantee_charge'] === 0.0) {
        $guaranteeHeld += (float)$booking['security_amount'];
    }
}
$impactStatement = $conn->prepare(
    'SELECT COUNT(*) AS completed_rentals, COALESCE(SUM(avoided_kg), 0) AS avoided_kg
     FROM sustainability_tracker WHERE renter_id = ?'
);
$impactStatement->bind_param('i', $userId);
$impactStatement->execute();
$impact = $impactStatement->get_result()->fetch_assoc();
$completedRentals = (int)$impact['completed_rentals'];
$impactKg = (float)$impact['avoided_kg'];

$activeListings = 0;
foreach ($myItems as $item) {
    $activeListings += $item['status'] === 'active' ? 1 : 0;
}
$listerEarnings = 0.0;
foreach ($receivedBookings as $received) {
    if (in_array($received['status'], ['active', 'returned', 'damage_reported'], true)) {
        $listerEarnings += (float)$received['rental_cost'] + (float)$received['late_penalty'] + (float)$received['guarantee_charge'];
    }
}
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Dashboard | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="dashboard-page">
<header class="main-header">
    <nav class="navbar">
        <a class="logo-box" href="index.php">
            <img src="assets/logo.png" class="logo" alt="RentEase logo">
            <span>RentEase</span>
        </a>
        <button class="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false">
            <i class="fa-solid fa-bars"></i>
        </button>
        <ul class="nav-links">
            <li><a href="index.php">Home</a></li>
            <li><a href="index.php#items">Browse Items</a></li>
            <li><a href="list_item.php">Add Listing</a></li>
            <li><a href="notifications.php"><i class="fa-regular fa-bell"></i> Notifications<?php echo $unreadNotifications ? ' (' . $unreadNotifications . ')' : ''; ?></a></li>
            <li>
                <form class="nav-form" action="logout.php" method="post">
                    <?php echo csrf_field(); ?>
                    <button class="register-btn" type="submit">Log out</button>
                </form>
            </li>
        </ul>
    </nav>
</header>
<main class="dashboard-main">
    <?php if ($flash): ?>
        <div class="site-alert alert <?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
    <?php endif; ?>

    <section class="dashboard-welcome" aria-labelledby="welcome-heading">
        <div class="welcome-copy">
            <span class="eyebrow">Member Dashboard</span>
            <h1 id="welcome-heading">Welcome to RentEase</h1>
            <p>Hello, <?php echo e($_SESSION['user_name']); ?>. Manage your rentals and shared items in one place.</p>
        </div>
        <div class="dashboard-actions" aria-label="Dashboard actions">
            <a class="dashboard-action rent-action" href="index.php#items">
                <span class="action-icon"><i class="fa-solid fa-magnifying-glass"></i></span>
                <span class="action-copy"><strong>Rent an Item</strong><small>Browse available listings</small></span>
                <i class="fa-solid fa-arrow-right action-arrow" aria-hidden="true"></i>
            </a>
            <a class="dashboard-action list-action" href="list_item.php">
                <span class="action-icon"><i class="fa-solid fa-plus"></i></span>
                <span class="action-copy"><strong>List an Item</strong><small>Share an item and earn</small></span>
                <i class="fa-solid fa-arrow-right action-arrow" aria-hidden="true"></i>
            </a>
        </div>
    </section>

    <section class="dashboard-impact" aria-labelledby="impact-heading">
        <div class="impact-heading">
            <span class="eyebrow">Your Impact</span>
            <h2 id="impact-heading">Sustainability Impact Tracker</h2>
        </div>
        <div class="impact-cards">
            <article class="impact-card">
                <span class="impact-icon"><i class="fa-solid fa-arrows-rotate"></i></span>
                <div>
                    <strong><?php echo $completedRentals; ?></strong>
                    <span class="impact-label">Rentals Completed</span>
                </div>
            </article>
            <article class="impact-card">
                <span class="impact-icon"><i class="fa-solid fa-leaf"></i></span>
                <div>
                    <strong><?php echo number_format($impactKg, 1); ?> kg</strong>
                    <span class="impact-label">Estimated Waste Avoided</span>
                </div>
            </article>
        </div>
    </section>

    <section class="dashboard-activity" aria-labelledby="activity-heading">
        <div class="area-header">
            <div><span class="eyebrow">Updates</span><h2 id="activity-heading">Recent Activity</h2></div>
            <a class="text-link" href="notifications.php">All notifications</a>
        </div>
        <div class="activity-grid">
            <?php foreach ($recentActivity as $activity): ?>
                <a class="activity-card" href="<?php echo e($activity['link'] ?: 'dashboard.php'); ?>">
                    <i class="fa-regular fa-bell"></i>
                    <span><?php echo e($activity['message']); ?><small><?php echo e(date('d M Y, g:i a', strtotime($activity['created_at']))); ?></small></span>
                </a>
            <?php endforeach; ?>
            <?php if (!$recentActivity): ?><p class="activity-empty">Your booking and listing updates will appear here.</p><?php endif; ?>
        </div>
    </section>

    <section class="dashboard-area customer-area" id="customer-dashboard">
        <div class="area-header">
            <div>
                <span class="eyebrow">Customer Area</span>
                <h2>My Rentals</h2>
            </div>
            <a class="area-button" href="index.php#items"><i class="fa-solid fa-magnifying-glass"></i> Browse Items</a>
        </div>

        <div class="dashboard-metrics">
            <article>
                <i class="fa-solid fa-receipt"></i>
                <div><strong><?php echo count($myBookings); ?></strong><span>Bookings Count</span></div>
            </article>
            <article>
                <i class="fa-solid fa-calendar-check"></i>
                <div><strong><?php echo $customerHistory; ?></strong><span>Confirmed / History</span></div>
            </article>
            <article>
                <i class="fa-solid fa-credit-card"></i>
                <div><strong>$<?php echo number_format($customerPaid, 2); ?></strong><span>Total Spent</span></div>
            </article>
            <article>
                <i class="fa-solid fa-shield-halved"></i>
                <div><strong>$<?php echo number_format($guaranteeHeld, 2); ?></strong><span>Guarantee Amount Held</span></div>
            </article>
            <article>
                <i class="fa-solid fa-heart"></i>
                <div><strong><?php echo $savedItemsCount; ?></strong><span>Saved Items</span></div>
            </article>
        </div>

        <div class="booking-list">
            <?php foreach ($myBookings as $booking): ?>
                <article class="booking-row customer-row">
                    <img src="<?php echo e(item_image_path($booking['image'])); ?>" alt="<?php echo e($booking['name']); ?>">
                    <div class="booking-main">
                        <h3><?php echo e($booking['name']); ?></h3>
                        <p><?php echo e($booking['start_date']); ?> to <?php echo e($booking['end_date']); ?> &middot; <?php echo (int)$booking['days']; ?> day(s)</p>
                        <small>
                            <?php if ($booking['status'] === 'pending'): ?>
                                Waiting for lister approval
                            <?php elseif ($booking['status'] === 'approved'): ?>
                                Approved - payment required
                            <?php else: ?>
                                Payment: <?php echo e(ucfirst($booking['payment_status'] ?: 'pending')); ?>
                            <?php endif; ?>
                            &middot; Rental fee $<?php echo number_format((float)$booking['rental_cost'], 2); ?>
                            &middot; Refundable deposit $<?php echo number_format((float)$booking['security_amount'], 2); ?>
                            <?php if ((float)$booking['late_penalty'] > 0): ?>
                                + late fee $<?php echo number_format((float)$booking['late_penalty'], 2); ?>
                            <?php endif; ?>
                            <?php if ((float)$booking['guarantee_charge'] > 0): ?>
                                + charged deposit $<?php echo number_format((float)$booking['guarantee_charge'], 2); ?>
                                (<?php echo e(ucwords(str_replace('_', ' ', $booking['guarantee_damage_status']))); ?>)
                            <?php elseif ($booking['return_condition'] === 'returned_safely'): ?>
                                &middot; Deposit released
                            <?php endif; ?>
                        </small>
                    </div>
                    <strong>$<?php echo number_format((float)$booking['rental_cost'] + (float)$booking['late_penalty'] + (float)$booking['guarantee_charge'], 2); ?></strong>
                    <span class="status <?php echo e($booking['status']); ?>"><?php echo e(ucwords(str_replace('_', ' ', $booking['status']))); ?></span>
                    <div class="row-actions">
                        <?php if ($booking['status'] === 'approved'): ?>
                            <a class="pay-action" href="payment.php?booking_id=<?php echo (int)$booking['id']; ?>">Complete Payment</a>
                        <?php endif; ?>
                        <a href="booking_chat.php?booking_id=<?php echo (int)$booking['id']; ?>">Private Chat</a>
                        <?php if ($booking['status'] === 'returned'): ?>
                            <a href="review.php?item_id=<?php echo (int)$booking['item_id']; ?>">Review</a>
                        <?php endif; ?>
                        <?php if (in_array($booking['status'], ['active', 'returned'], true)): ?>
                            <a href="damage_report.php?booking_id=<?php echo (int)$booking['id']; ?>">Report issue</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if (!$myBookings): ?>
                <div class="empty-listing">
                    <p>No bookings yet. Choose an available community listing to begin.</p>
                    <a href="index.php#items">Explore Items</a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($renterFeedback): ?>
            <div class="feedback-panel">
                <h3 class="panel-title">Private Feedback From Listers</h3>
                <div class="feedback-grid">
                    <?php foreach ($renterFeedback as $feedback): ?>
                        <article class="feedback-card">
                            <div class="rating"><?php echo str_repeat('&#9733;', (int)$feedback['rating']); ?><?php echo str_repeat('&#9734;', 5 - (int)$feedback['rating']); ?></div>
                            <strong><?php echo e($feedback['item_name']); ?> &middot; <?php echo e($feedback['owner_name']); ?></strong>
                            <p><?php echo e($feedback['written_review']); ?></p>
                            <small>Communication: <?php echo e($feedback['behaviour_feedback']); ?></small>
                            <small>Return condition: <?php echo e(ucwords(str_replace('_', ' ', $feedback['return_condition']))); ?></small>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($wishlist): ?>
            <div class="saved-panel">
                <h3 class="panel-title">Saved Items</h3>
                <div class="saved-grid">
                    <?php foreach ($wishlist as $saved): ?>
                        <a href="item.php?item_id=<?php echo (int)$saved['id']; ?>">
                            <img src="<?php echo e(item_image_path($saved['image'])); ?>" alt="<?php echo e($saved['name']); ?>">
                            <span><?php echo e($saved['name']); ?></span>
                            <strong>$<?php echo number_format((float)$saved['price'], 2); ?>/day</strong>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <section class="dashboard-area lister-area" id="lister-dashboard">
        <div class="area-header">
            <div>
                <span class="eyebrow">Lister Area</span>
                <h2>My Shared Items</h2>
            </div>
            <a class="area-button" href="list_item.php"><i class="fa-solid fa-plus"></i> Add Listing</a>
        </div>

        <div class="dashboard-metrics">
            <article>
                <i class="fa-solid fa-box-open"></i>
                <div><strong><?php echo count($myItems); ?></strong><span>Listed Items</span></div>
            </article>
            <article>
                <i class="fa-solid fa-circle-check"></i>
                <div><strong><?php echo $activeListings; ?></strong><span>Active Listings</span></div>
            </article>
            <article>
                <i class="fa-solid fa-calendar-days"></i>
                <div><strong><?php echo count($receivedBookings); ?></strong><span>Bookings Received</span></div>
            </article>
            <article>
                <i class="fa-solid fa-wallet"></i>
                <div><strong>$<?php echo number_format($listerEarnings, 2); ?></strong><span>Rental Earnings</span></div>
            </article>
        </div>

        <div class="lister-columns">
            <div>
                <h3 class="panel-title">My Listings</h3>
                <div class="lister-items">
                    <?php foreach ($myItems as $item): ?>
                        <article class="lister-item">
                            <img src="<?php echo e(item_image_path($item['image'])); ?>" alt="<?php echo e($item['name']); ?>">
                            <div>
                                <span class="status <?php echo e($item['status']); ?>"><?php echo e(ucfirst($item['status'])); ?></span>
                                <h3><?php echo e($item['name']); ?></h3>
                                <p>$<?php echo number_format((float)$item['price'], 2); ?>/day &middot; $<?php echo number_format((float)$item['weekly_price'], 2); ?>/week</p>
                                <?php if (!empty($item['suburb_city'])): ?><small class="listing-location"><i class="fa-solid fa-location-dot"></i> <?php echo e($item['suburb_city']); ?></small><?php endif; ?>
                                <div class="mini-actions">
                                    <a href="edit_item.php?item_id=<?php echo (int)$item['id']; ?>">Edit</a>
                                    <form action="item_action.php" method="post">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>">
                                        <button name="action" value="<?php echo $item['status'] === 'active' ? 'deactivate' : 'activate'; ?>"><?php echo $item['status'] === 'active' ? 'Deactivate' : 'Activate'; ?></button>
                                        <button class="danger-text" name="action" value="delete" data-confirm="Delete this listing?">Delete</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    <?php if (!$myItems): ?>
                        <div class="empty-listing">
                            <p>No listings yet. Start earning from an item you own.</p>
                            <a href="list_item.php">List an Item</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <h3 class="panel-title">Booking Management</h3>
                <div class="request-list">
                    <?php foreach ($receivedBookings as $received): ?>
                        <article class="request-card expanded">
                            <div>
                                <h3><?php echo e($received['item_name']); ?></h3>
                                <p><?php echo e($received['customer_name']); ?> &middot; <?php echo e($received['start_date']); ?> to <?php echo e($received['end_date']); ?></p>
                                <small>
                                    Earn $<?php echo number_format((float)$received['rental_cost'], 2); ?>
                                    <?php if ((float)$received['late_penalty'] > 0): ?>
                                        + $<?php echo number_format((float)$received['late_penalty'], 2); ?> late fee
                                    <?php endif; ?>
                                    <?php if ((float)$received['guarantee_charge'] > 0): ?>
                                        + $<?php echo number_format((float)$received['guarantee_charge'], 2); ?> guarantee charge
                                    <?php endif; ?>
                                </small>
                            </div>
                            <span class="status <?php echo e($received['status']); ?>"><?php echo e(ucwords(str_replace('_', ' ', $received['status']))); ?></span>
                            <a class="chat-link" href="booking_chat.php?booking_id=<?php echo (int)$received['id']; ?>"><i class="fa-regular fa-comment-dots"></i> Private Chat</a>
                            <?php if ($received['status'] === 'pending'): ?>
                                <form class="approval-actions" method="post" action="manage_booking.php">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="booking_id" value="<?php echo (int)$received['id']; ?>">
                                    <button name="action" value="approve"><i class="fa-solid fa-check"></i> Approve</button>
                                    <button class="decline" name="action" value="reject"><i class="fa-solid fa-xmark"></i> Reject</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($received['status'] === 'approved'): ?>
                                <p class="approval-note"><i class="fa-solid fa-clock"></i> Approved - waiting for renter payment.</p>
                                <form class="approval-actions" method="post" action="manage_booking.php">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="booking_id" value="<?php echo (int)$received['id']; ?>">
                                    <button class="decline" name="action" value="cancel">Cancel Request</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($received['status'] === 'active' || $received['status'] === 'damage_reported'): ?>
                                <form class="return-form return-review-form" method="post" action="manage_booking.php" data-guarantee-form data-guarantee-amount="<?php echo e(number_format((float)$received['security_amount'], 2)); ?>">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="booking_id" value="<?php echo (int)$received['id']; ?>">
                                    <input type="date" name="returned_date" required>
                                    <select name="return_condition" required>
                                        <option value="">Return condition</option>
                                        <option value="returned_safely">Returned safely</option>
                                        <option value="minor_damage">Minor damage</option>
                                        <option value="major_damage">Major damage</option>
                                        <option value="lost_item">Lost item</option>
                                    </select>
                                    <label class="charge-confirm"><input type="checkbox" name="confirm_guarantee_charge"> Apply deposit charge for damage or loss</label>
                                    <button name="action" value="complete">Record Outcome</button>
                                    <button class="muted" name="action" value="cancel" formnovalidate>Cancel</button>
                                </form>
                                <a class="text-link" href="damage_report.php?booking_id=<?php echo (int)$received['id']; ?>">Report Damage</a>
                            <?php endif; ?>
                            <?php if ($received['status'] === 'returned'): ?>
                                <p class="approval-note"><i class="fa-solid fa-circle-check"></i> <?php echo e($received['return_condition'] ? ucwords(str_replace('_', ' ', $received['return_condition'])) : 'Returned'); ?><?php if ((float)$received['guarantee_charge'] > 0): ?> &middot; Guarantee charged $<?php echo number_format((float)$received['guarantee_charge'], 2); ?><?php endif; ?></p>
                                <?php if (!$received['renter_review_id']): ?><a class="area-button compact-button" href="renter_review.php?booking_id=<?php echo (int)$received['id']; ?>">Review Renter</a><?php else: ?><span class="review-complete"><i class="fa-solid fa-check"></i> Renter reviewed</span><?php endif; ?>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    <?php if (!$receivedBookings): ?>
                        <div class="empty-listing slim">
                            <p>No bookings received. Customer bookings appear once an active listing is rented.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</main>
<script src="script.js?v=20260528-2"></script>
</body>
</html>
