<?php
require_once __DIR__ . '/../../config/db.php';

// Set JSON header
header('Content-Type: application/json; charset=utf-8');

// Optional query parameters
$category_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$location_id = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
$q           = trim($_GET['q'] ?? '');
$limit       = isset($_GET['limit']) ? (int)$_GET['limit'] : 0;
$offset      = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
$upcoming    = isset($_GET['upcoming']) ? (int)$_GET['upcoming'] : 0;

// Build SQL
$sql = "
SELECT 
  e.id, e.title, e.description, e.start_time, e.end_time, 
  e.is_paid, e.price, e.latitude, e.longitude,
  e.image_path,
  c.name AS category_name, 
  l.name AS location_name, l.city, 
  u.name AS organizer_name
FROM events e
LEFT JOIN categories c ON e.category_id = c.id
LEFT JOIN locations l  ON e.location_id = l.id
LEFT JOIN users u      ON e.organizer_id = u.id
WHERE 1=1
";

// Apply filters
$params = [];
$types  = "";

if ($category_id > 0) {
    $sql .= " AND e.category_id = ?";
    $params[] = $category_id;
    $types .= "i";
}

if ($location_id > 0) {
    $sql .= " AND e.location_id = ?";
    $params[] = $location_id;
    $types .= "i";
}

if ($upcoming) {
    $sql .= " AND e.start_time >= NOW()";
}

if ($q !== '') {
    $sql .= " AND (e.title LIKE CONCAT('%', ?, '%') OR e.description LIKE CONCAT('%', ?, '%'))";
    $params[] = $q;
    $params[] = $q;
    $types .= "ss";
}

$sql .= " ORDER BY e.start_time ASC";

if ($limit > 0) {
    $sql .= " LIMIT ?";
    $params[] = $limit;
    $types .= "i";
    if ($offset > 0) {
        $sql .= " OFFSET ?";
        $params[] = $offset;
        $types .= "i";
    }
}

// Prepare and execute
$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

// Collect results
$events = [];
while ($row = $result->fetch_assoc()) {
    $events[] = $row;
}

echo json_encode([
    "count" => count($events),
    "events" => $events
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

$stmt->close();
$conn->close();
?>
