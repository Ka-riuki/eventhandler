<?php
session_start();
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/utils/send_email.php"; // for email notifications

// --- AUTH ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

// --- POST + CSRF check ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['flash_message'] = "Invalid request method.";
    header("Location: dashboard.php");
    exit();
}

$csrf_token = $_POST['csrf_token'] ?? '';
if (empty($csrf_token) || $csrf_token !== ($_SESSION['csrf_token'] ?? '')) {
    $_SESSION['flash_message'] = "Invalid CSRF token.";
    header("Location: dashboard.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$event_id = isset($_POST['event_id']) ? (int) $_POST['event_id'] : 0;

if (!$event_id) {
    $_SESSION['flash_message'] = "Invalid event ID.";
    header("Location: dashboard.php");
    exit();
}

// --- Fetch event ---
$stmt = $conn->prepare("SELECT title, start_time, location FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    $_SESSION['flash_message'] = "Event not found.";
    header("Location: dashboard.php");
    exit();
}

// --- Check registration ---
$check = $conn->prepare("SELECT id FROM user_event_registrations WHERE user_id = ? AND event_id = ?");
$check->bind_param("ii", $user_id, $event_id);
$check->execute();
$registered = $check->get_result()->fetch_assoc();
$check->close();

if (!$registered) {
    $_SESSION['flash_message'] = "You are not registered for this event.";
    header("Location: dashboard.php");
    exit();
}

// --- Delete registration ---
$delete = $conn->prepare("DELETE FROM user_event_registrations WHERE user_id = ? AND event_id = ?");
$delete->bind_param("ii", $user_id, $event_id);
$delete->execute();
$delete->close();

// --- Send confirmation email ---
$userStmt = $conn->prepare("SELECT name, email FROM users WHERE id = ?");
$userStmt->bind_param("i", $user_id);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

$subject = "EventHub – Registration Cancelled for " . htmlspecialchars($event['title']);
$message = "
  <h2>Hi {$user['name']},</h2>
  <p>Your registration for <strong>{$event['title']}</strong> has been successfully cancelled.</p>
  <p>
    <b>Date:</b> " . date("M d, Y H:i", strtotime($event['start_time'])) . "<br>
    <b>Location:</b> {$event['location']}
  </p>
  <p>You can re-register anytime from your dashboard.</p>
  <p style='color:#555;'>— EventHub Team</p>
";
sendEmail($user['email'], $subject, $message);

// --- Flash + redirect ---
$_SESSION['flash_message'] = "❌ You have successfully unregistered from '{$event['title']}'. A confirmation email was sent.";
header("Location: dashboard.php");
exit();
?>
