import { useRef } from 'react';
import type { ProductCardFieldsFragment } from '../../gql/graphql';
import { Icon } from '../Icon';
import { ProductCard } from '../ProductCard';
import { SmartLink } from '../SmartLink';
import styles from './ProductRail.module.css';

interface ProductRailProps {
  title?: string | null;
  subtitle?: string | null;
  viewAllUrl?: string | null;
  products: ProductCardFieldsFragment[];
}

/** A titled, horizontally scrollable row of product cards ("Best sellers", "Deals"...). */
export function ProductRail({ title, subtitle, viewAllUrl, products }: ProductRailProps) {
  const track = useRef<HTMLDivElement>(null);

  if (products.length === 0) {
    return null;
  }

  const scroll = (direction: -1 | 1) => {
    const element = track.current;
    element?.scrollBy({ left: direction * element.clientWidth * 0.9, behavior: 'smooth' });
  };

  return (
    <section className={styles.rail}>
      <header className={styles.header}>
        <div>
          {title && <h2 className="section-title">{title}</h2>}
          {subtitle && <p className={styles.subtitle}>{subtitle}</p>}
        </div>
        <div className={styles.actions}>
          {viewAllUrl && (
            <SmartLink to={viewAllUrl} className="btn btn-outline">
              See all
            </SmartLink>
          )}
          <button type="button" className={styles.arrow} onClick={() => scroll(-1)} aria-label="Scroll left">
            <Icon name="chevronLeft" />
          </button>
          <button type="button" className={styles.arrow} onClick={() => scroll(1)} aria-label="Scroll right">
            <Icon name="chevronRight" />
          </button>
        </div>
      </header>
      <div className={styles.track} ref={track}>
        {products.map((product) => (
          <div className={styles.slide} key={product.id}>
            <ProductCard product={product} />
          </div>
        ))}
      </div>
    </section>
  );
}
