import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { ConfirmDialog, Field, Notice } from '../components/ui';

const EMPTY = { full_name: '', email: '', phone: '', role_title: '', specialty: '', user_id: '' };
const ROLE = { coach: 'Coach', staff: 'Staff' };

/** UC-06 Manage Coaches and Staff (FR-21) and the staff directory (FR-22). */
export default function StaffPage() {
  const [data, setData] = useState(null);
  const [loadError, setLoadError] = useState(null);
  const [filters, setFilters] = useState({ status: 'active', search: '' });
  const [form, setForm] = useState(null); // null = closed
  const [formError, setFormError] = useState(null);
  const [flash, setFlash] = useState({ kind: 'success', text: '' });
  const [confirm, setConfirm] = useState(null); // { member, action, reason? }
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => {
    api('/staff-members', { query: filters })
      .then((d) => {
        setData(d);
        setLoadError(null);
      })
      .catch(setLoadError);
  }, [filters]);
  useEffect(() => {
    const t = setTimeout(load, filters.search ? 250 : 0);
    return () => clearTimeout(t);
  }, [load, filters.search]);

  if (loadError) {
    return <Notice kind="error">{loadError.status === 403 ? 'You do not have access to the coach and staff directory.' : loadError.message}</Notice>;
  }

  const manage = data?.can_manage;
  const contacts = data?.can_see_contacts;

  function openCreate() {
    setFormError(null);
    setForm(form && !form.id ? null : { ...EMPTY });
  }

  function openEdit(m) {
    setFormError(null);
    setForm({
      id: m.id, full_name: m.full_name, email: m.email || '', phone: m.phone || '',
      role_title: m.role_title, specialty: m.specialty || '', user_id: m.user_id ? String(m.user_id) : '',
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function save(e) {
    e.preventDefault();
    setFormError(null);
    const body = { ...form, user_id: form.user_id ? Number(form.user_id) : null, phone: form.phone || null, specialty: form.specialty || null };
    delete body.id;
    try {
      const res = form.id
        ? await api(`/staff-members/${form.id}`, { method: 'PUT', body })
        : await api('/staff-members', { method: 'POST', body });
      setFlash({ kind: 'success', text: res.message });
      setForm(null);
      load();
    } catch (err) {
      setFormError(err);
    }
  }

  async function runConfirmed() {
    const { member, action } = confirm;
    setBusy(true);
    try {
      const res =
        action === 'delete'
          ? await api(`/staff-members/${member.id}`, { method: 'DELETE' })
          : await api(`/staff-members/${member.id}/${action}`, { method: 'POST' });
      setFlash({ kind: 'success', text: res.message });
      setConfirm(null);
    } catch (err) {
      // FR-21: a record linked to an active account can't be deleted: offer deactivation.
      if (err.body?.can_deactivate) setConfirm({ member, action: 'deactivate', reason: err.message });
      else {
        setConfirm(null);
        setFlash({ kind: 'error', text: err.message });
      }
    } finally {
      setBusy(false);
      load();
    }
  }

  // Accounts offered for linking: free ones, plus the one already linked to the record being edited.
  const linkable = (data?.linkable_users || []).filter((u) => !u.linked || (form?.user_id && String(u.id) === form.user_id));

  return (
    <>
      <div className="page-head">
        <h1>Coaches and staff</h1>
        {manage && <button className="btn primary" onClick={openCreate}>{form && !form.id ? 'Close' : 'Add record'}</button>}
      </div>
      <Notice kind={flash.kind} onClose={() => setFlash({ ...flash, text: '' })}>{flash.text}</Notice>
      {data && !contacts && <Notice kind="info">Contact details are only shown to the administrator and staff with the staff directory module.</Notice>}

      {manage && form && (
        <form className="card form" onSubmit={save} noValidate>
          <h2>{form.id ? `Edit ${form.full_name}` : 'New coach or staff record'}</h2>
          <div className="form-grid">
            <Field label="Full name" name="full_name" error={formError} required>
              <input id="full_name" value={form.full_name} maxLength={150} onChange={(e) => setForm({ ...form, full_name: e.target.value })} />
            </Field>
            <Field label="Email" name="email" error={formError} required>
              <input id="email" type="email" value={form.email} maxLength={150} onChange={(e) => setForm({ ...form, email: e.target.value })} />
            </Field>
            <Field label="Phone" name="phone" error={formError}>
              <input id="phone" type="tel" value={form.phone} maxLength={30} placeholder="+20 100 000 0000" onChange={(e) => setForm({ ...form, phone: e.target.value })} />
            </Field>
            <Field label="Role" name="role_title" error={formError} required>
              <input id="role_title" value={form.role_title} maxLength={80} placeholder="e.g. Head coach, Physiotherapist" onChange={(e) => setForm({ ...form, role_title: e.target.value })} />
            </Field>
            <Field label="Specialty" name="specialty" error={formError}>
              <input id="specialty" value={form.specialty} maxLength={120} placeholder="Optional" onChange={(e) => setForm({ ...form, specialty: e.target.value })} />
            </Field>
            <Field label="Linked user account" name="user_id" error={formError} hint="Optional. Linking a Coach account shows the teams they coach.">
              <select id="user_id" value={form.user_id} onChange={(e) => setForm({ ...form, user_id: e.target.value })}>
                <option value="">No account</option>
                {linkable.map((u) => (
                  <option key={u.id} value={u.id}>{u.name} · {ROLE[u.role]} · {u.email}{u.is_active ? '' : ' (inactive)'}</option>
                ))}
              </select>
            </Field>
          </div>
          <div className="actions">
            <button type="button" className="btn ghost" onClick={() => setForm(null)}>Cancel</button>
            <button className="btn primary" type="submit">{form.id ? 'Save changes' : 'Add record'}</button>
          </div>
        </form>
      )}

      <div className="filters card">
        <label>
          Search
          <input type="search" value={filters.search} placeholder={contacts ? 'Name, role or email' : 'Name or role'} onChange={(e) => setFilters({ ...filters, search: e.target.value })} />
        </label>
        <label>
          Status
          <select value={filters.status} onChange={(e) => setFilters({ ...filters, status: e.target.value })}>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="all">All</option>
          </select>
        </label>
      </div>

      {!data && <p className="muted">Loading…</p>}
      {data && data.data.length === 0 && <p className="empty">No records match.</p>}
      {data && data.data.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Name</th>
                <th>Role</th>
                <th>Teams</th>
                {contacts && <th>Contact</th>}
                <th>Account</th>
                <th>Status</th>
                {manage && <th><span className="sr-only">Actions</span></th>}
              </tr>
            </thead>
            <tbody>
              {data.data.map((m) => (
                <tr key={m.id}>
                  <td>{m.full_name}</td>
                  <td>{m.role_title}{m.specialty && <div><small className="muted">{m.specialty}</small></div>}</td>
                  <td>
                    {m.teams.length === 0 ? <span className="muted">—</span> : m.teams.map((t) => <span key={t.id} className="chip">{t.label}</span>)}
                  </td>
                  {contacts && (
                    <td>
                      <a href={`mailto:${m.email}`}>{m.email}</a>
                      {m.phone && <div><small>{m.phone}</small></div>}
                    </td>
                  )}
                  <td>
                    {m.user ? (
                      <>
                        {ROLE[m.user.role] || m.user.role}
                        {!m.user.is_active && <span className="badge archived">inactive</span>}
                      </>
                    ) : (
                      <span className="muted">None</span>
                    )}
                  </td>
                  <td>{m.is_active ? 'Active' : <span className="badge archived">Inactive</span>}</td>
                  {manage && (
                    <td className="row-actions">
                      <button className="btn ghost small" onClick={() => openEdit(m)}>Edit</button>
                      {m.is_active ? (
                        <button className="btn ghost small" onClick={() => setConfirm({ member: m, action: 'deactivate' })}>Deactivate</button>
                      ) : (
                        <button className="btn ghost small" onClick={() => setConfirm({ member: m, action: 'reactivate' })}>Reactivate</button>
                      )}
                      <button className="btn danger small" onClick={() => setConfirm({ member: m, action: 'delete' })}>Delete</button>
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
        title={confirm ? `${{ delete: 'Delete', deactivate: 'Deactivate', reactivate: 'Reactivate' }[confirm.action]} ${confirm.member.full_name}?` : ''}
        confirmLabel={confirm?.action === 'delete' ? 'Delete' : 'Yes, continue'}
        danger={confirm?.action !== 'reactivate'}
        busy={busy}
        onConfirm={runConfirmed}
        onCancel={() => setConfirm(null)}
      >
        {confirm?.reason && <p className="error-text">{confirm.reason}</p>}
        <p>
          {confirm?.action === 'delete' && 'This permanently removes the record. The linked user account is not affected.'}
          {confirm?.action === 'deactivate' && 'The record is hidden from the active list but kept for history.'}
          {confirm?.action === 'reactivate' && 'The record appears in the active list again.'}
        </p>
      </ConfirmDialog>
    </>
  );
}
