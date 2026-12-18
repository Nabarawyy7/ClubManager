import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../auth';
import { ConfirmDialog, Field, Notice, teamLabel } from '../components/ui';

const ROLE_LABEL = { admin: 'Admin', coach: 'Coach', staff: 'Staff' };
const MODULE_LABEL = { players: 'Players', teams: 'Teams', matches: 'Matches', training: 'Training', staff: 'Staff directory' };
const EMPTY = { name: '', email: '', password: '', role: 'staff', modules: [] };

/** UC-03 Manage Accounts and Roles (FR-03, FR-04). Admin only. */
export default function UsersPage() {
  const { user: me } = useAuth();
  const [users, setUsers] = useState(null);
  const [modules, setModules] = useState(Object.keys(MODULE_LABEL));
  const [filters, setFilters] = useState({ role: '', status: '', search: '' });
  const [form, setForm] = useState(null); // null = closed; { ...fields, id? }
  const [formError, setFormError] = useState(null);
  const [flash, setFlash] = useState({ kind: 'success', text: '' });
  const [confirm, setConfirm] = useState(null); // { user, action }
  const [busy, setBusy] = useState(false);
  const [loadError, setLoadError] = useState(null);

  const load = useCallback(() => {
    api('/users', { query: filters })
      .then((d) => {
        setUsers(d.data);
        setModules(d.modules);
      })
      .catch(setLoadError);
  }, [filters]);
  useEffect(load, [load]);

  function openCreate() {
    setFormError(null);
    setForm({ ...EMPTY });
  }

  function openEdit(u) {
    setFormError(null);
    setForm({ id: u.id, name: u.name, email: u.email, password: '', role: u.role, modules: u.modules });
  }

  function toggleModule(m) {
    setForm((f) => ({ ...f, modules: f.modules.includes(m) ? f.modules.filter((x) => x !== m) : [...f.modules, m] }));
  }

  async function save(e) {
    e.preventDefault();
    setBusy(true);
    setFormError(null);
    const body = { name: form.name, email: form.email, role: form.role, modules: form.role === 'staff' ? form.modules : [] };
    if (form.password) body.password = form.password;
    try {
      const res = form.id
        ? await api(`/users/${form.id}`, { method: 'PUT', body })
        : await api('/users', { method: 'POST', body: { ...body, password: form.password } });
      setForm(null);
      setFlash({ kind: 'success', text: res.message });
      load();
    } catch (err) {
      setFormError(err);
    } finally {
      setBusy(false);
    }
  }

  async function runConfirmed() {
    const { user, action } = confirm;
    setBusy(true);
    try {
      const res = await api(`/users/${user.id}/${action}`, { method: 'POST' });
      setFlash({ kind: 'success', text: res.message });
    } catch (err) {
      setFlash({ kind: 'error', text: err.message });
    } finally {
      setConfirm(null);
      setBusy(false);
      load();
    }
  }

  if (loadError) return <Notice kind="error">{loadError.status === 403 ? 'Only the club administrator can manage accounts.' : loadError.message}</Notice>;

  return (
    <>
      <div className="page-head">
        <h1>User accounts</h1>
        {!form && <button className="btn primary" onClick={openCreate}>Create account</button>}
      </div>
      <Notice kind={flash.kind} onClose={() => setFlash({ ...flash, text: '' })}>{flash.text}</Notice>

      {form && (
        <form className="card form" onSubmit={save} noValidate>
          <h2>{form.id ? `Edit ${form.name || 'account'}` : 'New account'}</h2>
          <div className="form-grid">
            <Field label="Full name" name="name" error={formError} required>
              <input id="name" value={form.name} maxLength={150} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </Field>
            <Field label="Email" name="email" error={formError} required>
              <input id="email" type="email" value={form.email} maxLength={255} onChange={(e) => setForm({ ...form, email: e.target.value })} />
            </Field>
            <Field
              label={form.id ? 'New password' : 'Initial password'}
              name="password"
              error={formError}
              required={!form.id}
              hint={form.id ? 'Leave empty to keep the current password.' : 'At least 8 characters with letters and numbers.'}
            >
              <input
                id="password"
                type="password"
                autoComplete="new-password"
                value={form.password}
                onChange={(e) => setForm({ ...form, password: e.target.value })}
              />
            </Field>
            <Field label="Role" name="role" error={formError} required>
              <select id="role" value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}>
                <option value="admin">Admin: full access</option>
                <option value="coach">Coach: assigned teams only</option>
                <option value="staff">Staff: chosen modules only</option>
              </select>
            </Field>
          </div>
          {form.role === 'staff' && (
            <fieldset className="field">
              <legend>Modules this staff member can use</legend>
              {modules.map((m) => (
                <label key={m} className="check">
                  <input type="checkbox" checked={form.modules.includes(m)} onChange={() => toggleModule(m)} />
                  {MODULE_LABEL[m] || m}
                </label>
              ))}
              <small className="muted">Without any module, staff can only see sports and teams.</small>
            </fieldset>
          )}
          {form.role === 'coach' && <p className="muted">Assign teams to coaches on the Teams page.</p>}
          <div className="actions">
            <button type="button" className="btn ghost" onClick={() => setForm(null)}>Cancel</button>
            <button type="submit" className="btn primary" disabled={busy}>{form.id ? 'Save changes' : 'Create account'}</button>
          </div>
        </form>
      )}

      <div className="filters card">
        <label>
          Search
          <input
            type="search"
            placeholder="Name or email"
            value={filters.search}
            onChange={(e) => setFilters({ ...filters, search: e.target.value })}
          />
        </label>
        <label>
          Role
          <select value={filters.role} onChange={(e) => setFilters({ ...filters, role: e.target.value })}>
            <option value="">All roles</option>
            <option value="admin">Admin</option>
            <option value="coach">Coach</option>
            <option value="staff">Staff</option>
          </select>
        </label>
        <label>
          Status
          <select value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
            <option value="">All</option>
            <option value="active">Active</option>
            <option value="inactive">Deactivated</option>
          </select>
        </label>
      </div>

      {!users && <p className="muted">Loading…</p>}
      {users && users.length === 0 && <p className="empty">No accounts found</p>}
      {users && users.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Access</th>
                <th>Status</th>
                <th><span className="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              {users.map((u) => (
                <tr key={u.id}>
                  <td>{u.name}{u.id === me.id && <small className="muted"> (you)</small>}</td>
                  <td>{u.email}</td>
                  <td>{ROLE_LABEL[u.role]}</td>
                  <td>
                    {u.role === 'admin' && <span className="muted">Everything</span>}
                    {u.role === 'coach' && (u.teams.length ? u.teams.map((t) => <span key={t.id} className="chip">{teamLabel(t)}</span>) : <span className="muted">No teams yet</span>)}
                    {u.role === 'staff' && (u.modules.length ? u.modules.map((m) => <span key={m} className="chip">{MODULE_LABEL[m] || m}</span>) : <span className="muted">No modules</span>)}
                  </td>
                  <td>
                    {u.is_active ? 'Active' : <span className="badge archived">Deactivated</span>}
                    {u.is_locked && <span className="badge pending">Locked</span>}
                  </td>
                  <td className="row-actions">
                    <button className="btn ghost small" onClick={() => openEdit(u)}>Edit</button>
                    {u.is_locked && (
                      <button className="btn ghost small" onClick={() => setConfirm({ user: u, action: 'unlock' })}>Unlock</button>
                    )}
                    {u.is_active && u.id !== me.id && (
                      <button className="btn danger small" onClick={() => setConfirm({ user: u, action: 'deactivate' })}>Deactivate</button>
                    )}
                    {!u.is_active && (
                      <button className="btn ghost small" onClick={() => setConfirm({ user: u, action: 'reactivate' })}>Reactivate</button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <ConfirmDialog
        open={Boolean(confirm)}
        title={confirm ? `${confirm.action[0].toUpperCase()}${confirm.action.slice(1)} ${confirm.user.name}?` : ''}
        confirmLabel={confirm ? `Yes, ${confirm.action}` : ''}
        danger={confirm?.action === 'deactivate'}
        busy={busy}
        onConfirm={runConfirmed}
        onCancel={() => setConfirm(null)}
      >
        <p>
          {confirm?.action === 'deactivate' && 'They will be signed out at once and cannot sign in. Their records are kept.'}
          {confirm?.action === 'reactivate' && 'They will be able to sign in again with their current password.'}
          {confirm?.action === 'unlock' && 'This lifts the 15-minute lock after too many failed sign-in attempts.'}
        </p>
      </ConfirmDialog>
    </>
  );
}
