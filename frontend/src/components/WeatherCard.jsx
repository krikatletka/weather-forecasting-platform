function WeatherCard({ city, currentWeather = null }) {
  const hasApiData = Boolean(currentWeather);
  const temperature = currentWeather?.temperature;
  const humidity = currentWeather?.humidity;
  const wind = currentWeather?.wind_speed;
  const pressure = currentWeather?.surface_pressure;
  const precipitation = currentWeather?.precipitation;

  // Перетворення погодного коду API на іконку
  function getWeatherIcon(code) {
    if (code === 0) return "☀️";
    if ([1, 2].includes(code)) return "⛅";
    if (code === 3) return "☁️";
    if ([45, 48].includes(code)) return "🌫️";
    if ([51, 53, 55, 56, 57].includes(code)) return "🌦️";

    if ([61, 63, 65, 66, 67, 80, 81, 82].includes(code)) {
      return "🌧️";
    }

    if ([71, 73, 75, 77, 85, 86].includes(code)) {
      return "❄️";
    }

    if ([95, 96, 99].includes(code)) {
      return "⛈️";
    }

    return "🌤️";
  }

  const icon = hasApiData
    ? getWeatherIcon(Number(currentWeather.weather_code))
    : "—";

  function getCondition(weatherIcon) {
    if (weatherIcon === "☀️") return "Ясно";
    if (weatherIcon === "⛅") return "Мінлива хмарність";
    if (weatherIcon === "☁️") return "Хмарно";
    if (weatherIcon === "🌫️") return "Туман";
    if (weatherIcon === "🌦️") return "Мряка";
    if (weatherIcon === "🌧️") return "Дощ";
    if (weatherIcon === "❄️") return "Сніг";
    if (weatherIcon === "⛈️") return "Гроза";

    return "Невідомо";
  }

  const feelsLike = currentWeather?.apparent_temperature;

  // Перетворення напрямку вітру з градусів у сторони світу
  function getWindDirection(degrees) {
    if (degrees === null || degrees === undefined) {
      return "";
    }

    const directions = ["Пн", "ПнСх", "Сх", "ПдСх", "Пд", "ПдЗх", "Зх", "ПнЗх"];

    const index = Math.round(Number(degrees) / 45) % 8;

    return directions[index];
  }

  const windDirection = hasApiData
    ? getWindDirection(currentWeather.wind_direction)
    : "";

  function formatValue(value, digits = 0) {
    if (value === null || value === undefined || value === "") {
      return "—";
    }

    const number = Number(value);

    if (!Number.isFinite(number)) {
      return "—";
    }

    return digits > 0 ? number.toFixed(digits) : number;
  }

  return (
    <div className="weather-card">
      <div className="weather-card-top">
        <div>
          <p className="card-label">ПОТОЧНА ПОГОДА</p>
          <h2>{city?.name ?? "—"}</h2>
          <p className="weather-condition">{getCondition(icon)}</p>
        </div>

        <div className="weather-icon">{icon}</div>
      </div>

      <div className="temperature">
        {formatValue(temperature, 1)}°<span>C</span>
      </div>

      <p className="feels-like">
        Відчувається як {formatValue(feelsLike, 1)}°C
      </p>

      <div className="weather-details">
        <div className="weather-detail">
          <span>💧</span>
          <div>
            <small>Вологість</small>
            <strong>{formatValue(humidity)}%</strong>
          </div>
        </div>

        <div className="weather-detail">
          <span>🌬️</span>
          <div>
            <small>Вітер</small>
            <strong>
              {formatValue(wind)} м/с {windDirection}
            </strong>
          </div>
        </div>

        <div className="weather-detail">
          <span>🌡️</span>
          <div>
            <small>Тиск</small>
            <strong>{formatValue(pressure)} гПа</strong>
          </div>
        </div>

        <div className="weather-detail">
          <span>🌧️</span>
          <div>
            <small>Опади</small>
            <strong>{formatValue(precipitation, 2)} мм</strong>
          </div>
        </div>
      </div>

      {hasApiData && currentWeather.recorded_at && (
        <p className="weather-data-source">
          Дані Open-Meteo (модель):{" "}
          {new Date(currentWeather.recorded_at).toLocaleString("uk-UA", {timeZone:"Europe/Kyiv"})}
        </p>
      )}
    </div>
  );
}

export default WeatherCard;
