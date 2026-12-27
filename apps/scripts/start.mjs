/** npm run cliente | npm run entregador: liga o repassador do laboratório e o Expo. Argumentos extras vão para o Expo. */
import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';

import { startRelay } from './relay.mjs';

const [app, ...args] = process.argv.slice(2);
const ports = { cliente: '8081', entregador: '8082' };
if (!(app in ports)) {
  console.error('Uso: npm run cliente ou npm run entregador');
  process.exit(2);
}
if (!process.env.EXPO_PUBLIC_API_URL) startRelay();
spawn('npx', ['expo', 'start', '--port', ports[app], ...args], { cwd: fileURLToPath(new URL(`../${app}`, import.meta.url)), stdio: 'inherit' }).on('exit', (code) => process.exit(code ?? 0));
