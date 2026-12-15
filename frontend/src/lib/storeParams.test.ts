import { describe, expect, it } from 'vitest';
import { EMPTY_STORE_STATE, parseStoreParams, toggle, toProductFilter, toSearchParams } from './storeParams';

describe('parseStoreParams', () => {
  it('reads filters from the URL', () => {
    const state = parseStoreParams(
      new URLSearchParams('q=elden ring&platforms=steam,xbox&types=GAME&minPrice=5&maxPrice=29.99&sort=PRICE_ASC&page=3&outOfStock=1'),
    );

    expect(state).toEqual({
      q: 'elden ring',
      platforms: ['steam', 'xbox'],
      regions: [],
      types: ['GAME'],
      minPrice: 5,
      maxPrice: 29.99,
      sort: 'PRICE_ASC',
      page: 3,
      includeOutOfStock: true,
    });
  });

  it('ignores values someone typed by hand that make no sense', () => {
    const state = parseStoreParams(new URLSearchParams('types=GAME,BOGUS&minPrice=abc&maxPrice=-4&sort=CHEAPEST&page=0'));

    expect(state.types).toEqual(['GAME']);
    expect(state.minPrice).toBeNull();
    expect(state.maxPrice).toBeNull();
    expect(state.sort).toBeNull();
    expect(state.page).toBe(1);
  });
});

describe('toSearchParams', () => {
  it('round-trips through the URL', () => {
    const state = { ...EMPTY_STORE_STATE, q: 'fifa', regions: ['europe'], maxPrice: 10, page: 2 };
    expect(parseStoreParams(toSearchParams(state))).toEqual(state);
  });

  it('leaves default values out of the URL', () => {
    expect(toSearchParams(EMPTY_STORE_STATE).toString()).toBe('');
  });
});

describe('toProductFilter', () => {
  it('converts euros to cents and empty filters to null', () => {
    const filter = toProductFilter({ ...EMPTY_STORE_STATE, minPrice: 4.99, maxPrice: 20, platforms: ['psn'] });

    expect(filter).toEqual({
      query: null,
      platforms: ['psn'],
      regions: null,
      types: null,
      minPrice: 499,
      maxPrice: 2000,
      includeOutOfStock: false,
    });
  });
});

describe('toggle', () => {
  it('adds a missing value and removes an existing one', () => {
    expect(toggle(['steam'], 'xbox')).toEqual(['steam', 'xbox']);
    expect(toggle(['steam', 'xbox'], 'steam')).toEqual(['xbox']);
  });
});
