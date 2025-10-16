<?php
session_start();
require_once __DIR__ . '/config/db.php';

// --- AUTH ---
if (!isset($_SESSION['user_id'])) {
    header('Location: login.html');
    exit;
}
$user_id = (int) $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? '';
$user_email = $_SESSION['user_email'] ?? '';
// keep role retrieval compatible with either session keys
$user_role = strtolower($_SESSION['role'] ?? $_SESSION['user_role'] ?? 'attendee');

// --- FLASH ---
$flash = $_SESSION['flash_message'] ?? null;
if ($flash) unset($_SESSION['flash_message']);

// --- CSRF ---
if (empty($_SESSION['csrf_token'])) {
    try { $_SESSION['csrf_token'] = bin2hex(random_bytes(16)); }
    catch (Exception $e) { $_SESSION['csrf_token'] = bin2hex(mt_rand()); }
}
$csrf = $_SESSION['csrf_token'];

// helper: placeholder thumb
function thumb_url($id) {
    // quick consistent placeholder
    return "https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?auto=format&fit=crop&w=1400&q=60";
}

// --- Filters (GET) ---
$q_search   = trim($_GET['q'] ?? '');
$q_category = trim($_GET['category'] ?? '');
$q_location = trim($_GET['location'] ?? '');
$q_from     = trim($_GET['from'] ?? '');
$q_to       = trim($_GET['to'] ?? '');
$q_paid     = isset($_GET['is_paid']) ? trim($_GET['is_paid']) : '';

// --- Load categories & locations (distinct from events) ---
$categories = [];
$locations = [];
$res = $conn->query("SELECT DISTINCT category FROM events WHERE category IS NOT NULL AND category <> '' ORDER BY category ASC");
if ($res) { while ($r = $res->fetch_assoc()) $categories[] = $r['category']; $res->free(); }
$res = $conn->query("SELECT DISTINCT location FROM events WHERE location IS NOT NULL AND location <> '' ORDER BY location ASC");
if ($res) { while ($r = $res->fetch_assoc()) $locations[] = $r['location']; $res->free(); }

// --- Fresh user info ---
$stmt = $conn->prepare("SELECT id, name, email, role FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc() ?: ['name'=>$user_name,'email'=>$user_email,'role'=>'attendee'];
$stmt->close();

// --- Stats ---
$totalEvents = (int) ($conn->query("SELECT COUNT(*) AS c FROM events")->fetch_assoc()['c'] ?? 0);
$upcomingEvents = (int) ($conn->query("SELECT COUNT(*) AS c FROM events WHERE start_time > NOW()")->fetch_assoc()['c'] ?? 0);
$paidEvents = (int) ($conn->query("SELECT COUNT(*) AS c FROM events WHERE is_paid = 1")->fetch_assoc()['c'] ?? 0);

// organizer stats
$totalOrgEvents = 0;
$totalTicketsSold = 0;
if (in_array($user['role'] ?? $user_role, ['organizer','admin'])) {
    $q = $conn->prepare("SELECT COUNT(*) AS c FROM events WHERE organizer_id = ?");
    $q->bind_param("i", $user_id);
    $q->execute();
    $totalOrgEvents = (int) ($q->get_result()->fetch_assoc()['c'] ?? 0);
    $q->close();

    $q = $conn->prepare("
        SELECT COUNT(t.id) AS sold
        FROM tickets t
        JOIN events e ON t.event_id = e.id
        WHERE e.organizer_id = ?
    ");
    $q->bind_param("i", $user_id);
    $q->execute();
    $totalTicketsSold = (int) ($q->get_result()->fetch_assoc()['sold'] ?? 0);
    $q->close();
}

// --- Events query: includes RSVP and ticket counts and per-user flags
// We'll select the core event fields and per-user flags (user_joined/payment_status) via subqueries
$sql = "
SELECT
  e.id, e.title, e.description, e.category, e.location, e.start_time, e.end_time,
  e.is_paid, e.price, e.organizer_id, COALESCE(e.image_url,'') AS image_url,
  (SELECT COUNT(*) FROM rsvps r WHERE r.event_id = e.id) AS total_rsvps,
  (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id) AS total_tickets,
  (EXISTS (SELECT 1 FROM tickets tx WHERE tx.event_id = e.id AND tx.user_id = ?)) AS user_has_ticket,
  (EXISTS (SELECT 1 FROM rsvps r2 WHERE r2.event_id = e.id AND r2.user_id = ?)) AS user_rsvped,
  (EXISTS (SELECT 1 FROM user_event_registrations uer WHERE uer.event_id = e.id AND uer.user_id = ?)) AS user_joined,
  (SELECT payment_status FROM user_event_registrations uer3 WHERE uer3.user_id = ? AND uer3.event_id = e.id LIMIT 1) AS payment_status,
  (SELECT COUNT(*) FROM user_event_registrations uer2 WHERE uer2.event_id = e.id) AS total_attendees,
  u.name AS organizer_name
FROM events e
LEFT JOIN users u ON e.organizer_id = u.id
WHERE 1=1
";
$params = [$user_id, $user_id, $user_id, $user_id];
$types = "iiii";

if ($q_search !== '') {
    $sql .= " AND (e.title LIKE ? OR e.description LIKE ? OR e.location LIKE ?) ";
    $types .= "sss";
    $params[] = "%{$q_search}%";
    $params[] = "%{$q_search}%";
    $params[] = "%{$q_search}%";
}
if ($q_category !== '') {
    $sql .= " AND e.category = ? ";
    $types .= "s";
    $params[] = $q_category;
}
if ($q_location !== '') {
    $sql .= " AND e.location = ? ";
    $types .= "s";
    $params[] = $q_location;
}
if ($q_from !== '') {
    $sql .= " AND e.start_time >= ? ";
    $types .= "s";
    $params[] = $q_from;
}
if ($q_to !== '') {
    $sql .= " AND e.start_time <= ? ";
    $types .= "s";
    $params[] = $q_to;
}
if ($q_paid !== '') {
    $sql .= " AND e.is_paid = ? ";
    $types .= "i";
    $params[] = (int)$q_paid;
}

$sql .= " ORDER BY e.start_time ASC LIMIT 500";

$stmt = $conn->prepare($sql);
if ($stmt === false) {
    die("DB prepare error: " . htmlspecialchars($conn->error));
}
// dynamic bind
$bind_names = [];
$bind_names[] = $types;
for ($i=0; $i<count($params); $i++) $bind_names[] = &$params[$i];
call_user_func_array([$stmt, 'bind_param'], $bind_names);
$stmt->execute();
$events = $stmt->get_result();

// --- My joined events (for My Tickets)
$joinedStmt = $conn->prepare("
  SELECT e.id, e.title, e.start_time, e.location, e.is_paid, e.price, COALESCE(e.image_url,'') AS image_url, uer.registered_at, uer.payment_status
  FROM events e
  INNER JOIN user_event_registrations uer ON e.id = uer.event_id
  WHERE uer.user_id = ?
  ORDER BY e.start_time ASC
  LIMIT 50
");
$joinedStmt->bind_param("i", $user_id);
$joinedStmt->execute();
$joined = $joinedStmt->get_result();

// --- Chart data: top events by RSVPs and by tickets (top 10)
$chartLabels = [];
$chartRsvps = [];
$chartTickets = [];

$topStmt = $conn->prepare("
  SELECT e.id, e.title,
    (SELECT COUNT(*) FROM rsvps r WHERE r.event_id = e.id) AS rsvp_count,
    (SELECT COUNT(*) FROM tickets t WHERE t.event_id = e.id) AS ticket_count
  FROM events e
  ORDER BY rsvp_count DESC
  LIMIT 10
");
$topStmt->execute();
$topRes = $topStmt->get_result();
while ($row = $topRes->fetch_assoc()) {
    $chartLabels[] = mb_strimwidth($row['title'], 0, 24, '…');
    $chartRsvps[] = (int)$row['rsvp_count'];
    $chartTickets[] = (int)$row['ticket_count'];
}
$topStmt->close();

// --- Recent activity (latest registrations)
$activities = [];
$actStmt = $conn->prepare("
    SELECT uer.user_id, u.name AS user_name, uer.event_id, e.title AS event_title, uer.registered_at
    FROM user_event_registrations uer
    JOIN users u ON uer.user_id = u.id
    JOIN events e ON uer.event_id = e.id
    ORDER BY uer.registered_at DESC
    LIMIT 12
");
$actStmt->execute();
$actRes = $actStmt->get_result();
while ($r = $actRes->fetch_assoc()) $activities[] = $r;
$actStmt->close();

// helper date
function fmt_date($dt) {
    if (empty($dt)) return 'N/A';
    $t = strtotime($dt);
    if ($t === false) return htmlspecialchars($dt);
    return date("M d, Y H:i", $t);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>EventMeetup — Dashboard</title>

  <!-- Bootstrap 5 & FontAwesome -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

  <!-- Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

  <style>
    /* Light theme */
    :root{
      --bg: #f4f7fb;
      --card: #ffffff;
      --muted: #6b7280;
      --accent1: #2563eb;
      --accent2: #06b6d4;
      --success: #10b981;
      --danger: #ef4444;
    }
    body { background: var(--bg); color: #0f172a; font-family: Inter, Poppins, system-ui, -apple-system, "Segoe UI", Roboto, Arial; margin:0; padding:0; }
    .app { max-width:1200px; margin:20px auto; padding:18px; }

    .topbar { display:flex; gap:12px; align-items:center; justify-content:space-between; background: linear-gradient(90deg,var(--accent1),var(--accent2)); padding:14px; border-radius:10px; color:#fff; }
    .brand { display:flex; gap:12px; align-items:center; }
    .logo { width:48px;height:48px;border-radius:8px;background:rgba(255,255,255,0.14);display:flex;align-items:center;justify-content:center;font-weight:800 }
    .searchbar { flex:1; margin-left:12px; }
    .search-input { width:100%; padding:10px 12px; border-radius:8px; border:0; outline:none; font-weight:600; }
    .icon-btn { background: rgba(255,255,255,0.14); border:0; padding:8px 10px; color:#fff; border-radius:8px; cursor:pointer; }

    .grid { display:grid; grid-template-columns: 1fr 360px; gap:18px; margin-top:18px; }
    @media (max-width: 980px) { .grid { grid-template-columns: 1fr; } .sidebar { order:2 } }

    .card { background: var(--card); border-radius:12px; padding:14px; box-shadow: 0 6px 18px rgba(15,23,42,0.06); }
    .stats { display:flex; gap:12px; margin-top:12px; overflow:auto; }
    .stat { min-width:140px; padding:12px; border-radius:10px; background: linear-gradient(180deg,#fff,#f9fbff); text-align:center; }
    .stat h3 { margin:0; color:var(--accent1); font-size:20px; }
    .muted { color:var(--muted); font-size:0.95rem; }

    .filters { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; }
    .filters .form-control, .filters .form-select { background: #fff; border:1px solid #e6eef8; color:#0f172a; padding:8px 10px; border-radius:8px; }

    /* Events list (cards) */
    .events-list { display:flex; flex-direction:column; gap:14px; margin-top:14px; }
    .event-card { border-radius:12px; overflow:hidden; display:flex; flex-direction:row; gap:12px; background:#fff; border:1px solid #eef3ff; }
    .event-thumb { width:360px; min-width:140px; height:220px; background-size:cover; background-position:center; }
    @media (max-width: 860px) { .event-card { flex-direction:column; } .event-thumb { width:100%; height:200px; } }

    .event-body { padding:14px; display:flex; flex-direction:column; gap:8px; flex:1; }
    .event-title { font-size:1.25rem; font-weight:700; color:#0b1220; }
    .event-desc { color:var(--muted); font-size:0.95rem; }

    .meta { color:var(--muted); font-size:0.92rem; }
    .tags { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }

    .btn-primary { background: linear-gradient(90deg,var(--accent1),var(--accent2)); color:#fff; border:0; padding:10px 12px; border-radius:8px; font-weight:700; cursor:pointer; }
    .btn-outline { background:transparent; color:var(--accent1); border:1px solid rgba(37,99,235,0.12); padding:8px 10px; border-radius:8px; cursor:pointer; text-decoration:none; display:inline-block; }

    .badge-ticket { background:#fde68a; color:#1f2937; padding:6px 10px; border-radius:999px; font-weight:700; }

    .sidebar .panel { display:flex; flex-direction:column; gap:12px; }
    .quick-link { display:block; margin-top:8px; padding:10px 12px; border-radius:8px; background:#fff; border:1px solid #eef3ff; color:#0b1220; text-decoration:none; }

    footer { text-align:center; color:var(--muted); margin-top:18px; font-size:0.9rem; }

    /* small helpers */
    .muted-small { color:var(--muted); font-size:0.85rem; }
    .badge-free { background:#d1fae5; color:#065f46; padding:6px 10px; border-radius:999px; font-weight:600; }
    .badge-paid { background:#fef3c7; color:#92400e; padding:6px 10px; border-radius:999px; font-weight:600; }
    .badge-pending { background:#fff7ed; color:#92400e; padding:6px 10px; border-radius:999px; font-weight:600; }
  </style>
</head>
<body>
  <div class="app container">
    <div class="topbar">
      <div class="brand">
        <div class="logo">EM</div>
        <div>
          <div style="font-weight:800">EventMeetup</div>
          <div style="font-size:12px;opacity:0.95">Organize • RSVP • Tickets</div>
        </div>
      </div>

      <div class="searchbar">
        <form class="d-flex gap-2" method="GET" action="dashboard.php">
          <input name="q" class="search-input form-control" placeholder="Search title, description, location..." value="<?php echo htmlspecialchars($q_search); ?>">
          <select name="category" class="form-select" style="width:180px">
            <option value="">Category</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?php echo htmlspecialchars($cat); ?>" <?php if ($q_category===$cat) echo 'selected'; ?>><?php echo htmlspecialchars($cat); ?></option>
            <?php endforeach; ?>
          </select>
          <select name="location" class="form-select" style="width:160px">
            <option value="">Location</option>
            <?php foreach ($locations as $loc): ?>
              <option value="<?php echo htmlspecialchars($loc); ?>" <?php if ($q_location===$loc) echo 'selected'; ?>><?php echo htmlspecialchars($loc); ?></option>
            <?php endforeach; ?>
          </select>
          <button class="icon-btn" type="submit" title="Search"><i class="fa fa-search"></i></button>
        </form>
      </div>

      <div class="d-flex gap-2 align-items-center">
        <?php if (in_array($user['role'] ?? $user_role, ['organizer','admin'])): ?>
          <a class="icon-btn" href="create_event.php" title="Create Event"><i class="fa fa-plus"></i></a>
        <?php endif; ?>
        <a class="icon-btn" href="profile.php" title="Profile"><i class="fa fa-user"></i></a>
        <a class="icon-btn" href="logout.php" title="Logout"><i class="fa fa-right-from-bracket"></i></a>
      </div>
    </div>

    <?php if ($flash): ?>
      <div class="mt-3"><div class="alert alert-success"><?php echo htmlspecialchars($flash); ?></div></div>
    <?php endif; ?>

    <div class="grid mt-3">
      <!-- MAIN -->
      <main>
        <div class="card">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <h4 style="margin:0">Welcome back, <?php echo htmlspecialchars($user['name']); ?></h4>
              <div class="muted-small">Manage events, track RSVPs and ticket sales</div>
            </div>
            <div style="text-align:right">
              <div style="font-weight:700"><?php echo htmlspecialchars($user['email']); ?></div>
              <div class="muted-small">Role: <?php echo htmlspecialchars(ucfirst($user['role'])); ?></div>
            </div>
          </div>

          <div class="stats mt-3">
            <div class="stat"><h3><?php echo $totalEvents; ?></h3><p class="muted">Total events</p></div>
            <div class="stat"><h3><?php echo $upcomingEvents; ?></h3><p class="muted">Upcoming</p></div>
            <div class="stat"><h3><?php echo $paidEvents; ?></h3><p class="muted">Paid events</p></div>
            <?php if (in_array($user['role'] ?? $user_role, ['organizer','admin'])): ?>
              <div class="stat"><h3><?php echo $totalOrgEvents; ?></h3><p class="muted">Your events</p></div>
              <div class="stat"><h3><?php echo $totalTicketsSold; ?></h3><p class="muted">Tickets sold</p></div>
            <?php endif; ?>
          </div>

          <div class="filters mt-3">
            <form class="d-flex flex-wrap gap-2 w-100 align-items-center" method="GET" action="dashboard.php">
              <input name="q" class="form-control" style="min-width:220px;max-width:360px" placeholder="Search..." value="<?php echo htmlspecialchars($q_search); ?>">
              <select name="category" class="form-select" style="width:160px"><option value="">All categories</option><?php foreach ($categories as $c): ?><option value="<?php echo htmlspecialchars($c); ?>" <?php if ($q_category===$c) echo 'selected'; ?>><?php echo htmlspecialchars($c); ?></option><?php endforeach; ?></select>
              <select name="location" class="form-select" style="width:160px"><option value="">All locations</option><?php foreach ($locations as $l): ?><option value="<?php echo htmlspecialchars($l); ?>" <?php if ($q_location===$l) echo 'selected'; ?>><?php echo htmlspecialchars($l); ?></option><?php endforeach; ?></select>
              <input type="date" name="from" class="form-control" style="width:160px" value="<?php echo htmlspecialchars($q_from); ?>">
              <input type="date" name="to" class="form-control" style="width:160px" value="<?php echo htmlspecialchars($q_to); ?>">
              <select name="is_paid" class="form-select" style="width:120px"><option value="">Any price</option><option value="1" <?php if ($q_paid==='1') echo 'selected'; ?>>Paid</option><option value="0" <?php if ($q_paid==='0') echo 'selected'; ?>>Free</option></select>
              <button class="btn-primary" type="submit">Apply</button>
              <a class="btn-outline" href="dashboard.php">Reset</a>
            </form>
          </div>
        </div>

        <!-- Charts -->
        <div class="d-flex gap-3 mt-3 flex-column flex-md-row">
          <div class="card" style="flex:1">
            <div class="d-flex justify-content-between align-items-center">
              <div style="font-weight:700">RSVPs & Ticket Sales — Top events</div>
              <div class="muted-small">By count</div>
            </div>
            <div style="height:260px;margin-top:12px">
              <canvas id="eventsChart"></canvas>
            </div>
          </div>

          <div class="card" style="min-width:260px;max-width:360px">
            <div style="font-weight:700">Recent Activity</div>
            <div class="muted-small">Latest joins</div>
            <div class="mt-2">
              <?php if (empty($activities)): ?><div class="muted-small">No recent activity</div><?php else: ?>
                <ul class="list-unstyled mb-0">
                  <?php foreach ($activities as $a): ?>
                    <li style="padding:8px 0;border-bottom:1px dashed #eef3ff;display:flex;justify-content:space-between">
                      <div><strong><?php echo htmlspecialchars($a['user_name']); ?></strong> joined <strong><?php echo htmlspecialchars($a['event_title']); ?></strong></div>
                      <div class="muted-small"><?php echo htmlspecialchars(fmt_date($a['registered_at'])); ?></div>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- My Registered Events -->
        <div class="card mt-4">
          <h5 style="font-weight:700;">🎟 My Registered Events</h5>
          <?php if ($joined->num_rows === 0): ?>
            <p class="muted-small mt-2">You haven’t joined any events yet.</p>
          <?php else: ?>
            <div class="events-list mt-3">
              <?php while ($j = $joined->fetch_assoc()): ?>
                <?php $thumb = trim($j['image_url']) !== '' ? $j['image_url'] : thumb_url($j['id']); ?>
                <div class="event-card">
                  <div class="event-thumb" style="background-image:url('<?php echo htmlspecialchars($thumb); ?>')"></div>
                  <div class="event-body">
                    <div class="event-title"><?php echo htmlspecialchars($j['title']); ?></div>
                    <div class="meta">📍 <?php echo htmlspecialchars($j['location']); ?> • <?php echo fmt_date($j['start_time']); ?></div>
                    <div class="meta">Joined: <?php echo fmt_date($j['registered_at']); ?></div>
                    <div class="tags mt-2">
                      <?php if ($j['is_paid']): ?>
                        <div class="tag">💰 KES <?php echo number_format((float)$j['price'],2); ?></div>
                      <?php else: ?>
                        <div class="tag">🆓 Free Event</div>
                      <?php endif; ?>
                      <?php if ($j['payment_status'] === 'paid'): ?>
                        <div class="badge-ticket">✅ Paid</div>
                      <?php elseif ($j['payment_status'] === 'pending'): ?>
                        <div class="badge-pending">⏳ Pending Payment</div>
                      <?php else: ?>
                        <div class="tag">✔️ Registered</div>
                      <?php endif; ?>
                    </div>

                    <div class="mt-2">
                      <?php if ($j['is_paid'] && $j['payment_status'] === 'pending'): ?>
                        <a class="btn-primary" href="payment.php?event_id=<?php echo (int)$j['id']; ?>">💳 Pay Now</a>
                      <?php elseif ($j['is_paid'] && $j['payment_status'] === 'paid'): ?>
                        <a class="btn-outline" href="my_tickets.php">View Ticket</a>
                      <?php endif; ?>

                      <form method="POST" action="unregister.php" style="display:inline;">
                        <input type="hidden" name="event_id" value="<?php echo (int)$j['id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                        <button class="btn-outline" type="submit" onclick="return confirm('Unregister from this event?');">Unregister</button>
                      </form>
                    </div>
                  </div>
                </div>
              <?php endwhile; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Events list -->
        <div class="events-list mt-3">
          <?php if ($events->num_rows === 0): ?>
            <div class="card"><div class="muted-small">No events found.</div></div>
          <?php endif; ?>

          <?php while ($e = $events->fetch_assoc()):
            $thumb = trim($e['image_url']) !== '' ? $e['image_url'] : thumb_url($e['id']);
            $user_has_ticket = (int)$e['user_has_ticket'] === 1;
            $user_rsvped = (int)$e['user_rsvped'] === 1;
            $user_joined = (int)$e['user_joined'] === 1;
            $is_mine = (int)$e['organizer_id'] === $user_id;
            $start = fmt_date($e['start_time']);
            $desc = mb_strimwidth(strip_tags($e['description']), 0, 320, '...');
            $payment_status = $e['payment_status'] ?? null;
          ?>
            <div class="event-card">
              <div class="event-thumb" style="background-image:url('<?php echo htmlspecialchars($thumb); ?>')"></div>
              <div class="event-body">
                <div style="display:flex;justify-content:space-between;align-items:start;gap:12px">
                  <div style="flex:1">
                    <div class="event-title"><?php echo htmlspecialchars($e['title']); ?></div>
                    <div class="meta"><?php echo htmlspecialchars($start); ?> • <?php echo htmlspecialchars($e['location']); ?></div>
                    <div class="meta">By <?php echo htmlspecialchars($e['organizer_name'] ?? 'Unknown'); ?> • <?php echo (int)$e['total_attendees']; ?> joined</div>
                    <div class="event-desc mt-2"><?php echo htmlspecialchars($desc); ?></div>
                    <div class="tags mt-2">
                      <?php if ($e['is_paid']): ?>
                        <div class="tag">💲 KES <?php echo number_format((float)$e['price'],2); ?></div>
                      <?php else: ?>
                        <div class="tag">🆓 Free</div>
                      <?php endif; ?>
                      <div class="tag">📣 <?php echo (int)$e['total_rsvps']; ?> RSVPs</div>
                      <div class="tag">🎟 <?php echo (int)$e['total_tickets']; ?> tickets</div>
                      <?php if ($user_has_ticket): ?><div class="badge-ticket">🎟 Ticket Owned</div><?php endif; ?>
                      <?php if ($user_rsvped): ?><div class="tag">✔️ RSVP'd</div><?php endif; ?>
                      <?php if ($user_joined): ?>
                        <?php if ($e['is_paid'] && $payment_status === 'paid'): ?>
                          <div class="tag">✅ Joined (Paid)</div>
                        <?php elseif ($e['is_paid'] && $payment_status !== 'paid'): ?>
                          <div class="tag">⏳ Joined (Pending payment)</div>
                        <?php else: ?>
                          <div class="tag">✅ Joined</div>
                        <?php endif; ?>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end">
                    <a class="btn-outline" href="event_detail.php?id=<?php echo (int)$e['id']; ?>">Details</a>

                    <?php if ($is_mine && in_array($user['role'] ?? $user_role, ['organizer','admin'])): ?>
                      <a class="btn-outline" href="create_event.php?edit=<?php echo (int)$e['id']; ?>">Edit</a>
                      <a class="btn-outline" href="export_attendees.php?event_id=<?php echo (int)$e['id']; ?>">Export</a>
                      <a class="btn-outline" href="organizer/attendees.php?event_id=<?php echo (int)$e['id']; ?>">👥 View Attendees</a>
                    <?php else: ?>
                      <?php if ($user_joined): ?>
                        <?php if ($e['is_paid'] && $payment_status !== 'paid'): ?>
                          <a class="btn-primary" href="payment.php?event_id=<?php echo (int)$e['id']; ?>">💳 Complete Payment</a>
                        <?php else: ?>
                          <form method="POST" action="unregister.php" style="margin:0">
                            <input type="hidden" name="event_id" value="<?php echo (int)$e['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                            <button class="btn-outline" type="submit">Unregister</button>
                          </form>
                        <?php endif; ?>
                      <?php else: ?>
                        <form method="POST" action="join_event.php" style="margin:0">
                          <input type="hidden" name="event_id" value="<?php echo (int)$e['id']; ?>">
                          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                          <?php if ($e['is_paid']): ?>
                            <button class="btn-primary" type="submit">Join & Pay</button>
                          <?php else: ?>
                            <button class="btn-primary" type="submit">Join</button>
                          <?php endif; ?>
                        </form>
                      <?php endif; ?>
                    <?php endif; ?>

                    <form method="POST" action="rsvp.php" style="margin:0;">
                      <input type="hidden" name="event_id" value="<?php echo (int)$e['id']; ?>">
                      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf); ?>">
                      <?php if ($user_rsvped): ?>
                        <button class="btn-outline" type="submit" name="action" value="cancel">Cancel RSVP</button>
                      <?php else: ?>
                        <button class="btn-outline" type="submit" name="action" value="going">RSVP Going</button>
                      <?php endif; ?>
                    </form>

                    <?php if (!$user_has_ticket): ?>
                      <a class="btn-outline" href="buy_ticket.php?event_id=<?php echo (int)$e['id']; ?>">Buy Ticket</a>
                    <?php else: ?>
                      <a class="btn-outline" href="my_tickets.php">My Tickets</a>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
          <?php endwhile; ?>
        </div>
      </main>

      <!-- SIDEBAR -->
      <aside class="sidebar">
        <div class="card panel">
          <div class="d-flex gap-3 align-items-center">
            <div style="width:56px;height:56px;border-radius:10px;background:linear-gradient(90deg,var(--accent1),var(--accent2));display:flex;align-items:center;justify-content:center;font-weight:700;color:#fff">
              <?php echo htmlspecialchars(strtoupper(substr($user['name'] ?? 'U',0,1))); ?>
            </div>
            <div>
              <div style="font-weight:700"><?php echo htmlspecialchars($user['name']); ?></div>
              <div class="muted-small"><?php echo htmlspecialchars($user['email']); ?></div>
            </div>
          </div>

          <?php if (in_array($user['role'] ?? $user_role, ['organizer','admin'])): ?>
            <a class="quick-link" href="create_event.php">Create New Event</a>
            <a class="quick-link" href="promote_event.php">Promote Event</a>
          <?php endif; ?>

          <hr style="margin:12px 0;border-color:#eef3ff">

          <div style="font-weight:700">Top Events (RSVP)</div>
          <div class="mt-2">
            <?php if (empty($chartLabels)): ?>
              <div class="muted-small">No events to show</div>
            <?php else: ?>
              <?php for ($i=0;$i<count($chartLabels);$i++): ?>
                <div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px dashed #f1f5ff">
                  <div style="font-weight:600"><?php echo htmlspecialchars($chartLabels[$i]); ?></div>
                  <div class="muted-small"><?php echo (int)$chartRsvps[$i]; ?> RSVPs • <?php echo (int)$chartTickets[$i]; ?> tickets</div>
                </div>
              <?php endfor; ?>
            <?php endif; ?>
          </div>
        </div>

        <div class="card mt-3">
          <div style="font-weight:700">Quick Links</div>
          <a class="quick-link" href="events.php">Explore Events</a>
          <a class="quick-link" href="my_tickets.php">My Tickets</a>
          <?php if (in_array($user['role'] ?? $user_role, ['organizer','admin'])): ?>
            <a class="quick-link" href="organizer/attendees.php">View RSVPs</a>
            <a class="quick-link" href="admin/events.php">Manage Events</a>
          <?php endif; ?>
        </div>
      </aside>
    </div>

    <div class="mt-4 text-center muted-small">© <?php echo date('Y'); ?> EventMeetup</div>
  </div>

  <!-- Chart rendering -->
  <script>
    const labels = <?php echo json_encode($chartLabels ?: [], JSON_THROW_ON_ERROR); ?>;
    const rsvps = <?php echo json_encode($chartRsvps ?: [], JSON_THROW_ON_ERROR); ?>;
    const tickets = <?php echo json_encode($chartTickets ?: [], JSON_THROW_ON_ERROR); ?>;

    const ctx = document.getElementById('eventsChart').getContext('2d');
    const gradientRsvps = ctx.createLinearGradient(0,0,0,200);
    gradientRsvps.addColorStop(0, 'rgba(37,99,235,0.28)');
    gradientRsvps.addColorStop(1, 'rgba(37,99,235,0.06)');
    const gradientTickets = ctx.createLinearGradient(0,0,0,200);
    gradientTickets.addColorStop(0, 'rgba(6,182,212,0.28)');
    gradientTickets.addColorStop(1, 'rgba(6,182,212,0.06)');

    new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label: 'RSVPs',
            data: rsvps,
            backgroundColor: gradientRsvps,
            borderColor: 'rgba(37,99,235,0.9)',
            borderWidth: 1,
            order: 2
          },
          {
            label: 'Tickets',
            data: tickets,
            backgroundColor: gradientTickets,
            borderColor: 'rgba(6,182,212,0.9)',
            borderWidth: 1,
            order: 1
          }
        ]
      },
      options: {
        responsive: true,
        scales: {
          x: { stacked: false, ticks: { color: '#0f172a' } },
          y: { beginAtZero: true, ticks: { color: '#0f172a' } }
        },
        plugins: { legend: { position: 'top' } }
      }
    });
  </script>

  <!-- Bootstrap JS -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
// cleanup
$stmt->close();
$joinedStmt->close();
$conn->close();
?>
