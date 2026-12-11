import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import { api, fieldError } from '../api';
import { ConfirmDialog, Field, Notice, StatusBadge, formatDate, formatDateTime, formatTime, teamLabel } from '../components/ui';

const STATUSES = ['Present', 'Absent', 'Late', 'Excused'];

/** Training session details, FR-24 (edit / cancel) and UC-09 Record Attendance (FR-25, FR-26). */
export default function TrainingDetailPage() {
  const { id } = useParams();
  const location = useLocation();
  const [info, setInfo] = useState(null);
  const [loadError, setLoadError] = useState(null);
  const [flash, setFlash] = useState({ kind: 'success', text: location.state?.flash || '' });

  const [marks, setMarks] = useState({}); // playerId -> status
  const [saveError, setSaveError] = useState(null);
  const [busy, setBusy] = useState(false);

  const [editOpen, setEditOpen] = useState(false);
  const [edit, setEdit] = useState({});
  const [editError, setEditError] = useState(null);
  const [cancelPrompt, setCancelPrompt] = useState(null); // null | { message }

  const load = useCallback(() => {
    api(`/training-sessions/${id}`)
      .then((d) => {
        setInfo(d);
        const s = d.data;
        setEdit({
          session_date: s.session_date,
          start_time: formatTime(s.start_time),
          end_time: formatTime(s.end_time),
          location: s.location || '',
        });
        setMarks(Object.fromEntries(d.roster.filter((p) => p.attendance).map((p) => [p.id, p.attendance])));
      })
      .catch(setLoadError);
  }, [id]);
  useEffect(load, [load]);

  if (loadError) {
    return <Notice kind="error">{loadError.status === 403 ? 'You do not have access to this training session.' : loadError.message}</Notice>;
  }
  if (!info) return <p className="muted">Loading training session…</p>;

  const s = info.data;
  const { roster, permissions } = info;
  const cancelled = s.status === 'Cancelled';
  const canMark = permissions.can_record_attendance && !info.attendance_blocked_reason;
  const alreadySaved = roster.some((p) => p.attendance);
  const markedCount = Object.keys(marks).length;

  function markAll(status) {
    setMarks(Object.fromEntries(roster.map((p) => [p.id, status])));
  }

  async function saveAttendance(e) {
    e.preventDefault();
    setBusy(true);
    setSaveError(null);
    try {
      const res = await api(`/training-sessions/${id}/attendance`, {
        method: 'POST',
        body: { records: Object.entries(marks).map(([playerId, status]) => ({ player_id: Number(playerId), status })) },
      });
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      setSaveError(err);
    } finally {
      setBusy(false);
    }
  }

  async function saveEdit(e) {
    e.preventDefault();
    setEditError(null);
    try {
      const res = await api(`/training-sessions/${id}`, { method: 'PUT', body: { ...edit, location: edit.location || null } });
      setEditOpen(false);
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      setEditError(err);
    }
  }

  async function doCancel(confirm) {
    setBusy(true);
    try {
      const res = await api(`/training-sessions/${id}/cancel`, { method: 'POST', body: { confirm } });
      setCancelPrompt(null);
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      // FR-24: a session with attendance needs an explicit confirmation.
      if (err.body?.needs_confirmation) setCancelPrompt({ message: err.message, needsConfirm: true });
      else {
        setCancelPrompt(null);
        setFlash({ kind: 'error', text: err.message });
      }
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <p><Link to="/training">← All training sessions</Link></p>
      <Notice kind={flash.kind} onClose={() => setFlash({ ...flash, text: '' })}>{flash.text}</Notice>

      <div className="page-head">
        <h1>
          {teamLabel(s.team)} training <StatusBadge value={s.status} />
        </h1>
        {permissions.can_schedule && !cancelled && (
          <div className="actions">
            <button className="btn ghost" onClick={() => setEditOpen((o) => !o)}>Edit</button>
            <button className="btn danger" onClick={() => setCancelPrompt({ message: '' })}>Cancel session</button>
          </div>
        )}
      </div>

      {editOpen && (
        <form className="card form" onSubmit={saveEdit} noValidate>
          {editError && !editError.errors && <Notice kind="error">{editError.message}</Notice>}
          <div className="form-grid">
            <Field label="Date" name="session_date" error={editError} required>
              <input id="session_date" type="date" value={edit.session_date} onChange={(e) => setEdit({ ...edit, session_date: e.target.value })} />
            </Field>
            <Field label="Start time" name="start_time" error={editError} required>
              <input id="start_time" type="time" value={edit.start_time} onChange={(e) => setEdit({ ...edit, start_time: e.target.value })} />
            </Field>
            <Field label="End time" name="end_time" error={editError} required>
              <input id="end_time" type="time" value={edit.end_time} onChange={(e) => setEdit({ ...edit, end_time: e.target.value })} />
            </Field>
            <Field label="Location" name="location" error={editError} hint="Optional">
              <input id="location" value={edit.location} onChange={(e) => setEdit({ ...edit, location: e.target.value })} maxLength={150} />
            </Field>
          </div>
          <div className="actions">
            <button type="button" className="btn ghost" onClick={() => setEditOpen(false)}>Close</button>
            <button className="btn primary" type="submit">Save changes</button>
          </div>
        </form>
      )}

      <div className="grid-2">
        <section className="card">
          <h2>Session details</h2>
          <dl className="details">
            <dt>Sport</dt><dd>{s.team?.sport?.name}</dd>
            <dt>Date</dt><dd>{formatDate(s.session_date)}</dd>
            <dt>Time</dt><dd>{formatTime(s.start_time)}–{formatTime(s.end_time)}</dd>
            <dt>Location</dt><dd>{s.location || '—'}</dd>
          </dl>
          {cancelled && alreadySaved && (
            <p className="muted">The attendance below is kept but no longer counts towards percentages.</p>
          )}
        </section>

        <section className="card">
          <h2>Change history</h2>
          {info.history.length === 0 ? (
            <p className="muted">No changes recorded.</p>
          ) : (
            <ul className="list">
              {info.history.map((h) => (
                <li key={h.id}>
                  {h.summary}
                  <small className="muted"> · {h.user?.name ?? 'System'} · {formatDateTime(h.created_at)}</small>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>

      {permissions.can_record_attendance && info.attendance_blocked_reason && (
        <Notice kind="info">{info.attendance_blocked_reason}</Notice>
      )}
      {!permissions.can_record_attendance && !cancelled && (
        <Notice kind="info">Attendance is recorded by the team's coach or staff with the training module.</Notice>
      )}

      <form className="card" onSubmit={saveAttendance} noValidate>
        <h2>{alreadySaved ? 'Attendance' : 'Record attendance'}</h2>
        {saveError && !fieldError(saveError, 'records') && <Notice kind="error">{saveError.message}</Notice>}
        {fieldError(saveError, 'records') && <Notice kind="error">{fieldError(saveError, 'records')}</Notice>}

        {canMark && roster.length > 0 && (
          <div className="bulk">
            <span className="muted">Mark everyone:</span>
            {STATUSES.map((st) => (
              <button key={st} type="button" className="btn ghost small" onClick={() => markAll(st)}>{st}</button>
            ))}
          </div>
        )}

        {roster.length === 0 ? (
          <p className="muted">This team has no registered players.</p>
        ) : (
          <div className="table-wrap">
            <table className="attendance-table">
              <thead>
                <tr><th>Player</th><th>Availability</th><th>Attendance</th></tr>
              </thead>
              <tbody>
                {roster.map((p) => (
                  <tr key={p.id}>
                    <td>
                      <Link to={`/players/${p.id}`}>{p.full_name}</Link> <small className="muted">{p.player_code}</small>
                    </td>
                    <td>
                      {/* FR-25: Injured or Unavailable players are flagged but can still be marked. */}
                      <StatusBadge value={p.availability_status} />
                    </td>
                    <td>
                      {canMark ? (
                        <div className="status-picker" role="group" aria-label={`Attendance for ${p.full_name}`}>
                          {STATUSES.map((st) => (
                            <button
                              key={st}
                              type="button"
                              aria-pressed={marks[p.id] === st}
                              onClick={() => setMarks({ ...marks, [p.id]: st })}
                            >
                              {st}
                            </button>
                          ))}
                        </div>
                      ) : p.attendance ? (
                        <StatusBadge value={p.attendance} />
                      ) : (
                        <span className="muted">—</span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {info.former_players.length > 0 && (
          <p className="muted">
            Also recorded (players who have since left the team):{' '}
            {info.former_players.map((f) => `${f.player?.full_name} (${f.status})`).join(', ')}
          </p>
        )}

        {canMark && roster.length > 0 && (
          <div className="actions">
            <span className="muted">{markedCount} of {roster.length} marked</span>
            <button className="btn primary" type="submit" disabled={busy || markedCount === 0}>
              {busy ? 'Saving…' : alreadySaved ? 'Save corrections' : 'Save attendance'}
            </button>
          </div>
        )}
      </form>

      <ConfirmDialog
        open={Boolean(cancelPrompt)}
        title="Cancel this training session?"
        confirmLabel="Cancel session"
        danger
        busy={busy}
        onConfirm={() => doCancel(Boolean(cancelPrompt?.needsConfirm))}
        onCancel={() => setCancelPrompt(null)}
      >
        {cancelPrompt?.message ? (
          <p className="error-text">{cancelPrompt.message}</p>
        ) : (
          <p>The session stays in the list with status Cancelled.</p>
        )}
      </ConfirmDialog>
    </>
  );
}
