import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { can, useAuth } from '../auth';
import { ConfirmDialog, Field, Notice, teamLabel } from '../components/ui';

const EMPTY = { sport_id: '', name: '', category: '' };

/** Teams (FR-11 to FR-15). Editing team details (FR-12) added in Deliverable 04. */
export default function TeamsPage() {
  const { user } = useAuth();
  const isAdmin = can(user, 'manageTeams');
  const canEdit = can(user, 'editTeams');
  const showActions = isAdmin || canEdit;
  const [sports, setSports] = useState([]);
  const [teams, setTeams] = useState(null);
  const [sportFilter, setSportFilter] = useState('');
  const [showInactive, setShowInactive] = useState(false);
  const [form, setForm] = useState(EMPTY);
  const [formOpen, setFormOpen] = useState(false);
  const [error, setError] = useState(null);
  const [flash, setFlash] = useState({ kind: 'success', text: '' });
  const [coaches, setCoaches] = useState([]);
  const [assign, setAssign] = useState({}); // teamId -> coach id
  const [confirm, setConfirm] = useState(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => {
    api('/teams', { query: { sport_id: sportFilter, include_inactive: showInactive ? 1 : '' } })
      .then((d) => setTeams(d.data))
      .catch((err) => setFlash({ kind: 'error', text: err.message }));
  }, [sportFilter, showInactive]);

  useEffect(load, [load]);
  useEffect(() => {
    api('/sports').then((d) => setSports(d.data)).catch(() => {});
    if (isAdmin) api('/coaches').then((d) => setCoaches(d.data)).catch(() => {});
  }, [isAdmin]);

  function done(res) {
    setFlash({ kind: 'success', text: res.message });
    load();
  }
  function fail(err) {
    setFlash({ kind: 'error', text: Object.values(err.errors || {})[0]?.[0] || err.message });
  }

  function openCreate() {
    setError(null);
    setForm(EMPTY);
    setFormOpen((o) => !o || Boolean(form.id));
  }

  function openEdit(team) {
    setError(null);
    setForm({ id: team.id, sport_id: String(team.sport_id), name: team.name, category: team.category || '' });
    setFormOpen(true);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function save(e) {
    e.preventDefault();
    setError(null);
    const { id, ...fields } = form;
    const body = { ...fields, sport_id: Number(fields.sport_id) || null };
    try {
      const res = id
        ? await api(`/teams/${id}`, { method: 'PUT', body })
        : await api('/teams', { method: 'POST', body });
      setForm(EMPTY);
      setFormOpen(false);
      done(res);
    } catch (err) {
      setError(err);
    }
  }

  async function assignCoach(team) {
    try {
      done(await api(`/teams/${team.id}/coaches`, { method: 'POST', body: { user_id: Number(assign[team.id]) || null } }));
      setAssign({ ...assign, [team.id]: '' });
    } catch (err) {
      fail(err);
    }
  }

  async function removeCoach(team, coach) {
    try {
      done(await api(`/teams/${team.id}/coaches/${coach.id}`, { method: 'DELETE' }));
    } catch (err) {
      fail(err);
    }
  }

  async function runConfirmed() {
    const { team, action } = confirm;
    setBusy(true);
    try {
      const res =
        action === 'delete'
          ? await api(`/teams/${team.id}`, { method: 'DELETE' })
          : await api(`/teams/${team.id}`, {
              method: 'PUT',
              body: { sport_id: team.sport_id, name: team.name, category: team.category, is_active: action === 'activate' },
            });
      setConfirm(null);
      done(res);
    } catch (err) {
      // FR-14: a team with history can only be deactivated.
      if (err.body?.can_deactivate) setConfirm({ team, action: 'deactivate', reason: err.message });
      else {
        setConfirm(null);
        fail(err);
      }
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <div className="page-head">
        <h1>Teams</h1>
        {isAdmin && (
          <button className="btn primary" onClick={openCreate}>
            {formOpen && !form.id ? 'Close' : 'Create team'}
          </button>
        )}
      </div>
      <Notice kind={flash.kind} onClose={() => setFlash({ ...flash, text: '' })}>{flash.text}</Notice>

      {formOpen && (
        <form className="card form" onSubmit={save} noValidate>
          <h2>{form.id ? `Edit ${form.name || 'team'}` : 'New team'}</h2>
          <div className="form-grid">
            <Field label="Sport" name="sport_id" error={error} required>
              <select id="sport_id" value={form.sport_id} onChange={(e) => setForm({ ...form, sport_id: e.target.value })}>
                <option value="">Choose a sport</option>
                {sports.filter((s) => s.is_active || String(s.id) === form.sport_id).map((s) => (
                  <option key={s.id} value={s.id}>{s.name}</option>
                ))}
              </select>
            </Field>
            <Field label="Team name" name="name" error={error} required>
              <input id="name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} maxLength={100} />
            </Field>
            <Field label="Category" name="category" error={error} hint="Age group, gender or level, e.g. Girls U15">
              <input id="category" value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })} maxLength={100} />
            </Field>
          </div>
          {form.id && <p className="muted">The sport can only change while the team has no players, matches or training sessions.</p>}
          <div className="actions">
            {form.id && (
              <button className="btn ghost" type="button" onClick={() => { setForm(EMPTY); setFormOpen(false); }}>Cancel</button>
            )}
            <button className="btn primary" type="submit">{form.id ? 'Save changes' : 'Create team'}</button>
          </div>
        </form>
      )}

      <div className="filters card">
        <label>
          Sport
          <select value={sportFilter} onChange={(e) => setSportFilter(e.target.value)}>
            <option value="">All sports</option>
            {sports.map((s) => (
              <option key={s.id} value={s.id}>{s.name}</option>
            ))}
          </select>
        </label>
        {isAdmin && (
          <label className="check">
            <input type="checkbox" checked={showInactive} onChange={(e) => setShowInactive(e.target.checked)} />
            Show inactive teams
          </label>
        )}
      </div>

      {!teams && <p className="muted">Loading…</p>}
      {teams && teams.length === 0 && <p className="empty">No teams found</p>}
      {teams && teams.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Team</th>
                <th>Sport</th>
                <th>Category</th>
                <th>Coaches</th>
                <th>Players</th>
                {showActions && <th><span className="sr-only">Actions</span></th>}
              </tr>
            </thead>
            <tbody>
              {teams.map((t) => (
                <tr key={t.id}>
                  <td>
                    {t.name} {!t.is_active && <span className="badge archived">Inactive</span>}
                    {can(user, 'viewStatistics', t.id) && (
                      <div><Link className="small-link" to={`/teams/${t.id}/statistics`}>Season statistics</Link></div>
                    )}
                  </td>
                  <td>{t.sport?.name}</td>
                  <td>{t.category || '—'}</td>
                  <td>
                    {t.coaches.length === 0 && <span className="muted">None</span>}
                    {t.coaches.map((c) => (
                      <span key={c.id} className="chip">
                        {c.name}
                        {isAdmin && (
                          <button className="link" aria-label={`Remove ${c.name}`} onClick={() => removeCoach(t, c)}>×</button>
                        )}
                      </span>
                    ))}
                    {isAdmin && (
                      <span className="assign">
                        <select
                          aria-label={`Assign a coach to ${teamLabel(t)}`}
                          value={assign[t.id] || ''}
                          onChange={(e) => setAssign({ ...assign, [t.id]: e.target.value })}
                        >
                          <option value="">+ coach</option>
                          {coaches.map((c) => (
                            <option key={c.id} value={c.id}>{c.name}</option>
                          ))}
                        </select>
                        {assign[t.id] && <button className="btn small primary" onClick={() => assignCoach(t)}>Assign</button>}
                      </span>
                    )}
                  </td>
                  <td>{t.players_count}</td>
                  {showActions && (
                    <td className="row-actions">
                      {canEdit && <button className="btn ghost small" onClick={() => openEdit(t)}>Edit</button>}
                      {isAdmin && (t.is_active ? (
                        <button className="btn ghost small" onClick={() => setConfirm({ team: t, action: 'deactivate' })}>Deactivate</button>
                      ) : (
                        <button className="btn ghost small" onClick={() => setConfirm({ team: t, action: 'activate' })}>Reactivate</button>
                      ))}
                      {isAdmin && (
                        <button className="btn danger small" onClick={() => setConfirm({ team: t, action: 'delete' })}>Delete</button>
                      )}
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <ConfirmDialog
        open={Boolean(confirm)}
        title={confirm ? `${confirm.action[0].toUpperCase()}${confirm.action.slice(1)} ${teamLabel(confirm.team)}?` : ''}
        confirmLabel={confirm?.action === 'delete' ? 'Delete' : 'Yes, continue'}
        danger={confirm?.action !== 'activate'}
        busy={busy}
        onConfirm={runConfirmed}
        onCancel={() => setConfirm(null)}
      >
        {confirm?.reason && <p className="error-text">{confirm.reason}</p>}
        <p>
          {confirm?.action === 'delete' && 'This permanently removes the team.'}
          {confirm?.action === 'deactivate' && 'Inactive teams cannot get new matches but stay in history and reports.'}
          {confirm?.action === 'activate' && 'The team becomes available for scheduling again.'}
        </p>
      </ConfirmDialog>
    </>
  );
}
