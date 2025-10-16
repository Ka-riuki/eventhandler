<?php
session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.html');
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
if (!$event_id) {
    die('Missing event_id');
}

// check event and permission
$stmt = $conn->prepare("SELECT id, title, organizer_id FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$ev = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$ev) die('Event not found');

$userRole = strtolower($_SESSION['role'] ?? $_SESSION['user_role'] ?? 'attendee');
if ($ev['organizer_id'] !== $user_id && $userRole !== 'admin') {
    die('Not authorized');
}

// query attendees
$stmt = $conn->prepare("
    SELECT u.id AS user_id, u.name, u.email, u.created_at, uer.registered_at
    FROM user_event_registrations uer
    JOIN users u ON uer.user_id = u.id
    WHERE uer.event_id = ?
    ORDER BY uer.registered_at ASC
");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$res = $stmt->get_result();

// CSV headers
$fname = 'attendees_event_' . $event_id . '_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $fname . '"');

$out = fopen('php://output', 'w');
// header row
fputcsv($out, ['user_id','name','email','registered_at','user_created_at']);

while ($row = $res->fetch_assoc()) {
    fputcsv($out, [
        $row['user_id'],
        $row['name'],
        $row['email'],
        $row['registered_at'],
        $row['created_at']
    ]);
}
fclose($out);
$stmt->close();
exit;
