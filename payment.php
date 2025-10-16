<?php
session_start();
require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/utils/send_email.php"; // for email receipts

if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

$user_id  = (int) $_SESSION['user_id'];
$event_id = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;

if (!$event_id) {
    $_SESSION['flash_message'] = "Invalid event ID.";
    header("Location: dashboard.php");
    exit();
}

// Fetch event info
$stmt = $conn->prepare("SELECT title, price, start_time, location FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    $_SESSION['flash_message'] = "Event not found.";
    header("Location: dashboard.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Simulate payment success
    $update = $conn->prepare("UPDATE user_event_registrations 
                              SET payment_status = 'paid', paid_at = NOW() 
                              WHERE user_id = ? AND event_id = ?");
    $update->bind_param("ii", $user_id, $event_id);
    $update->execute();
    $update->close();

    // Fetch user details
    $userStmt = $conn->prepare("SELECT name, email FROM users WHERE id = ?");
    $userStmt->bind_param("i", $user_id);
    $userStmt->execute();
    $user = $userStmt->get_result()->fetch_assoc();
    $userStmt->close();

    // Send payment confirmation email
    $subject = "Payment Confirmation – " . htmlspecialchars($event['title']);
    $message = "
      <h2>Hi {$user['name']},</h2>
      <p>✅ Your payment for <strong>{$event['title']}</strong> has been received successfully.</p>
      <p><b>Amount:</b> KES " . number_format($event['price'], 2) . "<br>
         <b>Event Date:</b> " . date("M d, Y H:i", strtotime($event['start_time'])) . "<br>
         <b>Location:</b> {$event['location']}</p>
      <p>We look forward to seeing you at the event!</p>
      <p style='color:#555;'>— EventHub Billing Team</p>
    ";
    sendEmail($user['email'], $subject, $message);

    $_SESSION['flash_message'] = "✅ Payment confirmed for '{$event['title']}' (KES " . number_format($event['price'], 2) . "). A receipt has been emailed.";
    header("Location: event_detail.php?id=" . $event_id);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Pay for <?php echo htmlspecialchars($event['title']); ?></title>
  <style>
    body { font-family: 'Inter', sans-serif; background: #f9fafb; padding: 20px; margin: 0; }
    .container { 
        max-width: 600px; margin: 60px auto; background: #fff; 
        padding: 30px; border-radius: 12px; 
        box-shadow: 0 6px 20px rgba(0,0,0,0.08); 
    }
    h2 { color: #1e40af; margin-bottom: 12px; }
    p { color: #374151; font-size: 16px; line-height: 1.5; }
    .btn {
        background: #2563eb; color: #fff; border: none;
        border-radius: 8px; padding: 12px 24px;
        cursor: pointer; font-size: 16px; font-weight: 600;
        transition: background 0.2s ease;
    }
    .btn:hover { background: #1d4ed8; }
    .info-box {
        background: #eff6ff; border-left: 4px solid #3b82f6;
        padding: 12px; margin: 20px 0; border-radius: 8px;
    }
  </style>
</head>
<body>
  <div class="container">
    <h2>💳 Payment for <?php echo htmlspecialchars($event['title']); ?></h2>
    <div class="info-box">
      <p><strong>Amount:</strong> KES <?php echo number_format($event['price'], 2); ?></p>
      <p><strong>Payment Method:</strong> Simulated (Offline)</p>
    </div>
    <form method="POST">
      <button type="submit" class="btn">✅ Confirm Payment</button>
    </form>
  </div>
</body>
</html>
