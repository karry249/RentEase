<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();
require_current_admin_schema();

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $userId = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($userId !== (int)$_SESSION['user_id'] && in_array($action, ['activate', 'deactivate'], true)) {
        $status = $action === 'activate' ? 'active' : 'inactive';
        $update = $conn->prepare("UPDATE users SET status = ? WHERE id = ? AND role <> 'admin'");
        $update->bind_param('si', $status, $userId);
        $update->execute();
        $message = 'User account status updated.';
    }
}

$statement = $conn->prepare(
    'SELECT u.id, u.name, u.email, u.role, u.status, u.created_at,
        (SELECT COUNT(*) FROM items i WHERE i.owner_id = u.id) AS item_count,
        (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS booking_count
     FROM users u ORDER BY u.created_at DESC'
);
$statement->execute();
$users = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Users | RentEase Admin</title><link rel="stylesheet" href="../style.css?v=20260528-2"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"></head>
<body>
<header class="main-header admin-header"><nav class="navbar"><a href="../index.php" class="logo-box"><img src="../assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase Admin</span></a><ul class="nav-links"><li><a href="../index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li><li><a href="products.php">Items</a></li><li><a href="bookings.php">Bookings</a></li><li><a href="reviews.php">Reviews</a></li></ul></nav></header>
<main class="admin-page inner">
    <section class="page-title"><span class="eyebrow">Administration</span><h1>Registered users</h1><p>Manage customer and lister access in one place.</p></section>
    <?php if ($message): ?><div class="alert success"><?php echo e($message); ?></div><?php endif; ?>
    <section class="admin-table-card"><div class="responsive-table"><table>
        <thead><tr><th>User</th><th>Email</th><th>Role</th><th>Status</th><th>Listings</th><th>Bookings</th><th>Joined</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($users as $user): ?>
            <tr>
                <td><?php echo e($user['name']); ?></td><td><?php echo e($user['email']); ?></td>
                <td><span class="status <?php echo e($user['role']); ?>"><?php echo e(ucfirst($user['role'])); ?></span></td>
                <td><span class="status <?php echo e($user['status']); ?>"><?php echo e(ucfirst($user['status'])); ?></span></td>
                <td><?php echo (int)$user['item_count']; ?></td><td><?php echo (int)$user['booking_count']; ?></td><td><?php echo e(date('d M Y', strtotime($user['created_at']))); ?></td>
                <td><?php if ($user['role'] !== 'admin'): ?><form class="action-buttons" method="post"><?php echo csrf_field(); ?><input type="hidden" name="user_id" value="<?php echo (int)$user['id']; ?>"><button class="<?php echo $user['status'] === 'active' ? 'muted' : ''; ?>" name="action" value="<?php echo $user['status'] === 'active' ? 'deactivate' : 'activate'; ?>"><?php echo $user['status'] === 'active' ? 'Deactivate' : 'Activate'; ?></button></form><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div></section>
</main>
</body>
</html>
