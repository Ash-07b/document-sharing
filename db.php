<?php
// ============================================================
//  db.php — Auto-creates database + all tables on first run
// ============================================================

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'document_sharing');

// 1. Connect without selecting a database so we can CREATE it
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS);

if ($conn->connect_error) {
    die(json_encode(['error' => 'Connection failed: ' . $conn->connect_error]));
}

// 2. Create database if it doesn't exist
$conn->query("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` 
              CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

// 3. Select the database
$conn->select_db(DB_NAME);

// 4. Create USERS table
$conn->query("
    CREATE TABLE IF NOT EXISTS `users` (
        `id`         INT AUTO_INCREMENT PRIMARY KEY,
        `name`       VARCHAR(100)  NOT NULL,
        `email`      VARCHAR(100)  NOT NULL UNIQUE,
        `password`   VARCHAR(255)  NOT NULL,
        `role`       ENUM('user','admin') DEFAULT 'user',
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// ADD ROLE MIGRATION for existing DBs
$conn->query("
    ALTER TABLE `users` 
    ADD COLUMN IF NOT EXISTS `role` ENUM('user','admin') DEFAULT 'user' AFTER `password`
");

// CREATE DEFAULT ADMIN if not exists
$admin_email = 'admin@docshare.com';
$admin_password = password_hash('admin123', PASSWORD_DEFAULT);
$admin_name = 'Admin';

$result = $conn->query("SELECT id FROM users WHERE email = '" . $conn->real_escape_string($admin_email) . "'");
if ($result->num_rows == 0) {
    $ins = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')");
    $ins->bind_param('sss', $admin_name, $admin_email, $admin_password);
    $ins->execute();
    $ins->close();
}

// 5. Create FILES table
$conn->query("
    CREATE TABLE IF NOT EXISTS `files` (
        `id`          INT AUTO_INCREMENT PRIMARY KEY,
        `user_id`     INT          NOT NULL,
        `file_name`   VARCHAR(255) NOT NULL,
        `file_path`   TEXT         NOT NULL,
        `file_size`   INT          DEFAULT 0,
        `file_type`   VARCHAR(100) DEFAULT '',
        `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// 6. Create SHARES table
$conn->query("
    CREATE TABLE IF NOT EXISTS `shares` (
        `id`          INT AUTO_INCREMENT PRIMARY KEY,
        `file_id`     INT          NOT NULL,
        `shared_by`   INT          NOT NULL,
        `shared_with` INT          NOT NULL,
        `permission`  ENUM('view','download') DEFAULT 'view',
        `shared_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (`file_id`)     REFERENCES `files`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`shared_by`)   REFERENCES `users`(`id`) ON DELETE CASCADE,
        FOREIGN KEY (`shared_with`) REFERENCES `users`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Helper: check session auth
function requireLogin() {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

// Helper: check admin role
function requireAdmin() {
    requireLogin();
    if (empty($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
        header('Location: dashboard.php');
        exit;
    }
}
?>
