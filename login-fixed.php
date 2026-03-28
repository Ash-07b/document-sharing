<?php
session_start();
require_once 'db.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php'); exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($email && $password) {
        $stmt = $conn->prepare("SELECT id, name, email, password, role FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user   = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']    = $user['id'];
            $_SESSION['user_name']  = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role']  = $user['role'];
            header('Location: dashboard.php'); exit;
        } else {
            $error = 'Invalid email or password.';
        }
    } else {
        $error = 'Please fill in all fields.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — DocShare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="auth-wrapper">
    <!-- Brand panel -->
    <div class="auth-brand">
        <div class="logo">Doc<span>Share</span></div>
        <p>A secure platform for uploading, managing, and sharing your documents with fine-grained permission control.</p>
        <div class="brand-pills">
            <span class="brand-pill">🔒 Encrypted</span>
            <span class="brand-pill">📂 Organised</span>
            <span class="brand-pill">🔗 Shareable</span>
            <span class="brand-pill">⚡ Fast</span>
        </div>
    </div>

    <!-- Form panel -->
    <div class="auth-form-side">
        <div class="auth-box">
            <h2>Welcome back</h2>
            <p class="sub">Sign in to your DocShare account</p>

            <?php if ($error): ?>
                <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" placeholder="you@example.com" required
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="••••••••" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block" style="margin-top:.4rem;">
                    Sign In →
                </button>
            </form>

            <hr class="divider">
            <p class="text-muted text-sm" style="text-align:center;">
                Don't have an account? <a href="register.php">Create one</a>
            </p>
        </div>
    </div>
</div>
</body>
</html>
