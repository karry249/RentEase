<?php
require_once __DIR__ . '/includes/db.php';

if (is_logged_in()) {
    redirect(is_admin() ? 'admin/dashboard.php' : 'dashboard.php');
}

$error = '';
$email = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } else {
        $statusColumn = column_exists('users', 'status') ? ', status' : '';
        $statement = $conn->prepare('SELECT id, name, email, password, role' . $statusColumn . ' FROM users WHERE email = ? LIMIT 1');
        $statement->bind_param('s', $email);
        $statement->execute();
        $user = $statement->get_result()->fetch_assoc();

        if ($user && ($user['status'] ?? 'active') !== 'active') {
            $error = 'This account is inactive. Please contact the administrator.';
        } elseif ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['role'] = $user['role'];
            redirect($user['role'] === 'admin' ? 'admin/dashboard.php' : 'dashboard.php');
        }

        if ($error === '') {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | RentEase</title>
    <link rel="stylesheet" href="style.css?v=20260528-2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="main-header">
    <nav class="navbar">
        <a href="index.php" class="logo-box"><img src="assets/logo.png" class="logo" alt="RentEase logo"><span>RentEase</span></a>
        <ul class="nav-links">
            <li><a href="index.php">Home</a></li>
            <li><a href="register.php" class="register-btn">Register</a></li>
        </ul>
    </nav>
</header>
<main class="auth-page">
    <section class="auth-panel">
        <div class="form-container">
            <div class="form-icon"><i class="fa-solid fa-lock"></i></div>
            <h1>Welcome back</h1>
            <p class="form-subtitle">Log in to rent and share items sustainably.</p>
            <?php if ($flash): ?>
                <div class="alert <?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert error"><?php echo e($error); ?></div>
            <?php endif; ?>
            <form method="post" novalidate>
                <?php echo csrf_field(); ?>
                <label for="email">Email address</label>
                <input id="email" type="email" name="email" value="<?php echo e($email); ?>" autocomplete="email" required>
                <label for="password">Password</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
                <button type="submit">Log in</button>
            </form>
            <p class="form-links">New to RentEase? <a href="register.php">Create an account</a></p>
        </div>
    </section>
</main>
</body>
</html>
