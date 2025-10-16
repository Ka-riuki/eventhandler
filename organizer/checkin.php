<?php
session_start();
require_once __DIR__ . "/../config/db.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'organizer') {
    header("Location: login.php");
    exit();
}

$ticket_id = intval($_POST['ticket_id'] ?? 0);

if ($ticket_id > 0) {
    $sql = "UPDATE tickets SET status='checked_in' WHERE id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $ticket_id);
    if ($stmt->execute()) {
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit();
    } else {
        echo "❌ Failed to update ticket.";
    }
} else {
    echo "❌ Invalid ticket.";
}
