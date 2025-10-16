
// main.js - core frontend logic

async function apiRequest(url, method = "GET", data = null) {
  try {
    const options = { 
      method, 
      headers: { "Content-Type": "application/json" },
      credentials: "include"
    };
    if (data) options.body = JSON.stringify(data);

    const res = await fetch(url, options);
    const text = await res.text();
    try {
      return JSON.parse(text);
    } catch {
      console.warn("Non-JSON response:", text);
      return { status: "error", message: "Invalid server response" };
    }
  } catch (error) {
    console.error("API request failed:", error);
    return { status: "error", message: "Network or server error" };
  }
}

function showMessage(type, message) {
  const old = document.querySelector(".alert-box");
  if (old) old.remove();

  const div = document.createElement("div");
  div.className = `alert-box fixed top-4 right-4 px-4 py-2 rounded-lg shadow-lg text-white font-medium ${
    type === "success" ? "bg-green-600" : "bg-red-600"
  }`;
  div.textContent = message;
  document.body.appendChild(div);
  setTimeout(() => div.remove(), 3000);
}

async function loadEvents() {
  const container = document.getElementById("eventsContainer");
  container.innerHTML = "<p class='text-gray-500'>Loading events...</p>";

  const res = await apiRequest("/api/events/list.php", "GET");

  if (res.status === "success" && res.events?.length > 0) {
    container.innerHTML = res.events.map(event => `
      <div class="p-4 border rounded-lg shadow hover:shadow-md transition">
        <h3 class="text-lg font-semibold mb-1">${event.title}</h3>
        <p class="text-gray-600 text-sm mb-2">${event.description}</p>
        <p class="text-gray-500 text-xs">📅 ${event.date}</p>
        <button onclick="joinEvent(${event.id})" 
                class="mt-2 px-3 py-1 bg-blue-600 text-white rounded hover:bg-blue-700">
          Join Event
        </button>
      </div>
    `).join("");
  } else {
    container.innerHTML = `<p class='text-gray-500'>${res.message || "No events available."}</p>`;
  }
}

async function joinEvent(id) {
  const res = await apiRequest("/api/events/join.php", "POST", { event_id: id });
  showMessage(res.status, res.message);
  if (res.status === "success") loadEvents();
}
