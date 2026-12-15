import { describe, expect, it } from 'vitest';
import { addItem, MAX_QUANTITY, readCart, removeItem, setItemQuantity } from './CartContext';

describe('cart helpers', () => {
  it('adds a new offer and merges repeated adds', () => {
    let items = addItem([], '7');
    items = addItem(items, '7', 2);
    items = addItem(items, '9');

    expect(items).toEqual([
      { offerId: '7', quantity: 3 },
      { offerId: '9', quantity: 1 },
    ]);
  });

  it('caps the quantity per line', () => {
    expect(addItem([{ offerId: '7', quantity: 9 }], '7', 5)).toEqual([{ offerId: '7', quantity: MAX_QUANTITY }]);
    expect(setItemQuantity([{ offerId: '7', quantity: 1 }], '7', 50)).toEqual([{ offerId: '7', quantity: MAX_QUANTITY }]);
  });

  it('removes a line when its quantity drops to zero', () => {
    const items = [
      { offerId: '7', quantity: 1 },
      { offerId: '9', quantity: 2 },
    ];
    expect(setItemQuantity(items, '7', 0)).toEqual([{ offerId: '9', quantity: 2 }]);
    expect(removeItem(items, '9')).toEqual([{ offerId: '7', quantity: 1 }]);
  });
});

describe('readCart', () => {
  it('reads a saved cart', () => {
    localStorage.setItem('keymarket.cart', JSON.stringify([{ offerId: '3', quantity: 2 }]));
    expect(readCart()).toEqual([{ offerId: '3', quantity: 2 }]);
  });

  it('drops anything malformed instead of crashing', () => {
    localStorage.setItem(
      'keymarket.cart',
      JSON.stringify([{ offerId: '3', quantity: 2 }, { offerId: 5, quantity: 1 }, { offerId: '6', quantity: -1 }, null, 'x']),
    );
    expect(readCart()).toEqual([{ offerId: '3', quantity: 2 }]);

    localStorage.setItem('keymarket.cart', '{not json');
    expect(readCart()).toEqual([]);
  });
});
