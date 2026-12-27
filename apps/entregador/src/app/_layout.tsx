import { AppRoot, themes } from '@hunger/shared';
import { Stack } from 'expo-router';

import { CourierProvider } from '@/courier';
import { DeskProvider } from '@/desk';

export const unstable_settings = { anchor: '(tabs)' };

export default function Layout() {
  return (
    <AppRoot theme="dark">
      <CourierProvider>
        <DeskProvider>
          <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: themes.dark.background } }} />
        </DeskProvider>
      </CourierProvider>
    </AppRoot>
  );
}
