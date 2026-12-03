
import SchoolCard from "../components/SchoolCard";

export default function OverviewPage({ entities, onSelect }) {
  return (
    <main>
      {entities.length > 0 ? (
        <section
          className="school-grid"
          aria-label="University and schools overview"
        >
          {entities.map((entity) => (
            <SchoolCard
              key={entity.id}
              entity={entity}
              onSelect={onSelect}
            />
          ))}
        </section>
      ) : (
        <div className="academic-empty-state">
          <div className="academic-empty-icon">▦</div>
          <h2>No schools found</h2>
          <p>
            There are no configured school categories
            under the selected academic year and semester.
          </p>
        </div>
      )}
    </main>
  );
}
