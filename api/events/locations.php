<?php
require_once __DIR__ . '/../../config/db.php';
$result = $conn->query("SELECT id, name, city FROM locations ORDER BY name");
$locations = [];
while ($row = $result->fetch_assoc()) {
    $locations[] = $row;
}
echo json_encode($locations);
?>
