<?php
session_start();
require_once __DIR__ . "/config/db.php"; // adjust if needed

// Check if logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

// Fetch events from database
$sql = "SELECT e.id, e.title, e.description, e.category, e.location, e.start_time, e.end_time, e.is_paid, e.price, u.name AS organizer
        FROM events e
        JOIN users u ON e.organizer_id = u.id
        ORDER BY e.start_time ASC";
$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Events - Event Management</title>
    <link rel="stylesheet" href="styles.css"> <!-- add CSS -->
    <style>
        body { font-family: Arial, sans-serif; background: #f4f4f4; padding: 20px; }
        h1 { text-align: center; }
        .event-card {
            background: #fff;
            border-radius: 10px;
            padding: 15px;
            margin: 15px auto;
            max-width: 600px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.15);
        }
        .event-card h2 { margin: 0; color: #333; }
        .event-card p { margin: 5px 0; }
        .event-meta { font-size: 14px; color: #555; }
        .btn {
            display: inline-block;
            padding: 8px 15px;
            background: #007BFF;
            color: white;
            border-radius: 6px;
            text-decoration: none;
            border: none;
            cursor: pointer;
        }
        .btn:hover { background: #0056b3; }
        .form-inline { display: inline-block; margin-right: 8px; }
    </style>
</head>
<body>
    <h1>Upcoming Events</h1>

    <?php if ($result && $result->num_rows > 0): ?>
        <?php while ($row = $result->fetch_assoc()): ?>
            <div class="event-card">
                <h2><?php echo htmlspecialchars($row['title']); ?></h2>
                <p><?php echo nl2br(htmlspecialchars($row['description'])); ?></p>
                <p class="event-meta">
                    Category: <?php echo htmlspecialchars($row['category']); ?><br>
                    Location: <?php echo htmlspecialchars($row['location']); ?><br>
                    Starts: <?php echo date("M d, Y H:i", strtotime($row['start_time'])); ?><br>
                    Ends: <?php echo $row['end_time'] ? date("M d, Y H:i", strtotime($row['end_time'])) : 'N/A'; ?><br>
                    Organizer: <?php echo htmlspecialchars($row['organizer']); ?>
                </p>
                <p>
                    <?php if ($row['is_paid']): ?>
                        Price: $<?php echo number_format($row['price'], 2); ?>
                    <?php else: ?>
                        Free Event
                    <?php endif; ?>
                </p>

                <!-- RSVP form -->
                <form class="form-inline" method="POST" action="api/events/rsvp.php">
                    <input type="hidden" name="event_id" value="<?php echo $row['id']; ?>">
                    <button type="submit" class="btn">RSVP</button>
                </form>

                <!-- Buy ticket form -->
                <form class="form-inline" method="POST" action="api/events/buy_ticket.php">
                    <input type="hidden" name="event_id" value="<?php echo $row['id']; ?>">
                    <input type="number" name="qty" value="1" min="1" style="width:60px; padding:4px;">
                    <button type="submit" class="btn">Buy Ticket</button>
                </form>

                <!-- View Details -->
                <a href="event_detail.php?id=<?php echo $row['id']; ?>" class="btn">View Details</a>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <p>No events available.</p>
    <?php endif; ?>

</body>
</html>
