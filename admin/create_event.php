<?php
session_start();
require_once __DIR__ . '/../config/db.php';

// Require login
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.html');
    exit;
}

$user_id   = (int) $_SESSION['user_id'];
$user_role = strtolower($_SESSION['role'] ?? 'attendee');

// Only organizers/admins can access
if (!in_array($user_role, ['organizer','admin'])) {
    $_SESSION['flash_message'] = "You must be an organizer or admin to create events.";
    header('Location: dashboard.php');
    exit;
}

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_token'];

// Ensure upload directory exists
$uploadDirRel = '../uploads/events';
$uploadDirAbs = __DIR__ . '/../../uploads/events';
if (!is_dir($uploadDirAbs)) @mkdir($uploadDirAbs, 0777, true);

// Detect edit mode
$edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$event = null;

if ($edit_id) {
    $stmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $event = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$event) {
        $_SESSION['flash_message'] = "Event not found.";
        header('Location: events.php');
        exit;
    }

    if ($event['organizer_id'] != $user_id && $user_role !== 'admin') {
        $_SESSION['flash_message'] = "You don’t have permission to edit this event.";
        header('Location: events.php');
        exit;
    }
}

// Fetch categories & locations
$categories = $conn->query("SELECT id, name FROM categories ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$locations  = $conn->query("SELECT id, name, city FROM locations ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

// POST handler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_message'] = "Invalid request (CSRF).";
        header('Location: events.php'); exit;
    }

    $title        = trim($_POST['title'] ?? '');
    $description  = trim($_POST['description'] ?? '');
    $category_id  = (int)($_POST['category_id'] ?? 0);
    $location_id  = (int)($_POST['location_id'] ?? 0);
    $latitude     = trim($_POST['latitude'] ?? '');
    $longitude    = trim($_POST['longitude'] ?? '');
    $start_time   = trim($_POST['start_time'] ?? '');
    $end_time     = trim($_POST['end_time'] ?? '');
    $is_paid      = isset($_POST['is_paid']) ? 1 : 0;
    $price        = $is_paid ? floatval($_POST['price'] ?? 0) : 0.00;
    $image_path   = $event['image_path'] ?? '';

    if ($title === '' || $start_time === '') {
        $_SESSION['flash_message'] = "Title and start time are required.";
        header('Location: ' . $_SERVER['HTTP_REFERER']); exit;
    }

    // Handle image upload
    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $f = $_FILES['image'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png'])) {
            $_SESSION['flash_message'] = "Only JPG/PNG allowed.";
            header('Location: ' . $_SERVER['HTTP_REFERER']); exit;
        }

        $newName = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destAbs = $uploadDirAbs . '/' . $newName;
        $destRel = $uploadDirRel . '/' . $newName;

        if (move_uploaded_file($f['tmp_name'], $destAbs)) {
            $image_path = $destRel;
            // Delete old image if editing
            if ($edit_id && !empty($event['image_path']) && file_exists($event['image_path'])) {
                @unlink($event['image_path']);
            }
        }
    }

    if ($edit_id) {
        // UPDATE existing event
        $stmt = $conn->prepare("UPDATE events 
            SET title=?, description=?, latitude=?, longitude=?, start_time=?, end_time=?, is_paid=?, price=?, category_id=?, location_id=?, image_path=? 
            WHERE id=? LIMIT 1");
        $stmt->bind_param("ssddssdidssi", $title, $description, $latitude, $longitude, $start_time, $end_time, $is_paid, $price, $category_id, $location_id, $image_path, $edit_id);
        $ok = $stmt->execute();
        $stmt->close();
        $_SESSION['flash_message'] = $ok ? "✅ Event updated successfully." : "❌ Update failed: " . $conn->error;
    } else {
        // INSERT new event
        $stmt = $conn->prepare("INSERT INTO events 
            (title, description, latitude, longitude, start_time, end_time, is_paid, price, organizer_id, category_id, location_id, image_path, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("ssddssdidiss", $title, $description, $latitude, $longitude, $start_time, $end_time, $is_paid, $price, $user_id, $category_id, $location_id, $image_path);
        $ok = $stmt->execute();
        $stmt->close();
        $_SESSION['flash_message'] = $ok ? "✅ Event created successfully." : "❌ Creation failed: " . $conn->error;
    }

    header('Location: events.php'); exit;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?= $edit_id ? 'Edit Event' : 'Create Event' ?> — Admin</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body{font-family:Inter,system-ui;background:#f5f7fb;padding:25px;}
    .card{max-width:900px;margin:auto;padding:25px;border-radius:10px;box-shadow:0 8px 24px rgba(12,18,33,0.06);background:#fff;}
    label{font-weight:600;}
  </style>
</head>
<body>
  <div class="card">
    <h3><?= $edit_id ? 'Edit Event' : 'Create New Event' ?></h3>

    <?php if (!empty($_SESSION['flash_message'])): ?>
      <div class="alert alert-info"><?= htmlspecialchars($_SESSION['flash_message']); unset($_SESSION['flash_message']); ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

      <div class="mb-3">
        <label>Event Title</label>
        <input name="title" class="form-control" required value="<?= htmlspecialchars($event['title'] ?? '') ?>">
      </div>

      <div class="mb-3">
        <label>Description</label>
        <textarea name="description" class="form-control" rows="5"><?= htmlspecialchars($event['description'] ?? '') ?></textarea>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <label>Category</label>
          <select name="category_id" class="form-select" required>
            <option value="">Select Category</option>
            <?php foreach($categories as $c): ?>
              <option value="<?= $c['id'] ?>" <?= ($event['category_id'] ?? '') == $c['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($c['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label>Location</label>
          <select name="location_id" class="form-select" required>
            <option value="">Select Location</option>
            <?php foreach($locations as $l): ?>
              <option value="<?= $l['id'] ?>" <?= ($event['location_id'] ?? '') == $l['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($l['name']) ?> <?= $l['city'] ? '(' . htmlspecialchars($l['city']) . ')' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="row g-3 mt-3">
        <div class="col-md-6">
          <label>Start Time</label>
          <input type="datetime-local" name="start_time" class="form-control"
            value="<?= !empty($event['start_time']) ? date('Y-m-d\TH:i', strtotime($event['start_time'])) : '' ?>" required>
        </div>
        <div class="col-md-6">
          <label>End Time</label>
          <input type="datetime-local" name="end_time" class="form-control"
            value="<?= !empty($event['end_time']) ? date('Y-m-d\TH:i', strtotime($event['end_time'])) : '' ?>">
        </div>
      </div>

      <div class="row g-3 mt-3">
        <div class="col-md-3">
          <label>Paid?</label>
          <select name="is_paid" class="form-select">
            <option value="0" <?= empty($event['is_paid']) ? 'selected' : '' ?>>Free</option>
            <option value="1" <?= !empty($event['is_paid']) ? 'selected' : '' ?>>Paid</option>
          </select>
        </div>
        <div class="col-md-3">
          <label>Price</label>
          <input type="number" step="0.01" name="price" class="form-control"
            value="<?= htmlspecialchars($event['price'] ?? '0.00') ?>">
        </div>
        <div class="col-md-3">
          <label>Latitude</label>
          <input name="latitude" class="form-control" value="<?= htmlspecialchars($event['latitude'] ?? '') ?>">
        </div>
        <div class="col-md-3">
          <label>Longitude</label>
          <input name="longitude" class="form-control" value="<?= htmlspecialchars($event['longitude'] ?? '') ?>">
        </div>
      </div>

      <div class="mt-3">
        <label>Upload Image (JPG/PNG)</label>
        <input type="file" name="image" class="form-control" accept="image/jpeg,image/png">
        <?php if (!empty($event['image_path'])): ?>
          <div class="mt-2"><img src="<?= htmlspecialchars($event['image_path']) ?>" style="max-width:300px;border-radius:8px"></div>
        <?php endif; ?>
      </div>

      <div class="mt-4">
        <button class="btn btn-primary"><?= $edit_id ? 'Save Changes' : 'Create Event' ?></button>
        <a href="events.php" class="btn btn-secondary">Cancel</a>
      </div>
    </form>
  </div>
</body>
</html>
