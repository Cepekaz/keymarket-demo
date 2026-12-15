/** Small pieces shared by the payment page and the order pages. */
import { useState } from 'react';
import { Link } from 'react-router';
import type { OrderFieldsFragment } from '../../gql/graphql';
import { formatMoney } from '../../lib/format';
import { Icon } from '../Icon';
import styles from './OrderParts.module.css';

const STATUS: Record<OrderFieldsFragment['status'], { label: string; className: string }> = {
  PENDING_PAYMENT: { label: 'Awaiting payment', className: styles.pending },
  PAID: { label: 'Paid', className: styles.paid },
  EXPIRED: { label: 'Expired', className: styles.expired },
  CANCELLED: { label: 'Cancelled', className: styles.expired },
};

export function OrderStatusBadge({ status }: { status: OrderFieldsFragment['status'] }) {
  const { label, className } = STATUS[status];
  return <span className={`${styles.status} ${className}`}>{label}</span>;
}

/** Order lines; after payment each line lists its keys with a copy button. */
export function OrderItems({ order }: { order: OrderFieldsFragment }) {
  return (
    <ul className={styles.items}>
      {order.items.map((item) => (
        <li key={item.id} className={styles.item}>
          <img src={item.coverUrl} alt="" className={styles.thumb} />
          <div className={styles.itemInfo}>
            <Link to={`/product/${item.productSlug}`} className={styles.itemTitle}>
              {item.productTitle}
            </Link>
            <span className={styles.itemMeta}>
              {item.quantity} × {formatMoney(item.unitPrice)} · sold by {item.sellerName}
            </span>
            {item.keys.length > 0 && (
              <div className={styles.keys}>
                {item.keys.map((key) => (
                  <KeyCode key={key} code={key} />
                ))}
              </div>
            )}
          </div>
          <strong className={styles.itemTotal}>
            {formatMoney({ cents: item.unitPrice.cents * item.quantity, currency: item.unitPrice.currency })}
          </strong>
        </li>
      ))}
    </ul>
  );
}

function KeyCode({ code }: { code: string }) {
  const [copied, setCopied] = useState(false);

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(code);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
    } catch {
      // Clipboard can be blocked; the code is still visible and selectable.
    }
  };

  return (
    <div className={styles.key}>
      <Icon name="key" size={16} />
      <code>{code}</code>
      <button type="button" className={styles.copy} onClick={copy} aria-label={`Copy key ${code}`}>
        <Icon name={copied ? 'check' : 'copy'} size={16} />
        {copied ? 'Copied' : 'Copy'}
      </button>
    </div>
  );
}
