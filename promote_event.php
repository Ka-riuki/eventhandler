<?php
session_start();
require_once __DIR__ . "/config/db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

$event_id = $_GET['event_id'] ?? null;
$organizer_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $start_date = $_POST['start_date'];
    $end_date   = $_POST['end_date'];

    $stmt = $conn->prepare("INSERT INTO promotions (event_id, organizer_id, start_date, end_date, payment_status) 
                            VALUES (?, ?, ?, ?, 'pending')");
    $stmt->bind_param("iiss", $event_id, $organizer_id, $start_date, $end_date);
    $stmt->execute();

    header("Location: events.php?msg=Promotion+Requested");
    exit();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Promote Event</title>
</head>
<body>
    <h2>Promote Event</h2>
    <form method="POST">
        <label>Start Date:</label>
        <input type="date" name="start_date" required><br><br>
        <label>End Date:</label>
        <input type="date" name="end_date" required><br><br>
        <button type="submit">Submit Promotion</button>
    </form>
</body>
</html>
