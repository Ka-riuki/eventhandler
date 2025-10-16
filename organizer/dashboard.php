<?php
session_start();
require_once __DIR__ . "/../config/db.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'organizer') {
    header("Location: login.php");
    exit();
}

$organizer_id = $_SESSION['user_id'];

// Fetch events created by this organizer
$sql = "SELECT * FROM events WHERE organizer_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $organizer_id);
$stmt->execute();
$events = $stmt->get_result();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Organizer Dashboard</title>
    <style>
        body { font-family: Arial; background: #f9f9f9; margin: 0; padding: 20px; }
        h1 { color: #333; }
        .event { background: #fff; margin: 15px 0; padding: 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
        a { color: #007BFF; text-decoration: none; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <h1>Welcome, <?php = htmlspecialchars($_SESSION['name']) ?> 👋</h1>
    <h2>Your Events</h2>
    <?php while ($event = $events->fetch_assoc()): ?>
        <div class="event">
            <h3><?php = htmlspecialchars($event['title']) ?></h3>
            <p><?php = htmlspecialchars($event['location']) ?> | <?php = date("M d, Y H:i", strtotime($event['start_time'])) ?></p>
            <a href="view_rsvps.php?event_id=<?php = $event['id'] ?>">View RSVPs</a>
        </div>
    <?php endwhile; ?>
</body>
</html>
