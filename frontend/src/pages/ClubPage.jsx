import { useEffect, useState } from 'react';
import { api } from '../api';
import { can, useAuth } from '../auth';
import { Field, Notice, formatDateTime } from '../components/ui';

const FIELDS = ['name', 'address', 'phone', 'email', 'website', 'founded_year'];

/** FR-07: the club's general information. Everyone can view it; only the Admin edits it. */
export default function ClubPage() {
  const { user } = useAuth();
  const isAdmin = can(user, 'manageClub');
  const [club, setClub] = useState(null);
  const [form, setForm] = useState(null);
  const [error, setError] = useState(null);
  const [flash, setFlash] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api('/club').then((d) => setClub(d.data)).catch(setError);
  }, []);

  function edit() {
    setError(null);
    setForm(Object.fromEntries(FIELDS.map((f) => [f, club[f] ?? ''])));
  }

  async function save(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    const body = Object.fromEntries(FIELDS.map((f) => [f, form[f] === '' ? null : form[f]]));
    if (body.founded_year !== null) body.founded_year = Number(body.founded_year);
    try {
      const res = await api('/club', { method: 'PUT', body });
      setClub(res.data);
      setForm(null);
      setFlash(res.message);
      window.dispatchEvent(new Event('club-updated'));
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }

  if (!club) return error ? <Notice kind="error">{error.message}</Notice> : <p className="muted">Loading…</p>;

  const input = (name, props = {}) => (
    <input id={name} value={form[name]} onChange={(e) => setForm({ ...form, [name]: e.target.value })} {...props} />
  );

  return (
    <>
      <div className="page-head">
        <h1>Club information</h1>
        {isAdmin && !form && <button className="btn primary" onClick={edit}>Edit</button>}
      </div>
      <Notice kind="success" onClose={() => setFlash('')}>{flash}</Notice>

      {form ? (
        <form className="card form" onSubmit={save} noValidate>
          <div className="form-grid">
            <Field label="Club name" name="name" error={error} required>{input('name', { maxLength: 150 })}</Field>
            <Field label="Founding year" name="founded_year" error={error}>
              {input('founded_year', { type: 'number', min: 1800, max: new Date().getFullYear() })}
            </Field>
            <Field label="Address" name="address" error={error}>{input('address', { maxLength: 255 })}</Field>
            <Field label="Phone" name="phone" error={error} hint="For example +20 2 1234 5678">{input('phone', { type: 'tel', maxLength: 30 })}</Field>
            <Field label="Email" name="email" error={error}>{input('email', { type: 'email', maxLength: 150 })}</Field>
            <Field label="Website" name="website" error={error} hint="Starting with https://">{input('website', { type: 'url', maxLength: 255 })}</Field>
          </div>
          <div className="actions">
            <button type="button" className="btn ghost" onClick={() => setForm(null)}>Cancel</button>
            <button type="submit" className="btn primary" disabled={busy}>{busy ? 'Saving…' : 'Save'}</button>
          </div>
        </form>
      ) : (
        <section className="card">
          <dl className="details">
            <dt>Club name</dt><dd>{club.name}</dd>
            <dt>Founded</dt><dd>{club.founded_year || '—'}</dd>
            <dt>Address</dt><dd>{club.address || '—'}</dd>
            <dt>Phone</dt><dd>{club.phone || '—'}</dd>
            <dt>Email</dt><dd>{club.email ? <a href={`mailto:${club.email}`}>{club.email}</a> : '—'}</dd>
            <dt>Website</dt><dd>{club.website ? <a href={club.website} target="_blank" rel="noreferrer">{club.website}</a> : '—'}</dd>
            <dt>Last changed</dt>
            <dd>{formatDateTime(club.updated_at)}{club.updated_by?.name ? ` by ${club.updated_by.name}` : ''}</dd>
          </dl>
        </section>
      )}
    </>
  );
}
