import { useCallback } from 'react';
import { Linking } from 'react-native';

import { phoneMask } from './format';
import { useConfirm } from './ui';

/** Abre o telefone do aparelho. Se ele não faz ligações, mostra o número e devolve falso. */
export function useDial() {
  const confirm = useConfirm();
  return useCallback(
    async (phone: string): Promise<boolean> => {
      try {
        await Linking.openURL(`tel:${phone}`);
        return true;
      } catch {
        await confirm({ title: 'Não deu para abrir o telefone', text: `Ligue para ${phoneMask(phone)} de um aparelho que faça ligações.`, confirm: 'Entendi', cancel: null });
        return false;
      }
    },
    [confirm],
  );
}
