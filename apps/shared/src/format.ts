export const digits = (value: string) => value.replace(/\D+/g, '');

/** Centavos no formato brasileiro: 5290 vira "R$ 52,90". */
export function money(cents: number): string {
  const [whole, fraction] = (Math.abs(cents) / 100).toFixed(2).split('.');
  return `${cents < 0 ? '-' : ''}R$ ${whole.replace(/\B(?=(\d{3})+$)/g, '.')},${fraction}`;
}

/** Aplica um molde com # no lugar de cada dígito. */
function mask(value: string, pattern: string): string {
  const list = digits(value);
  let out = '';
  let i = 0;
  for (const char of pattern) {
    if (i >= list.length) break;
    out += char === '#' ? list[i++] : char;
  }
  return out;
}

export const phoneMask = (value: string) => mask(value, digits(value).length > 10 ? '(##) #####-####' : '(##) ####-####');
export const cpfMask = (value: string) => mask(value, '###.###.###-##');
export const dateMask = (value: string) => mask(value, '##/##/####');
export const zipMask = (value: string) => mask(value, '#####-###');

/** "10/05/1990" vira "1990-05-10"; data incompleta vira texto vazio. */
export function toIsoDate(value: string): string {
  const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(value);
  return match ? `${match[3]}-${match[2]}-${match[1]}` : '';
}

export const fromIsoDate = (value: string | null) => (value ? value.split('-').reverse().join('/') : '');

const two = (n: number) => String(n).padStart(2, '0');

export function clock(iso: string): string {
  const date = new Date(iso);
  return `${two(date.getHours())}:${two(date.getMinutes())}`;
}

export function dayAndTime(iso: string, now = new Date()): string {
  const date = new Date(iso);
  const day = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
  const days = Math.round((day(now) - day(date)) / 86_400_000);
  const label = days === 0 ? 'Hoje' : days === 1 ? 'Ontem' : `${two(date.getDate())}/${two(date.getMonth() + 1)}`;
  return `${label}, ${clock(iso)}`;
}

export const firstName = (name: string) => name.trim().split(/\s+/)[0];

export const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;

/** Chave para o servidor reconhecer o mesmo envio repetido. Não é segredo. */
export function requestKey(): string {
  return 'xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx'.replace(/x/g, () => Math.floor(Math.random() * 16).toString(16));
}

export const districtKey = (value: string) =>
  value
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '');
