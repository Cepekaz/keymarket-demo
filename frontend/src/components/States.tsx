/** Loading, error and empty states shared by all pages. */
import type { ReactNode } from 'react';
import { ApiError } from '../api/client';
import { Icon } from './Icon';
import styles from './States.module.css';

export function Spinner({ label = 'Loading' }: { label?: string }) {
  return (
    <span className={styles.spinner} role="status">
      <span className="visually-hidden">{label}</span>
    </span>
  );
}

export function LoadingState({ label = 'Loading…' }: { label?: string }) {
  return (
    <div className={styles.state}>
      <Spinner label={label} />
      <p>{label}</p>
    </div>
  );
}

export function ErrorState({ error, onRetry }: { error: unknown; onRetry?: () => void }) {
  const message =
    error instanceof ApiError ? error.message : 'Something went wrong while loading this page. Please try again.';
  return (
    <div className={styles.state} role="alert">
      <Icon name="info" size={32} />
      <p>{message}</p>
      {onRetry && (
        <button type="button" className="btn btn-outline" onClick={onRetry}>
          Try again
        </button>
      )}
    </div>
  );
}

export function EmptyState({ title, children }: { title: string; children?: ReactNode }) {
  return (
    <div className={styles.state}>
      <h2 className={styles.emptyTitle}>{title}</h2>
      {children}
    </div>
  );
}
