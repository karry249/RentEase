<?php
require_once __DIR__ . '/includes/db.php';

if (is_logged_in()) {
    redirect(is_admin() ? 'admin/dashboard.php' : 'dashboard.php');
}

$error = '';
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (strlen($name) < 2 || strlen($name) > 100) {
        $error = 'Your name must contain between 2 and 100 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Choose a password with at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        $check = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->bind_param('s', $email);
        $check->execute();

        if ($check->get_result()->fetch_assoc()) {
            $error = 'That email is already registered. Please log in.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $role = 'user';
            $insert = $conn->prepare('INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)');
            $insert->bind_param('ssss', $name, $email, $hash, $role);
            $insert->execute();

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$conn->insert_id;
            $_SESSION['user_name'] = $name;
            $_SESSION['role'] = 'user';
            redirect('dashboard.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | RentEase</title>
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
            <li><a href="login.php">Log in</a></li>
        </ul>
    </nav>
</header>
<main class="auth-page">
    <section class="auth-panel">
        <div class="form-container">
            <div class="form-icon"><i class="fa-solid fa-user-plus"></i></div>
            <h1>Create account</h1>
            <p class="form-subtitle">Join the community marketplace in minutes.</p>
            <?php if ($error): ?>
                <div class="alert error"><?php echo e($error); ?></div>
            <?php endif; ?>
            <form method="post" novalidate>
                <?php echo csrf_field(); ?>
                <label for="name">Full name</label>
                <input id="name" type="text" name="name" value="<?php echo e($name); ?>" maxlength="100" autocomplete="name" required>
                <label for="email">Email address</label>
                <input id="email" type="email" name="email" value="<?php echo e($email); ?>" maxlength="190" autocomplete="email" required>
                <label for="password">Password</label>
                <input id="password" type="password" name="password" minlength="8" autocomplete="new-password" required>
                <label for="confirm_password">Confirm password</label>
                <input id="confirm_password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                <button type="submit">Create account</button>
            </form>
            <p class="form-links">Already registered? <a href="login.php">Log in</a></p>
        </div>
    </section>
</main>
</body>
</html>
