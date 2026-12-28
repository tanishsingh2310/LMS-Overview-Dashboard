import { useCallback, useEffect, useRef, useState } from "react";
import { CalendarDays, GraduationCap, Layers3 } from "lucide-react";
import { getView, readRoute, routeOf, routeKey, writeRoute } from "./api/dashboardApi";
import { getMetricsForEntity } from "./config/metrics";
import OverviewPage from "./pages/OverviewPage";
import EntityDetailsPage from "./pages/EntityDetailsPage";
import MetricDetailsPage from "./pages/MetricDetailsPage";
import UserCoursesPage from "./pages/UserCoursesPage";
import UniversityStaffPage from "./pages/UniversityStaffPage";
import "./index.css";

export default function App({ initial }) {
  const [view, setView] = useState(initial);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState(null);
  const request = useRef(null);
  const panel = useRef(null);

  const navigate = useCallback(async (route, mode = "push") => {
    request.current?.abort();
    const controller = new AbortController();
    request.current = controller;
    setPending(true);
    setError(null);
    try {
      const next = await getView(route, mode === "pop" ? null : view, controller.signal);
      if (controller.signal.aborted) return;
      writeRoute(next, mode === "pop" ? "replace" : mode);
      setView(next);
      if (mode !== "pop" && (view.categoryid || next.categoryid)) {
        panel.current?.focus({ preventScroll: true });
        if (panel.current?.getBoundingClientRect().top < 0) {
          panel.current.scrollIntoView({ block: "start" });
        }
      }
    } catch (err) {
      if (!controller.signal.aborted) {
        setError({ message: err.message, route, mode });
      }
    } finally {
      if (!controller.signal.aborted) setPending(false);
    }
  }, [view]);

  useEffect(() => {
    function restore() {
      if (window.history.state?.lpRoute) navigate(readRoute(), "pop");
    }
    window.addEventListener("popstate", restore);
    return () => {
      request.current?.abort();
      window.removeEventListener("popstate", restore);
    };
  }, [navigate]);

  const { academicYears, schools, categoryid, metric, userid } = view;
  const year = academicYears.find((y) => y.id === view.yearid);
  const terms = year?.semesters ?? [];
  const term = terms.find((s) => s.id === view.semesterid);
  const entity = schools.find((s) => s.categoryId === categoryid);
  const route = routeOf(view);

  const restoreFailed = error?.mode === "pop";

  function changeTerm(yearid, semesterid) {
    navigate({ yearid, semesterid, categoryid: 0, metric: "", userid: 0 }, "replace");
  }

  function goBack() {
    if (window.history.state?.lpChild) {
      window.history.back();
      return;
    }
    const parent = userid ? { userid: 0 } : metric ? { metric: "" } : { categoryid: 0 };
    navigate({ ...route, ...parent }, "replace");
  }

  function openUser(person) {
    navigate({ ...route, userid: person.id });
  }

  return (
    <div className="university-dashboard" ref={panel} tabIndex={-1}>
      {!restoreFailed && (entity ? (
        <div className="lp-period">
          <CalendarDays size={16} aria-hidden="true" />
          {year.name}<span aria-hidden="true">/</span>{term.name}
          <span aria-hidden="true">/</span>{entity.shortname}
        </div>
      ) : (
        <section className="academic-filter-panel" aria-label="Academic period">
          <div className="academic-filter-heading">
            <div className="academic-filter-icon"><GraduationCap size={26} aria-hidden="true" /></div>
            <h2>Academic Overview</h2>
          </div>
          <div className="academic-filter-controls">
            <div className="academic-filter-field">
              <label htmlFor="academic-year"><CalendarDays size={15} aria-hidden="true" /> Academic Year</label>
              <select id="academic-year" value={view.yearid} disabled={!year || pending}
                onChange={(event) => {
                  const next = academicYears.find((item) => item.id === Number(event.target.value));
                  const nextTerm = next.semesters.find((item) => item.name === term.name) ?? next.semesters[0];
                  changeTerm(next.id, nextTerm.id);
                }}>
                {!year && <option value="0">No academic years</option>}
                {academicYears.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
              </select>
            </div>
            <div className="academic-filter-field">
              <label htmlFor="academic-semester"><Layers3 size={15} aria-hidden="true" /> Semester</label>
              <select id="academic-semester" value={view.semesterid} disabled={!term || pending}
                onChange={(event) => changeTerm(year.id, Number(event.target.value))}>
                {!term && <option value="0">No semesters</option>}
                {terms.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
              </select>
            </div>
          </div>
        </section>
      ))}
      {pending && <div role="status" className="lp-progress"><span className="sr-only">Updating report</span></div>}
      {view.notice && <p role="status" className="lp-notice">{view.notice}</p>}
      {error && <div role="alert" className="lp-notice">
        <span>{error.message}</span>
        {restoreFailed && <button type="button" className="reset-filters-button"
          onClick={() => changeTerm(view.yearid, view.semesterid)}>Academic Overview</button>}
        <button type="button" className="primary-link-button"
          onClick={() => navigate(error.route, error.mode)}>Retry</button>
      </div>}
      <div key={routeKey(view)} inert={pending} aria-busy={pending}>
        {!restoreFailed && (
          <DashboardContent view={view} entity={entity} navigate={navigate} goBack={goBack} openUser={openUser} />
        )}
      </div>
    </div>
  );
}

function DashboardContent({ view, entity, navigate, goBack, openUser }) {
  const { schools, metric, userid, records } = view;
  const route = routeOf(view);
  if (!entity) {
    return <OverviewPage entities={schools}
      onSelect={(school) => navigate({ ...route, categoryid: school.categoryId })} />;
  }
  if (!metric) {
    return <EntityDetailsPage entity={entity} onBack={goBack}
      onMetricSelect={(_, item) => navigate({ ...route, metric: item.key })} />;
  }
  if (metric === "visitingFaculty" || metric === "labInstructors") {
    return <UniversityStaffPage staffType={metric} records={records}
      onUserSelect={openUser} onBack={goBack} />;
  }
  if (userid) {
    return <UserCoursesPage user={records.user} courses={records.courses}
      userType={metric === "students" ? "student" : "teacher"} onBack={goBack} />;
  }
  return <MetricDetailsPage entity={entity} records={records}
    metric={getMetricsForEntity(entity).find((item) => item.key === metric)}
    onBack={goBack} onUserCoursesSelect={openUser} />;
}