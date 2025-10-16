<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Unauthorized"]);
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'] ?? 'user';

if ($user_role === 'admin') {
    $sql = "
        SELECT p.id, e.title AS event_title, p.start_date, p.end_date, p.payment_status, u.name AS organizer_name
        FROM promotions p
        LEFT JOIN events e ON p.event_id = e.id
        LEFT JOIN users u ON p.organizer_id = u.id
        ORDER BY p.start_date DESC
    ";
} else {
    $sql = "
        SELECT p.id, e.title AS event_title, p.start_date, p.end_date, p.payment_status
        FROM promotions p
        LEFT JOIN events e ON p.event_id = e.id
        WHERE p.organizer_id = $user_id
        ORDER BY p.start_date DESC
    ";
}

$result = $conn->query($sql);
$promotions = [];
while ($row = $result->fetch_assoc()) {
    $promotions[] = $row;
}

echo json_encode($promotions);
?>
