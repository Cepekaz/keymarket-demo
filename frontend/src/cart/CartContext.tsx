/**
 * The shopping cart lives in the browser (localStorage), like on most shops, so
 * visitors can fill it without an account. It stores only offer ids and
 * quantities: prices and stock are always asked from the server (the `cart` query),
 * so a cart saved yesterday still shows today's prices.
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

export interface CartItem {
  offerId: string;
  quantity: number;
}

export const MAX_QUANTITY = 10;
const CART_KEY = 'keymarket.cart';

// ---- pure functions (easy to unit-test)

export function addItem(items: CartItem[], offerId: string, quantity = 1): CartItem[] {
  const existing = items.find((item) => item.offerId === offerId);
  if (!existing) {
    return [...items, { offerId, quantity: Math.min(MAX_QUANTITY, quantity) }];
  }
  return items.map((item) =>
    item.offerId === offerId ? { ...item, quantity: Math.min(MAX_QUANTITY, item.quantity + quantity) } : item,
  );
}

export function setItemQuantity(items: CartItem[], offerId: string, quantity: number): CartItem[] {
  if (quantity < 1) {
    return removeItem(items, offerId);
  }
  return items.map((item) => (item.offerId === offerId ? { ...item, quantity: Math.min(MAX_QUANTITY, quantity) } : item));
}

export function removeItem(items: CartItem[], offerId: string): CartItem[] {
  return items.filter((item) => item.offerId !== offerId);
}

/** Reads the saved cart, ignoring anything malformed (it is user-editable storage). */
export function readCart(storage: Storage = localStorage): CartItem[] {
  try {
    const parsed: unknown = JSON.parse(storage.getItem(CART_KEY) ?? '[]');
    if (!Array.isArray(parsed)) {
      return [];
    }
    return parsed
      .filter(
        (item): item is CartItem =>
          typeof item?.offerId === 'string' && Number.isInteger(item?.quantity) && item.quantity > 0,
      )
      .map((item) => ({ offerId: item.offerId, quantity: Math.min(MAX_QUANTITY, item.quantity) }));
  } catch {
    return [];
  }
}

// ---- React context

interface CartState {
  items: CartItem[];
  /** Total number of keys in the cart (shown on the header badge). */
  count: number;
  add(offerId: string, quantity?: number): void;
  setQuantity(offerId: string, quantity: number): void;
  remove(offerId: string): void;
  clear(): void;
}

const CartContext = createContext<CartState | null>(null);

export function CartProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<CartItem[]>(() => readCart());

  useEffect(() => {
    localStorage.setItem(CART_KEY, JSON.stringify(items));
  }, [items]);

  // Keep several open tabs in sync.
  useEffect(() => {
    const onStorage = (event: StorageEvent) => {
      if (event.key === CART_KEY) {
        setItems(readCart());
      }
    };
    window.addEventListener('storage', onStorage);
    return () => window.removeEventListener('storage', onStorage);
  }, []);

  const add = useCallback((offerId: string, quantity = 1) => setItems((current) => addItem(current, offerId, quantity)), []);
  const setQuantity = useCallback(
    (offerId: string, quantity: number) => setItems((current) => setItemQuantity(current, offerId, quantity)),
    [],
  );
  const remove = useCallback((offerId: string) => setItems((current) => removeItem(current, offerId)), []);
  const clear = useCallback(() => setItems([]), []);

  const value = useMemo<CartState>(
    () => ({
      items,
      count: items.reduce((sum, item) => sum + item.quantity, 0),
      add,
      setQuantity,
      remove,
      clear,
    }),
    [items, add, setQuantity, remove, clear],
  );

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>;
}

export function useCart(): CartState {
  const context = useContext(CartContext);
  if (!context) {
    throw new Error('useCart() must be used inside <CartProvider>');
  }
  return context;
}
