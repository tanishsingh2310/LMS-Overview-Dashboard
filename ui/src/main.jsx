import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import App from "./App.jsx";
import { writeRoute } from "./api/dashboardApi";

const root = document.getElementById("root");
const payload = document.getElementById("lp-initial");

if (root && payload) {
  const initial = JSON.parse(payload.textContent);
  payload.remove();
  writeRoute(initial, "replace");
  createRoot(root).render(
    <StrictMode>
      <App initial={initial} />
    </StrictMode>
  );
}