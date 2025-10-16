<?php
session_start();
require_once __DIR__ . '/../config/db.php';

// Require login
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.html');
    exit;
}

$user_id   = (int)$_SESSION['user_id'];
$user_role = strtolower($_SESSION['role'] ?? 'attendee');

// Query: organizers see only their events; admins see all
if ($user_role === 'organizer') {
    $stmt = $conn->prepare("
        SELECT e.*, c.name AS category, l.name AS location 
        FROM events e
        LEFT JOIN categories c ON e.category_id = c.id
        LEFT JOIN locations l ON e.location_id = l.id
        WHERE e.organizer_id = ?
        ORDER BY e.start_time DESC
    ");
    $stmt->bind_param("i", $user_id);
} else {
    $stmt = $conn->prepare("
        SELECT e.*, c.name AS category, l.name AS location 
        FROM events e
        LEFT JOIN categories c ON e.category_id = c.id
        LEFT JOIN locations l ON e.location_id = l.id
        ORDER BY e.start_time DESC
    ");
}
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Events Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f8; margin: 0; }
    .sidebar { width: 220px; background: #007bff; color: #fff; position: fixed; top: 0; bottom: 0; padding-top: 20px; }
    .sidebar a { display: block; color: #fff; padding: 12px 20px; text-decoration: none; }
    .sidebar a:hover, .sidebar a.active { background: #0056b3; }
    .main { margin-left: 240px; padding: 20px; }
    table { width: 100%; border-collapse: collapse; margin-top: 20px; background: #fff; border-radius: 8px; overflow: hidden; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    th { background: #007bff; color: #fff; }
    .btn-sm { padding: 5px 10px; border-radius: 5px; }
    .featured-badge { background: #facc15; color: #111; padding: 3px 8px; border-radius: 4px; font-size: 12px; }
  </style>
</head>
<body>
  <div class="sidebar">
    <h3 style="text-align:center;">Admin Panel</h3>
    <a href="index.php">Dashboard</a>
    <a href="events.php" class="active">Events</a>
    <a href="users.php">Users</a>
    <a href="promotions.php">Promotions</a>
    <a href="logout.php">Logout</a>
  </div>

  <div class="main">
    <h2>Manage Events</h2>

    <?php if (!empty($_SESSION['flash_message'])): ?>
      <div class="alert alert-info"><?= htmlspecialchars($_SESSION['flash_message']); unset($_SESSION['flash_message']); ?></div>
    <?php endif; ?>

    <div class="d-flex justify-content-between mb-3">
      <a href="create_event.php" class="btn btn-primary">➕ Create New Event</a>
    </div>

    <table class="table table-striped align-middle">
      <thead>
        <tr>
          <th>ID</th>
          <th>Title</th>
          <th>Category</th>
          <th>Location</th>
          <th>Start</th>
          <th>End</th>
          <th>Paid?</th>
          <th>Price</th>
          <th>Featured</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($events) > 0): ?>
          <?php foreach ($events as $e): ?>
            <tr>
              <td><?= $e['id'] ?></td>
              <td>
                <?= htmlspecialchars($e['title']) ?>
                <?php if ($e['featured'] ?? false): ?>
                  <span class="featured-badge">⭐ Featured</span>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($e['category'] ?? '-') ?></td>
              <td><?= htmlspecialchars($e['location'] ?? '-') ?></td>
              <td><?= date('M d, Y H:i', strtotime($e['start_time'])) ?></td>
              <td><?= $e['end_time'] ? date('M d, Y H:i', strtotime($e['end_time'])) : '-' ?></td>
              <td><?= $e['is_paid'] ? 'Yes' : 'No' ?></td>
              <td><?= $e['is_paid'] ? 'KES ' . number_format($e['price'], 2) : '-' ?></td>
              <td>
                <input type="checkbox" onchange="toggleFeatured(<?= $e['id'] ?>, this.checked)" <?= $e['featured'] ? 'checked' : '' ?>>
              </td>
              <td>
                <a href="edit_event.php?id=<?= $e['id'] ?>" class="btn btn-sm btn-warning">Edit</a>
                <?php if ($user_role !== 'attendee'): ?>
                  <a href="../organizer/attendees.php?event_id=<?= $e['id'] ?>" class="btn btn-sm btn-success">👥 Attendees</a>
                <?php endif; ?>
                <button class="btn btn-sm btn-danger" onclick="deleteEvent(<?= $e['id'] ?>)">Delete</button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="10" class="text-center">No events found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <script>
  // Delete Event
  async function deleteEvent(id) {
    if (!confirm("Are you sure you want to delete this event?")) return;
    const res = await fetch("../api/events/delete.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ id })
    });
    const result = await res.json();
    alert(result.success ? "🗑️ Event deleted successfully!" : "❌ " + result.error);
    if (result.success) location.reload();
  }

  // Toggle Featured Status
  async function toggleFeatured(id, featured) {
    const res = await fetch("../api/events/feature_toggle.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ id, featured: featured ? 1 : 0 })
    });
    const result = await res.json();
    if (!result.success) alert("❌ " + result.error);
  }
  </script>
</body>
</html>
