import { useCallback, useEffect, useState } from 'react';
import { api } from '../api';
import { can, useAuth } from '../auth';
import { ConfirmDialog, Field, Notice } from '../components/ui';

const EMPTY = { sport_id: '', name: '', description: '', sort_order: '' };

/** UC-05 Define Sport Indicators (FR-33). Admin only. */
export default function IndicatorsPage() {
  const { user } = useAuth();
  const isAdmin = can(user, 'manageIndicators');
  const [sports, setSports] = useState([]);
  const [indicators, setIndicators] = useState(null);
  const [sportFilter, setSportFilter] = useState('');
  const [form, setForm] = useState(EMPTY);
  const [formOpen, setFormOpen] = useState(false);
  const [error, setError] = useState(null);
  const [flash, setFlash] = useState({ kind: 'success', text: '' });
  const [confirm, setConfirm] = useState(null); // { indicator, action, reason? }
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => {
    api('/indicators', { query: { sport_id: sportFilter } })
      .then((d) => setIndicators(d.data))
      .catch((err) => setFlash({ kind: 'error', text: err.message }));
  }, [sportFilter]);
  useEffect(load, [load]);
  useEffect(() => {
    api('/sports').then((d) => setSports(d.data)).catch(() => {});
  }, []);

  if (!isAdmin) return <Notice kind="error">Only the administrator can manage performance indicators.</Notice>;

  function openCreate() {
    setError(null);
    setForm({ ...EMPTY, sport_id: sportFilter });
    setFormOpen((o) => !o || Boolean(form.id));
  }

  function openEdit(ind) {
    setError(null);
    setForm({ id: ind.id, sport_id: String(ind.sport_id), name: ind.name, description: ind.description || '', sort_order: String(ind.sort_order ?? '') });
    setFormOpen(true);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function save(e) {
    e.preventDefault();
    setError(null);
    const body = {
      name: form.name,
      description: form.description || null,
      sort_order: form.sort_order === '' ? null : Number(form.sort_order),
    };
    try {
      const res = form.id
        ? await api(`/indicators/${form.id}`, { method: 'PUT', body })
        : await api('/indicators', { method: 'POST', body: { ...body, sport_id: Number(form.sport_id) || null } });
      setFlash({ kind: 'success', text: res.message });
      setForm(EMPTY);
      setFormOpen(false);
      load();
    } catch (err) {
      setError(err);
    }
  }

  async function runConfirmed() {
    const { indicator, action } = confirm;
    setBusy(true);
    try {
      const res =
        action === 'delete'
          ? await api(`/indicators/${indicator.id}`, { method: 'DELETE' })
          : await api(`/indicators/${indicator.id}/${action}`, { method: 'POST' });
      setFlash({ kind: 'success', text: res.message });
      setConfirm(null);
    } catch (err) {
      // FR-33: a used indicator can't be deleted, so offer deactivation instead (A2).
      if (err.body?.can_deactivate && indicator.is_active) {
        setConfirm({ indicator, action: 'deactivate', reason: err.message });
      } else {
        setConfirm(null);
        setFlash({ kind: 'error', text: err.message });
      }
    } finally {
      setBusy(false);
      load();
    }
  }

  const activeSports = sports.filter((s) => s.is_active);

  return (
    <>
      <div className="page-head">
        <h1>Performance indicators</h1>
        <button className="btn primary" onClick={openCreate}>{formOpen && !form.id ? 'Close' : 'Add indicator'}</button>
      </div>
      <p className="muted">Each sport has its own indicators (for example Goals for football, Rebounds for basketball). They become the columns of the match statistics form.</p>
      <Notice kind={flash.kind} onClose={() => setFlash({ ...flash, text: '' })}>{flash.text}</Notice>

      {formOpen && (
        <form className="card form" onSubmit={save} noValidate>
          <h2>{form.id ? `Edit "${form.name}"` : 'New indicator'}</h2>
          <div className="form-grid">
            <Field label="Sport" name="sport_id" error={error} required hint={form.id ? 'The sport cannot change once created.' : undefined}>
              <select id="sport_id" value={form.sport_id} disabled={Boolean(form.id)} onChange={(e) => setForm({ ...form, sport_id: e.target.value })}>
                <option value="">Choose a sport</option>
                {(form.id ? sports : activeSports).map((s) => (
                  <option key={s.id} value={s.id}>{s.name}</option>
                ))}
              </select>
            </Field>
            <Field label="Name" name="name" error={error} required>
              <input id="name" value={form.name} maxLength={60} placeholder="e.g. Goals" onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </Field>
            <Field label="Description" name="description" error={error}>
              <input id="description" value={form.description} maxLength={255} placeholder="Optional" onChange={(e) => setForm({ ...form, description: e.target.value })} />
            </Field>
            <Field label="Display order" name="sort_order" error={error} hint="Lower numbers show first. Leave empty to add at the end.">
              <input id="sort_order" type="number" min="0" max="999" value={form.sort_order} onChange={(e) => setForm({ ...form, sort_order: e.target.value })} />
            </Field>
          </div>
          <div className="actions">
            <button type="button" className="btn ghost" onClick={() => { setFormOpen(false); setForm(EMPTY); }}>Cancel</button>
            <button className="btn primary" type="submit">{form.id ? 'Save changes' : 'Add indicator'}</button>
          </div>
        </form>
      )}

      <div className="filters card">
        <label>
          Sport
          <select value={sportFilter} onChange={(e) => setSportFilter(e.target.value)}>
            <option value="">All sports</option>
            {sports.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
          </select>
        </label>
      </div>

      {!indicators && <p className="muted">Loading…</p>}
      {indicators && indicators.length === 0 && <p className="empty">No indicators yet{sportFilter ? ' for this sport' : ''}. Add the first one above.</p>}
      {indicators && indicators.length > 0 && (
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Sport</th>
                <th>Indicator</th>
                <th>Description</th>
                <th className="num">Order</th>
                <th className="num">Values recorded</th>
                <th>Status</th>
                <th><span className="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              {indicators.map((i) => (
                <tr key={i.id}>
                  <td>{i.sport?.name}</td>
                  <td>{i.name}</td>
                  <td>{i.description || <span className="muted">—</span>}</td>
                  <td className="num">{i.sort_order}</td>
                  <td className="num">{i.statistics_count}</td>
                  <td>{i.is_active ? 'Active' : <span className="badge archived">Deactivated</span>}</td>
                  <td className="row-actions">
                    <button className="btn ghost small" onClick={() => openEdit(i)}>Edit</button>
                    {i.is_active ? (
                      <button className="btn ghost small" onClick={() => setConfirm({ indicator: i, action: 'deactivate' })}>Deactivate</button>
                    ) : (
                      <button className="btn ghost small" onClick={() => setConfirm({ indicator: i, action: 'activate' })}>Reactivate</button>
                    )}
                    <button className="btn danger small" onClick={() => setConfirm({ indicator: i, action: 'delete' })}>Delete</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <ConfirmDialog
        open={Boolean(confirm)}
        title={confirm ? `${{ delete: 'Delete', deactivate: 'Deactivate', activate: 'Reactivate' }[confirm.action]} "${confirm.indicator.name}"?` : ''}
        confirmLabel={confirm?.action === 'delete' ? 'Delete' : 'Yes, continue'}
        danger={confirm?.action !== 'activate'}
        busy={busy}
        onConfirm={runConfirmed}
        onCancel={() => setConfirm(null)}
      >
        {confirm?.reason && <p className="error-text">{confirm.reason}</p>}
        <p>
          {confirm?.action === 'delete' && 'This permanently removes the indicator.'}
          {confirm?.action === 'deactivate' && 'It disappears from new statistics forms. Values already recorded stay in the season totals.'}
          {confirm?.action === 'activate' && 'It appears on the statistics forms again.'}
        </p>
      </ConfirmDialog>
    </>
  );
}
