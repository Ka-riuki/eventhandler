<?php
require_once __DIR__ . '/../../config/db.php';

$sql = "
SELECT id, title, description, category, location, start_time, end_time, price, is_paid, image_url
FROM events
WHERE featured = 1
ORDER BY start_time ASC
LIMIT 6
";
$result = $conn->query($sql);

$featured = [];
while ($row = $result->fetch_assoc()) {
    $featured[] = $row;
}

echo json_encode($featured);
?>
