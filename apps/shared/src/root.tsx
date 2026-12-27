import { Poppins_400Regular, Poppins_500Medium, Poppins_600SemiBold, Poppins_700Bold, useFonts } from '@expo-google-fonts/poppins';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useEffect, type ReactNode } from 'react';
import { Platform } from 'react-native';

import { Opening } from './opening';
import { SessionProvider, useSession } from './session';
import { ThemeProvider } from './theme';
import { ConfirmProvider } from './ui';

SplashScreen.preventAutoHideAsync().catch(() => {});

/** Base dos dois aplicativos: tema, fontes, conta e perguntas de confirmação. A abertura fica por cima até tudo estar pronto. */
export function AppRoot({ theme, children }: { theme: 'light' | 'dark'; children: ReactNode }) {
  const [loaded, failed] = useFonts({ Poppins_400Regular, Poppins_500Medium, Poppins_600SemiBold, Poppins_700Bold });
  return (
    <ThemeProvider theme={theme}>
      <SessionProvider>
        <ConfirmProvider>
          <StatusBar style={theme === 'dark' ? 'light' : 'dark'} />
          <WhenReady fonts={loaded || failed !== null}>{children}</WhenReady>
        </ConfirmProvider>
      </SessionProvider>
    </ThemeProvider>
  );
}

function WhenReady({ fonts, children }: { fonts: boolean; children: ReactNode }) {
  const ready = useSession().ready && fonts;
  useEffect(() => {
    // Nos aparelhos, quem tira a imagem de abertura é a animação.
    if (ready && Platform.OS === 'web') SplashScreen.hideAsync().catch(() => {});
  }, [ready]);
  return (
    <>
      {ready ? children : null}
      <Opening ready={ready} />
    </>
  );
}
