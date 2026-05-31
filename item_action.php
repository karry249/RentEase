<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php#lister-dashboard');
}

verify_csrf();
$itemId = (int)($_POST['item_id'] ?? 0);
$userId = (int)$_SESSION['user_id'];
$action = $_POST['action'] ?? '';

if (in_array($action, ['activate', 'deactivate'], true)) {
    $status = $action === 'activate' ? 'active' : 'inactive';
    $statement = $conn->prepare('UPDATE items SET status = ? WHERE id = ? AND owner_id = ?');
    $statement->bind_param('sii', $status, $itemId, $userId);
    $statement->execute();
    set_flash($status === 'active' ? 'Your listing is live again.' : 'Your listing has been deactivated.');
} elseif ($action === 'delete') {
    $check = $conn->prepare('SELECT id FROM bookings WHERE item_id = ? LIMIT 1');
    $check->bind_param('i', $itemId);
    $check->execute();
    if ($check->get_result()->fetch_assoc()) {
        set_flash('This item has booking history and cannot be deleted. It can be deactivated instead.', 'error');
    } else {
        $statement = $conn->prepare('DELETE FROM items WHERE id = ? AND owner_id = ?');
        $statement->bind_param('ii', $itemId, $userId);
        $statement->execute();
        set_flash('Your listing has been deleted.');
    }
}

redirect('dashboard.php#lister-dashboard');
