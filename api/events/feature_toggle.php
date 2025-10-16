<?php
require_once __DIR__ . '/../../config/db.php';

$data = json_decode(file_get_contents("php://input"), true);
$id = (int)($data['id'] ?? 0);
$featured = (int)($data['featured'] ?? 0);

if (!$id) {
    echo json_encode(["success" => false, "error" => "Missing event ID"]);
    exit;
}

$stmt = $conn->prepare("UPDATE events SET featured = ? WHERE id = ?");
$stmt->bind_param("ii", $featured, $id);
if ($stmt->execute()) {
    echo json_encode(["success" => true]);
} else {
    echo json_encode(["success" => false, "error" => $stmt->error]);
}
$stmt->close();
$conn->close();
?>
