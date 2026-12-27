import { Poppins_400Regular, Poppins_500Medium, Poppins_600SemiBold, Poppins_700Bold, useFonts } from '@expo-google-fonts/poppins';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useEffect, type ReactNode } from 'react';

import { SessionProvider, useSession } from './session';
import { ThemeProvider } from './theme';
import { ConfirmProvider } from './ui';

SplashScreen.preventAutoHideAsync().catch(() => {});

/** Base dos dois aplicativos: tema, fontes, conta e perguntas de confirmação. A abertura só some com tudo pronto. */
export function AppRoot({ theme, children }: { theme: 'light' | 'dark'; children: ReactNode }) {
  const [loaded, failed] = useFonts({ Poppins_400Regular, Poppins_500Medium, Poppins_600SemiBold, Poppins_700Bold });
  return (
    <ThemeProvider theme={theme}>
      <SessionProvider>
        <ConfirmProvider>
          <StatusBar style={theme === 'dark' ? 'light' : 'dark'} />
          {loaded || failed ? <WhenReady>{children}</WhenReady> : null}
        </ConfirmProvider>
      </SessionProvider>
    </ThemeProvider>
  );
}

function WhenReady({ children }: { children: ReactNode }) {
  const { ready } = useSession();
  useEffect(() => {
    if (ready) SplashScreen.hideAsync().catch(() => {});
  }, [ready]);
  return ready ? children : null;
}
