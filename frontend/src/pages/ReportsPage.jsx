import { useMemo, useState } from 'react';
import { api } from '../api';
import { can, useAuth } from '../auth';
import { useLookups } from '../hooks';
import BarChart from '../components/BarChart';
import { Field, Notice, formatDate, formatDateTime, teamLabel } from '../components/ui';

const TYPES = [
  { value: 'players', label: 'Players', help: 'Availability, matches played and attendance per player.' },
  { value: 'teams', label: 'Teams', help: 'Squad size, results, goals or points and training per team.' },
  { value: 'attendance', label: 'Attendance', help: 'Training attendance by status and percentage per player.' },
  { value: 'matches', label: 'Matches', help: 'Every match in the period with its result.' },
  { value: 'performance', label: 'Performance', help: 'Season statistics per player for one sport. Choose a sport or team.' },
];
const EMPTY = { type: 'players', sport_id: '', team_id: '', player_id: '', from: '', to: '' };

function cell(col, value) {
  if (value === null || value === undefined || value === '') return '—';
  if (col.type === 'percent') return `${value}%`;
  if (col.type === 'date') return formatDate(value);
  return value;
}

/** UC-13 Generate Performance Report (FR-41, FR-42): filters, then the same figures as a table and a chart. */
export default function ReportsPage() {
  const { user } = useAuth();
  const { sports, teams } = useLookups();
  const [filters, setFilters] = useState(EMPTY);
  const [players, setPlayers] = useState([]);
  const [report, setReport] = useState(null);
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);
  const [seriesKey, setSeriesKey] = useState('');

  const teamOptions = teams.filter((t) => !filters.sport_id || t.sport_id === Number(filters.sport_id));

  function set(field, value) {
    const next = { ...filters, [field]: value };
    // Keep the dependent filters consistent with the choice above them.
    if (field === 'sport_id') {
      next.team_id = '';
      next.player_id = '';
      setPlayers([]);
    }
    if (field === 'team_id') {
      next.player_id = '';
      setPlayers([]);
      if (value) api('/players', { query: { team_id: value } }).then((d) => setPlayers(d.data)).catch(() => setPlayers([]));
    }
    setFilters(next);
  }

  async function generate(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const data = await api('/reports', { query: filters });
      setReport(data);
      setSeriesKey(data.chart?.series?.[0]?.key || '');
    } catch (err) {
      setReport(null);
      setError(err);
    } finally {
      setBusy(false);
    }
  }

  const chartRows = useMemo(() => {
    if (!report?.chart) return [];
    if (report.chart.rows) return report.chart.rows;
    const key = seriesKey || report.chart.series?.[0]?.key;
    return report.rows.map((r) => ({ label: r[report.chart.label_key], value: r[key] }));
  }, [report, seriesKey]);

  const series = report?.chart?.series || [];
  const currentSeries = series.find((s) => s.key === seriesKey) || series[0];
  const unit = currentSeries?.key?.endsWith('_pct') ? '%' : '';

  function downloadCsv() {
    const escape = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const lines = [
      report.columns.map((c) => escape(c.label)).join(','),
      ...report.rows.map((r) => report.columns.map((c) => escape(r[c.key])).join(',')),
    ];
    const blob = new Blob([`\uFEFF${lines.join('\r\n')}`], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `clubmanager-${report.type}-report.csv`;
    a.click();
    URL.revokeObjectURL(url);
  }

  if (!can(user, 'viewReports')) return <Notice kind="error">Only the administrator and coaches can generate reports.</Notice>;

  const help = TYPES.find((t) => t.value === filters.type)?.help;
  const generalError = error && (!error.errors || Object.keys(error.errors).length === 0);

  return (
    <>
      <div className="page-head">
        <h1>Reports</h1>
        {report && report.rows.length > 0 && (
          <div className="actions">
            <button className="btn ghost" onClick={downloadCsv}>Download CSV</button>
            <button className="btn ghost" onClick={() => window.print()}>Print</button>
          </div>
        )}
      </div>

      <form className="card" onSubmit={generate} noValidate>
        <div className="filters">
          <Field label="Report" name="type" error={error} required>
            <select id="type" value={filters.type} onChange={(e) => { set('type', e.target.value); setReport(null); }}>
              {TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
            </select>
          </Field>
          <Field label="Sport" name="sport_id" error={error} required={filters.type === 'performance' && !filters.team_id}>
            <select id="sport_id" value={filters.sport_id} onChange={(e) => set('sport_id', e.target.value)}>
              <option value="">All sports</option>
              {sports.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
            </select>
          </Field>
          <Field label="Team" name="team_id" error={error}>
            <select id="team_id" value={filters.team_id} onChange={(e) => set('team_id', e.target.value)}>
              <option value="">All teams</option>
              {teamOptions.map((t) => <option key={t.id} value={t.id}>{teamLabel(t)}</option>)}
            </select>
          </Field>
          <Field label="Player" name="player_id" error={error} hint={!filters.team_id ? 'Choose a team first.' : undefined}>
            <select id="player_id" value={filters.player_id} disabled={!filters.team_id} onChange={(e) => set('player_id', e.target.value)}>
              <option value="">All players</option>
              {players.map((p) => <option key={p.id} value={p.id}>{p.full_name}</option>)}
            </select>
          </Field>
          <Field label="From" name="from" error={error}>
            <input id="from" type="date" value={filters.from} onChange={(e) => set('from', e.target.value)} />
          </Field>
          <Field label="To" name="to" error={error}>
            <input id="to" type="date" value={filters.to} min={filters.from || undefined} onChange={(e) => set('to', e.target.value)} />
          </Field>
        </div>
        {help && <p className="muted small">{help}</p>}
        <div className="actions">
          <button type="button" className="btn ghost" onClick={() => { setFilters(EMPTY); setPlayers([]); setReport(null); setError(null); }}>Clear</button>
          <button className="btn primary" type="submit" disabled={busy}>{busy ? 'Generating…' : 'Generate report'}</button>
        </div>
      </form>

      {generalError && <Notice kind="error">{error.message}</Notice>}

      {report && (
        <>
          <div className="report-head">
            <h2>{report.title}</h2>
            <p className="muted small">
              {[report.filters.sport, report.filters.team, report.filters.player].filter(Boolean).join(' · ') || 'All sports and teams'}
              {' · '}
              {report.filters.from || report.filters.to
                ? `${report.filters.from ? formatDate(report.filters.from) : 'start'} to ${report.filters.to ? formatDate(report.filters.to) : 'today'}`
                : 'All dates'}
              {' · '}Generated {formatDateTime(report.generated_at)}
            </p>
          </div>

          {report.rows.length === 0 ? (
            <p className="empty">{report.empty_message}</p>
          ) : (
            <>
              <div className="total-tiles">
                {report.summary.map((s) => (
                  <div className="stat" key={s.label}><span>{s.label}</span><strong>{s.value}</strong></div>
                ))}
              </div>

              <section className="card">
                <div className="chart-head">
                  <h2>{report.chart.title || currentSeries?.label}</h2>
                  {series.length > 1 && (
                    <label className="season-picker">
                      Show
                      <select value={seriesKey} onChange={(e) => setSeriesKey(e.target.value)}>
                        {series.map((s) => <option key={s.key} value={s.key}>{s.label}</option>)}
                      </select>
                    </label>
                  )}
                </div>
                <BarChart rows={chartRows} title={report.chart.title || currentSeries?.label || report.title} unit={unit} />
              </section>

              <div className="table-wrap">
                <table>
                  <caption className="sr-only">{report.title}</caption>
                  <thead>
                    <tr>
                      {report.columns.map((c) => (
                        <th key={c.key} scope="col" className={c.type === 'number' || c.type === 'percent' ? 'num' : undefined}>{c.label}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {report.rows.map((r, i) => (
                      <tr key={i}>
                        {report.columns.map((c) => (
                          <td key={c.key} className={c.type === 'number' || c.type === 'percent' ? 'num' : undefined}>{cell(c, r[c.key])}</td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <p className="muted small">{report.record_count} row(s).</p>
            </>
          )}
        </>
      )}
    </>
  );
}
