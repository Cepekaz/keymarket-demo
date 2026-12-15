import { Link } from 'react-router';
import type { ProductCardFieldsFragment } from '../gql/graphql';
import { formatMoney } from '../lib/format';
import { platformIcon } from '../lib/platform';
import { Icon } from './Icon';
import styles from './ProductCard.module.css';

/** The product tile used in the store grid and in homepage rails. */
export function ProductCard({ product }: { product: ProductCardFieldsFragment }) {
  const { lowestPrice, retailPrice, discountPercent } = product;

  return (
    <Link to={`/product/${product.slug}`} className={styles.card}>
      <div className={styles.media}>
        <img src={product.coverUrl} alt="" loading="lazy" width={600} height={900} />
        <div className={styles.platform}>
          <Icon name={platformIcon(product.platform.code)} size={14} />
          {product.platform.name}
        </div>
      </div>
      <div className={styles.body}>
        <h3 className={styles.title}>{product.title}</h3>
        <div className={styles.region}>{product.region.name}</div>
        <div className={styles.priceBlock}>
          {lowestPrice ? (
            <>
              <div className={styles.from}>
                From
                {discountPercent > 0 && (
                  <>
                    <span className="old-price">{formatMoney(retailPrice)}</span>
                    <span className="discount">-{discountPercent}%</span>
                  </>
                )}
              </div>
              <div className={styles.price}>{formatMoney(lowestPrice)}</div>
            </>
          ) : (
            <div className={styles.soldOut}>Out of stock</div>
          )}
        </div>
      </div>
    </Link>
  );
}
