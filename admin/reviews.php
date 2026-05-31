<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_current_admin_schema();
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $reviewId = (int)($_POST['review_id'] ?? 0);
    $delete = $conn->prepare('DELETE FROM reviews WHERE id = ?');
    $delete->bind_param('i', $reviewId);
    $delete->execute();
    $message = 'Review removed.';
}
$statement = $conn->prepare(
    'SELECT r.id, r.rating, r.comment, r.created_at, i.name AS item_name, u.name AS reviewer
     FROM reviews r JOIN items i ON i.id = r.item_id JOIN users u ON u.id = r.user_id ORDER BY r.created_at DESC'
);
$statement->execute();
$reviews = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Reviews | RentEase Admin</title><link rel="stylesheet" href="../style.css?v=20260528-2"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"></head>
<body><header class="main-header admin-header"><nav class="navbar"><a href="../index.php" class="logo-box"><img src="../assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase Admin</span></a><ul class="nav-links"><li><a href="../index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li><li><a href="users.php">Users</a></li><li><a href="products.php">Items</a></li><li><a href="bookings.php">Bookings</a></li><li><a href="damage_reports.php">Reports</a></li></ul></nav></header>
<main class="admin-page inner"><section class="page-title"><span class="eyebrow">Trust and feedback</span><h1>Reviews</h1><p>Moderate community feedback where required.</p></section><?php if ($message): ?><div class="alert success"><?php echo e($message); ?></div><?php endif; ?><section class="admin-table-card"><div class="responsive-table"><table><thead><tr><th>Item</th><th>Reviewer</th><th>Rating</th><th>Comment</th><th>Submitted</th><th>Action</th></tr></thead><tbody><?php foreach ($reviews as $review): ?><tr><td><?php echo e($review['item_name']); ?></td><td><?php echo e($review['reviewer']); ?></td><td class="rating"><?php echo str_repeat('&#9733;', (int)$review['rating']); ?><?php echo str_repeat('&#9734;', 5 - (int)$review['rating']); ?></td><td class="comment-cell"><?php echo e($review['comment']); ?></td><td><?php echo e(date('d M Y', strtotime($review['created_at']))); ?></td><td><form class="action-buttons" method="post"><?php echo csrf_field(); ?><input type="hidden" name="review_id" value="<?php echo (int)$review['id']; ?>"><button class="danger" type="submit" data-confirm="Delete this review?">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div></section></main><script src="../script.js?v=20260528-2"></script></body></html>
