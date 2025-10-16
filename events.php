<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Events - Event Meetup</title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f6f8; margin: 0; padding: 20px; }
    h2 { text-align: center; }
    .events-container { 
      display: grid; 
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); 
      gap: 20px; 
      margin-top: 20px;
    }
    .event-card { 
      background: #fff; 
      padding: 15px; 
      border-radius: 10px; 
      box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    }
    .event-card h3 { margin: 0 0 10px; color: #007bff; }
    .event-card p { margin: 5px 0; font-size: 14px; color: #555; }
    .event-card .category { font-size: 12px; color: #999; }
    .event-card button {
      margin-top: 10px;
      padding: 8px 15px;
      border: none;
      border-radius: 6px;
      background: #28a745;
      color: #fff;
      cursor: pointer;
    }
    .event-card button:hover { background: #218838; }
  </style>
</head>
<body>
  <h2>Upcoming Events 🎉</h2>
  <div class="events-container" id="eventsContainer">
    <p>Loading events...</p>
  </div>

  <script>
  async function loadEvents() {
    let response = await fetch("http://localhost/Project2/api/events/list.php");
    let events = await response.json();

    let container = document.getElementById("eventsContainer");
    container.innerHTML = "";

    if (events.length === 0) {
      container.innerHTML = "<p>No events available.</p>";
      return;
    }

    events.forEach(event => {
      let card = document.createElement("div");
      card.className = "event-card";
      card.innerHTML = `
        <h3>${event.title}</h3>
        <p>${event.description || "No description"}</p>
        <p><strong>📍 Location:</strong> ${event.location}</p>
        <p><strong>📅 Date:</strong> ${new Date(event.start_time).toLocaleString()}</p>
        <p><strong>👤 Organizer:</strong> ${event.organizer_name}</p>
        <p class="category">Category: ${event.category}</p>
        <button onclick="viewEvent(${event.id})">View Details</button>
      `;
      container.appendChild(card);
    });
  }

  function viewEvent(id) {
    window.location.href = "event.php?id=" + id;
  }

  loadEvents();
  </script>
</body>
</html>
