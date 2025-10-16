<?php
session_start();
require_once __DIR__ . '/../config/db.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.html");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$user_role = strtolower($_SESSION['role'] ?? 'attendee');
$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;

if (!$event_id) {
    die("Invalid event ID.");
}

// Check if user is event organizer or admin
$stmt = $conn->prepare("SELECT title, organizer_id FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    die("Event not found.");
}

if ($user_role !== 'admin' && $event['organizer_id'] != $user_id) {
    die("❌ You are not authorized to view this event's attendees.");
}

// Fetch attendees
$sql = "
SELECT u.name, u.email, r.registered_at, r.payment_status
FROM user_event_registrations r
JOIN users u ON r.user_id = u.id
WHERE r.event_id = ?
ORDER BY r.registered_at DESC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $event_id);
$stmt->execute();
$result = $stmt->get_result();

$attendees = [];
while ($row = $result->fetch_assoc()) {
    $attendees[] = $row;
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Attendees — <?php echo htmlspecialchars($event['title']); ?></title>
  <style>
    body { font-family: 'Inter', sans-serif; background: #f4f6f8; padding: 20px; }
    .container { max-width: 900px; margin: auto; background: #fff; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); padding: 25px; }
    h2 { color: #1e3a8a; margin-bottom: 15px; }
    table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    th, td { padding: 10px 14px; text-align: left; border-bottom: 1px solid #e5e7eb; }
    th { background: #f3f4f6; color: #374151; }
    tr:hover { background: #f9fafb; }
    .paid { color: #16a34a; font-weight: 600; }
    .pending { color: #f59e0b; font-weight: 600; }
    .btn-back {
      display: inline-block;
      background: #6b7280;
      color: #fff;
      padding: 10px 18px;
      text-decoration: none;
      border-radius: 6px;
      margin-top: 20px;
    }
    .btn-back:hover { background: #4b5563; }
  </style>
</head>
<body>

<div class="container">
  <h2>👥 Attendees — <?php echo htmlspecialchars($event['title']); ?></h2>

  <?php if (empty($attendees)): ?>
    <p>No attendees yet.</p>
  <?php else: ?>
    <table>
      <tr>
        <th>Name</th>
        <th>Email</th>
        <th>Registered At</th>
        <th>Payment Status</th>
      </tr>
      <?php foreach ($attendees as $a): ?>
        <tr>
          <td><?php echo htmlspecialchars($a['name']); ?></td>
          <td><?php echo htmlspecialchars($a['email']); ?></td>
          <td><?php echo date("M d, Y H:i", strtotime($a['registered_at'])); ?></td>
          <td class="<?php echo $a['payment_status'] === 'paid' ? 'paid' : 'pending'; ?>">
            <?php echo ucfirst($a['payment_status']); ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>

  <a href="../dashboard.php" class="btn-back">← Back to Dashboard</a>
</div>

</body>
</html>
