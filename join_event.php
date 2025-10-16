<?php
session_start();
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/utils/send_email.php"; // optional email utility

// --- Ensure user is logged in ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

$user_id = (int) $_SESSION['user_id'];

// --- Accept both POST & GET for backward compatibility ---
$event_id = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $event_id = isset($_POST['event_id']) ? (int) $_POST['event_id'] : 0;

    // CSRF protection
    if (empty($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $_SESSION['flash_message'] = "Invalid request token.";
        header("Location: dashboard.php");
        exit();
    }
} else {
    $event_id = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;
}

if (!$event_id) {
    $_SESSION['flash_message'] = "Invalid event ID.";
    header("Location: dashboard.php");
    exit();
}

// --- Fetch event details ---
$event_check = $conn->prepare("SELECT id, title, is_paid, price, start_time, location FROM events WHERE id = ?");
$event_check->bind_param("i", $event_id);
$event_check->execute();
$event = $event_check->get_result()->fetch_assoc();
$event_check->close();

if (!$event) {
    $_SESSION['flash_message'] = "Event not found.";
    header("Location: dashboard.php");
    exit();
}

// --- Check if already registered ---
$check = $conn->prepare("SELECT id FROM user_event_registrations WHERE user_id = ? AND event_id = ?");
$check->bind_param("ii", $user_id, $event_id);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    $_SESSION['flash_message'] = "You already joined this event.";
    header("Location: event_detail.php?id=" . $event_id);
    exit();
}
$check->close();

// --- Handle paid or free event ---
if ($event['is_paid']) {
    // Paid → pre-register pending, then redirect to payment
    $insert = $conn->prepare("INSERT INTO user_event_registrations (user_id, event_id, payment_status, registered_at)
                              VALUES (?, ?, 'pending', NOW())");
    $insert->bind_param("ii", $user_id, $event_id);
    $insert->execute();
    $insert->close();

    header("Location: payment.php?event_id=" . $event_id);
    exit();
} else {
    // Free event → immediate confirmation
    $stmt = $conn->prepare("INSERT INTO user_event_registrations (user_id, event_id, registered_at) VALUES (?, ?, NOW())");
    $stmt->bind_param("ii", $user_id, $event_id);

    if ($stmt->execute()) {
        // Fetch user info
        $userStmt = $conn->prepare("SELECT name, email FROM users WHERE id = ?");
        $userStmt->bind_param("i", $user_id);
        $userStmt->execute();
        $user = $userStmt->get_result()->fetch_assoc();
        $userStmt->close();

        // --- Optional confirmation email ---
        $subject = "Event Registration Confirmed – " . htmlspecialchars($event['title']);
        $message = "
          <h2>Hi {$user['name']},</h2>
          <p>🎉 You are successfully registered for <strong>{$event['title']}</strong>.</p>
          <p><b>Date & Time:</b> " . date("M d, Y H:i", strtotime($event['start_time'])) . "<br>
             <b>Location:</b> {$event['location']}</p>
          <p>We look forward to seeing you there!</p>
          <p style='color:#555;'>— EventHub Team</p>
        ";

        if (function_exists('sendEmail')) {
            sendEmail($user['email'], $subject, $message);
        }

        $_SESSION['flash_message'] = "🎉 You have successfully joined this event! A confirmation email has been sent.";
    } else {
        $_SESSION['flash_message'] = "Error joining event: " . htmlspecialchars($conn->error);
    }

    $stmt->close();
    header("Location: event_detail.php?id=" . $event_id);
    exit();
}
?>
