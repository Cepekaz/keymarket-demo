/** /register — create an account; the server validates every field again. */
import { useMutation } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Link, Navigate, useSearchParams } from 'react-router';
import { ApiError } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import { safeNextPath } from '../auth/nextPath';
import { useDocumentTitle } from '../lib/hooks';
import styles from './AuthPage.module.css';

export function RegisterPage() {
  useDocumentTitle('Create an account');
  const { user, register } = useAuth();
  const [params] = useSearchParams();
  const next = safeNextPath(params.get('next'));
  const [form, setForm] = useState({ displayName: '', email: '', password: '' });

  const submit = useMutation({ mutationFn: () => register(form) });

  if (user) {
    return <Navigate to={next} replace />;
  }

  const onSubmit = (event: FormEvent) => {
    event.preventDefault();
    submit.mutate();
  };

  const error = submit.error instanceof ApiError ? submit.error : null;
  const fieldError = (field: string) => (error?.field === field ? error.message : null);
  const formError = submit.error && !error?.field ? (error?.message ?? 'Registration failed. Please try again.') : null;

  return (
    <div className={`container ${styles.page}`}>
      <form className={styles.card} onSubmit={onSubmit} noValidate>
        <h1 className={styles.title}>Create an account</h1>
        <p className={styles.lead}>It takes ten seconds. No email confirmation in this demo.</p>

        <label className={styles.field}>
          <span className="label">Display name</span>
          <input
            className="input"
            autoComplete="nickname"
            maxLength={40}
            value={form.displayName}
            aria-invalid={Boolean(fieldError('displayName'))}
            onChange={(event) => setForm({ ...form, displayName: event.target.value })}
          />
          {fieldError('displayName') && <span className="field-error">{fieldError('displayName')}</span>}
        </label>
        <label className={styles.field}>
          <span className="label">Email</span>
          <input
            className="input"
            type="email"
            autoComplete="email"
            value={form.email}
            aria-invalid={Boolean(fieldError('email'))}
            onChange={(event) => setForm({ ...form, email: event.target.value })}
          />
          {fieldError('email') && <span className="field-error">{fieldError('email')}</span>}
        </label>
        <label className={styles.field}>
          <span className="label">Password (at least 8 characters)</span>
          <input
            className="input"
            type="password"
            autoComplete="new-password"
            value={form.password}
            aria-invalid={Boolean(fieldError('password'))}
            onChange={(event) => setForm({ ...form, password: event.target.value })}
          />
          {fieldError('password') && <span className="field-error">{fieldError('password')}</span>}
        </label>

        {formError && (
          <p className="form-error" role="alert">
            {formError}
          </p>
        )}

        <button type="submit" className="btn btn-primary btn-lg btn-block" disabled={submit.isPending}>
          {submit.isPending ? 'Creating your account…' : 'Create account'}
        </button>
        <p className={styles.switch}>
          Already have an account? <Link to={`/login?next=${encodeURIComponent(next)}`}>Log in</Link>
        </p>
      </form>
    </div>
  );
}
