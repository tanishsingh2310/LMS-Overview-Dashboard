
import { useEffect, useState } from "react";

import { getDashboardOverview } from "./api/dashboardApi";
import OverviewPage from "./pages/OverviewPage";
import EntityDetailsPage from "./pages/EntityDetailsPage";
import MetricDetailsPage from "./pages/MetricDetailsPage";
import UserCoursesPage from "./pages/UserCoursesPage";
import UniversityStaffPage from "./pages/UniversityStaffPage";
import "./index.css";

export default function App() {
  const [academicYears, setAcademicYears] = useState([]);
  const [selectedYearId, setSelectedYearId] = useState("");
  const [selectedSemesterId, setSelectedSemesterId] = useState("");

  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState("");

  const [selectedEntity, setSelectedEntity] = useState(null);
  const [selectedMetric, setSelectedMetric] = useState(null);
  const [selectedUserCourses, setSelectedUserCourses] = useState(null);
  const [selectedStaffType, setSelectedStaffType] = useState(null);

  async function loadOverview() {
    setLoading(true);
    setLoadError("");

    try {
      const result = await getDashboardOverview();
      const years = result.academicYears;

      if (!Array.isArray(years)) {
        throw new Error(
          "The LearningPlex has no academic years."
        );
      }

      setAcademicYears(years);

      if (years.length > 0) {
        const firstYear = years[0];
        const firstSemester = firstYear.semesters?.[0];

        setSelectedYearId(String(firstYear.id));
        setSelectedSemesterId(
          firstSemester ? String(firstSemester.id) : ""
        );
      }
    } catch (error) {
      setLoadError(
        error.message || "Unable to load dashboard data."
      );
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect
    loadOverview();
  }, []);

  const selectedYear = academicYears.find(
    (year) => String(year.id) === selectedYearId
  );

  const semesters = selectedYear?.semesters ?? [];

  const selectedSemester = semesters.find(
    (semester) => String(semester.id) === selectedSemesterId
  );

  const entities = selectedSemester?.schools ?? [];

  function handleYearChange(event) {
    const yearId = event.target.value;

    setSelectedYearId(yearId);

    const year = academicYears.find(
      (item) => String(item.id) === yearId
    );

    setSelectedSemesterId(
      year?.semesters?.[0]
        ? String(year.semesters[0].id)
        : ""
    );

    showOverview();
  }

  function handleSemesterChange(event) {
    setSelectedSemesterId(event.target.value);
    showOverview();
  }

  function showOverview() {
    setSelectedEntity(null);
    setSelectedMetric(null);
    setSelectedUserCourses(null);
    setSelectedStaffType(null);
  }

  function showEntityDetails(entity) {
    setSelectedEntity(entity);
    setSelectedMetric(null);
    setSelectedUserCourses(null);
    setSelectedStaffType(null);
  }

  function showMetricDetails(entity, metric) {
    setSelectedEntity(entity);
    setSelectedUserCourses(null);

    if (
      metric.key === "visitingFaculty" ||
      metric.key === "labInstructors"
    ) {
      setSelectedMetric(null);
      setSelectedStaffType(
        metric.key === "visitingFaculty"
          ? "visitingFaculty"
          : "labInstructor"
      );
      return;
    }

    setSelectedMetric(metric);
    setSelectedStaffType(null);
  }

  function showUserCourses(user, userType) {
    setSelectedUserCourses({ user, userType });
    setSelectedStaffType(null);
  }

  function showUniversityStaff(staffType) {
    setSelectedStaffType(staffType);
    setSelectedUserCourses(null);
  }

  function backToEntityDetails() {
    setSelectedMetric(null);
    setSelectedUserCourses(null);
    setSelectedStaffType(null);
  }

  if (loading) {
    return (
      <div className="university-dashboard" role="status">
        <p>Loading ...</p>
      </div>
    );
  }

  if (loadError) {
    return (
      <main className="university-dashboard" role="alert">
        <h1>Unable to load</h1>
        <p>{loadError}</p>
        <button type="button" onClick={loadOverview}>
          Retry
        </button>
      </main>
    );
  }

  return (
    <div className="university-dashboard">

      {!selectedEntity && !selectedUserCourses &&
        !selectedStaffType && (
        <div className="academic-filter-panel">

          <div className="academic-filter-heading">
            <div className="academic-filter-icon">
              <span>▦</span>
            </div>

            <div>
              <h2>Academic Overview</h2>
            </div>
          </div>

          <div className="academic-filter-controls">

            <div className="academic-filter-field">
              <label htmlFor="academic-year">
                Academic Year
              </label>

              <select
                id="academic-year"
                value={selectedYearId}
                onChange={handleYearChange}
              >
                {academicYears.map((year) => (
                  <option key={year.id} value={year.id}>
                    {year.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="academic-filter-field">
              <label htmlFor="academic-semester">
                Semester
              </label>

              <select
                id="academic-semester"
                value={selectedSemesterId}
                onChange={handleSemesterChange}
                disabled={!semesters.length}
              >
                {semesters.map((semester) => (
                  <option
                    key={semester.id}
                    value={semester.id}
                  >
                    {semester.name}
                  </option>
                ))}
              </select>
            </div>

          </div>

          <div className="academic-selection-info">
            <span className="selection-dot" />
            <strong>
              {selectedYear?.name || "No academic year"}
            </strong>
            {" · "}
            <strong>
              {selectedSemester?.name || "No semester"}
            </strong>
          </div>

        </div>
      )}

      {!selectedEntity ? (
        selectedUserCourses ? (
          <UserCoursesPage
            user={selectedUserCourses.user}
            userType={selectedUserCourses.userType}
            onBack={() => setSelectedUserCourses(null)}
          />
        ) : selectedStaffType ? (
          <UniversityStaffPage
            staffType={selectedStaffType}
            entities={entities}
            onBack={() => setSelectedStaffType(null)}
          />
        ) : (
          <OverviewPage
            entities={entities}
            onSelect={showEntityDetails}
          />
        )
      ) : selectedUserCourses ? (
        <UserCoursesPage
          user={selectedUserCourses.user}
          userType={selectedUserCourses.userType}
          onBack={() => setSelectedUserCourses(null)}
        />
      ) : selectedStaffType ? (
        <UniversityStaffPage
          staffType={selectedStaffType}
          entities={entities}
          onBack={() => setSelectedStaffType(null)}
        />
      ) : selectedMetric ? (
        <MetricDetailsPage
          key={`${selectedEntity.id}-${selectedMetric.key}`}
          entity={selectedEntity}
          metric={selectedMetric}
          onBack={backToEntityDetails}
          onUserCoursesSelect={showUserCourses}
          onUniversityStaffSelect={showUniversityStaff}
        />
      ) : (
        <EntityDetailsPage
          entity={selectedEntity}
          onBack={showOverview}
          onMetricSelect={showMetricDetails}
        />
      )}

    </div>
  );
}
