<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$userId = (int)$_SESSION['user_id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $update = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
    $update->bind_param('i', $userId);
    $update->execute();
    set_flash('Notifications marked as read.');
    redirect('notifications.php');
}
$statement = $conn->prepare('SELECT message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC');
$statement->bind_param('i', $userId);
$statement->execute();
$notifications = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
$flash = get_flash();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Notifications | RentEase</title><link rel="stylesheet" href="style.css?v=20260528-2"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"></head>
<body><header class="main-header"><nav class="navbar"><a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a><ul class="nav-links"><li><a href="index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li></ul></nav></header>
<main class="simple-page"><div class="section-heading"><div><span class="eyebrow">Your updates</span><h1>Notifications</h1></div><form method="post"><?php echo csrf_field(); ?><button class="text-button">Mark all read</button></form></div><?php if ($flash): ?><div class="alert <?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div><?php endif; ?><div class="notification-list"><?php foreach ($notifications as $note): ?><a class="notification-card <?php echo $note['is_read'] ? '' : 'unread'; ?>" href="<?php echo e($note['link']); ?>"><p><?php echo e($note['message']); ?></p><small><?php echo e(date('d M Y, H:i', strtotime($note['created_at']))); ?></small></a><?php endforeach; ?><?php if (!$notifications): ?><div class="empty-listing"><h3>No notifications</h3><p>Booking and listing updates will appear here.</p></div><?php endif; ?></div></main></body></html>
