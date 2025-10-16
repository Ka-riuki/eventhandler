<?php
// api/events/buy_ticket.php
require_once __DIR__ . '/../../config/db.php';
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok' => false, 'error' => 'Login required']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'error' => 'Use POST']);
    exit;
}

$user_id = $_SESSION['user_id'];
$event_id = (int)($_POST['event_id'] ?? 0);
$qty = max(1, (int)($_POST['qty'] ?? 1));

if (!$event_id) {
    echo json_encode(['ok' => false, 'error' => 'event_id required']);
    exit;
}

// Check event
$stmt = $mysqli->prepare("SELECT is_paid, price FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$stmt->bind_result($is_paid, $price);
if (!$stmt->fetch()) {
    echo json_encode(['ok' => false, 'error' => 'Event not found']);
    exit;
}
$stmt->close();

// Total cost
$total = $qty * (float)$price;

// Ticket creation (placeholder for real payment)
$tokens = [];
$stmt = $mysqli->prepare("INSERT INTO tickets (user_id, event_id, qr_code, status) VALUES (?, ?, ?, 'active')");
for ($i = 0; $i < $qty; $i++) {
    $token = bin2hex(random_bytes(20));
    $tokens[] = $token;
    $stmt->bind_param("iis", $user_id, $event_id, $token);
    $stmt->execute();
}
$stmt->close();

echo json_encode([
    'ok' => true,
    'message' => 'Tickets created (payment placeholder)',
    'tickets' => $tokens,
    'total' => $total
]);
