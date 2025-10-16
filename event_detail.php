<?php
session_start();
require_once __DIR__ . "/config/db.php";

// Check if logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

$user_id = $_SESSION['user_id'];
$event_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$event_id) {
    die("Invalid event ID.");
}

// Fetch event details
$sql = "SELECT e.id, e.title, e.description, e.category, e.location, e.start_time, e.end_time, 
               e.is_paid, e.price, u.name AS organizer
        FROM events e
        JOIN users u ON e.organizer_id = u.id
        WHERE e.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $event_id);
$stmt->execute();
$result = $stmt->get_result();
$event = $result->fetch_assoc();
$stmt->close();

if (!$event) {
    die("Event not found.");
}

// Check if user already joined
$check_join = $conn->prepare("SELECT * FROM user_event_registrations WHERE user_id = ? AND event_id = ?");
$check_join->bind_param("ii", $user_id, $event_id);
$check_join->execute();
$is_joined = $check_join->get_result()->num_rows > 0;
$check_join->close();

// Count total attendees
$count_sql = $conn->prepare("SELECT COUNT(*) AS total FROM user_event_registrations WHERE event_id = ?");
$count_sql->bind_param("i", $event_id);
$count_sql->execute();
$total_attendees = $count_sql->get_result()->fetch_assoc()['total'] ?? 0;
$count_sql->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($event['title']); ?> - Event Details</title>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: #f4f6f8;
            padding: 20px;
            margin: 0;
        }
        .container {
            max-width: 750px;
            margin: 40px auto;
            background: #fff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        h1 {
            color: #111827;
            margin-bottom: 10px;
        }
        .meta {
            color: #4b5563;
            margin-bottom: 20px;
            line-height: 1.6;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
        }
        .btn-join {
            background: #3b82f6;
            color: #fff;
        }
        .btn-join:hover {
            background: #2563eb;
        }
        .btn-unregister {
            background: #ef4444;
            color: #fff;
        }
        .btn-unregister:hover {
            background: #dc2626;
        }
        .btn-back {
            background: #6b7280;
            color: #fff;
            margin-top: 20px;
        }
        .btn-back:hover {
            background: #4b5563;
        }
        footer {
            text-align: center;
            color: #9ca3af;
            font-size: 0.9rem;
            margin-top: 40px;
        }
        .price {
            background: #e0f2fe;
            color: #0369a1;
            padding: 6px 12px;
            border-radius: 6px;
            display: inline-block;
        }
        .attendees {
            color: #10b981;
            font-weight: 600;
        }
        .flash {
            background: #fef3c7;
            color: #92400e;
            padding: 10px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 0.95rem;
        }
    </style>
</head>
<body>

<div class="container">
    <?php if (!empty($_SESSION['flash_message'])): ?>
        <div class="flash">
            <?php 
                echo $_SESSION['flash_message']; 
                unset($_SESSION['flash_message']);
            ?>
        </div>
    <?php endif; ?>

    <h1><?php echo htmlspecialchars($event['title']); ?></h1>
    <p class="meta">
        <strong>Category:</strong> <?php echo htmlspecialchars($event['category']); ?><br>
        <strong>Location:</strong> <?php echo htmlspecialchars($event['location']); ?><br>
        <strong>Starts:</strong> <?php echo date("M d, Y H:i", strtotime($event['start_time'])); ?><br>
        <strong>Ends:</strong> <?php echo $event['end_time'] ? date("M d, Y H:i", strtotime($event['end_time'])) : 'N/A'; ?><br>
        <strong>Organizer:</strong> <?php echo htmlspecialchars($event['organizer']); ?><br>
        <strong>Attendees:</strong> <span class="attendees"><?php echo $total_attendees; ?></span><br>
        <strong>Price:</strong> 
        <span class="price"><?php echo $event['is_paid'] ? "$" . number_format($event['price'], 2) : "Free"; ?></span>
    </p>

    <p><?php echo nl2br(htmlspecialchars($event['description'])); ?></p>

    <?php if ($is_joined): ?>
        <form method="POST" action="unregister.php" onsubmit="return confirm('Are you sure you want to leave this event?');">
            <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
            <button type="submit" class="btn btn-unregister">Unregister</button>
        </form>
    <?php else: ?>
        <form method="GET" action="join_event.php">
            <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
            <button type="submit" class="btn btn-join">Join Event</button>
        </form>
    <?php endif; ?>

    <form method="GET" action="dashboard.php">
        <button type="submit" class="btn btn-back">← Back to Dashboard</button>
    </form>
</div>

<footer>
    &copy; 2025 EventApp. All rights reserved.
</footer>

</body>
</html>
