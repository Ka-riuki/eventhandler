<?php
session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.html');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$event_id = isset($_POST['event_id']) ? (int)$_POST['event_id'] : 0;
$csrf = $_POST['csrf_token'] ?? '';

if (!$event_id) {
    $_SESSION['flash_message'] = "Invalid request.";
    header('Location: dashboard.php');
    exit;
}
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    $_SESSION['flash_message'] = "Invalid CSRF token.";
    header('Location: dashboard.php');
    exit;
}

// fetch event + organizer
$stmt = $conn->prepare("SELECT id, title, organizer_id, COALESCE(image_url, '') AS image_url FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    $_SESSION['flash_message'] = "Event not found.";
    header('Location: dashboard.php');
    exit;
}

// allow if user is organizer or admin
$userRole = strtolower($_SESSION['role'] ?? $_SESSION['user_role'] ?? 'attendee');
if ($event['organizer_id'] !== $user_id && $userRole !== 'admin') {
    $_SESSION['flash_message'] = "You don't have permission to delete this event.";
    header('Location: dashboard.php');
    exit;
}

// delete registrations
$stmt = $conn->prepare("DELETE FROM user_event_registrations WHERE event_id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$stmt->close();

// optionally delete other related rows (tickets) if you have tickets table, add deletes there

// delete event
$stmt = $conn->prepare("DELETE FROM events WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$ok = $stmt->affected_rows;
$stmt->close();

// delete local image file if it points to uploads/events/filename
if ($ok && !empty($event['image_url'])) {
    $img = $event['image_url'];
    // if stored as relative path like uploads/events/xxx
    $possible = __DIR__ . '/' . ltrim($img, '/\\');
    if (file_exists($possible)) {
        @unlink($possible);
    }
}

$_SESSION['flash_message'] = $ok ? "Event deleted." : "Delete failed.";
header('Location: dashboard.php');
exit;
