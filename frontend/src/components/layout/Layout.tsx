import { useEffect } from 'react';
import { Link, Outlet, useLocation } from 'react-router';
import { useHasSlowRequests } from '../../lib/hooks';
import { Spinner } from '../States';
import { Header } from './Header';
import styles from './Layout.module.css';

/** The frame around every page: demo notice, header, page content, footer. */
export function Layout() {
  const { pathname } = useLocation();

  // Start each new page at the top (filters on the same page keep their scroll position).
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [pathname]);

  return (
    <div className={styles.app}>
      <div className={styles.demoStrip}>
        Demo project for the Eneba internship assignment. Not affiliated with Eneba: payments are simulated and all keys
        are fake.
      </div>
      <Header />
      <main className={styles.main}>
        <Outlet />
      </main>
      <Footer />
      <WakeNotice />
    </div>
  );
}

function Footer() {
  return (
    <footer className={styles.footer}>
      <div className={`container ${styles.footerInner}`}>
        <div>
          <div className={styles.footerLogo}>keymarket</div>
          <p className={styles.footerText}>
            A demo digital-key marketplace: a React + TypeScript frontend talking to a PHP (Symfony) GraphQL API with a
            PostgreSQL database.
          </p>
        </div>
        <div>
          <h3 className={styles.footerTitle}>Shop</h3>
          <Link to="/store">Store</Link>
          <Link to="/store?types=GIFT_CARD">Gift cards</Link>
          <Link to="/store?sort=DISCOUNT">Deals</Link>
        </div>
        <div>
          <h3 className={styles.footerTitle}>Account</h3>
          <Link to="/orders">My orders</Link>
          <Link to="/cart">Cart</Link>
        </div>
        <div>
          <h3 className={styles.footerTitle}>Test payments</h3>
          <p className={styles.footerText}>
            Use card 4242 4242 4242 4242, any future date and any CVC. Game images belong to their publishers and are
            loaded from Steam.
          </p>
        </div>
      </div>
    </footer>
  );
}

/** Render's free server sleeps when nobody uses it; the first request can take up to a minute. */
function WakeNotice() {
  const slow = useHasSlowRequests();
  if (!slow) {
    return null;
  }
  return (
    <div className={styles.wake} role="status">
      <Spinner label="Waiting for the server" />
      <div>
        <strong>Waking up the server…</strong>
        <p>The free hosting sleeps when idle, so the first request can take up to a minute.</p>
      </div>
    </div>
  );
}
