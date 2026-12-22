import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import { api, fieldError } from '../api';
import { ConfirmDialog, Field, Notice, StatusBadge, formatDate, formatDateTime, formatTime, teamLabel, todayISO } from '../components/ui';

/** Match details, FR-29 (postpone / cancel) and UC-11 Record Match Result. */
export default function MatchDetailPage() {
  const { id } = useParams();
  const location = useLocation();
  const [info, setInfo] = useState(null);
  const [loadError, setLoadError] = useState(null);
  const [flash, setFlash] = useState({ kind: 'success', text: location.state?.flash || '' });

  // Result form state (UC-11 steps 4-6).
  const [scores, setScores] = useState({ team_score: '', opponent_score: '' });
  const [selected, setSelected] = useState([]);
  const [resultError, setResultError] = useState(null);
  const [unavailablePrompt, setUnavailablePrompt] = useState(null);
  const [editingResult, setEditingResult] = useState(false);
  const [busy, setBusy] = useState(false);

  const [postponeOpen, setPostponeOpen] = useState(false);
  const [postpone, setPostpone] = useState({ match_date: '', match_time: '' });
  const [postponeError, setPostponeError] = useState(null);
  const [confirmCancel, setConfirmCancel] = useState(false);
  const [edit, setEdit] = useState(null); // FR-29 edit form values while open
  const [editError, setEditError] = useState(null);

  const load = useCallback(() => {
    api(`/matches/${id}`)
      .then((d) => {
        setInfo(d);
        const m = d.data;
        setScores({ team_score: m.team_score ?? '', opponent_score: m.opponent_score ?? '' });
        setSelected(m.participants.map((p) => p.id));
      })
      .catch(setLoadError);
  }, [id]);
  useEffect(load, [load]);

  if (loadError) {
    return <Notice kind="error">{loadError.status === 403 ? 'You do not have access to this match.' : loadError.message}</Notice>;
  }
  if (!info) return <p className="muted">Loading match…</p>;

  const m = info.data;
  const { roster, permissions } = info;
  const open = ['Scheduled', 'Postponed'].includes(m.status);
  const completed = m.status === 'Completed';
  const showResultForm = permissions.can_record_result && !info.result_blocked_reason && (!completed || editingResult);

  function togglePlayer(pid) {
    setSelected((s) => (s.includes(pid) ? s.filter((x) => x !== pid) : [...s, pid]));
  }

  async function submitResult(confirmUnavailable = false) {
    setBusy(true);
    setResultError(null);
    try {
      const res = await api(`/matches/${id}/result`, {
        method: 'POST',
        body: {
          team_score: scores.team_score === '' ? null : Number(scores.team_score),
          opponent_score: scores.opponent_score === '' ? null : Number(scores.opponent_score),
          participants: selected,
          confirm_unavailable: confirmUnavailable,
        },
      });
      setUnavailablePrompt(null);
      setEditingResult(false);
      // UC-11 step 9: offer Record statistics (UC-15) straight after saving.
      const offer = res.next?.record_statistics_available && permissions.can_record_statistics;
      setFlash({ kind: 'success', text: offer ? `${res.message} You can now record player statistics below.` : res.message });
      load();
    } catch (err) {
      // A3: some players are not Available, so ask the user to confirm or remove them.
      if (err.body?.unavailable) setUnavailablePrompt(err.body.unavailable);
      else setResultError(err);
    } finally {
      setBusy(false);
    }
  }

  function openEdit() {
    setPostponeOpen(false);
    setEditError(null);
    setEdit(edit ? null : {
      opponent_name: m.opponent_name, match_date: m.match_date, match_time: formatTime(m.match_time),
      venue: m.venue || '', home_away: m.home_away,
    });
  }

  async function saveEdit(e) {
    e.preventDefault();
    setEditError(null);
    try {
      const res = await api(`/matches/${id}`, { method: 'PUT', body: { ...edit, venue: edit.venue || null } });
      setEdit(null);
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      setEditError(err);
    }
  }

  async function doPostpone(e) {
    e.preventDefault();
    setPostponeError(null);
    try {
      const res = await api(`/matches/${id}/postpone`, { method: 'POST', body: postpone });
      setPostponeOpen(false);
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      setPostponeError(err);
    }
  }

  async function doCancel() {
    setBusy(true);
    try {
      const res = await api(`/matches/${id}/cancel`, { method: 'POST' });
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      setFlash({ kind: 'error', text: err.message });
    } finally {
      setConfirmCancel(false);
      setBusy(false);
    }
  }

  return (
    <>
      <p><Link to="/matches">← All matches</Link></p>
      <Notice kind={flash.kind} onClose={() => setFlash({ ...flash, text: '' })}>{flash.text}</Notice>

      <div className="page-head">
        <h1>
          {teamLabel(m.team)} vs {m.opponent_name} <StatusBadge value={m.status} />
        </h1>
        {permissions.can_schedule && open && (
          <div className="actions">
            <button className="btn ghost" onClick={openEdit}>Edit</button>
            <button className="btn ghost" onClick={() => { setEdit(null); setPostponeOpen((o) => !o); }}>Postpone</button>
            <button className="btn danger" onClick={() => setConfirmCancel(true)}>Cancel match</button>
          </div>
        )}
      </div>

      {edit && (
        <form className="card form" onSubmit={saveEdit} noValidate>
          <h2>Edit match details</h2>
          {editError && Object.keys(editError.errors || {}).length === 0 && <Notice kind="error">{editError.message}</Notice>}
          <div className="form-grid">
            <Field label="Opponent" name="opponent_name" error={editError} required>
              <input id="opponent_name" value={edit.opponent_name} maxLength={150} onChange={(e) => setEdit({ ...edit, opponent_name: e.target.value })} />
            </Field>
            <Field label="Date" name="match_date" error={editError} required>
              <input id="match_date" type="date" value={edit.match_date} onChange={(e) => setEdit({ ...edit, match_date: e.target.value })} />
            </Field>
            <Field label="Time" name="match_time" error={editError} required>
              <input id="match_time" type="time" value={edit.match_time} onChange={(e) => setEdit({ ...edit, match_time: e.target.value })} />
            </Field>
            <Field label="Venue" name="venue" error={editError} hint="Optional">
              <input id="venue" value={edit.venue} maxLength={150} onChange={(e) => setEdit({ ...edit, venue: e.target.value })} />
            </Field>
            <Field label="Home or away" name="home_away" error={editError} required>
              <select id="home_away" value={edit.home_away} onChange={(e) => setEdit({ ...edit, home_away: e.target.value })}>
                <option value="home">Home</option>
                <option value="away">Away</option>
              </select>
            </Field>
          </div>
          <div className="actions">
            <button type="button" className="btn ghost" onClick={() => setEdit(null)}>Close</button>
            <button className="btn primary" type="submit">Save changes</button>
          </div>
        </form>
      )}

      {postponeOpen && (
        <form className="card inline-form" onSubmit={doPostpone} noValidate>
          <Field label="New date" name="match_date" error={postponeError} required>
            <input id="match_date" type="date" min={todayISO()} value={postpone.match_date} onChange={(e) => setPostpone({ ...postpone, match_date: e.target.value })} />
          </Field>
          <Field label="New time" name="match_time" error={postponeError} required>
            <input id="match_time" type="time" value={postpone.match_time} onChange={(e) => setPostpone({ ...postpone, match_time: e.target.value })} />
          </Field>
          <button className="btn primary" type="submit">Postpone</button>
          {postponeError && !postponeError.errors?.match_date && !postponeError.errors?.match_time && (
            <small className="error-text">{postponeError.message}</small>
          )}
        </form>
      )}

      <div className="grid-2">
        <section className="card">
          <h2>Match details</h2>
          <dl className="details">
            <dt>Sport</dt><dd>{m.sport?.name}</dd>
            <dt>Date</dt><dd>{formatDate(m.match_date)} at {formatTime(m.match_time)}</dd>
            <dt>Venue</dt><dd>{m.venue || '—'}</dd>
            <dt>Home / away</dt><dd>{m.home_away === 'home' ? 'Home' : 'Away'}</dd>
            {completed && (
              <>
                <dt>Result</dt>
                <dd className="score">{m.team_score} – {m.opponent_score}</dd>
                <dt>Recorded</dt>
                <dd>{formatDateTime(m.result_recorded_at)}{m.result_recorded_by ? ` by ${m.result_recorded_by.name}` : ''}</dd>
              </>
            )}
          </dl>
        </section>

        <section className="card">
          <h2>Participants</h2>
          {m.participants.length === 0 ? (
            <p className="muted">{completed ? 'No participants recorded.' : 'Chosen when the result is entered.'}</p>
          ) : (
            <ul className="list">
              {m.participants.map((p) => (
                <li key={p.id}>
                  <Link to={`/players/${p.id}`}>{p.full_name}</Link> <small className="muted">{p.player_code}</small>
                  {p.pivot?.confirmed_unavailable ? <span className="badge injured">played while not Available</span> : null}
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>

      {/* UC-11 E1: blocked for future or cancelled matches. */}
      {permissions.can_record_result && info.result_blocked_reason && (
        <Notice kind="info">{info.result_blocked_reason}</Notice>
      )}
      {!permissions.can_record_result && open && (
        <Notice kind="info">Results are recorded by the team's coach or staff with the matches module.</Notice>
      )}

      {completed && (permissions.can_view_statistics || permissions.can_record_result) && !editingResult && (
        <div className="card next-step">
          <div>
            <h2>Player statistics</h2>
            <p className="muted">
              {info.statistics_count > 0
                ? `${info.statistics_count} value(s) recorded for this match.`
                : 'No statistics recorded for this match yet.'}
            </p>
          </div>
          <div className="actions">
            {permissions.can_view_statistics && (
              <Link className={`btn ${permissions.can_record_statistics ? 'primary' : 'ghost'}`} to={`/matches/${id}/statistics`}>
                {permissions.can_record_statistics ? (info.statistics_count > 0 ? 'Edit statistics' : 'Record statistics') : 'View statistics'}
              </Link>
            )}
            {permissions.can_record_result && (
              <button className="btn ghost" onClick={() => setEditingResult(true)}>Correct result</button>
            )}
          </div>
        </div>
      )}

      {showResultForm && (
        <form
          className="card form"
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            submitResult(false);
          }}
        >
          <h2>{completed ? 'Correct result' : 'Enter result'}</h2>
          {resultError && !resultError.errors && <Notice kind="error">{resultError.message}</Notice>}
          <div className="form-grid score-grid">
            <Field label={`${teamLabel(m.team)} score`} name="team_score" error={resultError} required>
              <input id="team_score" type="number" min="0" step="1" inputMode="numeric" value={scores.team_score}
                onChange={(e) => setScores({ ...scores, team_score: e.target.value })} />
            </Field>
            <Field label={`${m.opponent_name} score`} name="opponent_score" error={resultError} required>
              <input id="opponent_score" type="number" min="0" step="1" inputMode="numeric" value={scores.opponent_score}
                onChange={(e) => setScores({ ...scores, opponent_score: e.target.value })} />
            </Field>
          </div>

          <fieldset className="roster">
            <legend>Players who took part ({selected.length} selected)</legend>
            {roster.length === 0 && <p className="muted">This team has no registered players.</p>}
            {roster.map((p) => (
              <label key={p.id} className={`roster-item${p.availability_status !== 'Available' ? ' flagged' : ''}`}>
                <input type="checkbox" checked={selected.includes(p.id)} onChange={() => togglePlayer(p.id)} />
                <span>{p.full_name}</span>
                <small className="muted">{p.position || ''}</small>
                {p.availability_status !== 'Available' && <StatusBadge value={p.availability_status} />}
              </label>
            ))}
            {fieldError(resultError, 'participants') && (
              <small className="error-text" role="alert">{fieldError(resultError, 'participants')}</small>
            )}
          </fieldset>

          <div className="actions">
            {completed && <button type="button" className="btn ghost" onClick={() => setEditingResult(false)}>Cancel</button>}
            <button className="btn primary" type="submit" disabled={busy}>{busy ? 'Saving…' : 'Save result'}</button>
          </div>
        </form>
      )}

      <ConfirmDialog
        open={Boolean(unavailablePrompt)}
        title="Some players are not Available"
        confirmLabel="Include them and save"
        busy={busy}
        onConfirm={() => submitResult(true)}
        onCancel={() => setUnavailablePrompt(null)}
      >
        <ul className="list">
          {(unavailablePrompt || []).map((p) => (
            <li key={p.id}>{p.full_name} — {p.availability_status}</li>
          ))}
        </ul>
        <p>Confirm to include them, or cancel and untick them.</p>
      </ConfirmDialog>

      <ConfirmDialog
        open={confirmCancel}
        title="Cancel this match?"
        confirmLabel="Cancel match"
        danger
        busy={busy}
        onConfirm={doCancel}
        onCancel={() => setConfirmCancel(false)}
      >
        <p>The match stays in the list with status Cancelled. No result can be recorded for it.</p>
      </ConfirmDialog>
    </>
  );
}
