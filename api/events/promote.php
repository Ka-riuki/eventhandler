<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Unauthorized"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
$event_id = intval($data['event_id'] ?? 0);
$start_date = $data['start_date'] ?? '';
$end_date = $data['end_date'] ?? '';
$user_id = $_SESSION['user_id'];

if (!$event_id || !$start_date || !$end_date) {
    echo json_encode(["error" => "Missing required fields"]);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO promotions (event_id, organizer_id, start_date, end_date, payment_status)
    VALUES (?, ?, ?, ?, 'pending')
");
$stmt->bind_param("iiss", $event_id, $user_id, $start_date, $end_date);

if ($stmt->execute()) {
    echo json_encode(["success" => true, "promotion_id" => $stmt->insert_id]);
} else {
    echo json_encode(["error" => $stmt->error]);
}

$stmt->close();
$conn->close();
?>
