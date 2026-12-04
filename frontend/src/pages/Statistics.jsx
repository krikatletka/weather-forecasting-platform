import { useState, useEffect } from "react";
import CitySelector from "../components/CitySelector";

const API_URL = "http://localhost:8000/api";
const algorithmNames = {
  historical_average: "Historical Moving Average",
  similar_conditions: "Similar Conditions (kNN)",
};

const formatNumber = (value) => value == null ? "—" : Number(value).toFixed(2);

function Statistics({ cities, selectedCity, setSelectedCity }) {
  const [period, setPeriod] = useState("7");
  const [result, setResult] = useState(null);
  const cityId = selectedCity.id;
  const requestKey = `${cityId}:${period}`;
  const activeResult = result?.key === requestKey ? result : null;
  const accuracy = activeResult?.accuracy;
  const error = activeResult?.error;
  const rows = accuracy?.rows ?? [];

  useEffect(() => {
    const controller = new AbortController();
    async function fetchStatistics() {
      try {
        const hours = period === "24" ? 24 : Number(period) * 24;
        // Show only the current algorithm version and operational Open-Meteo data.
        const params = new URLSearchParams({
          city_id: String(cityId), hours: String(hours), source: "model", version: "2",
        });
        const response = await fetch(`${API_URL}/predictions/accuracy?${params}`, {
          signal: controller.signal,
        });
        if (!response.ok) throw new Error("Не вдалося завантажити статистику.");
        const data = await response.json();
        if (!controller.signal.aborted) setResult({ key: requestKey, accuracy: data.data });
      } catch {
        if (!controller.signal.aborted) setResult({ key: requestKey, error: "Не вдалося завантажити статистику." });
      }
    }
    fetchStatistics();
    return () => controller.abort();
  }, [cityId, period, requestKey]);

  return (
    <main className="home-page">
      <div className="page-heading">
        <div>
          <p className="page-label">АНАЛІЗ ПОГОДИ</p>
          <h1>Статистика</h1>
          <p>Оцінювання точності власних прогнозів</p>
        </div>
        <CitySelector cities={cities} selectedCity={selectedCity} setSelectedCity={setSelectedCity} />
      </div>
      <div className="statistics-controls">
        <label htmlFor="statistics-period">Період:</label>
        <select id="statistics-period" value={period} onChange={(event) => setPeriod(event.target.value)}>
          <option value="24">24 години</option>
          <option value="7">7 днів</option>
          <option value="30">30 днів</option>
        </select>
      </div>
      {!activeResult && <p className="weather-status">Завантаження статистики...</p>}
      {error && <p className="weather-error">{error}</p>}
      {accuracy && (
        <>
          <section className="accuracy-card">
            <div className="section-heading">
              <div>
                <h2>Точність прогнозування</h2>
                <p>{selectedCity.name} — перевірено прогнозів: {accuracy.overall?.total_checked ?? 0}</p>
              </div>
            </div>
            <div className="statistics-summary">
              {Object.entries(algorithmNames).map(([algorithm, name]) => {
                const metric = accuracy.by_algorithm?.find((item) => item.algorithm === algorithm);
                return (
                  <div className="statistic-box" key={algorithm}>
                    <p>{name}</p>
                    <h2>{metric?.mae == null ? "—" : `${formatNumber(metric.mae)}°C`}</h2>
                    <p>Середня абсолютна похибка (MAE)</p>
                    <p>Перевірено: {metric?.total_checked ?? 0}</p>
                  </div>
                );
              })}
            </div>
            <p>Менша похибка означає більшу точність на доступній вибірці.</p>
          </section>
          <section className="accuracy-card">
            <h2>Прогнозовано vs Фактично</h2>
            <p>Порівняння з погодинними даними Open-Meteo (модельні оцінки, не вимірювання метеостанцій). До 100 останніх перевірок.</p>
            {rows.length ? (
              <div style={{ overflowX: "auto" }}>
                <table style={{ width: "100%", textAlign: "left", borderCollapse: "collapse" }}>
                  <thead><tr>{["Час прогнозу (UTC)", "Алгоритм", "Прогноз, °C", "Open-Meteo, °C", "Відхилення, °C"].map((heading) => <th key={heading} scope="col" style={{ padding: "12px 8px" }}>{heading}</th>)}</tr></thead>
                  <tbody>{rows.map((row) => (
                    <tr key={row.id}>
                      <td style={{ padding: "10px 8px" }}>{row.predicted_for_at}</td>
                      <td style={{ padding: "10px 8px" }}>{algorithmNames[row.algorithm_type] ?? row.algorithm_type}</td>
                      <td style={{ padding: "10px 8px" }}>{formatNumber(row.predicted_temp)}</td>
                      <td style={{ padding: "10px 8px" }}>{formatNumber(row.actual)}</td>
                      <td style={{ padding: "10px 8px" }}>{formatNumber(row.deviation)}</td>
                    </tr>
                  ))}</tbody>
                </table>
              </div>
            ) : (
              <p className="weather-status">За обраний період ще немає перевірених прогнозів. Перевірка виконується не раніше ніж через 24 години після розрахунку та за наявності відповідних погодних даних.</p>
            )}
          </section>
        </>
      )}
    </main>
  );
}

export default Statistics;
