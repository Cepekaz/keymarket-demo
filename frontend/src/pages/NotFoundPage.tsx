import { Link } from 'react-router';
import { EmptyState } from '../components/States';
import { useDocumentTitle } from '../lib/hooks';

export function NotFoundPage() {
  useDocumentTitle('Page not found');
  return (
    <EmptyState title="Page not found">
      <p>The page you are looking for does not exist.</p>
      <div style={{ display: 'flex', gap: 10 }}>
        <Link to="/" className="btn btn-outline">
          Home
        </Link>
        <Link to="/store" className="btn btn-primary">
          Browse the store
        </Link>
      </div>
    </EmptyState>
  );
}
