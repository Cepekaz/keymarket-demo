/**
 * Header search with instant results. Typing waits 200 ms (debounce), then asks the
 * API for suggestions; the backend tolerates typos ("eldn rng" finds ELDEN RING).
 * Enter opens the full store results; arrow keys pick a suggestion.
 */
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useEffect, useId, useRef, useState, type KeyboardEvent } from 'react';
import { Link, useLocation, useNavigate } from 'react-router';
import { execute } from '../../api/client';
import { SearchSuggestionsQuery } from '../../api/documents';
import { formatMoney } from '../../lib/format';
import { useDebouncedValue } from '../../lib/hooks';
import { Icon } from '../Icon';
import styles from './SearchBox.module.css';

const MIN_LENGTH = 2;

export function SearchBox() {
  const navigate = useNavigate();
  const location = useLocation();
  const [text, setText] = useState('');
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);
  const boxRef = useRef<HTMLDivElement>(null);
  const listId = useId();

  const query = useDebouncedValue(text.trim(), 200);
  const enabled = query.length >= MIN_LENGTH;
  const suggestions = useQuery({
    queryKey: ['suggestions', query],
    queryFn: () => execute(SearchSuggestionsQuery, { query, limit: 6 }),
    enabled,
    staleTime: 60_000,
    placeholderData: keepPreviousData,
  });

  // Show the current store query in the box, and clear it on other pages.
  useEffect(() => {
    const params = new URLSearchParams(location.search);
    setText(location.pathname === '/store' ? (params.get('q') ?? '') : '');
    setOpen(false);
  }, [location.pathname, location.search]);

  // Close the dropdown when clicking anywhere else.
  useEffect(() => {
    const onPointerDown = (event: PointerEvent) => {
      if (!boxRef.current?.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('pointerdown', onPointerDown);
    return () => document.removeEventListener('pointerdown', onPointerDown);
  }, []);

  const result = enabled ? suggestions.data?.searchSuggestions : undefined;
  const products = result?.products ?? [];
  const showDropdown = open && enabled && result !== undefined;

  const goToStore = (value: string) => {
    setOpen(false);
    navigate(`/store?q=${encodeURIComponent(value)}`);
  };

  const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'ArrowDown' && showDropdown) {
      event.preventDefault();
      setActive((i) => Math.min(products.length - 1, i + 1));
    } else if (event.key === 'ArrowUp' && showDropdown) {
      event.preventDefault();
      setActive((i) => Math.max(-1, i - 1));
    } else if (event.key === 'Escape') {
      setOpen(false);
    } else if (event.key === 'Enter' && showDropdown && active >= 0 && products[active]) {
      event.preventDefault();
      setOpen(false);
      navigate(`/product/${products[active].slug}`);
    }
  };

  return (
    <div className={styles.search} ref={boxRef}>
      <form
        role="search"
        className={styles.form}
        onSubmit={(event) => {
          event.preventDefault();
          if (text.trim()) {
            goToStore(text.trim());
          }
        }}
      >
        <Icon name="search" className={styles.icon} />
        <input
          className={styles.input}
          type="search"
          value={text}
          placeholder="Search for games, gift cards and more"
          aria-label="Search the store"
          role="combobox"
          aria-expanded={showDropdown}
          aria-controls={listId}
          aria-autocomplete="list"
          aria-activedescendant={showDropdown && active >= 0 ? `${listId}-${active}` : undefined}
          autoComplete="off"
          maxLength={100}
          onChange={(event) => {
            setText(event.target.value);
            setOpen(true);
            setActive(-1);
          }}
          onFocus={() => setOpen(true)}
          onKeyDown={onKeyDown}
        />
      </form>

      {showDropdown && (
        <div className={styles.dropdown} id={listId} role="listbox" aria-label="Search suggestions">
          {result.didYouMean && (
            <button type="button" className={styles.hint} onClick={() => goToStore(result.didYouMean!)}>
              Did you mean <strong>{result.didYouMean}</strong>?
            </button>
          )}
          {products.map((product, i) => (
            <Link
              key={product.id}
              id={`${listId}-${i}`}
              role="option"
              aria-selected={i === active}
              to={`/product/${product.slug}`}
              className={`${styles.option} ${i === active ? styles.optionActive : ''}`}
              onClick={() => setOpen(false)}
              onMouseEnter={() => setActive(i)}
            >
              <img src={product.coverUrl} alt="" className={styles.thumb} loading="lazy" />
              <span className={styles.optionTitle}>{product.title}</span>
              <span className={styles.optionPrice}>
                {product.lowestPrice ? (
                  <>
                    <span>From</span>
                    <strong>{formatMoney(product.lowestPrice)}</strong>
                  </>
                ) : (
                  <span>Out of stock</span>
                )}
              </span>
            </Link>
          ))}
          {products.length === 0 && <div className={styles.empty}>No products match “{query}”.</div>}
          {result.total > products.length && (
            <button type="button" className={styles.seeAll} onClick={() => goToStore(query)}>
              See all {result.total} results
            </button>
          )}
        </div>
      )}
    </div>
  );
}
