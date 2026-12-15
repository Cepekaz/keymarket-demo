/** /orders — order history of the signed-in user, newest first. */
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router';
import { execute } from '../api/client';
import { MyOrdersQuery } from '../api/documents';
import { OrderStatusBadge } from '../components/orders/OrderParts';
import { EmptyState, ErrorState, LoadingState } from '../components/States';
import { formatDateTime, formatMoney, plural } from '../lib/format';
import { useDocumentTitle } from '../lib/hooks';
import styles from './OrdersPage.module.css';

export function OrdersPage() {
  useDocumentTitle('My orders');
  const orders = useQuery({ queryKey: ['orders'], queryFn: () => execute(MyOrdersQuery) });

  if (orders.isPending) {
    return <LoadingState />;
  }
  if (orders.isError) {
    return <ErrorState error={orders.error} onRetry={() => orders.refetch()} />;
  }
  if (orders.data.myOrders.length === 0) {
    return (
      <EmptyState title="No orders yet">
        <Link to="/store" className="btn btn-primary">
          Start shopping
        </Link>
      </EmptyState>
    );
  }

  return (
    <div className={`container ${styles.page}`}>
      <h1 className={styles.title}>My orders</h1>
      <ul className={styles.list}>
        {orders.data.myOrders.map((order) => {
          const [first, ...rest] = order.items;
          const keyCount = order.items.reduce((sum, item) => sum + item.quantity, 0);
          return (
            <li key={order.id}>
              <Link to={`/orders/${order.id}`} className={styles.order}>
                <div className={styles.covers}>
                  {order.items.slice(0, 3).map((item) => (
                    <img key={item.id} src={item.coverUrl} alt="" />
                  ))}
                </div>
                <div className={styles.info}>
                  <strong className={styles.name}>
                    {first?.productTitle}
                    {rest.length > 0 && ` + ${plural(rest.length, 'more item')}`}
                  </strong>
                  <span className={styles.meta}>
                    {formatDateTime(order.createdAt)} · {plural(keyCount, 'key')} · #{order.id.slice(0, 8)}
                  </span>
                </div>
                <OrderStatusBadge status={order.status} />
                <strong className={styles.total}>{formatMoney(order.total)}</strong>
              </Link>
            </li>
          );
        })}
      </ul>
    </div>
  );
}
