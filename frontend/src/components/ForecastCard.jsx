import { useId } from "react";

const names = { historical_average: "Historical Moving Average", similar_conditions: "Similar Conditions (kNN)" };
const parseUtc = value => new Date(value.includes("T") ? value : value.replace(" ", "T") + "Z");
const displayDate = date => date.toLocaleString("uk-UA", {timeZone: "Europe/Kyiv", day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit"});

function ForecastCard({ forecast = [], algorithm }) {
  const gradient = useId();
  const rows = forecast.filter(row => row.predicted_for_at && row.temperature != null && Number.isFinite(Number(row.temperature)))
    .map(row => ({...row, target: parseUtc(row.predicted_for_at), temperature: Number(row.temperature)}))
    .filter(row => Number.isFinite(row.target.getTime())).sort((a,b) => a.target - b.target);
  if (!rows.length) return null;
  const first = rows[0].target.getTime();
  const last = rows.at(-1).target.getTime();
  const count = Math.round((last-first)/3600000)+1;
  const slots = Array.from({length:count}, (_,i) => rows.find(row => row.target.getTime() === first + i*3600000) ?? null);
  const width = count * 100;
  const min = Math.min(...rows.map(row=>row.temperature))-2;
  const max = Math.max(...rows.map(row=>row.temperature))+2;
  const points = slots.map((row,i)=> row ? {x:i*100+50, y:145-(row.temperature-min)/(max-min)*105,row} : null);
  const path = points.map((p,i)=>p ? `${i===0 || !points[i-1] ? "M" : "L"}${p.x},${p.y}` : "").join(" ");
  const latest = rows.map(row=>row.generated_at).filter(Boolean).sort().at(-1);
  return <div className="forecast-card">
    <div className="section-heading"><div><h2>Власний прогноз на наступні 24 години</h2><p>{names[algorithm]} · {rows.length} доступних годин · час Києва</p></div>
      {latest && <span className="forecast-badge">Останній розрахунок: {displayDate(parseUtc(latest))}</span>}
    </div>
    <p className="weather-status">Впевненість — евристична оцінка, не ймовірність. Пропуски означають відсутність розрахунку.</p>
    <div className="forecast-timeline-scroll"><div className="forecast-timeline-content">
      <div className="temperature-chart" style={{width}}><svg viewBox={`0 0 ${width} 190`} className="temperature-line" style={{width}}>
        <defs><linearGradient id={gradient}><stop offset="0%" stopColor="#55aaff"/><stop offset="100%" stopColor="#55aaff"/></linearGradient></defs>
        {[40,85,130,175].map(y=><line key={y} x1="0" y1={y} x2={width} y2={y} stroke="currentColor" opacity="0.12" strokeDasharray="5 6"/>)}
        <path d={path} stroke={`url(#${gradient})`} strokeWidth="3" fill="none" strokeLinecap="round"/>
        {points.filter(Boolean).map(p=><g key={p.row.predicted_for_at}><text x={p.x} y={p.y-12} fill="currentColor" fontSize="13" textAnchor="middle">{p.row.temperature.toFixed(1)}°</text><circle cx={p.x} cy={p.y} r="4" fill="#55aaff"/></g>)}
      </svg></div>
      <div className="forecast-list" style={{gridTemplateColumns:`repeat(${count}, 88px)`}}>{slots.map((row,i)=><div className="forecast-item" style={{width:88}} key={first+i*3600000}>
        <span className="forecast-time">{displayDate(new Date(first+i*3600000))}</span>
        {row ? <><strong>{row.temperature.toFixed(1)}°C</strong><small>Опади: {Number(row.precipitation).toFixed(2)} мм</small><small>Впевн.: {row.confidence_score == null ? "—" : `${Math.round(row.confidence_score*100)}%`}</small></> : <small>Немає прогнозу</small>}
      </div>)}</div>
    </div></div>
  </div>;
}
export default ForecastCard;
