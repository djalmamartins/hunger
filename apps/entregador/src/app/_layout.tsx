import { AppRoot, themes } from '@hunger/shared';
import { Stack } from 'expo-router';

import { CourierProvider } from '@/courier';
import { DeskProvider } from '@/desk';
import { SharingProvider } from '@/sharing';

export const unstable_settings = { anchor: '(tabs)' };

export default function Layout() {
  return (
    <AppRoot theme="dark">
      <CourierProvider>
        <DeskProvider>
          <SharingProvider>
            <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: themes.dark.background } }} />
          </SharingProvider>
        </DeskProvider>
      </CourierProvider>
    </AppRoot>
  );
}
