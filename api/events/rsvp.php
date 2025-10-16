<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Require login
if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Login required"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
$event_id = intval($data['event_id'] ?? 0);
$user_id = $_SESSION['user_id'];

if (!$event_id) {
    echo json_encode(["error" => "Invalid event"]);
    exit;
}

// Check if already RSVP’d
$check = $conn->prepare("SELECT id FROM rsvps WHERE user_id=? AND event_id=?");
$check->bind_param("ii", $user_id, $event_id);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    echo json_encode(["error" => "You already RSVP’d for this event"]);
    exit;
}
$check->close();

// Add RSVP
$stmt = $conn->prepare("INSERT INTO rsvps (event_id, user_id) VALUES (?, ?)");
$stmt->bind_param("ii", $event_id, $user_id);

if ($stmt->execute()) {
    echo json_encode(["success" => true]);
} else {
    echo json_encode(["error" => $stmt->error]);
}

$stmt->close();
$conn->close();
?>
