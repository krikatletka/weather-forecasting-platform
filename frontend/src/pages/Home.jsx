
import { useEffect, useState } from "react";

import CitySelector from "../components/CitySelector";
import WeatherCard from "../components/WeatherCard";
import ForecastCard from "../components/ForecastCard";

function Home({
  cities,
  selectedCity,
  setSelectedCity,
  currentWeather,
  weatherLoading,
  weatherError,
}) {
  const [algorithm, setAlgorithm] = useState("historical_average");
  const [forecastResult, setForecastResult] = useState(null);
  const cityId = selectedCity?.id;
  const requestKey = cityId ? `${cityId}:${algorithm}` : null;
  const activeResult = forecastResult?.key === requestKey ? forecastResult : null;
  const selectedForecast = activeResult?.forecast ?? [];
  const forecastError = activeResult?.error ?? "";
  const forecastLoading = Boolean(requestKey && !activeResult);

  useEffect(() => {
    if (!cityId) return;

    const controller = new AbortController();
    let inFlight = false;

    async function loadForecast() {
      if (inFlight || controller.signal.aborted) return;
      inFlight = true;

      try {
        const response = await fetch(
          `http://localhost:8000/api/weather/${cityId}/forecast?algorithm=${algorithm}`,
          { signal: controller.signal }
        );

        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }

        const result = await response.json();

        if (!controller.signal.aborted) {
          setForecastResult({ key: requestKey, forecast: result.data?.forecast ?? [], error: "" });
        }
      } catch {
        if (!controller.signal.aborted) {
          setForecastResult({ key: requestKey, forecast: [], error: "Не вдалося завантажити прогноз." });
        }
      } finally {
        inFlight = false;
      }
    }

    loadForecast();

    const timer = setInterval(loadForecast, 5 * 60 * 1000);
    return () => { controller.abort(); clearInterval(timer); };
  }, [cityId, algorithm, requestKey]);

  const hasForecast = selectedForecast.length > 0;

  return (
    <main className="home-page">
      <div className="page-heading">
        <div>
          <p className="page-label">ПОГОДНИЙ МОНІТОРИНГ</p>
          <h1>Огляд погоди</h1>
          <p>Поточні показники та прогнозування погоди</p>
        </div>

        <CitySelector
          cities={cities}
          selectedCity={selectedCity}
          setSelectedCity={setSelectedCity}
        />
      </div>

      {weatherLoading && (
        <p className="weather-status">
          Завантаження погодних даних...
        </p>
      )}

      {weatherError && (
        <p className="weather-error">{weatherError}</p>
      )}

      <WeatherCard
        city={selectedCity}
        forecast={selectedForecast}
        currentWeather={currentWeather}
      />

      <div className="statistics-controls">
        <label htmlFor="forecast-algorithm">Алгоритм прогнозування:</label>
        <select id="forecast-algorithm" value={algorithm} onChange={e => setAlgorithm(e.target.value)}>
          <option value="historical_average">Historical Moving Average</option>
          <option value="similar_conditions">Similar Conditions (kNN)</option>
        </select>
      </div>
      {forecastLoading && (
        <p className="weather-status">
          Завантаження прогнозу...
        </p>
      )}

      {forecastError && (
        <p className="weather-error">{forecastError}</p>
      )}

      {!forecastLoading && !forecastError && hasForecast && (
        <ForecastCard
          forecast={selectedForecast}
          algorithm={algorithm}
        />
      )}

      {!forecastLoading && !forecastError && !hasForecast && (
        <p className="weather-status">
          Для цього міста поки немає прогнозу v2 за обраним алгоритмом (можливо, недостатньо відповідних історичних станів).
        </p>
      )}
    </main>
  );
}

export default Home;
