import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { can, useAuth } from '../auth';
import { ConfirmDialog, Field, Notice } from '../components/ui';

/** Sports departments (FR-08, FR-09, FR-10). */
export default function SportsPage() {
  const { user } = useAuth();
  const isAdmin = can(user, 'manageSports');
  const [sports, setSports] = useState(null);
  const [name, setName] = useState('');
  const [error, setError] = useState(null);
  const [flash, setFlash] = useState({ kind: 'success', text: '' });
  const [confirm, setConfirm] = useState(null); // { sport, action }
  const [busy, setBusy] = useState(false);
  const [rename, setRename] = useState(null); // { id, name } while a sport is being renamed
  const [renameError, setRenameError] = useState(null);

  const load = useCallback(() => {
    api('/sports').then((d) => setSports(d.data)).catch(setError);
  }, []);
  useEffect(load, [load]);

  async function add(e) {
    e.preventDefault();
    setError(null);
    try {
      const res = await api('/sports', { method: 'POST', body: { name } });
      setName('');
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      setError(err);
    }
  }

  async function saveName(e) {
    e.preventDefault();
    setRenameError(null);
    try {
      const res = await api(`/sports/${rename.id}`, { method: 'PUT', body: { name: rename.name } });
      setRename(null);
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      setRenameError(err);
    }
  }

  async function runConfirmed() {
    const { sport, action } = confirm;
    setBusy(true);
    try {
      const res =
        action === 'delete'
          ? await api(`/sports/${sport.id}`, { method: 'DELETE' })
          : await api(`/sports/${sport.id}`, { method: 'PUT', body: { is_active: action === 'activate' } });
      setFlash({ kind: 'success', text: res.message });
      setConfirm(null);
    } catch (err) {
      // FR-09: a sport with teams can't be deleted; offer deactivation instead.
      setConfirm(err.body?.can_deactivate ? { sport, action: 'deactivate', reason: err.message } : null);
      if (!err.body?.can_deactivate) setFlash({ kind: 'error', text: err.message });
    } finally {
      setBusy(false);
      load();
    }
  }

  return (
    <>
      <h1>Sports departments</h1>
      <Notice kind={flash.kind} onClose={() => setFlash({ ...flash, text: '' })}>{flash.text}</Notice>

      {isAdmin && (
        <form className="card inline-form" onSubmit={add} noValidate>
          <Field label="New sport" name="name" error={error} required>
            <input id="name" value={name} onChange={(e) => setName(e.target.value)} placeholder="e.g. Handball" maxLength={100} />
          </Field>
          <button className="btn primary" type="submit">Add sport</button>
        </form>
      )}

      {!sports && <p className="muted">Loading…</p>}
      {sports && sports.length === 0 && <p className="empty">No sports yet.</p>}
      {sports && sports.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Sport</th>
                <th>Active teams</th>
                <th>Status</th>
                {isAdmin && <th><span className="sr-only">Actions</span></th>}
              </tr>
            </thead>
            <tbody>
              {sports.map((s) => (
                <tr key={s.id}>
                  <td>
                    {rename?.id === s.id ? (
                      <form className="rename-form" onSubmit={saveName} noValidate>
                        <Field label="Sport name" name="rename" error={renameError && { errors: { rename: [renameError.errors?.name?.[0] || renameError.message] } }} required>
                          <input id="rename" autoFocus value={rename.name} maxLength={100} onChange={(e) => setRename({ ...rename, name: e.target.value })} />
                        </Field>
                        <button className="btn primary small" type="submit">Save</button>
                        <button className="btn ghost small" type="button" onClick={() => setRename(null)}>Cancel</button>
                      </form>
                    ) : (
                      s.name
                    )}
                  </td>
                  <td>{s.teams_count}</td>
                  <td>{s.is_active ? 'Active' : <span className="badge archived">Inactive</span>}</td>
                  {isAdmin && (
                    <td className="row-actions">
                      <button className="btn ghost small" onClick={() => { setRenameError(null); setRename({ id: s.id, name: s.name }); }}>Edit</button>
                      {s.is_active ? (
                        <button className="btn ghost small" onClick={() => setConfirm({ sport: s, action: 'deactivate' })}>Deactivate</button>
                      ) : (
                        <button className="btn ghost small" onClick={() => setConfirm({ sport: s, action: 'activate' })}>Reactivate</button>
                      )}
                      <button className="btn danger small" onClick={() => setConfirm({ sport: s, action: 'delete' })}>Delete</button>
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
        title={confirm ? `${confirm.action[0].toUpperCase()}${confirm.action.slice(1)} ${confirm.sport.name}?` : ''}
        confirmLabel={confirm?.action === 'delete' ? 'Delete' : 'Yes, continue'}
        danger={confirm?.action !== 'activate'}
        busy={busy}
        onConfirm={runConfirmed}
        onCancel={() => setConfirm(null)}
      >
        {confirm?.reason && <p className="error-text">{confirm.reason}</p>}
        <p>
          {confirm?.action === 'delete' && 'This permanently removes the sport.'}
          {confirm?.action === 'deactivate' && 'Inactive sports are hidden from new teams but kept in history.'}
          {confirm?.action === 'activate' && 'The sport becomes available again.'}
        </p>
      </ConfirmDialog>
    </>
  );
}
