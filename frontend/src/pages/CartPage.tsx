/**
 * /cart — the browser only knows offer ids and quantities; this page asks the
 * server for current prices and stock (the `cart` query) and then starts the
 * checkout, which reserves the keys and creates an unpaid order.
 */
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { ApiError, execute } from '../api/client';
import { CartQuery, CheckoutMutation } from '../api/documents';
import { useAuth } from '../auth/AuthContext';
import { MAX_QUANTITY, useCart } from '../cart/CartContext';
import { Icon } from '../components/Icon';
import { EmptyState, ErrorState, LoadingState } from '../components/States';
import type { CartQuery as CartData } from '../gql/graphql';
import { formatMoney, plural } from '../lib/format';
import { useDocumentTitle } from '../lib/hooks';
import styles from './CartPage.module.css';

type Line = CartData['cart']['lines'][number];

const PROBLEM_TEXT: Record<string, string> = {
  NOT_FOUND: 'This offer is no longer available.',
  OUT_OF_STOCK: 'Sold out. Remove it or pick another seller.',
  INSUFFICIENT_STOCK: 'Not enough keys left for this quantity.',
};

export function CartPage() {
  useDocumentTitle('Cart');
  const { items, setQuantity, remove } = useCart();
  const { user } = useAuth();
  const navigate = useNavigate();

  const cart = useQuery({
    queryKey: ['cart', items],
    queryFn: () => execute(CartQuery, { items }),
    enabled: items.length > 0,
    placeholderData: keepPreviousData,
  });

  // One idempotency key per cart content: if the same checkout is sent again (double
  // click, retry after a network error), the server returns the order it already
  // created instead of reserving keys twice. A changed cart gets a new key.
  const cartSignature = JSON.stringify(items);
  const [attempt, setAttempt] = useState<{ signature: string; key: string } | null>(null);

  const checkout = useMutation({
    mutationFn: (idempotencyKey: string) => execute(CheckoutMutation, { input: { items, idempotencyKey } }),
    onSuccess: (data) => navigate(`/checkout/${data.checkout.id}`),
    onError: () => cart.refetch(), // stock may have changed: show the fresh state
  });

  if (items.length === 0) {
    return (
      <EmptyState title="Your cart is empty">
        <p>Find a game, a gift card or a subscription and add it here.</p>
        <Link to="/store" className="btn btn-primary">
          Browse the store
        </Link>
      </EmptyState>
    );
  }
  if (cart.isPending) {
    return <LoadingState label="Checking prices and stock…" />;
  }
  if (cart.isError) {
    return <ErrorState error={cart.error} onRetry={() => cart.refetch()} />;
  }

  const { lines, total, itemCount, hasProblems } = cart.data.cart;

  const startCheckout = () => {
    if (!user) {
      navigate('/login?next=%2Fcart');
      return;
    }
    const key = attempt?.signature === cartSignature ? attempt.key : crypto.randomUUID();
    setAttempt({ signature: cartSignature, key });
    checkout.mutate(key);
  };

  return (
    <div className={`container ${styles.page}`}>
      <h1 className={styles.title}>Cart</h1>
      <div className={styles.layout}>
        <ul className={styles.lines}>
          {lines.map((line) => (
            <CartLine
              key={line.offerId}
              line={line}
              onQuantity={(quantity) => setQuantity(line.offerId, quantity)}
              onRemove={() => remove(line.offerId)}
            />
          ))}
        </ul>

        <aside className={styles.summary}>
          <div className={styles.summaryRow}>
            <span>{plural(itemCount, 'key')}</span>
            <span>{formatMoney(total)}</span>
          </div>
          <div className={`${styles.summaryRow} ${styles.total}`}>
            <span>Total</span>
            <span>{formatMoney(total)}</span>
          </div>
          {hasProblems && <p className="form-error">Fix the items marked in red before checking out.</p>}
          {checkout.isError && (
            <p className="form-error" role="alert">
              {checkout.error instanceof ApiError ? checkout.error.message : 'Checkout failed. Please try again.'}
            </p>
          )}
          <button
            type="button"
            className="btn btn-primary btn-lg btn-block"
            disabled={hasProblems || itemCount === 0 || checkout.isPending || cart.isFetching}
            onClick={startCheckout}
          >
            {checkout.isPending ? 'Reserving your keys…' : user ? 'Proceed to checkout' : 'Log in to check out'}
          </button>
          <p className={styles.note}>
            <Icon name="lock" size={14} /> Keys are reserved for 15 minutes while you pay.
          </p>
        </aside>
      </div>
    </div>
  );
}

function CartLine({ line, onQuantity, onRemove }: { line: Line; onQuantity(quantity: number): void; onRemove(): void }) {
  const { offer } = line;
  const maxQuantity = Math.min(MAX_QUANTITY, Math.max(line.available, 1));

  return (
    <li className={`${styles.line} ${line.problem ? styles.lineProblem : ''}`}>
      {offer ? (
        <>
          <Link to={`/product/${offer.product.slug}`} className={styles.thumb}>
            <img src={offer.product.coverUrl} alt="" />
          </Link>
          <div className={styles.lineInfo}>
            <Link to={`/product/${offer.product.slug}`} className={styles.lineTitle}>
              {offer.product.title}
            </Link>
            <span className={styles.lineSeller}>Sold by {offer.seller.name}</span>
            <span className={styles.unitPrice}>{formatMoney(offer.price)} each</span>
          </div>
          <div className={styles.quantity} aria-label="Quantity">
            <button type="button" onClick={() => onQuantity(line.quantity - 1)} disabled={line.quantity <= 1} aria-label="One less">
              −
            </button>
            <span aria-live="polite">{line.quantity}</span>
            <button
              type="button"
              onClick={() => onQuantity(line.quantity + 1)}
              disabled={line.quantity >= maxQuantity}
              aria-label="One more"
            >
              +
            </button>
          </div>
          <strong className={styles.lineTotal}>{formatMoney(line.lineTotal)}</strong>
        </>
      ) : (
        <div className={styles.lineInfo}>
          <span className={styles.lineTitle}>Unavailable offer</span>
        </div>
      )}
      <button type="button" className={`btn btn-ghost ${styles.remove}`} onClick={onRemove} aria-label="Remove from cart">
        <Icon name="close" size={18} />
      </button>
      {line.problem && <p className={styles.problem}>{PROBLEM_TEXT[line.problem] ?? line.problem}</p>}
    </li>
  );
}
