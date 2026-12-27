import { readJson, writeJson } from '@hunger/shared';
import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

import { addLine, changeQuantity, countItems, subtotal, type Cart, type Line } from './cart-rules';

const KEY = 'hunger.cart';

type Value = {
  cart: Cart | null;
  count: number;
  subtotal: number;
  /** Troca o carrinho quando `store` é outra loja: pergunte antes. */
  add: (store: Cart['store'], line: Omit<Line, 'key'>) => void;
  setQuantity: (key: string, quantity: number) => void;
  clear: () => void;
};

const Context = createContext<Value | null>(null);

export function CartProvider({ children }: { children: ReactNode }) {
  const [cart, setCart] = useState<Cart | null>(null);
  const [loaded, setLoaded] = useState(false);

  useEffect(() => {
    readJson<Cart>(KEY).then((saved) => {
      setCart((now) => now ?? saved);
      setLoaded(true);
    });
  }, []);
  useEffect(() => {
    if (loaded) writeJson(KEY, cart);
  }, [cart, loaded]);

  const value = useMemo<Value>(
    () => ({
      cart,
      count: countItems(cart),
      subtotal: subtotal(cart),
      add: (store, line) => setCart((now) => addLine(now, store, line)),
      setQuantity: (key, quantity) => setCart((now) => changeQuantity(now, key, quantity)),
      clear: () => setCart(null),
    }),
    [cart],
  );
  return <Context.Provider value={value}>{children}</Context.Provider>;
}

export function useCart(): Value {
  const cart = useContext(Context);
  if (!cart) throw new Error('CartProvider ausente');
  return cart;
}
