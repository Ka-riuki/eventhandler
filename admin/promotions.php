<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'organizer')) {
    header("Location: login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Admin Dashboard - Promotions</title>
  <link rel="stylesheet" href="../frontend/assets/css/admin.css">
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f8; margin: 0; }
    .sidebar { width: 220px; background: #007bff; color: #fff; position: fixed; top: 0; bottom: 0; padding-top: 20px; }
    .sidebar a { display: block; color: #fff; padding: 12px 20px; text-decoration: none; }
    .sidebar a:hover { background: #0056b3; }
    .main { margin-left: 240px; padding: 20px; }
    table { width: 100%; border-collapse: collapse; margin-top: 20px; background: #fff; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    th { background: #007bff; color: #fff; }
    button { padding: 6px 10px; border: none; border-radius: 4px; cursor: pointer; }
    .paid { background: #28a745; color: #fff; }
    .delete { background: #dc3545; color: #fff; }
    .create { background: #007bff; color: #fff; margin-top: 10px; }
    h2 { margin-top: 0; }
  </style>
</head>
<body>
  <div class="sidebar">
    <h3 style="text-align:center;">Admin Panel</h3>
    <a href="index.php">Dashboard</a>
    <a href="events.php">Events</a>
    <a href="users.php">Users</a>
    <a href="promotions.php" style="background:#0056b3;">Promotions</a>
    <a href="logout.php">Logout</a>
  </div>

  <div class="main">
    <h2>Promotions Management</h2>
    <button class="create" onclick="showForm()">➕ Create Promotion</button>

    <div id="formSection" style="display:none; margin-top:20px;">
      <select id="event_id"></select><br>
      <label>Start Date:</label>
      <input type="datetime-local" id="start_date"><br>
      <label>End Date:</label>
      <input type="datetime-local" id="end_date"><br>
      <button onclick="createPromotion()">Submit</button>
    </div>

    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Event</th>
          <th>Start</th>
          <th>End</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="promoTable"></tbody>
    </table>
  </div>

  <script>
  async function loadPromotions() {
    const res = await fetch("../api/events/promotions_list.php");
    const promos = await res.json();
    const table = document.getElementById("promoTable");
    table.innerHTML = "";

    if (!promos.length) {
      table.innerHTML = "<tr><td colspan='6'>No promotions found.</td></tr>";
      return;
    }

    promos.forEach(p => {
      table.innerHTML += `
        <tr>
          <td>${p.id}</td>
          <td>${p.event_title}</td>
          <td>${new Date(p.start_date).toLocaleString()}</td>
          <td>${new Date(p.end_date).toLocaleString()}</td>
          <td>${p.payment_status}</td>
          <td>
            ${p.payment_status === "pending" ? `<button class='paid' onclick='markPaid(${p.id})'>Mark Paid</button>` : ""}
            <button class='delete' onclick='deletePromotion(${p.id})'>Delete</button>
          </td>
        </tr>
      `;
    });
  }

  async function markPaid(id) {
    const res = await fetch("../api/events/promotions_update.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ id, action: "mark_paid" })
    });
    const result = await res.json();
    alert(result.success ? "✅ Marked as paid!" : "❌ " + result.error);
    loadPromotions();
  }

  async function deletePromotion(id) {
    if (!confirm("Delete this promotion?")) return;
    const res = await fetch("../api/events/promotions_update.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ id, action: "delete" })
    });
    const result = await res.json();
    alert(result.success ? "🗑️ Promotion deleted!" : "❌ " + result.error);
    loadPromotions();
  }

  function showForm() {
    document.getElementById("formSection").style.display = "block";
    loadEventsDropdown();
  }

  async function loadEventsDropdown() {
    const res = await fetch("../api/events/list.php");
    const events = await res.json();
    const dropdown = document.getElementById("event_id");
    dropdown.innerHTML = "<option value=''>Select Event</option>";
    events.forEach(ev => dropdown.innerHTML += `<option value='${ev.id}'>${ev.title}</option>`);
  }

  async function createPromotion() {
    const data = {
      event_id: document.getElementById("event_id").value,
      start_date: document.getElementById("start_date").value,
      end_date: document.getElementById("end_date").value
    };
    const res = await fetch("../api/events/promote.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(data)
    });
    const result = await res.json();
    alert(result.success ? "✅ Promotion created!" : "❌ " + result.error);
    loadPromotions();
  }

  document.addEventListener("DOMContentLoaded", loadPromotions);
  </script>
</body>
</html>
