/**
 * The store's filters live in the URL (/store?q=elden&platforms=steam,xbox&sort=PRICE_ASC),
 * so every result page can be bookmarked, shared and reached with the back button.
 * These functions convert between the URL and the GraphQL ProductFilter input.
 */
import type { ProductFilter, ProductSort, ProductType } from '../gql/graphql';

export const SORT_OPTIONS: { value: ProductSort; label: string }[] = [
  { value: 'RELEVANCE', label: 'Relevance' },
  { value: 'POPULAR', label: 'Popularity' },
  { value: 'PRICE_ASC', label: 'Price: low to high' },
  { value: 'PRICE_DESC', label: 'Price: high to low' },
  { value: 'NEWEST', label: 'Newest' },
  { value: 'DISCOUNT', label: 'Biggest discount' },
];

const SORTS = new Set<string>(SORT_OPTIONS.map((option) => option.value));
const TYPES = new Set<string>(['GAME', 'DLC', 'GIFT_CARD', 'SUBSCRIPTION']);

export interface StoreState {
  q: string;
  platforms: string[];
  regions: string[];
  types: ProductType[];
  /** In euros, as typed by the user (the API wants cents). */
  minPrice: number | null;
  maxPrice: number | null;
  /** null = let the server choose (relevance when searching, popularity otherwise). */
  sort: ProductSort | null;
  page: number;
  includeOutOfStock: boolean;
}

export const EMPTY_STORE_STATE: StoreState = {
  q: '',
  platforms: [],
  regions: [],
  types: [],
  minPrice: null,
  maxPrice: null,
  sort: null,
  page: 1,
  includeOutOfStock: false,
};

function list(params: URLSearchParams, key: string): string[] {
  return (params.get(key) ?? '')
    .split(',')
    .map((value) => value.trim())
    .filter(Boolean);
}

function euros(value: string | null): number | null {
  if (value === null || value.trim() === '') {
    return null;
  }
  const number = Number(value);
  return Number.isFinite(number) && number >= 0 ? number : null;
}

export function parseStoreParams(params: URLSearchParams): StoreState {
  const sort = params.get('sort');
  const page = Number(params.get('page'));

  return {
    q: (params.get('q') ?? '').trim(),
    platforms: list(params, 'platforms'),
    regions: list(params, 'regions'),
    types: list(params, 'types').filter((type): type is ProductType => TYPES.has(type)),
    minPrice: euros(params.get('minPrice')),
    maxPrice: euros(params.get('maxPrice')),
    sort: sort !== null && SORTS.has(sort) ? (sort as ProductSort) : null,
    page: Number.isInteger(page) && page > 1 ? page : 1,
    includeOutOfStock: params.get('outOfStock') === '1',
  };
}

/** Only non-default values go into the URL, so URLs stay short and readable. */
export function toSearchParams(state: StoreState): URLSearchParams {
  const params = new URLSearchParams();
  if (state.q) params.set('q', state.q);
  if (state.platforms.length) params.set('platforms', state.platforms.join(','));
  if (state.regions.length) params.set('regions', state.regions.join(','));
  if (state.types.length) params.set('types', state.types.join(','));
  if (state.minPrice !== null) params.set('minPrice', String(state.minPrice));
  if (state.maxPrice !== null) params.set('maxPrice', String(state.maxPrice));
  if (state.sort) params.set('sort', state.sort);
  if (state.includeOutOfStock) params.set('outOfStock', '1');
  if (state.page > 1) params.set('page', String(state.page));
  return params;
}

export function toProductFilter(state: StoreState): ProductFilter {
  return {
    query: state.q || null,
    platforms: state.platforms.length ? state.platforms : null,
    regions: state.regions.length ? state.regions : null,
    types: state.types.length ? state.types : null,
    minPrice: state.minPrice !== null ? Math.round(state.minPrice * 100) : null,
    maxPrice: state.maxPrice !== null ? Math.round(state.maxPrice * 100) : null,
    includeOutOfStock: state.includeOutOfStock,
  };
}

/** Adds or removes one value of a multi-select filter. */
export function toggle<T extends string>(values: T[], value: T): T[] {
  return values.includes(value) ? values.filter((v) => v !== value) : [...values, value];
}
