import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api } from '../api';
import { can, useAuth } from '../auth';
import { useLookups } from '../hooks';
import { Field, Notice, StatusBadge, formatDate, formatTime, teamLabel, todayISO } from '../components/ui';

const EMPTY = { team_id: '', session_date: '', start_time: '', end_time: '', location: '' };

/** UC-08 list and schedule (FR-23), and FR-27 team attendance. */
export default function TrainingPage() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const { sports, teams } = useLookups();
  const [filters, setFilters] = useState({ sport_id: '', team_id: '', status: '', from: '', to: '' });
  const [sessions, setSessions] = useState(null);
  const [listError, setListError] = useState(null);
  const [formOpen, setFormOpen] = useState(false);
  const [form, setForm] = useState(EMPTY);
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);
  const [teamStats, setTeamStats] = useState(null);

  const load = useCallback(() => {
    api('/training-sessions', { query: filters })
      .then((d) => {
        setSessions(d.data);
        setListError(null);
      })
      .catch(setListError);
  }, [filters]);
  useEffect(load, [load]);

  // FR-27: attendance percentage per player once a team is chosen.
  useEffect(() => {
    if (!filters.team_id) {
      setTeamStats(null);
      return;
    }
    api(`/teams/${filters.team_id}/attendance`).then(setTeamStats).catch(() => setTeamStats(null));
  }, [filters.team_id]);

  const filterTeams = filters.sport_id ? teams.filter((t) => t.sport_id === Number(filters.sport_id)) : teams;
  const formTeams = teams.filter((t) => can(user, 'scheduleTraining', t.id));
  const today = todayISO();

  async function schedule(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const res = await api('/training-sessions', {
        method: 'POST',
        body: { ...form, team_id: Number(form.team_id) || null, location: form.location || null },
      });
      navigate(`/training/${res.data.id}`, { state: { flash: res.message } });
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <div className="page-head">
        <h1>Training</h1>
        {can(user, 'scheduleTraining') && (
          <button className="btn primary" onClick={() => setFormOpen((o) => !o)}>
            {formOpen ? 'Close' : 'Schedule training'}
          </button>
        )}
      </div>

      {formOpen && (
        <form className="card form" onSubmit={schedule} noValidate>
          {error && !error.errors && <Notice kind="error">{error.message}</Notice>}
          <div className="form-grid">
            <Field label="Team" name="team_id" error={error} required>
              <select id="team_id" value={form.team_id} onChange={(e) => setForm({ ...form, team_id: e.target.value })}>
                <option value="">Choose a team</option>
                {formTeams.map((t) => (
                  <option key={t.id} value={t.id}>{t.sport?.name} · {teamLabel(t)}</option>
                ))}
              </select>
            </Field>
            <Field label="Date" name="session_date" error={error} required>
              <input id="session_date" type="date" value={form.session_date} onChange={(e) => setForm({ ...form, session_date: e.target.value })} />
            </Field>
            <Field label="Start time" name="start_time" error={error} required>
              <input id="start_time" type="time" value={form.start_time} onChange={(e) => setForm({ ...form, start_time: e.target.value })} />
            </Field>
            <Field label="End time" name="end_time" error={error} required>
              <input id="end_time" type="time" value={form.end_time} onChange={(e) => setForm({ ...form, end_time: e.target.value })} />
            </Field>
            <Field label="Location" name="location" error={error} hint="Optional">
              <input id="location" value={form.location} onChange={(e) => setForm({ ...form, location: e.target.value })} maxLength={150} />
            </Field>
          </div>
          <div className="actions">
            <button className="btn primary" type="submit" disabled={busy}>{busy ? 'Saving…' : 'Schedule training'}</button>
          </div>
        </form>
      )}

      <div className="filters card">
        <label>
          Sport
          <select value={filters.sport_id} onChange={(e) => setFilters({ ...filters, sport_id: e.target.value, team_id: '' })}>
            <option value="">All sports</option>
            {sports.map((s) => (
              <option key={s.id} value={s.id}>{s.name}</option>
            ))}
          </select>
        </label>
        <label>
          Team
          <select value={filters.team_id} onChange={(e) => setFilters({ ...filters, team_id: e.target.value })}>
            <option value="">All teams</option>
            {filterTeams.map((t) => (
              <option key={t.id} value={t.id}>{teamLabel(t)}</option>
            ))}
          </select>
        </label>
        <label>
          Status
          <select value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
            <option value="">Any</option>
            <option>Scheduled</option>
            <option>Cancelled</option>
          </select>
        </label>
        <label>
          From
          <input type="date" value={filters.from} onChange={(e) => setFilters({ ...filters, from: e.target.value })} />
        </label>
        <label>
          To
          <input type="date" value={filters.to} onChange={(e) => setFilters({ ...filters, to: e.target.value })} />
        </label>
      </div>

      {listError && <Notice kind="error">{Object.values(listError.errors || {})[0]?.[0] || listError.message}</Notice>}
      {!sessions && !listError && <p className="muted">Loading training sessions…</p>}
      {sessions && sessions.length === 0 && <p className="empty">No training sessions found</p>}
      {sessions && sessions.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Date</th>
                <th>Time</th>
                <th>Team</th>
                <th>Location</th>
                <th>Status</th>
                <th>Attendance</th>
              </tr>
            </thead>
            <tbody>
              {sessions.map((s) => {
                const due = s.status === 'Scheduled' && s.session_date <= today && s.attendance_recorded === 0;
                return (
                  <tr key={s.id}>
                    <td><Link to={`/training/${s.id}`}>{formatDate(s.session_date)}</Link></td>
                    <td>{formatTime(s.start_time)}–{formatTime(s.end_time)}</td>
                    <td>{teamLabel(s.team)}</td>
                    <td>{s.location || '—'}</td>
                    <td>
                      <StatusBadge value={s.status} />
                      {due && <span className="badge pending">Attendance due</span>}
                    </td>
                    <td>{s.attendance_recorded > 0 ? `${s.attended} of ${s.attendance_recorded} attended` : '—'}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {teamStats && (
        <section className="card" style={{ marginTop: '1rem' }}>
          <h2>Attendance — {teamStats.team.name}</h2>
          <p className="muted">
            {teamStats.sessions_held} session(s) held so far. Percentage = sessions Present or Late ÷ sessions recorded for the player.
          </p>
          {teamStats.data.length === 0 ? (
            <p className="muted">This team has no registered players.</p>
          ) : (
            <div className="table-wrap">
              <table>
                <thead>
                  <tr><th>Player</th><th>Attended</th><th>Attendance</th></tr>
                </thead>
                <tbody>
                  {teamStats.data.map((p) => (
                    <tr key={p.id}>
                      <td><Link to={`/players/${p.id}`}>{p.full_name}</Link> <small className="muted">{p.player_code}</small></td>
                      <td>{p.attended} of {p.sessions_held}</td>
                      <td>
                        {p.percentage === null ? (
                          <span className="muted">—</span>
                        ) : (
                          <>
                            <span className="pct-bar" aria-hidden="true"><span style={{ width: `${p.percentage}%` }} /></span>
                            {p.percentage}%
                          </>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      )}
    </>
  );
}
