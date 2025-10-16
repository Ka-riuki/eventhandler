<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Unauthorized"]);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$user_role = strtolower($_SESSION['role'] ?? 'attendee');

$data = json_decode(file_get_contents("php://input"), true);
$event_id = (int)($data['id'] ?? 0);

if (!$event_id) {
    echo json_encode(["error" => "Missing event ID"]);
    exit;
}

// Check ownership if organizer
if ($user_role === 'organizer') {
    $stmt = $conn->prepare("SELECT organizer_id FROM events WHERE id = ?");
    $stmt->bind_param("i", $event_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$res || $res['organizer_id'] != $user_id) {
        echo json_encode(["error" => "You are not allowed to delete this event"]);
        exit;
    }
}

// Perform delete
$stmt = $conn->prepare("DELETE FROM events WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $event_id);
$ok = $stmt->execute();
$stmt->close();

echo json_encode($ok ? ["success" => true] : ["error" => "Failed to delete event: " . $conn->error]);
$conn->close();
?>
