<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_current_admin_schema();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $itemId = (int)($_POST['item_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $lookup = $conn->prepare('SELECT owner_id, name FROM items WHERE id = ? LIMIT 1');
    $lookup->bind_param('i', $itemId);
    $lookup->execute();
    $managedItem = $lookup->get_result()->fetch_assoc();

    if ($itemId <= 0 || !in_array($action, ['deactivate', 'delete'], true)) {
        $error = 'Invalid item action.';
    } elseif ($action === 'delete') {
        try {
            $delete = $conn->prepare('DELETE FROM items WHERE id = ?');
            $delete->bind_param('i', $itemId);
            $delete->execute();
            $message = 'The listing has been deleted.';
            if ($managedItem) {
                notify_user((int)$managedItem['owner_id'], 'Your listing "' . $managedItem['name'] . '" was deleted by an administrator.');
            }
        } catch (mysqli_sql_exception $exception) {
            $error = 'Items with booking or review history cannot be deleted. Deactivate this listing instead.';
        }
    } else {
        $newStatus = 'inactive';
        $update = $conn->prepare('UPDATE items SET status = ? WHERE id = ?');
        $update->bind_param('si', $newStatus, $itemId);
        $update->execute();
        $message = 'The listing has been deactivated.';
        if ($managedItem) {
            notify_user((int)$managedItem['owner_id'], 'Your listing "' . $managedItem['name'] . '" is now ' . $newStatus . '.', 'dashboard.php#lister-dashboard');
        }
    }
}

$itemsStatement = $conn->prepare('SELECT i.*, u.name AS owner_name FROM items i LEFT JOIN users u ON u.id = i.owner_id ORDER BY i.created_at DESC');
$itemsStatement->execute();
$items = $itemsStatement->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Items | RentEase Admin</title><link rel="stylesheet" href="../style.css?v=20260528-2">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
<header class="main-header admin-header"><nav class="navbar"><a href="../index.php" class="logo-box"><img src="../assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase Admin</span></a><ul class="nav-links"><li><a href="../index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li><li><a href="users.php">Users</a></li><li><a href="bookings.php">Bookings</a></li><li><a href="reviews.php">Reviews</a></li></ul></nav></header>
<main class="admin-page inner">
    <section class="page-title"><span class="eyebrow">Moderation</span><h1>Rental items</h1><p>Review marketplace items and remove listings that should no longer be public.</p></section>
    <?php if ($message): ?><div class="alert success"><?php echo e($message); ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
    <section class="admin-table-card">
        <div class="responsive-table"><table class="items-table">
            <thead><tr><th>Item</th><th>Owner</th><th>Daily price</th><th>Guarantee</th><th>Status</th><th>Added</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td class="table-item"><img src="<?php echo e(item_image_path($item['image'], '../')); ?>" alt=""><div><strong><?php echo e($item['name']); ?></strong><small><?php echo e($item['description']); ?></small></div></td>
                    <td><?php echo e($item['owner_name'] ?: 'Deleted user'); ?></td>
                    <td>$<?php echo number_format((float)$item['price'], 2); ?>/day</td>
                    <td>$<?php echo number_format((float)$item['security_deposit'], 2); ?></td>
                    <td><span class="status <?php echo e($item['status']); ?>"><?php echo e(ucfirst($item['status'])); ?></span></td>
                    <td><?php echo e(date('d M Y', strtotime($item['created_at']))); ?></td>
                    <td><form class="action-buttons" method="post"><?php echo csrf_field(); ?><input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>"><?php if ($item['status'] !== 'inactive'): ?><button class="muted" name="action" value="deactivate">Deactivate</button><?php endif; ?><button class="danger" name="action" value="delete" data-confirm="Delete this item? This is unavailable when it has booking or review history.">Delete</button></form></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
</main>
<script src="../script.js?v=20260528-2"></script>
</body>
</html>
