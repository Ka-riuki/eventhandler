<?php
session_start();
require_once __DIR__ . '/../../config/db.php';

// Only logged-in users allowed
if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Unauthorized"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

$title       = trim($data['title'] ?? '');
$description = trim($data['description'] ?? '');
$category_id = intval($data['category_id'] ?? 0);
$location_id = intval($data['location_id'] ?? 0);
$latitude    = $data['latitude'] ?? null;
$longitude   = $data['longitude'] ?? null;
$start_time  = $data['start_time'] ?? '';
$end_time    = $data['end_time'] ?? null;
$is_paid     = isset($data['is_paid']) ? (int)$data['is_paid'] : 0;
$price       = $is_paid ? floatval($data['price'] ?? 0) : null;

if (!$title || !$start_time) {
    echo json_encode(["error" => "Title and start time are required"]);
    exit;
}

$user_id = $_SESSION['user_id'];

// Insert event (now using proper foreign keys)
$stmt = $conn->prepare("
    INSERT INTO events 
        (title, description, latitude, longitude, start_time, end_time, is_paid, price, organizer_id, category_id, location_id) 
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "ssddssdidii",
    $title,
    $description,
    $latitude,
    $longitude,
    $start_time,
    $end_time,
    $is_paid,
    $price,
    $user_id,
    $category_id,
    $location_id
);

if ($stmt->execute()) {
    echo json_encode(["success" => true, "event_id" => $stmt->insert_id]);
} else {
    echo json_encode(["error" => $stmt->error]);
}

$stmt->close();
$conn->close();
?>
