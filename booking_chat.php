<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$bookingId = (int)($_POST['booking_id'] ?? $_GET['booking_id'] ?? 0);
$userId = (int)$_SESSION['user_id'];
$statement = $conn->prepare(
    'SELECT b.id, b.status, b.start_date, b.end_date, b.user_id, i.owner_id, i.name, i.image,
            renter.name AS renter_name, owner.name AS owner_name
     FROM bookings b JOIN items i ON i.id = b.item_id
     JOIN users renter ON renter.id = b.user_id
     LEFT JOIN users owner ON owner.id = i.owner_id
     WHERE b.id = ? AND (b.user_id = ? OR i.owner_id = ?) LIMIT 1'
);
$statement->bind_param('iii', $bookingId, $userId, $userId);
$statement->execute();
$booking = $statement->get_result()->fetch_assoc();

if (!$booking) {
    set_flash('That private conversation is unavailable.', 'error');
    redirect('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $text = trim($_POST['message'] ?? '');
    if ($text === '' || strlen($text) > 1000) {
        $error = 'Enter a message of up to 1000 characters.';
    } else {
        $insert = $conn->prepare('INSERT INTO chat_messages (booking_id, sender_id, message) VALUES (?, ?, ?)');
        $insert->bind_param('iis', $bookingId, $userId, $text);
        $insert->execute();
        $recipientId = (int)$booking['user_id'] === $userId ? (int)$booking['owner_id'] : (int)$booking['user_id'];
        notify_user($recipientId, 'New private message about ' . $booking['name'] . '.', 'booking_chat.php?booking_id=' . $bookingId);
        redirect('booking_chat.php?booking_id=' . $bookingId);
    }
}

$messagesStatement = $conn->prepare(
    'SELECT m.message, m.sender_id, m.created_at, u.name AS sender_name
     FROM chat_messages m JOIN users u ON u.id = m.sender_id
     WHERE m.booking_id = ? ORDER BY m.created_at ASC, m.id ASC'
);
$messagesStatement->bind_param('i', $bookingId);
$messagesStatement->execute();
$messages = $messagesStatement->get_result()->fetch_all(MYSQLI_ASSOC);
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Private Conversation | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="chat-page">
<header class="main-header"><nav class="navbar">
    <a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a>
    <ul class="nav-links"><li><a href="dashboard.php">Dashboard</a></li><li><a href="index.php#items">Browse Items</a></li></ul>
</nav></header>
<main class="chat-layout">
    <?php if ($flash): ?><div class="alert <?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div><?php endif; ?>
    <section class="chat-header">
        <img src="<?php echo e(item_image_path($booking['image'])); ?>" alt="<?php echo e($booking['name']); ?>">
        <div>
            <span class="eyebrow">Private Booking Chat</span>
            <h1><?php echo e($booking['name']); ?></h1>
            <p><?php echo e($booking['start_date']); ?> to <?php echo e($booking['end_date']); ?> &middot; <span class="status <?php echo e($booking['status']); ?>"><?php echo e(ucwords(str_replace('_', ' ', $booking['status']))); ?></span></p>
        </div>
        <a class="outline-link" href="dashboard.php">Back to Dashboard</a>
    </section>
    <section class="privacy-banner"><i class="fa-solid fa-shield-halved"></i> Keep communication in RentEase. Phone numbers, emails and private addresses are not shown here.</section>
    <section class="conversation-card">
        <div class="messages-list" aria-live="polite">
            <?php foreach ($messages as $message): ?>
                <article class="chat-message <?php echo (int)$message['sender_id'] === $userId ? 'mine' : ''; ?>">
                    <strong><?php echo e((int)$message['sender_id'] === $userId ? 'You' : $message['sender_name']); ?></strong>
                    <p><?php echo nl2br(e($message['message'])); ?></p>
                    <small><?php echo e(date('d M Y, H:i', strtotime($message['created_at']))); ?></small>
                </article>
            <?php endforeach; ?>
            <?php if (!$messages): ?><div class="chat-empty">No messages yet. Start coordinating safely here.</div><?php endif; ?>
        </div>
        <?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
        <form class="chat-form" method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="booking_id" value="<?php echo (int)$bookingId; ?>">
            <label for="message">Message</label>
            <textarea id="message" name="message" maxlength="1000" placeholder="Write a private message about the rental..." required></textarea>
            <button type="submit"><i class="fa-regular fa-paper-plane"></i> Send Message</button>
        </form>
    </section>
</main>
</body>
</html>
