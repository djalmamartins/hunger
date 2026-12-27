import { api, readJson, useSession, writeJson } from '@hunger/shared';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';

import type { Address } from './types';

const KEY = 'hunger.address';
type Value = { list: Address[]; current: Address | null; select: (id: number) => void; replace: (list: Address[], selected?: number) => void };
const Context = createContext<Value | null>(null);

/** Endereços da conta e qual deles está valendo neste aparelho. */
export function AddressProvider({ children }: { children: ReactNode }) {
  const { account } = useSession();
  const email = account?.email;
  const [list, setList] = useState<Address[]>([]);
  const [selected, setSelected] = useState<number | null>(null);

  useEffect(() => {
    readJson<number>(KEY).then(setSelected);
  }, []);
  useEffect(() => {
    let active = true;
    setList([]);
    if (email) api<Address[]>('/addresses').then((data) => active && setList(data), () => {});
    return () => {
      active = false;
    };
  }, [email]);

  const select = useCallback((id: number) => {
    setSelected(id);
    writeJson(KEY, id);
  }, []);
  const replace = useCallback(
    (next: Address[], id?: number) => {
      setList(next);
      if (id !== undefined) select(id);
    },
    [select],
  );
  const value = useMemo(() => ({ list, current: list.find((a) => a.id === selected) ?? list[0] ?? null, select, replace }), [list, selected, select, replace]);
  return <Context.Provider value={value}>{children}</Context.Provider>;
}

export function useAddresses(): Value {
  const value = useContext(Context);
  if (!value) throw new Error('AddressProvider ausente');
  return value;
}
