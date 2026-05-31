<?php
require_once __DIR__ . '/includes/db.php';
require_login();
require_current_schema();

$bookingId = (int)($_POST['booking_id'] ?? $_GET['booking_id'] ?? 0);
$userId = (int)$_SESSION['user_id'];
$statement = $conn->prepare(
    'SELECT b.id, b.user_id, b.security_amount, b.status, i.name, i.owner_id, i.replacement_cost
     FROM bookings b JOIN items i ON i.id = b.item_id
     WHERE b.id = ? AND (b.user_id = ? OR i.owner_id = ?) LIMIT 1'
);
$statement->bind_param('iii', $bookingId, $userId, $userId);
$statement->execute();
$booking = $statement->get_result()->fetch_assoc();
if (!$booking) {
    set_flash('You cannot report damage for that booking.', 'error');
    redirect('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $description = trim($_POST['description'] ?? '');
    $evidencePath = null;
    if (strlen($description) < 15 || strlen($description) > 1500) {
        $error = 'Describe the incident in at least 15 characters.';
    } elseif (!empty($_FILES['evidence_image']['name'])) {
        $file = $_FILES['evidence_image'];
        $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 3 * 1024 * 1024) {
            $error = 'Evidence images must be no larger than 3 MB.';
        } else {
            $info = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($info, $file['tmp_name']);
            finfo_close($info);
            if (!isset($allowedTypes[$mime])) {
                $error = 'Evidence must be a JPG, PNG or WEBP image.';
            } else {
                if (!is_dir(__DIR__ . '/uploads')) {
                    mkdir(__DIR__ . '/uploads', 0755, true);
                }
                $fileName = 'damage_' . bin2hex(random_bytes(10)) . '.' . $allowedTypes[$mime];
                if (move_uploaded_file($file['tmp_name'], __DIR__ . '/uploads/' . $fileName)) {
                    $evidencePath = 'uploads/' . $fileName;
                } else {
                    $error = 'Evidence image could not be saved.';
                }
            }
        }
    }

    if ($error === '') {
        $chargeAmount = 0.0;
        $insert = $conn->prepare(
            'INSERT INTO damage_reports (booking_id, reported_by, description, evidence_image, charge_amount) VALUES (?, ?, ?, ?, ?)'
        );
        $insert->bind_param('iissd', $bookingId, $userId, $description, $evidencePath, $chargeAmount);
        $insert->execute();
        $status = 'damage_reported';
        $update = $conn->prepare('UPDATE bookings SET status = ? WHERE id = ?');
        $update->bind_param('si', $status, $bookingId);
        $update->execute();
        record_booking_status($bookingId, $status, $userId);
        notify_user((int)$booking['user_id'], 'A damage report has been created for ' . $booking['name'] . '.', 'dashboard.php');
        notify_user((int)$booking['owner_id'], 'A damage report requires review for ' . $booking['name'] . '.', 'dashboard.php#lister-dashboard');
        set_flash('Damage report submitted for administrator review.');
        redirect('dashboard.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Report Damage | RentEase</title><link rel="stylesheet" href="style.css?v=20260528-2"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"></head>
<body><header class="main-header"><nav class="navbar"><a class="logo-box" href="index.php"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a><ul class="nav-links"><li><a href="index.php">Home</a></li><li><a href="dashboard.php">Dashboard</a></li></ul></nav></header>
<main class="auth-page"><section class="auth-panel"><div class="form-container"><h1>Damage report</h1><p class="form-subtitle"><?php echo e($booking['name']); ?> booking #<?php echo (int)$booking['id']; ?></p><?php if ($error): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?><div class="terms-box"><p>This records an incident for review. The refundable security deposit of <strong>$<?php echo number_format((float)$booking['security_amount'], 2); ?></strong> is charged only if the lister confirms a damage or loss outcome.</p></div><form method="post" enctype="multipart/form-data"><?php echo csrf_field(); ?><input type="hidden" name="booking_id" value="<?php echo (int)$booking['id']; ?>"><label for="description">What happened?</label><textarea id="description" name="description" maxlength="1500" required></textarea><label for="evidence">Evidence image (optional)</label><input id="evidence" name="evidence_image" type="file" accept=".jpg,.jpeg,.png,.webp"><button type="submit">Submit report</button></form></div></section></main></body></html>
