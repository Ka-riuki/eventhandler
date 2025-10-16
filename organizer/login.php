<?php
session_start();
require_once __DIR__ . "/../config/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT * FROM users WHERE email=? AND role='organizer' LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($user = $result->fetch_assoc()) {
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['name'];
            header("Location: dashboard.php");
            exit();
        } else {
            $error = "❌ Wrong password!";
        }
    } else {
        $error = "❌ Organizer not found!";
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Organizer Login</title>
    <style>
        body { font-family: Arial; background: #f4f6f8; display: flex; height: 100vh; justify-content: center; align-items: center; }
        .login-box { background: #fff; padding: 30px; border-radius: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.2); width: 300px; }
        h2 { text-align: center; }
        input { width: 100%; padding: 10px; margin: 10px 0; border-radius: 6px; border: 1px solid #ddd; }
        button { width: 100%; padding: 10px; background: #28a745; color: #fff; border: none; border-radius: 6px; cursor: pointer; }
        button:hover { background: #218838; }
        p.error { color: red; text-align: center; }
    </style>
</head>
<body>
    <div class="login-box">
        <h2>Organizer Login</h2>
        <?php if ($error): ?><p class="error"><?php = $error ?></p><?php endif; ?>
        <form method="post">
            <input type="email" name="email" placeholder="Organizer Email" required>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit">Login</button>
        </form>
    </div>
</body>
</html>
