import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useLookups } from '../hooks';
import AvailabilityDialog from '../components/AvailabilityDialog';
import { Notice, StatusBadge, formatDate, teamLabel } from '../components/ui';

/** UC-12 / FR-39: players who are currently not Available, by sport and team. */
export default function AvailabilityPage() {
  const { sports, teams } = useLookups();
  const [filters, setFilters] = useState({ sport_id: '', team_id: '', availability_status: '' });
  const [result, setResult] = useState(null);
  const [error, setError] = useState(null);
  const [editing, setEditing] = useState(null);
  const [flash, setFlash] = useState('');

  const load = useCallback(() => {
    api('/players/unavailable', { query: filters })
      .then((d) => {
        setResult(d);
        setError(null);
      })
      .catch(setError);
  }, [filters]);
  useEffect(load, [load]);

  const teamOptions = teams.filter((t) => !filters.sport_id || t.sport_id === Number(filters.sport_id));
  const counts = result?.counts || {};

  return (
    <>
      <h1>Player availability</h1>
      <p className="muted">Players who are injured, suspended or unavailable. Available players are not listed.</p>
      <Notice kind="success" onClose={() => setFlash('')}>{flash}</Notice>
      {error && <Notice kind="error">{error.message}</Notice>}

      <div className="stats">
        {['Injured', 'Suspended', 'Unavailable'].map((s) => (
          <div className="stat" key={s}>
            <strong>{counts[s] || 0}</strong>
            <span>{s}</span>
          </div>
        ))}
      </div>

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
            {teamOptions.map((t) => (
              <option key={t.id} value={t.id}>{teamLabel(t)}</option>
            ))}
          </select>
        </label>
        <label>
          Status
          <select value={filters.availability_status} onChange={(e) => setFilters({ ...filters, availability_status: e.target.value })}>
            <option value="">Any</option>
            <option>Injured</option>
            <option>Suspended</option>
            <option>Unavailable</option>
          </select>
        </label>
      </div>

      {!result && !error && <p className="muted">Loading…</p>}
      {result && result.data.length === 0 && <p className="empty">Every player in this selection is available.</p>}
      {result && result.data.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Player</th>
                <th>Sport / Team</th>
                <th>Status</th>
                <th>Note</th>
                <th>Expected back</th>
                <th><span className="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              {result.data.map((p) => (
                <tr key={p.id}>
                  <td>
                    <Link to={`/players/${p.id}`}>{p.full_name}</Link>
                    <br />
                    <small className="muted">{p.player_code}{p.position ? ` · ${p.position}` : ''}</small>
                  </td>
                  <td>
                    {p.sport?.name}
                    <br />
                    <small className="muted">{teamLabel(p.team)}</small>
                  </td>
                  <td><StatusBadge value={p.availability_status} /></td>
                  <td>{p.availability_note || <span className="muted">—</span>}</td>
                  <td>
                    {formatDate(p.expected_return_date)}
                    {p.return_overdue && (
                      <>
                        {' '}
                        <span className="badge pending" title="The expected return date has passed. Review the status.">Review</span>
                      </>
                    )}
                  </td>
                  <td className="row-actions">
                    {p.can_update && (
                      <button className="btn ghost small" onClick={() => setEditing(p)}>Update</button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {editing && (
        <AvailabilityDialog
          player={editing}
          onCancel={() => setEditing(null)}
          onSaved={(res) => {
            setEditing(null);
            setFlash(res.message);
            load();
          }}
        />
      )}
    </>
  );
}
