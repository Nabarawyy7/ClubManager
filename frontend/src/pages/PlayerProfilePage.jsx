import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import { api, fieldError } from '../api';
import { useLookups } from '../hooks';
import AvailabilityDialog from '../components/AvailabilityDialog';
import PlayerSeasonStats from '../components/PlayerSeasonStats';
import { ConfirmDialog, Notice, StatusBadge, formatDate, formatDateTime, teamLabel } from '../components/ui';

/** FR-20 player profile, with UC-07 A3 (transfer) and A4 (archive). */
export default function PlayerProfilePage() {
  const { id } = useParams();
  const location = useLocation();
  const { teams } = useLookups();
  const [profile, setProfile] = useState(null);
  const [error, setError] = useState(null);
  const [flash, setFlash] = useState(location.state?.flash || '');
  const [transferTo, setTransferTo] = useState('');
  const [transferError, setTransferError] = useState(null);
  const [showTransfer, setShowTransfer] = useState(false);
  const [confirmArchive, setConfirmArchive] = useState(false);
  const [busy, setBusy] = useState(false);
  const [editAvailability, setEditAvailability] = useState(false);

  const load = useCallback(() => {
    api(`/players/${id}`).then(setProfile).catch(setError);
  }, [id]);

  useEffect(() => {
    load();
  }, [load]);

  if (error) return <Notice kind="error">{error.status === 403 ? 'You do not have access to this player.' : error.message}</Notice>;
  if (!profile) return <p className="muted">Loading profile…</p>;

  const p = profile.data;
  const canManage = profile.can_manage && !p.is_archived;
  // A3: only teams of the same sport are offered (the server also enforces this).
  const sameSportTeams = teams.filter((t) => t.sport_id === p.sport_id && t.id !== p.team_id);

  async function transfer(e) {
    e.preventDefault();
    setBusy(true);
    setTransferError(null);
    try {
      const res = await api(`/players/${id}/transfer`, { method: 'POST', body: { team_id: Number(transferTo) || null } });
      setFlash(res.message);
      setShowTransfer(false);
      setTransferTo('');
      load();
    } catch (err) {
      setTransferError(err);
    } finally {
      setBusy(false);
    }
  }

  async function archive() {
    setBusy(true);
    try {
      const res = await api(`/players/${id}/archive`, { method: 'POST' });
      setFlash(res.message);
      setConfirmArchive(false);
      load();
    } catch (err) {
      setFlash('');
      setError(err);
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <p><Link to="/players">← All players</Link></p>
      <Notice kind="success" onClose={() => setFlash('')}>{flash}</Notice>

      <div className="page-head">
        <h1>
          {p.full_name} {p.is_archived && <span className="badge archived">Archived</span>}
        </h1>
        {canManage && (
          <div className="actions">
            <Link className="btn ghost" to={`/players/${id}/edit`}>Edit</Link>
            <button className="btn ghost" onClick={() => setShowTransfer((s) => !s)}>Transfer</button>
            <button className="btn danger" onClick={() => setConfirmArchive(true)}>Archive</button>
          </div>
        )}
      </div>

      {showTransfer && (
        <form className="card inline-form" onSubmit={transfer}>
          <label htmlFor="transfer-team">Move {p.full_name} to another {p.sport?.name} team</label>
          <select id="transfer-team" value={transferTo} onChange={(e) => setTransferTo(e.target.value)}>
            <option value="">Choose a team</option>
            {sameSportTeams.map((t) => (
              <option key={t.id} value={t.id}>{teamLabel(t)}</option>
            ))}
          </select>
          <button className="btn primary" disabled={busy}>Transfer</button>
          {fieldError(transferError, 'team_id') && (
            <small className="error-text" role="alert">{fieldError(transferError, 'team_id')}</small>
          )}
        </form>
      )}

      <div className="grid-2">
        <section className="card">
          <h2>Details</h2>
          <dl className="details">
            <dt>Player ID</dt><dd>{p.player_code}</dd>
            <dt>Date of birth</dt><dd>{formatDate(p.date_of_birth)}</dd>
            <dt>Sport</dt><dd>{p.sport?.name}</dd>
            <dt>Team</dt><dd>{teamLabel(p.team)}</dd>
            <dt>Position</dt><dd>{p.position || '—'}</dd>
            <dt>Availability</dt>
            <dd>
              <StatusBadge value={p.availability_status} />
              {profile.can_update_availability && (
                <button className="btn ghost small" onClick={() => setEditAvailability(true)}>Update</button>
              )}
            </dd>
            {p.availability_status !== 'Available' && (
              <>
                <dt>Availability note</dt><dd>{p.availability_note || <span className="muted">—</span>}</dd>
                <dt>Expected back</dt><dd>{formatDate(p.expected_return_date)}</dd>
              </>
            )}
            <dt>Last changed</dt><dd>{formatDateTime(p.updated_at)}{p.updated_by ? ` by ${p.updated_by.name}` : ''}</dd>
          </dl>
        </section>

        <section className="card">
          <h2>Summary</h2>
          <dl className="details">
            <dt>Matches played</dt><dd>{profile.summary.matches_played}</dd>
            <dt>Attendance</dt>
            <dd>
              {profile.summary.attendance_percentage === null
                ? <span className="muted">No sessions recorded yet</span>
                : `${profile.summary.attendance_percentage}% (${profile.summary.sessions_attended} of ${profile.summary.sessions_held} sessions)`}
            </dd>
          </dl>
        </section>

        <section className="card">
          <h2>Matches</h2>
          {profile.matches.length === 0 ? (
            <p className="muted">Has not taken part in a match yet.</p>
          ) : (
            <ul className="list">
              {profile.matches.map((m) => (
                <li key={m.id}>
                  <Link to={`/matches/${m.id}`}>vs {m.opponent_name}</Link>
                  <small className="muted">
                    {' '}· {formatDate(m.match_date)} · {m.status === 'Completed' ? `${m.team_score}–${m.opponent_score}` : m.status}
                  </small>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="card">
          <h2>Training attendance</h2>
          {profile.attendance.length === 0 ? (
            <p className="muted">No attendance recorded yet.</p>
          ) : (
            <ul className="list">
              {profile.attendance.map((a) => (
                <li key={a.id}>
                  <Link to={`/training/${a.training_session_id}`}>{formatDate(a.session_date)}</Link>{' '}
                  <StatusBadge value={a.status} />
                  {a.session_status === 'Cancelled' && <span className="badge archived">session cancelled</span>}
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="card">
          <h2>Change history</h2>
          {profile.history.length === 0 ? (
            <p className="muted">No changes recorded.</p>
          ) : (
            <ul className="list">
              {profile.history.map((h) => (
                <li key={h.id}>
                  {h.summary}
                  <small className="muted"> · {h.user?.name ?? 'System'} · {formatDateTime(h.created_at)}</small>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>

      <PlayerSeasonStats playerId={id} />

      <ConfirmDialog
        open={confirmArchive}
        title={`Archive ${p.full_name}?`}
        confirmLabel="Archive player"
        danger
        busy={busy}
        onConfirm={archive}
        onCancel={() => setConfirmArchive(false)}
      >
        <p>Archived players keep their history but can't be added to new sessions or matches.</p>
      </ConfirmDialog>
      {editAvailability && (
        <AvailabilityDialog
          player={p}
          onCancel={() => setEditAvailability(false)}
          onSaved={(res) => {
            setEditAvailability(false);
            setFlash(res.message);
            load();
          }}
        />
      )}
    </>
  );
}
