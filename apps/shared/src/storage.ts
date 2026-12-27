import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

const TOKEN = 'hunger.token';
// Na web (só para testes) não existe cofre do aparelho.
const secure = Platform.OS !== 'web';

export const tokenStore = {
  read: () => (secure ? SecureStore.getItemAsync(TOKEN) : AsyncStorage.getItem(TOKEN)),
  write: (value: string) => (secure ? SecureStore.setItemAsync(TOKEN, value) : AsyncStorage.setItem(TOKEN, value)),
  clear: () => (secure ? SecureStore.deleteItemAsync(TOKEN) : AsyncStorage.removeItem(TOKEN)),
};

export async function readJson<T>(key: string): Promise<T | null> {
  try {
    const value = await AsyncStorage.getItem(key);
    return value ? (JSON.parse(value) as T) : null;
  } catch {
    return null;
  }
}

export const writeJson = (key: string, value: unknown) => AsyncStorage.setItem(key, JSON.stringify(value)).catch(() => {});
