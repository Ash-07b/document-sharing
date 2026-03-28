<?php
session_start();
require_once 'db.php';
requireAdmin();

echo "<pre>";
echo "Total users query result: ";
$total_users_result = $conn->query("SELECT COUNT(*) as count FROM users");
var_dump($total_users_result);
if ($total_users_result) {
    $row = $total_users_result->fetch_assoc();
    var_dump($row);
}

echo "\nUsers query: ";
$users_result = $conn->query("SELECT id, name, email, role, created_at FROM users ORDER BY created_at DESC");
var_dump($users_result);
if ($users_result) {
    echo "Num rows: " . $users_result->num_rows . "\n";
}
echo "</pre>";

$users = $users_result;
?>
<h1>Debug</h1>
<p>Check console output above.</p>
