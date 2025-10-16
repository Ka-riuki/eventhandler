<?php
session_start();

// If not logged in, redirect to login
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.html');
    exit;
}

// Make sure ?id= parameter exists
if (empty($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['flash_message'] = "Invalid event ID.";
    header('Location: events.php');
    exit;
}

// Store the ID temporarily
$edit_id = (int)$_GET['id'];

// Forward to the main create/edit script, in edit mode
header("Location: create_event.php?edit=" . $edit_id);
exit;
