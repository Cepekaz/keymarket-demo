/** /login — sign in, then go back to where the visitor came from (?next=...). */
import { useMutation } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Link, Navigate, useSearchParams } from 'react-router';
import { ApiError } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import { safeNextPath } from '../auth/nextPath';
import { Icon } from '../components/Icon';
import { useDocumentTitle } from '../lib/hooks';
import styles from './AuthPage.module.css';

/** Created by the backend's seed command, so reviewers can try everything quickly. */
const DEMO_ACCOUNT = { email: 'demo@eneba.test', password: 'demo1234' };

export function LoginPage() {
  useDocumentTitle('Log in');
  const { user, login } = useAuth();
  const [params] = useSearchParams();
  const next = safeNextPath(params.get('next'));
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');

  const submit = useMutation({ mutationFn: () => login(email, password) });

  // Already signed in (or just signed in): continue to the page they wanted.
  if (user) {
    return <Navigate to={next} replace />;
  }

  const onSubmit = (event: FormEvent) => {
    event.preventDefault();
    submit.mutate();
  };

  const error = submit.error instanceof ApiError ? submit.error.message : submit.error ? 'Login failed. Please try again.' : null;

  return (
    <div className={`container ${styles.page}`}>
      <form className={styles.card} onSubmit={onSubmit} noValidate>
        <h1 className={styles.title}>Log in</h1>
        <p className={styles.lead}>Sign in to check out and see your keys.</p>

        <div className={styles.demo}>
          <Icon name="info" size={18} />
          <div>
            Demo account: <strong>{DEMO_ACCOUNT.email}</strong> / <strong>{DEMO_ACCOUNT.password}</strong>
            <button
              type="button"
              className={styles.demoButton}
              onClick={() => {
                setEmail(DEMO_ACCOUNT.email);
                setPassword(DEMO_ACCOUNT.password);
              }}
            >
              Fill in
            </button>
          </div>
        </div>

        <label className={styles.field}>
          <span className="label">Email</span>
          <input
            className="input"
            type="email"
            autoComplete="email"
            required
            value={email}
            onChange={(event) => setEmail(event.target.value)}
          />
        </label>
        <label className={styles.field}>
          <span className="label">Password</span>
          <input
            className="input"
            type="password"
            autoComplete="current-password"
            required
            value={password}
            onChange={(event) => setPassword(event.target.value)}
          />
        </label>

        {error && (
          <p className="form-error" role="alert">
            {error}
          </p>
        )}

        <button type="submit" className="btn btn-primary btn-lg btn-block" disabled={submit.isPending || !email || !password}>
          {submit.isPending ? 'Logging in…' : 'Log in'}
        </button>
        <p className={styles.switch}>
          New here? <Link to={`/register?next=${encodeURIComponent(next)}`}>Create an account</Link>
        </p>
      </form>
    </div>
  );
}
