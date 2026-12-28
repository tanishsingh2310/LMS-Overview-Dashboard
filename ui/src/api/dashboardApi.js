const keys = {
  yearid: "lpyear", semesterid: "lpsem", categoryid: "lpschool",
  metric: "lpmetric", userid: "lpuser",
};

export function routeOf(view) {
  return Object.fromEntries(Object.keys(keys).map((key) => [key, view[key]]));
}

export function routeKey(view) {
  return Object.values(routeOf(view)).join("/");
}

export function readRoute() {
  const params = new URL(window.location.href).searchParams;
  return Object.fromEntries(Object.entries(keys).map(([key, name]) => [
    key, key === "metric" ? params.get(name) || "" : Number(params.get(name)) || 0,
  ]));
}

// Keep the host page's path, query, fragment and existing browser state intact.
export function writeRoute(view, mode) {
  const url = new URL(window.location.href);
  for (const [key, name] of Object.entries(keys)) {
    if (view[key]) url.searchParams.set(name, view[key]);
    else url.searchParams.delete(name);
  }
  const state = { ...window.history.state };
  if (mode !== "replace" || state.lpRoute !== routeKey(view)) {
    delete state.lpTable;
    state.lpChild = mode === "push";
  }
  state.lpRoute = routeKey(view);
  window.history[mode === "push" ? "pushState" : "replaceState"](state, "", url);
}

async function request(action, params, signal) {
  const { endpoint, sesskey } = document.getElementById("root").dataset;
  if (!endpoint || !sesskey) throw new Error("The LearningPlex connection is unavailable.");
  const response = await fetch(endpoint, {
    method: "POST",
    credentials: "same-origin",
    cache: "no-store",
    headers: { Accept: "application/json" },
    body: new URLSearchParams({ action, sesskey, ...params }),
    signal,
  });
  const result = await response.json().catch(() => null);
  if (!response.ok || !result?.success || !result.data) {
    throw new Error(result?.message || "LearningPlex could not retrieve this report. Please try again.");
  }
  return result.data;
}

// A term change or a browser Back/Forward restores a validated, fresh view.
// Drill-downs only request the records for the new level.
export async function getView(route, current, signal) {
  if (!current || current.yearid !== route.yearid || current.semesterid !== route.semesterid) {
    return request("overview", route, signal);
  }
  const school = current.schools.find((item) => item.categoryId === route.categoryid);
  if (route.categoryid && !school) throw new Error("This school is no longer available.");
  let records = {};
  if (route.userid) {
    const action = route.metric === "students" ? "student_courses" : "staff_courses";
    records = await request(action, route, signal);
  } else if (route.metric) {
    records = await request("metric_details", { ...route, school: school.shortname }, signal);
  }
  return { ...current, ...route, records, notice: "" };
}