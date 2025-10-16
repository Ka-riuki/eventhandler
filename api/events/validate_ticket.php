<?php
// api/events/validate_ticket.php
require_once __DIR__ . '/../../config/db.php';
session_start();
header('Content-Type: application/json');

// Optional: check if user is organizer/admin
// if ($_SESSION['role'] !== 'organizer' && $_SESSION['role'] !== 'admin') { ... }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Use POST']);
    exit;
}

$token = trim($_POST['token'] ?? '');
if (!$token) {
    echo json_encode(['ok' => false, 'error' => 'token required']);
    exit;
}

// Find ticket
$stmt = $mysqli->prepare("SELECT id, status, event_id, user_id FROM tickets WHERE qr_code = ?");
$stmt->bind_param("s", $token);
$stmt->execute();
$stmt->bind_result($id, $status, $event_id, $user_id);
if (!$stmt->fetch()) {
    echo json_encode(['ok' => false, 'error' => 'Ticket not found']);
    exit;
}
$stmt->close();

if ($status !== 'active') {
    echo json_encode(['ok' => false, 'error' => 'Ticket not active', 'status' => $status]);
    exit;
}

// Mark as used
$stmt = $mysqli->prepare("UPDATE tickets SET status = 'used' WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$stmt->close();

echo json_encode(['ok' => true, 'message' => 'Ticket validated', 'ticket_id' => $id, 'event_id' => $event_id, 'user_id' => $user_id]);
