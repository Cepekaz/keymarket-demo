/**
 * /checkout/:orderId — pay for a reserved order with the simulated provider.
 * Only published test cards work; the full card number is sent once and never stored.
 */
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Link, Navigate, useNavigate, useParams } from 'react-router';
import { ApiError, execute } from '../api/client';
import { OrderQuery, PayOrderMutation } from '../api/documents';
import { useCart } from '../cart/CartContext';
import { Icon } from '../components/Icon';
import { OrderItems } from '../components/orders/OrderParts';
import { EmptyState, ErrorState, LoadingState } from '../components/States';
import type { OrderFieldsFragment } from '../gql/graphql';
import { formatCountdown, formatMoney } from '../lib/format';
import { useDocumentTitle, useNow } from '../lib/hooks';
import styles from './CheckoutPage.module.css';

const TEST_CARDS = [
  { number: '4242 4242 4242 4242', result: 'Payment succeeds (Visa)' },
  { number: '5555 5555 5555 4444', result: 'Payment succeeds (Mastercard)' },
  { number: '4000 0000 0000 0002', result: 'Card declined' },
  { number: '4000 0000 0000 9995', result: 'Insufficient funds' },
];

export function CheckoutPage() {
  useDocumentTitle('Checkout');
  const { orderId = '' } = useParams();
  const order = useQuery({ queryKey: ['order', orderId], queryFn: () => execute(OrderQuery, { id: orderId }) });

  if (order.isPending) {
    return <LoadingState />;
  }
  if (order.isError) {
    return <ErrorState error={order.error} onRetry={() => order.refetch()} />;
  }
  const data = order.data.order;
  if (!data) {
    return <EmptyState title="Order not found" />;
  }
  if (data.status === 'PAID') {
    return <Navigate to={`/orders/${data.id}`} replace />;
  }
  if (data.status !== 'PENDING_PAYMENT') {
    return (
      <EmptyState title="This reservation has expired">
        <p>The keys were released after 15 minutes without payment. Your cart still has the items.</p>
        <Link to="/cart" className="btn btn-primary">
          Back to cart
        </Link>
      </EmptyState>
    );
  }

  return <Checkout order={data} onExpired={order.refetch} />;
}

function Checkout({ order, onExpired }: { order: OrderFieldsFragment; onExpired(): void }) {
  const now = useNow();
  const remaining = new Date(order.expiresAt).getTime() - now;
  const expired = remaining <= 0;

  // When the countdown hits zero, reload the order: the server then reports it as EXPIRED.
  useEffect(() => {
    if (expired) {
      onExpired();
    }
  }, [expired, onExpired]);

  return (
    <div className={`container ${styles.page}`}>
      <h1 className={styles.title}>Checkout</h1>
      <div className={styles.layout}>
        <PaymentForm order={order} />
        <aside className={styles.summary}>
          <div className={styles.timer}>
            <Icon name="clock" size={18} />
            Keys reserved for <strong>{formatCountdown(remaining)}</strong>
          </div>
          <h2 className={styles.summaryTitle}>Order summary</h2>
          <OrderItems order={order} />
          <div className={styles.total}>
            <span>Total</span>
            <span>{formatMoney(order.total)}</span>
          </div>
        </aside>
      </div>
    </div>
  );
}

/** 4242424242424242 -> "4242 4242 4242 4242" while typing */
function formatCardNumber(value: string): string {
  return value
    .replace(/\D/g, '')
    .slice(0, 19)
    .replace(/(\d{4})(?=\d)/g, '$1 ');
}

/** "1228" -> "12/28" while typing */
function formatExpiry(value: string): string {
  const digits = value.replace(/\D/g, '').slice(0, 4);
  return digits.length > 2 ? `${digits.slice(0, 2)}/${digits.slice(2)}` : digits;
}

function PaymentForm({ order }: { order: OrderFieldsFragment }) {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { clear } = useCart();
  const [form, setForm] = useState({ cardNumber: '', expiry: '', cvc: '', cardHolder: '' });
  const [declined, setDeclined] = useState<string | null>(null);

  const pay = useMutation({
    mutationFn: () => execute(PayOrderMutation, { input: { orderId: order.id, ...form } }),
    onSuccess: ({ payOrder }) => {
      queryClient.setQueryData(['order', order.id], { order: payOrder.order });
      if (payOrder.success) {
        clear();
        queryClient.invalidateQueries({ queryKey: ['orders'] });
        queryClient.invalidateQueries({ queryKey: ['homepage'] }); // sold counts changed
        navigate(`/orders/${order.id}?paid=1`);
      } else {
        setDeclined(payOrder.errorMessage ?? 'The payment was declined.');
      }
    },
  });

  const error = pay.error instanceof ApiError ? pay.error : null;
  const fieldError = (field: string) => (error?.field === field ? error.message : null);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    setDeclined(null);
    pay.mutate();
  };

  const fillTestCard = (number: string) => {
    setForm((current) => ({
      cardNumber: number,
      expiry: current.expiry || '12/30',
      cvc: current.cvc || '123',
      cardHolder: current.cardHolder || 'Test Buyer',
    }));
  };

  return (
    <form className={styles.form} onSubmit={submit} noValidate>
      <div className={styles.testMode}>
        <strong>
          <Icon name="info" size={16} /> Test mode: no real payment is made
        </strong>
        <p>Use one of these test cards with any future expiry date and any 3-digit CVC:</p>
        <ul className={styles.testCards}>
          {TEST_CARDS.map((card) => (
            <li key={card.number}>
              <button type="button" className={styles.testCard} onClick={() => fillTestCard(card.number)}>
                <code>{card.number}</code>
                <span>{card.result}</span>
              </button>
            </li>
          ))}
        </ul>
      </div>

      <Field label="Card number" error={fieldError('cardNumber')}>
        <input
          className="input"
          inputMode="numeric"
          autoComplete="off"
          placeholder="4242 4242 4242 4242"
          value={form.cardNumber}
          aria-invalid={Boolean(fieldError('cardNumber'))}
          onChange={(event) => setForm({ ...form, cardNumber: formatCardNumber(event.target.value) })}
        />
      </Field>
      <div className={styles.row}>
        <Field label="Expiry (MM/YY)" error={fieldError('expiry')}>
          <input
            className="input"
            inputMode="numeric"
            autoComplete="off"
            placeholder="12/30"
            value={form.expiry}
            aria-invalid={Boolean(fieldError('expiry'))}
            onChange={(event) => setForm({ ...form, expiry: formatExpiry(event.target.value) })}
          />
        </Field>
        <Field label="CVC" error={fieldError('cvc')}>
          <input
            className="input"
            inputMode="numeric"
            autoComplete="off"
            placeholder="123"
            maxLength={4}
            value={form.cvc}
            aria-invalid={Boolean(fieldError('cvc'))}
            onChange={(event) => setForm({ ...form, cvc: event.target.value.replace(/\D/g, '') })}
          />
        </Field>
      </div>
      <Field label="Name on card" error={fieldError('cardHolder')}>
        <input
          className="input"
          autoComplete="off"
          placeholder="Test Buyer"
          value={form.cardHolder}
          aria-invalid={Boolean(fieldError('cardHolder'))}
          onChange={(event) => setForm({ ...form, cardHolder: event.target.value })}
        />
      </Field>

      {declined && (
        <p className="form-error" role="alert">
          {declined}
        </p>
      )}
      {error && !error.field && (
        <p className="form-error" role="alert">
          {error.message}
        </p>
      )}

      <button type="submit" className="btn btn-primary btn-lg btn-block" disabled={pay.isPending}>
        <Icon name="lock" size={18} />
        {pay.isPending ? 'Processing payment…' : `Pay ${formatMoney(order.total)}`}
      </button>
    </form>
  );
}

function Field({ label, error, children }: { label: string; error: string | null; children: ReactNode }) {
  return (
    <label className={styles.field}>
      <span className="label">{label}</span>
      {children}
      {error && <span className="field-error">{error}</span>}
    </label>
  );
}
