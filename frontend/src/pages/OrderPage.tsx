/** /orders/:orderId — one order: status, purchased keys and payment attempts. */
import { useQuery } from '@tanstack/react-query';
import { Link, useParams, useSearchParams } from 'react-router';
import { execute } from '../api/client';
import { OrderQuery } from '../api/documents';
import { Icon } from '../components/Icon';
import { OrderItems, OrderStatusBadge } from '../components/orders/OrderParts';
import { EmptyState, ErrorState, LoadingState } from '../components/States';
import { formatDateTime, formatMoney } from '../lib/format';
import { useDocumentTitle } from '../lib/hooks';
import styles from './OrderPage.module.css';

export function OrderPage() {
  const { orderId = '' } = useParams();
  const [params] = useSearchParams();
  const justPaid = params.get('paid') === '1';
  const order = useQuery({ queryKey: ['order', orderId], queryFn: () => execute(OrderQuery, { id: orderId }) });
  useDocumentTitle(`Order #${orderId.slice(0, 8)}`);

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

  return (
    <div className={`container ${styles.page}`}>
      <Link to="/orders" className={styles.back}>
        <Icon name="chevronLeft" size={16} /> All orders
      </Link>

      {justPaid && data.status === 'PAID' && (
        <div className={styles.success} role="status">
          <Icon name="check" size={28} />
          <div>
            <strong>Payment successful!</strong>
            <p>Your keys are below. They are also saved here in your order history.</p>
          </div>
        </div>
      )}

      <div className={styles.header}>
        <div>
          <h1 className={styles.title}>Order #{data.id.slice(0, 8)}</h1>
          <p className={styles.meta}>
            Placed {formatDateTime(data.createdAt)}
            {data.paidAt && ` · paid ${formatDateTime(data.paidAt)}`}
          </p>
        </div>
        <OrderStatusBadge status={data.status} />
      </div>

      {data.status === 'PENDING_PAYMENT' && (
        <div className={styles.pending}>
          <p>Keys are reserved for you until {formatDateTime(data.expiresAt)}.</p>
          <Link to={`/checkout/${data.id}`} className="btn btn-primary">
            Complete payment
          </Link>
        </div>
      )}

      <section className={styles.section}>
        <h2 className={styles.sectionTitle}>{data.status === 'PAID' ? 'Your keys' : 'Items'}</h2>
        <OrderItems order={data} />
        <div className={styles.total}>
          <span>Total</span>
          <span>{formatMoney(data.total)}</span>
        </div>
      </section>

      {data.payments.length > 0 && (
        <section className={styles.section}>
          <h2 className={styles.sectionTitle}>Payment attempts</h2>
          <ul className={styles.payments}>
            {data.payments.map((payment) => (
              <li key={payment.id} className={styles.payment}>
                <Icon name={payment.status === 'SUCCEEDED' ? 'check' : 'close'} size={18} />
                <span>
                  {payment.cardBrand} •••• {payment.cardLast4}
                </span>
                <span className={styles.paymentMeta}>{formatDateTime(payment.createdAt)}</span>
                <span className={payment.status === 'SUCCEEDED' ? styles.ok : styles.failed}>
                  {payment.status === 'SUCCEEDED' ? 'Succeeded' : (payment.failureMessage ?? 'Failed')}
                </span>
                <strong>{formatMoney(payment.amount)}</strong>
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}
