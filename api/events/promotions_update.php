<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Unauthorized"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
$action = $data['action'] ?? '';
$id = intval($data['id'] ?? 0);

if (!$id || !$action) {
    echo json_encode(["error" => "Invalid request"]);
    exit;
}

if ($action === 'mark_paid') {
    $stmt = $conn->prepare("UPDATE promotions SET payment_status='paid' WHERE id=?");
    $stmt->bind_param("i", $id);
} elseif ($action === 'delete') {
    $stmt = $conn->prepare("DELETE FROM promotions WHERE id=?");
    $stmt->bind_param("i", $id);
} else {
    echo json_encode(["error" => "Unknown action"]);
    exit;
}

if ($stmt->execute()) {
    echo json_encode(["success" => true]);
} else {
    echo json_encode(["error" => $stmt->error]);
}

$stmt->close();
$conn->close();
?>
