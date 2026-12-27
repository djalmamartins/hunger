import { createContext, useContext, type ReactNode } from 'react';

export const brand = { yellow: '#FFC400', graphite: '#171717', gray: '#F5F5F5', white: '#FFFFFF' } as const;

export type Theme = Record<'background' | 'surface' | 'muted' | 'border' | 'text' | 'textSoft' | 'danger' | 'success', string> & { dark: boolean };

const light: Theme = {
  dark: false,
  background: brand.white,
  surface: brand.white,
  muted: brand.gray,
  border: '#E7E7E9',
  text: brand.graphite,
  textSoft: '#5F6068',
  danger: '#C4161C',
  success: '#177A3C',
};

// Mesmas cores do entregador na web: escuro, para uso na rua.
const dark: Theme = {
  dark: true,
  background: '#0C0C0E',
  surface: '#1B1C21',
  muted: '#26272D',
  border: '#2F3037',
  text: brand.white,
  textSoft: '#A6A8B0',
  danger: '#FF7B7B',
  success: '#34D058',
};

export const themes = { light, dark };

const Context = createContext<Theme>(light);

export function ThemeProvider({ theme, children }: { theme: keyof typeof themes; children: ReactNode }) {
  return <Context.Provider value={themes[theme]}>{children}</Context.Provider>;
}

export const useTheme = () => useContext(Context);

export const fonts = {
  regular: 'Poppins_400Regular',
  medium: 'Poppins_500Medium',
  semibold: 'Poppins_600SemiBold',
  bold: 'Poppins_700Bold',
} as const;
