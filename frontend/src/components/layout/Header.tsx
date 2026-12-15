import { useEffect, useRef, useState } from 'react';
import { Link, useLocation } from 'react-router';
import { useAuth } from '../../auth/AuthContext';
import { safeNextPath } from '../../auth/nextPath';
import { useCart } from '../../cart/CartContext';
import { Icon } from '../Icon';
import styles from './Header.module.css';
import { SearchBox } from './SearchBox';

const NAV_LINKS = [
  { to: '/store', label: 'Store' },
  { to: '/store?types=GAME', label: 'Games' },
  { to: '/store?types=GIFT_CARD', label: 'Gift cards' },
  { to: '/store?types=SUBSCRIPTION', label: 'Subscriptions' },
  { to: '/store?types=DLC', label: 'DLCs' },
  { to: '/store?sort=DISCOUNT', label: 'Deals' },
];

export function Header() {
  const { count } = useCart();
  const location = useLocation();
  // A nav link is "current" only when the whole URL matches, filters included.
  const currentUrl = location.pathname + location.search;

  return (
    <header className={styles.header}>
      <div className={`container ${styles.top}`}>
        <Link to="/" className={styles.logo} aria-label="keymarket home">
          keymarket<span className={styles.demo}>demo</span>
        </Link>
        <SearchBox />
        <div className={styles.actions}>
          <Link to="/cart" className={styles.cart} aria-label={`Cart, ${count} items`}>
            <Icon name="cart" size={26} />
            {count > 0 && <span className={styles.count}>{count}</span>}
          </Link>
          <AccountLinks />
        </div>
      </div>
      <nav className={styles.nav} aria-label="Main">
        <div className={`container ${styles.navInner}`}>
          {NAV_LINKS.map((link) => (
            <Link
              key={link.to}
              to={link.to}
              className={styles.navLink}
              aria-current={currentUrl === link.to ? 'page' : undefined}
            >
              {link.label}
            </Link>
          ))}
        </div>
      </nav>
    </header>
  );
}

function AccountLinks() {
  const { user, isLoading, logout } = useAuth();
  const [open, setOpen] = useState(false);
  const menuRef = useRef<HTMLDivElement>(null);
  const location = useLocation();

  useEffect(() => setOpen(false), [location.pathname]);
  useEffect(() => {
    const onPointerDown = (event: PointerEvent) => {
      if (!menuRef.current?.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('pointerdown', onPointerDown);
    return () => document.removeEventListener('pointerdown', onPointerDown);
  }, []);

  if (isLoading) {
    return <span className={styles.accountPlaceholder} />;
  }

  if (!user) {
    // On the login/register pages themselves, keep the page the visitor originally came from.
    const onAuthPage = location.pathname === '/login' || location.pathname === '/register';
    const next = encodeURIComponent(
      onAuthPage ? safeNextPath(new URLSearchParams(location.search).get('next')) : location.pathname + location.search,
    );
    return (
      <div className={styles.guest}>
        <Link to={`/login?next=${next}`} className="btn btn-ghost">
          Log in
        </Link>
        <Link to={`/register?next=${next}`} className="btn btn-outline">
          Register
        </Link>
      </div>
    );
  }

  return (
    <div className={styles.account} ref={menuRef}>
      <button type="button" className={styles.accountButton} aria-expanded={open} aria-haspopup="menu" onClick={() => setOpen(!open)}>
        <Icon name="user" />
        <span className={styles.accountName}>{user.displayName}</span>
        <Icon name="chevronDown" size={16} />
      </button>
      {open && (
        <div className={styles.menu} role="menu">
          <div className={styles.menuEmail}>{user.email}</div>
          <Link to="/orders" className={styles.menuItem} role="menuitem">
            <Icon name="orders" size={18} /> My orders
          </Link>
          <button type="button" className={styles.menuItem} role="menuitem" onClick={logout}>
            <Icon name="logout" size={18} /> Log out
          </button>
        </div>
      )}
    </div>
  );
}
