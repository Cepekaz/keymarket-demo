import type { ReactNode } from 'react';
import { Link } from 'react-router';

interface SmartLinkProps {
  to: string;
  className?: string;
  children: ReactNode;
}

/**
 * Links that come from the API (banners, categories, "See all") can point inside
 * the app ("/store?types=DLC") or to another site. Internal ones use the router
 * so the page does not reload.
 */
export function SmartLink({ to, className, children }: SmartLinkProps) {
  if (to.startsWith('/')) {
    return (
      <Link to={to} className={className}>
        {children}
      </Link>
    );
  }
  return (
    <a href={to} className={className} target="_blank" rel="noopener noreferrer">
      {children}
    </a>
  );
}
