import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { Notice, formatDate, formatDateTime, teamLabel } from '../components/ui';

/** UC-15 Record Player Statistics (FR-34, FR-35): one row per participant, one column per indicator. */
export default function MatchStatisticsPage() {
  const { id } = useParams();
  const [info, setInfo] = useState(null);
  const [loadError, setLoadError] = useState(null);
  const [grid, setGrid] = useState({}); // "playerId-indicatorId" -> string
  const [saved, setSaved] = useState({});
  const [errors, setErrors] = useState({});
  const [flash, setFlash] = useState({ kind: 'success', text: '' });
  const [busy, setBusy] = useState(false);

  const apply = useCallback((d) => {
    setInfo(d);
    const next = {};
    d.players.forEach((p) => {
      d.indicators.forEach((ind) => {
        const v = d.values?.[p.id]?.[ind.id];
        next[`${p.id}-${ind.id}`] = v === undefined || v === null ? '' : String(v);
      });
    });
    setGrid(next);
    setSaved(next);
  }, []);

  useEffect(() => {
    api(`/matches/${id}/statistics`).then(apply).catch(setLoadError);
  }, [id, apply]);

  const changed = useMemo(() => Object.keys(grid).filter((k) => grid[k] !== saved[k]), [grid, saved]);

  // Warn before leaving the page with unsaved values.
  useEffect(() => {
    if (changed.length === 0) return undefined;
    const warn = (e) => {
      e.preventDefault();
      e.returnValue = '';
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [changed.length]);

  if (loadError) {
    return (
      <>
        <p><Link to={`/matches/${id}`}>← Back to the match</Link></p>
        <Notice kind="error">{loadError.status === 403 ? 'You do not have access to these statistics.' : loadError.message}</Notice>
      </>
    );
  }
  if (!info) return <p className="muted">Loading statistics…</p>;

  const { match, indicators, players } = info;
  const editable = info.can_edit;

  function setCell(key, value) {
    // Whole numbers only (FR-34); the field stays a string so it can be cleared.
    if (value !== '' && !/^\d{0,4}$/.test(value)) return;
    setGrid((g) => ({ ...g, [key]: value }));
    setErrors((e) => {
      if (!e[key]) return e;
      const copy = { ...e };
      delete copy[key];
      return copy;
    });
  }

  async function save(e) {
    e.preventDefault();
    if (changed.length === 0) {
      setFlash({ kind: 'info', text: 'Nothing to save: no values were changed.' });
      return;
    }
    const entries = changed.map((key) => {
      const [player_id, indicator_id] = key.split('-').map(Number);
      return { player_id, indicator_id, value: grid[key] === '' ? null : Number(grid[key]) };
    });
    setBusy(true);
    setErrors({});
    try {
      const res = await api(`/matches/${id}/statistics`, { method: 'PUT', body: { entries } });
      apply(res);
      setFlash({ kind: 'success', text: res.message });
    } catch (err) {
      // Map "entries.N.field" messages back onto the cells that were sent.
      const cellErrors = {};
      Object.entries(err.errors || {}).forEach(([field, msgs]) => {
        const m = field.match(/^entries\.(\d+)\./);
        if (m && entries[Number(m[1])]) {
          const en = entries[Number(m[1])];
          cellErrors[`${en.player_id}-${en.indicator_id}`] = msgs[0];
        }
      });
      setErrors(cellErrors);
      setFlash({
        kind: 'error',
        text: Object.keys(cellErrors).length ? 'Some values could not be saved. Check the highlighted cells.' : err.message,
      });
    } finally {
      setBusy(false);
    }
  }

  const columnTotal = (indId) => players.reduce((sum, p) => sum + (Number(grid[`${p.id}-${indId}`]) || 0), 0);

  return (
    <>
      <p><Link to={`/matches/${id}`}>← Back to the match</Link></p>
      <div className="page-head">
        <h1>Player statistics</h1>
      </div>
      <p className="muted">
        {teamLabel(match.team)} vs {match.opponent_name} · {formatDate(match.match_date)} · {match.sport?.name}
        {match.status === 'Completed' && <> · Result {match.team_score} – {match.opponent_score}</>}
      </p>

      <Notice kind={flash.kind} onClose={() => setFlash({ ...flash, text: '' })}>{flash.text}</Notice>
      {info.blocked_reason && <Notice kind="info">{info.blocked_reason}</Notice>}
      {!info.blocked_reason && !editable && (
        <Notice kind="info">Statistics are recorded by the team's coach or staff with the matches module. You can view them here.</Notice>
      )}

      {players.length > 0 && indicators.length > 0 && (
        <form className="card" onSubmit={save} noValidate>
          <div className="table-wrap">
            <table className="stats-grid">
              <caption className="sr-only">Statistics per player and indicator</caption>
              <thead>
                <tr>
                  <th scope="col">Player</th>
                  {indicators.map((ind) => (
                    <th key={ind.id} scope="col" className="num" title={ind.description || undefined}>
                      {ind.name}
                      {!ind.is_active && <small className="muted"> (deactivated)</small>}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {players.map((p) => (
                  <tr key={p.id}>
                    <th scope="row">
                      <Link to={`/players/${p.id}`}>{p.full_name}</Link>
                      <small className="muted"> {p.player_code}</small>
                    </th>
                    {indicators.map((ind) => {
                      const key = `${p.id}-${ind.id}`;
                      const lockedNew = !ind.is_active && saved[key] === '';
                      return (
                        <td key={ind.id} className={`num${errors[key] ? ' has-error' : ''}${grid[key] !== saved[key] ? ' dirty' : ''}`}>
                          {editable && !lockedNew ? (
                            <input
                              type="text"
                              inputMode="numeric"
                              aria-label={`${ind.name} for ${p.full_name}`}
                              aria-invalid={errors[key] ? 'true' : undefined}
                              title={errors[key] || undefined}
                              value={grid[key]}
                              placeholder="—"
                              onChange={(e) => setCell(key, e.target.value.trim())}
                            />
                          ) : (
                            <span>{grid[key] === '' ? '—' : grid[key]}</span>
                          )}
                          {errors[key] && <small className="error-text">{errors[key]}</small>}
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr>
                  <th scope="row">Match total</th>
                  {indicators.map((ind) => (
                    <td key={ind.id} className="num"><strong>{columnTotal(ind.id)}</strong></td>
                  ))}
                </tr>
              </tfoot>
            </table>
          </div>

          <p className="muted small">
            Leave a cell empty for no value. Clearing a saved value removes it.
            {info.last_updated && <> Last change {formatDateTime(info.last_updated.at)}{info.last_updated.by ? ` by ${info.last_updated.by}` : ''}.</>}
          </p>

          {editable && (
            <div className="actions">
              <button type="button" className="btn ghost" disabled={changed.length === 0 || busy} onClick={() => { setGrid(saved); setErrors({}); }}>
                Undo changes
              </button>
              <button className="btn primary" type="submit" disabled={busy}>
                {busy ? 'Saving…' : `Save statistics${changed.length ? ` (${changed.length})` : ''}`}
              </button>
            </div>
          )}
        </form>
      )}
    </>
  );
}
