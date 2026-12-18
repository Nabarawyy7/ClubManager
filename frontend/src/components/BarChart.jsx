/**
 * Simple horizontal bar chart in SVG (FR-42). It draws exactly the values it is given,
 * so it always matches the table that is built from the same rows.
 */
export default function BarChart({ rows, title, unit = '' }) {
  const data = rows.filter((r) => r.value !== null && r.value !== undefined);
  if (data.length === 0) return <p className="muted">No values to chart.</p>;

  const shown = data.slice(0, 25);
  const max = Math.max(...shown.map((r) => Number(r.value)), 0) || 1;
  const labelW = 170;
  const barArea = 440;
  const rowH = 28;
  const top = 10;
  const height = top + shown.length * rowH + 24;
  const width = labelW + barArea + 60;
  const ticks = [0, 0.25, 0.5, 0.75, 1].map((t) => t * max);
  const fmt = (v) => (Number.isInteger(v) ? v : Number(v).toFixed(1));
  const clip = (s) => (String(s).length > 24 ? `${String(s).slice(0, 23)}…` : String(s));

  return (
    <figure className="chart-figure">
      <svg className="chart" viewBox={`0 0 ${width} ${height}`} role="img" aria-label={`${title}: bar chart`}>
        {ticks.map((t, i) => {
          const x = labelW + (t / max) * barArea;
          return (
            <g key={i}>
              <line className="grid" x1={x} x2={x} y1={top} y2={height - 20} />
              <text x={x} y={height - 6} fontSize="11" textAnchor="middle" className="value">{fmt(t)}{unit}</text>
            </g>
          );
        })}
        {shown.map((r, i) => {
          const y = top + i * rowH;
          const w = Math.max((Number(r.value) / max) * barArea, Number(r.value) > 0 ? 2 : 0);
          return (
            <g key={`${r.label}-${i}`}>
              <title>{`${r.label}: ${fmt(Number(r.value))}${unit}`}</title>
              <text x={labelW - 8} y={y + rowH / 2 + 4} fontSize="12" textAnchor="end">{clip(r.label)}</text>
              <rect className="bar" x={labelW} y={y + 5} width={w} height={rowH - 10} rx="3" />
              <text x={labelW + w + 6} y={y + rowH / 2 + 4} fontSize="12" className="value">{fmt(Number(r.value))}{unit}</text>
            </g>
          );
        })}
        <line className="axis" x1={labelW} x2={labelW} y1={top} y2={height - 20} />
      </svg>
      {data.length > shown.length && (
        <figcaption className="muted small">The chart shows the first {shown.length} of {data.length} rows; the table lists all of them.</figcaption>
      )}
    </figure>
  );
}
