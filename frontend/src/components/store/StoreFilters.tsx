/**
 * The store sidebar. Every checkbox shows how many products you would get if
 * you ticked it (the counts come from the API's "facets").
 */
import { useEffect, useState, type FormEvent } from 'react';
import type { StoreQuery } from '../../gql/graphql';
import { toggle, type StoreState } from '../../lib/storeParams';
import styles from './StoreFilters.module.css';

type Facets = StoreQuery['products']['facets'];

interface StoreFiltersProps {
  state: StoreState;
  facets: Facets | undefined;
  onChange(patch: Partial<StoreState>): void;
}

export function StoreFilters({ state, facets, onChange }: StoreFiltersProps) {
  const hasFilters =
    state.platforms.length > 0 ||
    state.regions.length > 0 ||
    state.types.length > 0 ||
    state.minPrice !== null ||
    state.maxPrice !== null ||
    state.includeOutOfStock;

  return (
    <div className={styles.filters}>
      {hasFilters && (
        <button
          type="button"
          className={styles.clear}
          onClick={() =>
            onChange({ platforms: [], regions: [], types: [], minPrice: null, maxPrice: null, includeOutOfStock: false })
          }
        >
          Clear all filters
        </button>
      )}

      <PriceFilter state={state} range={facets?.priceRange ?? null} onChange={onChange} />

      <FacetGroup
        title="Product type"
        values={facets?.types ?? []}
        selected={state.types}
        onToggle={(value) => onChange({ types: toggle(state.types, value as StoreState['types'][number]) })}
      />
      <FacetGroup
        title="Platform"
        values={facets?.platforms ?? []}
        selected={state.platforms}
        onToggle={(value) => onChange({ platforms: toggle(state.platforms, value) })}
      />
      <FacetGroup
        title="Region"
        values={facets?.regions ?? []}
        selected={state.regions}
        onToggle={(value) => onChange({ regions: toggle(state.regions, value) })}
      />

      <section className={styles.section}>
        <label className={styles.option}>
          <input
            type="checkbox"
            className="checkbox"
            checked={state.includeOutOfStock}
            onChange={(event) => onChange({ includeOutOfStock: event.target.checked })}
          />
          <span>Show out-of-stock products</span>
        </label>
      </section>
    </div>
  );
}

interface FacetGroupProps {
  title: string;
  values: Facets['platforms'];
  selected: string[];
  onToggle(value: string): void;
}

function FacetGroup({ title, values, selected, onToggle }: FacetGroupProps) {
  // Hide options that would give zero results, unless they are already ticked.
  const visible = values.filter((facet) => facet.count > 0 || selected.includes(facet.value));
  if (visible.length === 0) {
    return null;
  }

  return (
    <fieldset className={styles.section}>
      <legend className={styles.title}>{title}</legend>
      {visible.map((facet) => (
        <label key={facet.value} className={styles.option}>
          <input
            type="checkbox"
            className="checkbox"
            checked={selected.includes(facet.value)}
            onChange={() => onToggle(facet.value)}
          />
          <span className={styles.label}>{facet.label}</span>
          <span className={styles.count}>{facet.count}</span>
        </label>
      ))}
    </fieldset>
  );
}

interface PriceFilterProps {
  state: StoreState;
  range: Facets['priceRange'];
  onChange(patch: Partial<StoreState>): void;
}

function PriceFilter({ state, range, onChange }: PriceFilterProps) {
  const [min, setMin] = useState(state.minPrice?.toString() ?? '');
  const [max, setMax] = useState(state.maxPrice?.toString() ?? '');

  // When the URL changes (e.g. "Clear all filters"), show the new values.
  useEffect(() => setMin(state.minPrice?.toString() ?? ''), [state.minPrice]);
  useEffect(() => setMax(state.maxPrice?.toString() ?? ''), [state.maxPrice]);

  const apply = (event?: FormEvent) => {
    event?.preventDefault();
    const parse = (value: string) => (value.trim() === '' || Number.isNaN(Number(value)) ? null : Math.max(0, Number(value)));
    const minPrice = parse(min);
    const maxPrice = parse(max);
    if (minPrice !== state.minPrice || maxPrice !== state.maxPrice) {
      onChange({ minPrice, maxPrice });
    }
  };

  return (
    <form className={styles.section} onSubmit={apply}>
      <div className={styles.title}>Price, €</div>
      <div className={styles.priceInputs}>
        <input
          className="input"
          inputMode="decimal"
          aria-label="Minimum price in euros"
          placeholder={range ? `${Math.floor(range.min / 100)}` : 'Min'}
          value={min}
          onChange={(event) => setMin(event.target.value)}
          onBlur={() => apply()}
        />
        <span>–</span>
        <input
          className="input"
          inputMode="decimal"
          aria-label="Maximum price in euros"
          placeholder={range ? `${Math.ceil(range.max / 100)}` : 'Max'}
          value={max}
          onChange={(event) => setMax(event.target.value)}
          onBlur={() => apply()}
        />
      </div>
      <button type="submit" className="visually-hidden">
        Apply price
      </button>
    </form>
  );
}
