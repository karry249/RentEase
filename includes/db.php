<?php
/**
 * RentEase application bootstrap.
 * Import database.sql once in phpMyAdmin before opening the application.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax'
    ]);
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$dbHost = '127.0.0.1';
$dbUser = 'root';
$dbPassword = '';
$dbName = 'rentease_db';

try {
    $conn = new mysqli($dbHost, $dbUser, $dbPassword, $dbName);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    http_response_code(500);
    exit('Database connection failed. Import database.sql and check the settings in includes/db.php.');
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect($path)
{
    header('Location: ' . $path);
    exit;
}

function is_logged_in()
{
    return isset($_SESSION['user_id']);
}

function is_admin()
{
    return is_logged_in() && ($_SESSION['role'] ?? '') === 'admin';
}

function require_login($loginPath = 'login.php')
{
    if (!is_logged_in()) {
        set_flash('Please log in to continue.', 'error');
        redirect($loginPath);
    }
}

function require_admin($loginPath = '../login.php')
{
    if (!is_admin()) {
        set_flash('Administrator access is required.', 'error');
        redirect($loginPath);
    }
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf()
{
    $token = $_POST['csrf_token'] ?? '';

    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit('The request could not be verified. Please refresh the page and try again.');
    }
}

function set_flash($message, $type = 'success')
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function get_flash()
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function valid_date($date)
{
    $object = DateTime::createFromFormat('!Y-m-d', $date);
    return $object && $object->format('Y-m-d') === $date ? $object : false;
}

function table_exists($table)
{
    global $conn;
    static $cache = [];

    if (!array_key_exists($table, $cache)) {
        $statement = $conn->prepare(
            'SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
        );
        $statement->bind_param('s', $table);
        $statement->execute();
        $cache[$table] = (int)$statement->get_result()->fetch_assoc()['total'] === 1;
    }

    return $cache[$table];
}

function column_exists($table, $column)
{
    global $conn;
    static $cache = [];
    $key = $table . '.' . $column;

    if (!array_key_exists($key, $cache)) {
        $statement = $conn->prepare(
            'SELECT COUNT(*) AS total FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
        );
        $statement->bind_param('ss', $table, $column);
        $statement->execute();
        $cache[$key] = (int)$statement->get_result()->fetch_assoc()['total'] === 1;
    }

    return $cache[$key];
}

function app_schema_ready()
{
    return table_exists('payments')
        && table_exists('wishlist')
        && table_exists('notifications')
        && table_exists('damage_reports')
        && table_exists('item_locations')
        && table_exists('item_images')
        && table_exists('chat_messages')
        && table_exists('sustainability_tracker')
        && table_exists('booking_status')
        && table_exists('guarantee_charges')
        && table_exists('renter_reviews')
        && column_exists('items', 'security_deposit')
        && column_exists('items', 'replacement_cost')
        && column_exists('items', 'weekly_price')
        && column_exists('items', 'available_from')
        && column_exists('items', 'available_until')
        && column_exists('bookings', 'rental_cost')
        && column_exists('bookings', 'security_amount')
        && column_exists('bookings', 'late_penalty')
        && column_exists('bookings', 'return_condition');
}

function require_current_schema()
{
    if (!app_schema_ready()) {
        set_flash('Database setup is out of date. Import database.sql in phpMyAdmin to enable dashboard features.', 'error');
        redirect('index.php');
    }
}

function require_current_admin_schema()
{
    if (!app_schema_ready()) {
        set_flash('Database setup is out of date. Import database.sql in phpMyAdmin before using administration tools.', 'error');
        redirect('../index.php');
    }
}

function item_image_path($image, $prefix = '')
{
    $default = 'assets/item_placeholder.webp';
    $path = trim((string)$image);

    if ($path === '' || preg_match('#^(https?:)?//#i', $path)) {
        $path = $default;
    }

    $cleanPath = ltrim(str_replace('\\', '/', $path), '/');
    $absolutePath = realpath(__DIR__ . '/../' . $cleanPath);
    $workspace = realpath(__DIR__ . '/..');

    if (!$absolutePath || strpos($absolutePath, $workspace) !== 0 || !is_file($absolutePath)) {
        $cleanPath = $default;
    }

    return $prefix . $cleanPath;
}

function notify_user($userId, $message, $link = 'dashboard.php')
{
    global $conn;

    if ((int)$userId <= 0 || !table_exists('notifications')) {
        return;
    }

    $statement = $conn->prepare('INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)');
    $statement->bind_param('iss', $userId, $message, $link);
    $statement->execute();
}

function waste_avoided_for_category($category)
{
    $weights = [
        'electronics' => 5.0,
        'tools' => 3.0,
        'furniture' => 10.0,
        'outdoors' => 4.0,
        'events' => 2.5,
        'other' => 2.0
    ];
    $key = strtolower(trim((string)$category));
    return $weights[$key] ?? $weights['other'];
}

function record_booking_status($bookingId, $status, $changedBy = null)
{
    global $conn;
    if ((int)$bookingId <= 0 || !table_exists('booking_status')) {
        return;
    }

    $userId = $changedBy === null ? null : (int)$changedBy;
    $statement = $conn->prepare('INSERT INTO booking_status (booking_id, status, changed_by) VALUES (?, ?, ?)');
    $statement->bind_param('isi', $bookingId, $status, $userId);
    $statement->execute();
}

function record_sustainability_impact($bookingId)
{
    global $conn;
    if ((int)$bookingId <= 0 || !table_exists('sustainability_tracker')) {
        return;
    }

    $statement = $conn->prepare(
        'SELECT b.id, b.user_id, i.owner_id, i.category
         FROM bookings b JOIN items i ON i.id = b.item_id WHERE b.id = ? LIMIT 1'
    );
    $statement->bind_param('i', $bookingId);
    $statement->execute();
    $booking = $statement->get_result()->fetch_assoc();
    if (!$booking) {
        return;
    }

    $kilograms = waste_avoided_for_category($booking['category']);
    $insert = $conn->prepare(
        'INSERT IGNORE INTO sustainability_tracker (booking_id, renter_id, owner_id, category, avoided_kg)
         VALUES (?, ?, ?, ?, ?)'
    );
    $insert->bind_param('iiisd', $bookingId, $booking['user_id'], $booking['owner_id'], $booking['category'], $kilograms);
    $insert->execute();
}

function save_uploaded_item_images($fieldName, &$error, $maxImages = 5)
{
    $paths = [];
    if (!isset($_FILES[$fieldName]) || empty($_FILES[$fieldName]['name'])) {
        return $paths;
    }

    $names = (array)$_FILES[$fieldName]['name'];
    $temporaryNames = (array)$_FILES[$fieldName]['tmp_name'];
    $errors = (array)$_FILES[$fieldName]['error'];
    $sizes = (array)$_FILES[$fieldName]['size'];
    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif'
    ];

    if (count(array_filter($names)) > $maxImages) {
        $error = 'Upload up to ' . $maxImages . ' item images only.';
        return [];
    }

    $uploadDirectory = __DIR__ . '/../uploads';
    if (!is_dir($uploadDirectory)) {
        mkdir($uploadDirectory, 0755, true);
    }

    foreach ($names as $index => $name) {
        if ($name === '') {
            continue;
        }
        if (($errors[$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($sizes[$index] ?? 0) > 3 * 1024 * 1024) {
            $error = 'Each image must be no larger than 3 MB.';
            return [];
        }
        $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($fileInfo, $temporaryNames[$index]);
        finfo_close($fileInfo);
        if (!isset($allowedTypes[$mimeType])) {
            $error = 'Upload JPG, PNG, WEBP or GIF images only.';
            return [];
        }
        $fileName = 'item_' . bin2hex(random_bytes(10)) . '.' . $allowedTypes[$mimeType];
        if (!move_uploaded_file($temporaryNames[$index], $uploadDirectory . '/' . $fileName)) {
            $error = 'An item image could not be saved.';
            return [];
        }
        $paths[] = 'uploads/' . $fileName;
    }

    return $paths;
}
