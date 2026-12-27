import Constants from 'expo-constants';

/** Porta do repassador do laboratório (scripts/relay.mjs). */
const RELAY_PORT = 8787;

/**
 * Endereço da API. Na versão publicada vem de EXPO_PUBLIC_API_URL; no desenvolvimento, do computador que está servindo o aplicativo.
 */
function resolveBase(): string {
  const configured = process.env.EXPO_PUBLIC_API_URL;
  if (configured) return configured.replace(/\/+$/, '');
  const host = Constants.expoConfig?.hostUri?.split(':')[0];
  return __DEV__ && host ? `http://${host}:${RELAY_PORT}` : '';
}

export const baseUrl = resolveBase();

export class ApiError extends Error {
  constructor(
    readonly code: string,
    message: string,
    readonly status: number,
  ) {
    super(message);
  }
}

let token: string | null = null;
let onSignedOut: () => void = () => {};

export function setToken(value: string | null) {
  token = value;
}

export function setSignedOutHandler(handler: () => void) {
  onSignedOut = handler;
}

/** O servidor devolve o endereço completo da foto; o caminho é o que importa, porque o celular pode chegar nele por outro endereço. */
export function assetUrl(url: string | null | undefined): string | undefined {
  return url ? baseUrl + url.replace(/^https?:\/\/[^/]+/, '') : undefined;
}

export async function api<T>(path: string, body?: object | FormData): Promise<T> {
  if (!baseUrl) throw new ApiError('no_address', 'Este aplicativo foi gerado sem o endereço do Hunger.', 0);
  const sentToken = token;
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (sentToken) headers.Authorization = `Bearer ${sentToken}`;
  const isForm = body instanceof FormData;
  if (body && !isForm) headers['Content-Type'] = 'application/json';

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), isForm ? 60_000 : 20_000);
  let status = 0;
  let payload: { data?: T; error?: { code: string; message: string } } | null = null;
  try {
    const response = await fetch(`${baseUrl}/api/v1${path}`, {
      method: body ? 'POST' : 'GET',
      headers,
      body: isForm ? body : body ? JSON.stringify(body) : undefined,
      signal: controller.signal,
    });
    status = response.status;
    payload = await response.json();
  } catch {
    if (status === 0) throw new ApiError('offline', 'Sem conexão com o Hunger. Confira a internet e tente de novo.', 0);
  } finally {
    clearTimeout(timer);
  }
  if (payload?.data !== undefined && status < 400) return payload.data;
  const error = new ApiError(payload?.error?.code ?? 'server_error', payload?.error?.message ?? 'Algo deu errado no Hunger. Tente de novo em instantes.', status);
  // Só derruba a sessão se o token recusado ainda for o atual.
  if (error.code === 'unauthenticated' && sentToken && sentToken === token) onSignedOut();
  throw error;
}

export const errorText = (error: unknown) => (error instanceof ApiError ? error.message : 'Algo deu errado. Tente de novo.');
