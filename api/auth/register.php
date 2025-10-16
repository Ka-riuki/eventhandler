<?php
header("Content-Type: application/json");
require_once __DIR__ . "/../../config/db.php";

// Get data (either JSON or POST form)
$input = json_decode(file_get_contents("php://input"), true);

$name = $input["name"] ?? ($_POST["name"] ?? "");
$email = $input["email"] ?? ($_POST["email"] ?? "");
$password = $input["password"] ?? ($_POST["password"] ?? "");

// Validate fields
if (empty($name) || empty($email) || empty($password)) {
    echo json_encode(["error" => "Missing fields"]);
    exit;
}

// Hash password
$hashedPassword = password_hash($password, PASSWORD_BCRYPT);

// Insert into DB
$stmt = $conn->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
$stmt->bind_param("sss", $name, $email, $hashedPassword);

if ($stmt->execute()) {
    echo json_encode(["success" => "User registered successfully"]);
} else {
    // Check for duplicate email
    if ($conn->errno === 1062) {
        echo json_encode(["error" => "Email already exists"]);
    } else {
        echo json_encode(["error" => "Database error: " . $conn->error]);
    }
}

$stmt->close();
$conn->close();
?>
