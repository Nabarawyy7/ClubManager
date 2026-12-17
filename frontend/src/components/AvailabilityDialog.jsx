import { useEffect, useRef, useState } from 'react';
import { api } from '../api';
import { Field, todayISO } from './ui';

const STATUSES = ['Available', 'Injured', 'Suspended', 'Unavailable'];

/** UC-12 / FR-37: set a player's availability with a note and expected return date. */
export default function AvailabilityDialog({ player, onSaved, onCancel }) {
  const [form, setForm] = useState({
    availability_status: player.availability_status,
    availability_note: player.availability_note || '',
    expected_return_date: player.expected_return_date || '',
  });
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);
  const firstField = useRef(null);
  const available = form.availability_status === 'Available';

  useEffect(() => {
    firstField.current?.focus();
  }, []);

  async function save(e) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const res = await api(`/players/${player.id}/availability`, {
        method: 'PUT',
        body: {
          availability_status: form.availability_status,
          availability_note: available ? null : form.availability_note || null,
          expected_return_date: available ? null : form.expected_return_date || null,
        },
      });
      onSaved(res);
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="modal-backdrop" onKeyDown={(e) => e.key === 'Escape' && onCancel()}>
      <form className="modal" role="dialog" aria-modal="true" aria-labelledby="availability-title" onSubmit={save} noValidate>
        <h2 id="availability-title">Availability of {player.full_name}</h2>
        {error && !error.errors?.availability_status && !error.errors?.expected_return_date && (
          <p className="error-text" role="alert">{error.message}</p>
        )}
        <Field label="Status" name="availability_status" error={error} required>
          <select
            id="availability_status"
            ref={firstField}
            value={form.availability_status}
            onChange={(e) => setForm({ ...form, availability_status: e.target.value })}
          >
            {STATUSES.map((s) => (
              <option key={s} value={s}>{s}</option>
            ))}
          </select>
        </Field>
        {!available && (
          <>
            <Field
              label="Note"
              name="availability_note"
              error={error}
              hint="Administrative note only, for example the reason and who reported it. No medical advice."
            >
              <input
                id="availability_note"
                value={form.availability_note}
                maxLength={255}
                onChange={(e) => setForm({ ...form, availability_note: e.target.value })}
              />
            </Field>
            <Field label="Expected return date" name="expected_return_date" error={error} hint="Optional. Today or later.">
              <input
                id="expected_return_date"
                type="date"
                min={todayISO()}
                value={form.expected_return_date}
                onChange={(e) => setForm({ ...form, expected_return_date: e.target.value })}
              />
            </Field>
          </>
        )}
        <div className="actions">
          <button type="button" className="btn ghost" onClick={onCancel}>Cancel</button>
          <button type="submit" className="btn primary" disabled={busy}>{busy ? 'Saving…' : 'Save'}</button>
        </div>
      </form>
    </div>
  );
}
