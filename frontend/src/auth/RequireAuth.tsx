/**
 * Wraps the pages that need an account (checkout, order history). Visitors are
 * sent to the login page, which brings them back here afterwards (?next=...).
 * The API checks the login token on every request as well: this is only for a
 * friendly UI, not the security boundary.
 */
import { Navigate, Outlet, useLocation } from 'react-router';
import { LoadingState } from '../components/States';
import { useAuth } from './AuthContext';

export function RequireAuth() {
  const { user, isLoading } = useAuth();
  const location = useLocation();

  if (isLoading) {
    return <LoadingState />;
  }
  if (!user) {
    const next = encodeURIComponent(location.pathname + location.search);
    return <Navigate to={`/login?next=${next}`} replace />;
  }
  return <Outlet />;
}
