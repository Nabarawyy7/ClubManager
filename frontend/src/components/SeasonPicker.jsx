/** Season (calendar year) selector used by the FR-36 statistics views. */
export default function SeasonPicker({ season, seasons, onChange, id = 'season' }) {
  const options = seasons.includes(season) ? seasons : [season, ...seasons];
  return (
    <div className="season-picker">
      <label htmlFor={id}>Season</label>
      <select id={id} value={season} onChange={(e) => onChange(e.target.value)}>
        {options.map((y) => (
          <option key={y} value={y}>{y}</option>
        ))}
      </select>
    </div>
  );
}
