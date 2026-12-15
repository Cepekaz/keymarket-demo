/**
 * /store — catalog with filters, sorting, search and pagination.
 * The URL is the single source of truth: changing a filter changes the URL,
 * and the URL decides what is fetched.
 */
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router';
import { execute } from '../api/client';
import { StoreQuery } from '../api/documents';
import { Icon } from '../components/Icon';
import { Pagination } from '../components/Pagination';
import { ProductCard } from '../components/ProductCard';
import { EmptyState, ErrorState, LoadingState } from '../components/States';
import { StoreFilters } from '../components/store/StoreFilters';
import type { ProductSort } from '../gql/graphql';
import { plural } from '../lib/format';
import { useDocumentTitle } from '../lib/hooks';
import { parseStoreParams, SORT_OPTIONS, toProductFilter, toSearchParams, type StoreState } from '../lib/storeParams';
import styles from './StorePage.module.css';

const PAGE_SIZE = 24;
const TYPE_TITLES: Record<string, string> = {
  GAME: 'Games',
  DLC: 'DLCs',
  GIFT_CARD: 'Gift cards',
  SUBSCRIPTION: 'Subscriptions',
};

export function StorePage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const state = useMemo(() => parseStoreParams(searchParams), [searchParams]);
  const [filtersOpen, setFiltersOpen] = useState(false);

  const title = state.q
    ? `Results for “${state.q}”`
    : state.types.length === 1
      ? (TYPE_TITLES[state.types[0]!] ?? 'Store')
      : 'Store';
  useDocumentTitle(title);

  const store = useQuery({
    queryKey: ['store', toSearchParams(state).toString()],
    queryFn: () =>
      execute(StoreQuery, {
        filter: toProductFilter(state),
        sort: state.sort,
        page: state.page,
        pageSize: PAGE_SIZE,
      }),
    placeholderData: keepPreviousData,
  });

  const update = (patch: Partial<StoreState>) => {
    // Any filter change starts again from page 1.
    setSearchParams(toSearchParams({ ...state, page: 1, ...patch }));
  };

  const goToPage = (page: number) => {
    setSearchParams(toSearchParams({ ...state, page }));
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const result = store.data?.products;
  // "Relevance" only makes sense while searching.
  const sortOptions = SORT_OPTIONS.filter((option) => option.value !== 'RELEVANCE' || state.q);
  const currentSort = state.sort ?? (state.q ? 'RELEVANCE' : 'POPULAR');

  return (
    <div className={`container ${styles.page}`}>
      <div className={styles.headline}>
        <h1 className={styles.title}>{title}</h1>
        {result && <p className={styles.count}>{plural(result.total, 'result')} found</p>}
      </div>

      {result?.didYouMean && (
        <p className={styles.didYouMean}>
          {result.total === 0 ? 'Nothing found. ' : 'Showing similar matches. '}
          Did you mean{' '}
          <Link to={`/store?${toSearchParams({ ...state, q: result.didYouMean, page: 1 })}`}>{result.didYouMean}</Link>?
        </p>
      )}

      <div className={styles.layout}>
        <aside className={`${styles.sidebar} ${filtersOpen ? styles.sidebarOpen : ''}`} aria-label="Filters">
          <div className={styles.sidebarHeader}>
            <strong>Filters</strong>
            <button type="button" className="btn btn-ghost" onClick={() => setFiltersOpen(false)} aria-label="Close filters">
              <Icon name="close" />
            </button>
          </div>
          <StoreFilters state={state} facets={result?.facets} onChange={update} />
        </aside>

        <section className={styles.results} aria-busy={store.isFetching}>
          <div className={styles.toolbar}>
            <button type="button" className={`btn btn-outline ${styles.filterButton}`} onClick={() => setFiltersOpen(true)}>
              <Icon name="filter" size={18} /> Filters
            </button>
            <label className={styles.sort}>
              <span>Sort by</span>
              <select
                className="input"
                value={currentSort}
                onChange={(event) => update({ sort: event.target.value as ProductSort })}
              >
                {sortOptions.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
            </label>
          </div>

          {store.isPending ? (
            <LoadingState />
          ) : store.isError ? (
            <ErrorState error={store.error} onRetry={() => store.refetch()} />
          ) : result && result.items.length === 0 ? (
            <EmptyState title="No products match these filters">
              <p>Try removing a filter or searching for something else.</p>
              <Link to="/store" className="btn btn-outline">
                Show all products
              </Link>
            </EmptyState>
          ) : (
            result && (
              <>
                <div className={`${styles.grid} ${store.isPlaceholderData ? styles.stale : ''}`}>
                  {result.items.map((product) => (
                    <ProductCard key={product.id} product={product} />
                  ))}
                </div>
                <Pagination page={result.page} totalPages={result.totalPages} onChange={goToPage} />
              </>
            )
          )}
        </section>
      </div>
    </div>
  );
}
