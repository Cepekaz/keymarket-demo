/**
 * /product/:slug — one listing (e.g. "ELDEN RING (PC) Steam Key GLOBAL") with the
 * offers of every seller who sells it. The cheapest in-stock offer is featured.
 */
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { execute } from '../api/client';
import { ProductQuery } from '../api/documents';
import { useCart } from '../cart/CartContext';
import { Icon, type IconName } from '../components/Icon';
import { ProductCard } from '../components/ProductCard';
import { EmptyState, ErrorState, LoadingState } from '../components/States';
import type { ProductQuery as ProductData } from '../gql/graphql';
import { formatDate, formatMoney, formatRating, plural } from '../lib/format';
import { useDocumentTitle } from '../lib/hooks';
import { platformIcon } from '../lib/platform';
import styles from './ProductPage.module.css';

type Product = NonNullable<ProductData['product']>;
type Offer = Product['offers'][number];

const TYPE_LABELS: Record<string, string> = { GAME: 'Game', DLC: 'DLC', GIFT_CARD: 'Gift card', SUBSCRIPTION: 'Subscription' };

export function ProductPage() {
  const { slug = '' } = useParams();
  const query = useQuery({ queryKey: ['product', slug], queryFn: () => execute(ProductQuery, { slug }) });
  useDocumentTitle(query.data?.product?.title);

  if (query.isPending) {
    return <LoadingState />;
  }
  if (query.isError) {
    return <ErrorState error={query.error} onRetry={() => query.refetch()} />;
  }
  if (!query.data.product) {
    return (
      <EmptyState title="This product does not exist">
        <Link to="/store" className="btn btn-outline">
          Back to the store
        </Link>
      </EmptyState>
    );
  }

  return <ProductView product={query.data.product} />;
}

function ProductView({ product }: { product: Product }) {
  const inStock = product.offers.filter((offer) => offer.stock > 0);
  const featured = inStock[0] ?? null; // offers arrive cheapest first
  const others = product.offers.filter((offer) => offer !== featured);
  const paragraphs = product.description.split(/\n\s*\n/);

  return (
    <div className={`container ${styles.page}`}>
      <nav className={styles.breadcrumb} aria-label="Breadcrumb">
        <Link to="/">Home</Link>
        <Icon name="chevronRight" size={14} />
        <Link to={`/store?types=${product.type}`}>{TYPE_LABELS[product.type]}s</Link>
        <Icon name="chevronRight" size={14} />
        <span>{product.name}</span>
      </nav>

      <div className={styles.top}>
        <img className={styles.cover} src={product.coverUrl} alt={`${product.name} cover`} width={600} height={900} />

        <div className={styles.info}>
          <h1 className={styles.title}>{product.title}</h1>
          <div className={styles.badges}>
            <span className="badge">{TYPE_LABELS[product.type]}</span>
            {product.metacritic !== null && product.metacritic !== undefined && (
              <span className={styles.metacritic} title="Metacritic score">
                {product.metacritic}
              </span>
            )}
          </div>
          <ul className={styles.features}>
            <Feature icon="globe" title={product.region.name} text={product.region.description} />
            <Feature
              icon={platformIcon(product.platform.code)}
              title={product.platform.name}
              text={`${product.platform.device} · activate on ${product.platform.name}`}
            />
            <Feature icon="key" title="Digital key" text="Shown instantly after payment, also in your order history." />
          </ul>
        </div>

        <FeaturedOffer offer={featured} product={product} />
      </div>

      {others.length > 0 && (
        <section className={styles.section}>
          <h2 className={styles.sectionTitle}>
            {featured ? plural(others.length, 'other offer') : 'Offers'}
          </h2>
          <ul className={styles.offers}>
            {others.map((offer) => (
              <OfferRow key={offer.id} offer={offer} />
            ))}
          </ul>
        </section>
      )}

      {product.otherVersions.length > 0 && (
        <section className={styles.section}>
          <h2 className={styles.sectionTitle}>Other versions</h2>
          <div className={styles.versions}>
            {product.otherVersions.map((version) => (
              <ProductCard key={version.id} product={version} />
            ))}
          </div>
        </section>
      )}

      <div className={styles.columns}>
        <section className={styles.section}>
          <h2 className={styles.sectionTitle}>Description</h2>
          {paragraphs.map((paragraph, i) => (
            <p key={i} className={styles.paragraph}>
              {paragraph}
            </p>
          ))}
          <h3 className={styles.subTitle}>How to activate</h3>
          <p className={styles.paragraph}>{product.platform.activation}</p>
        </section>

        <section className={styles.section}>
          <h2 className={styles.sectionTitle}>Details</h2>
          <dl className={styles.details}>
            {product.developer && <Detail label="Developer" value={product.developer} />}
            {product.publisher && <Detail label="Publisher" value={product.publisher} />}
            {product.releaseDate && <Detail label="Release date" value={formatDate(product.releaseDate)} />}
            {product.genres.length > 0 && <Detail label="Genres" value={product.genres.join(', ')} />}
            <Detail label="Platform" value={`${product.platform.name} (${product.platform.device})`} />
            <Detail label="Region" value={product.region.name} />
            <Detail label="Official price" value={formatMoney(product.retailPrice)} />
          </dl>
        </section>
      </div>

      {product.screenshots.length > 0 && (
        <section className={styles.section}>
          <h2 className={styles.sectionTitle}>Screenshots</h2>
          <div className={styles.screenshots}>
            {product.screenshots.map((url, i) => (
              <img key={url} src={url} alt={`${product.name} screenshot ${i + 1}`} loading="lazy" width={600} height={338} />
            ))}
          </div>
        </section>
      )}
    </div>
  );
}

function Feature({ icon, title, text }: { icon: IconName; title: string; text: string }) {
  return (
    <li className={styles.feature}>
      <Icon name={icon} size={24} />
      <div>
        <strong>{title}</strong>
        <span>{text}</span>
      </div>
    </li>
  );
}

function Detail({ label, value }: { label: string; value: string }) {
  return (
    <>
      <dt>{label}</dt>
      <dd>{value}</dd>
    </>
  );
}

/** Adds an offer to the cart and briefly confirms it on the button. */
function useAddToCart() {
  const { add } = useCart();
  const [addedId, setAddedId] = useState<string | null>(null);

  useEffect(() => {
    if (!addedId) {
      return;
    }
    const timer = setTimeout(() => setAddedId(null), 1800);
    return () => clearTimeout(timer);
  }, [addedId]);

  return {
    addedId,
    addToCart(offerId: string) {
      add(offerId);
      setAddedId(offerId);
    },
  };
}

function SellerLine({ offer }: { offer: Offer }) {
  return (
    <div className={styles.seller}>
      <span className={styles.sellerName}>{offer.seller.name}</span>
      {offer.seller.verified && (
        <span className={styles.verified} title="Verified seller">
          <Icon name="shield" size={14} /> Verified
        </span>
      )}
      <span className={styles.rating}>
        <Icon name="star" size={14} /> {formatRating(offer.seller.rating)}
        <span className={styles.reviews}>({offer.seller.reviewsCount.toLocaleString('en')} reviews)</span>
      </span>
    </div>
  );
}

function FeaturedOffer({ offer, product }: { offer: Offer | null; product: Product }) {
  const navigate = useNavigate();
  const { addedId, addToCart } = useAddToCart();

  if (!offer) {
    return (
      <aside className={styles.featured}>
        <div className={styles.featuredLabel}>Out of stock</div>
        <p className={styles.paragraph}>No seller has keys for this version right now. Check the other versions below.</p>
      </aside>
    );
  }

  return (
    <aside className={styles.featured} aria-label="Best offer">
      <div className={styles.featuredLabel}>Best offer</div>
      {offer.discountPercent > 0 && (
        <div className={styles.priceMeta}>
          <span className="old-price">{formatMoney(product.retailPrice)}</span>
          <span className="discount">-{offer.discountPercent}%</span>
        </div>
      )}
      <div className={styles.featuredPrice}>{formatMoney(offer.price)}</div>
      <SellerLine offer={offer} />
      <div className={styles.stock}>{plural(offer.stock, 'key')} in stock</div>
      <button
        type="button"
        className="btn btn-primary btn-lg btn-block"
        onClick={() => {
          addToCart(offer.id);
          navigate('/cart');
        }}
      >
        Buy now
      </button>
      <button type="button" className="btn btn-outline btn-lg btn-block" onClick={() => addToCart(offer.id)}>
        {addedId === offer.id ? (
          <>
            <Icon name="check" size={18} /> Added to cart
          </>
        ) : (
          'Add to cart'
        )}
      </button>
    </aside>
  );
}

function OfferRow({ offer }: { offer: Offer }) {
  const { addedId, addToCart } = useAddToCart();
  const soldOut = offer.stock === 0;

  return (
    <li className={`${styles.offer} ${soldOut ? styles.offerSoldOut : ''}`}>
      <SellerLine offer={offer} />
      <div className={styles.offerStock}>{soldOut ? 'Out of stock' : `${plural(offer.stock, 'key')} left`}</div>
      <div className={styles.offerPrice}>
        {offer.discountPercent > 0 && <span className="discount">-{offer.discountPercent}%</span>}
        <strong>{formatMoney(offer.price)}</strong>
      </div>
      <button type="button" className="btn btn-outline" disabled={soldOut} onClick={() => addToCart(offer.id)}>
        {addedId === offer.id ? (
          <>
            <Icon name="check" size={16} /> Added
          </>
        ) : (
          'Add to cart'
        )}
      </button>
    </li>
  );
}
