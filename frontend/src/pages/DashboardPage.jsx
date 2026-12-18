import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { can, useAuth } from '../auth';
import { Notice, formatDate, formatDateTime, formatTime, teamLabel } from '../components/ui';

/** UC-02 View Dashboard (FR-40). */
export default function DashboardPage() {
  const { user } = useAuth();
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);

  useEffect(() => {
    api('/dashboard').then(setData).catch(setError);
  }, []);

  if (error) return <Notice kind="error">{error.message}</Notice>;
  if (!data) return <p className="muted">Loading dashboard…</p>;

  const { counts } = data;

  return (
    <>
      <h1>Welcome, {user.name.split(' ')[0]}</h1>
      {user.role === 'coach' && (
        <p className="muted">Showing your teams: {user.teams.map(teamLabel).join(', ') || 'none assigned yet'}.</p>
      )}

      <div className="stats">
        <Link to="/sports" className="stat"><strong>{counts.sports}</strong><span>Sports</span></Link>
        <Link to="/teams" className="stat"><strong>{counts.teams}</strong><span>Teams</span></Link>
        {counts.players !== null && (
          <Link to="/players" className="stat"><strong>{counts.players}</strong><span>Players</span></Link>
        )}
      </div>

      <div className="grid-2">
        {can(user, 'viewMatches') && (
          <section className="card">
            <h2>Waiting for a result</h2>
            {data.awaiting_result.length === 0 ? (
              <p className="muted">No played matches are missing a result.</p>
            ) : (
              <ul className="list">
                {data.awaiting_result.map((m) => (
                  <li key={m.id}>
                    <Link to={`/matches/${m.id}`}>
                      {teamLabel(m.team)} vs {m.opponent_name}
                    </Link>
                    <small className="muted"> · {formatDate(m.match_date)}</small>
                  </li>
                ))}
              </ul>
            )}
          </section>
        )}

        {can(user, 'viewMatches') && (
          <section className="card">
            <h2>Upcoming matches</h2>
            {data.upcoming_matches.length === 0 ? (
              <p className="muted">No upcoming matches.</p>
            ) : (
              <ul className="list">
                {data.upcoming_matches.map((m) => (
                  <li key={m.id}>
                    <Link to={`/matches/${m.id}`}>
                      {teamLabel(m.team)} vs {m.opponent_name}
                    </Link>
                    <small className="muted">
                      {' '}· {formatDate(m.match_date)} {formatTime(m.match_time)} · {m.home_away}
                    </small>
                  </li>
                ))}
              </ul>
            )}
          </section>
        )}

        {data.upcoming_training !== null && (
          <section className="card">
            <h2>Upcoming training</h2>
            {data.upcoming_training.length === 0 ? (
              <p className="muted">No upcoming training sessions.</p>
            ) : (
              <ul className="list">
                {data.upcoming_training.map((t) => (
                  <li key={t.id}>
                    <Link to={`/training/${t.id}`}>{teamLabel(t.team)}</Link>
                    <small className="muted">
                      {' '}· {formatDate(t.session_date)} {formatTime(t.start_time)}–{formatTime(t.end_time)}
                      {t.location ? ` · ${t.location}` : ''}
                    </small>
                  </li>
                ))}
              </ul>
            )}
          </section>
        )}

        <section className="card">
          <h2>Recent updates</h2>
          {data.recent_updates.length === 0 ? (
            <p className="muted">Nothing yet.</p>
          ) : (
            <ul className="list">
              {data.recent_updates.map((u) => (
                <li key={u.id}>
                  <Link to={updateLink(u)}>{u.summary}</Link>
                  <small className="muted"> · {u.user?.name ?? 'System'} · {formatDateTime(u.created_at)}</small>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  );
}

/** Where a "Recent updates" entry leads, by the type of record that changed. */
function updateLink(u) {
  switch (u.auditable_type) {
    case 'match':
      return u.action === 'statistics' ? `/matches/${u.auditable_id}/statistics` : `/matches/${u.auditable_id}`;
    case 'indicator':
      return '/indicators';
    case 'staff':
      return '/staff';
    case 'team':
      return '/teams';
    case 'sport':
      return '/sports';
    case 'training':
      return `/training/${u.auditable_id}`;
    case 'user':
      return '/users';
    case 'club':
      return '/club';
    case 'player':
      return `/players/${u.auditable_id}`;
    default:
      return '/';
  }
}
