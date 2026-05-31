<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $itemId = (int)($_POST['item_id'] ?? 0);
    $returnTo = trim($_POST['return_to'] ?? 'dashboard.php');
    if (!preg_match('#^(dashboard\.php|item\.php\?item_id=\d+)$#', $returnTo)) {
        $returnTo = 'dashboard.php';
    }

    $check = $conn->prepare('SELECT id FROM wishlist WHERE user_id = ? AND item_id = ? LIMIT 1');
    $check->bind_param('ii', $userId, $itemId);
    $check->execute();
    if ($check->get_result()->fetch_assoc()) {
        $remove = $conn->prepare('DELETE FROM wishlist WHERE user_id = ? AND item_id = ?');
        $remove->bind_param('ii', $userId, $itemId);
        $remove->execute();
        set_flash('Item removed from your wishlist.');
    } else {
        $add = $conn->prepare('INSERT INTO wishlist (user_id, item_id) SELECT ?, id FROM items WHERE id = ? AND status = \'active\'');
        $add->bind_param('ii', $userId, $itemId);
        $add->execute();
        set_flash('Item saved to your wishlist.');
    }
    redirect($returnTo);
}

redirect('dashboard.php');
