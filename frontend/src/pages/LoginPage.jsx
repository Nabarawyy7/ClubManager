import { useState } from 'react';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth';
import { Field, Notice } from '../components/ui';

/** UC-01 Log In. */
export default function LoginPage() {
  const { user, login, notice } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);

  if (user) return <Navigate to="/" replace />;

  async function submit(e) {
    e.preventDefault();
    // A1: check both fields before calling the server.
    const local = {};
    if (!email.trim()) local.email = ['Enter your email address.'];
    else if (!/^\S+@\S+\.\S+$/.test(email)) local.email = ['Enter a valid email address, for example name@club.com.'];
    if (!password) local.password = ['Enter your password.'];
    if (Object.keys(local).length) {
      setError({ errors: local });
      return;
    }

    setBusy(true);
    setError(null);
    try {
      await login(email.trim(), password);
      navigate(location.state?.from || '/', { replace: true });
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }

  // Server errors (wrong credentials, locked account, server down) show as one banner;
  // missing or badly formatted fields show next to the field.
  const banner = error?.status !== undefined ? error.message : null;
  const fieldErrors = error && error.status === undefined ? error : null;

  return (
    <div className="login-page">
      <form className="card login-card" onSubmit={submit} noValidate>
        <img className="login-logo" src="/eui-logo.png" alt="Egypt University of Informatics" />
        <h1>ClubManager</h1>
        <p className="muted">Sign in to manage your club.</p>
        <Notice kind="info">{!error && notice}</Notice>
        <Notice kind="error">{banner}</Notice>
        <Field label="Email" name="email" error={fieldErrors}>
          <input
            id="email"
            type="email"
            autoComplete="username"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            aria-invalid={Boolean(fieldErrors?.errors?.email)}
          />
        </Field>
        <Field label="Password" name="password" error={fieldErrors}>
          <input
            id="password"
            type="password"
            autoComplete="current-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
          />
        </Field>
        <button className="btn primary full" type="submit" disabled={busy}>
          {busy ? 'Signing in…' : 'Sign in'}
        </button>
      </form>
    </div>
  );
}
