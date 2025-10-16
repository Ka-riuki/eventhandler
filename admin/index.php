<?php
session_start();
require_once __DIR__ . "/../config/db.php";

// check if logged in and admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.html");
    exit();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Dashboard</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f8; padding: 20px; }
        h1 { text-align: center; }
        .nav { text-align: center; margin-bottom: 20px; }
        .nav a { margin: 0 15px; text-decoration: none; color: #007BFF; }
        .nav a:hover { text-decoration: underline; }
        .card { background: #fff; padding: 20px; margin: 20px auto; max-width: 600px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
    </style>
</head>
<body>
    <h1>Admin Dashboard</h1>
    <div class="nav">
        <a href="users.php">Manage Users</a>
        <a href="events.php">Manage Events</a>
        <a href="promotions.php">Manage Promotions</a>
    </div>
    <div class="card">
        <h3>Welcome, Admin!</h3>
        <p>Use the navigation above to manage the platform.</p>
    </div>
</body>
</html>
