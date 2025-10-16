<?php
session_start();
require_once __DIR__ . "/../config/db.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'organizer') {
    header("Location: login.php");
    exit();
}

$event_id = intval($_GET['event_id'] ?? 0);
$organizer_id = $_SESSION['user_id'];

// Ensure this event belongs to the logged-in organizer
$check_sql = "SELECT * FROM events WHERE id=? AND organizer_id=?";
$stmt = $conn->prepare($check_sql);
$stmt->bind_param("ii", $event_id, $organizer_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();

if (!$event) {
    die("Unauthorized or event not found.");
}

// Fetch RSVPs
$sql = "SELECT t.*, u.name, u.email 
        FROM tickets t 
        JOIN users u ON t.user_id = u.id 
        WHERE t.event_id=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $event_id);
$stmt->execute();
$rsvps = $stmt->get_result();
?>
<!DOCTYPE html>
<html>
<head>
    <title>RSVPs - <?php = htmlspecialchars($event['title']) ?></title>
    <style>
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: center; }
        th { background: #007BFF; color: white; }
        button { padding: 5px 10px; border: none; border-radius: 5px; cursor: pointer; }
        .checkin { background: #28a745; color: white; }
    </style>
</head>
<body>
    <h2>RSVPs for <?php = htmlspecialchars($event['title']) ?></h2>
    <table>
        <tr>
            <th>User</th>
            <th>Email</th>
            <th>Ticket Code</th>
            <th>Status</th>
            <th>Action</th>
        </tr>
        <?php while ($rsvp = $rsvps->fetch_assoc()): ?>
        <tr>
            <td><?php = htmlspecialchars($rsvp['name']) ?></td>
            <td><?php = htmlspecialchars($rsvp['email']) ?></td>
            <td><?php = htmlspecialchars($rsvp['qr_code']) ?></td>
            <td><?php = htmlspecialchars($rsvp['status']) ?></td>
            <td>
                <?php if ($rsvp['status'] !== 'checked_in'): ?>
                    <form method="post" action="checkin.php" style="display:inline;">
                        <input type="hidden" name="ticket_id" value="<?php = $rsvp['id'] ?>">
                        <button type="submit" class="checkin">Check-In</button>
                    </form>
                <?php else: ?>
                    ✅ Checked In
                <?php endif; ?>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
