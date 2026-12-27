/**
 * Só para o laboratório: o celular não conhece www.hunger.lab, então este repassador recebe os pedidos dele na rede local
 * e os entrega ao CodeLab. Passa somente a API, as fotos e as duas páginas de texto; o resto do sistema não fica exposto na rede.
 */
import http from 'node:http';
import https from 'node:https';

const target = new URL(process.env.HUNGER_LAB_URL ?? 'https://www.hunger.lab');
const port = Number(process.env.HUNGER_RELAY_PORT ?? 8787);
const allowed = /^\/(api\/v1\/|assets\/|termos$|privacidade$)/;
// O certificado do CodeLab é próprio; a exceção vale só para endereços .lab.
const agent = target.protocol === 'https:' && target.hostname.endsWith('.lab') ? new https.Agent({ rejectUnauthorized: false }) : undefined;

export function startRelay() {
  const server = http.createServer((request, response) => {
    const path = new URL(request.url, 'http://relay').pathname;
    if (!allowed.test(path)) return response.writeHead(404).end();
    const { host, cookie, ...headers } = request.headers;
    const upstream = (target.protocol === 'https:' ? https : http).request(new URL(request.url, target), { method: request.method, headers: { ...headers, host: target.host }, agent }, (answer) => {
      response.writeHead(answer.statusCode, answer.headers);
      answer.pipe(response);
    });
    upstream.on('error', (error) => {
      console.error(`Hunger não respondeu em ${target.origin}: ${error.message}`);
      if (!response.headersSent) response.writeHead(502);
      response.end();
    });
    request.pipe(upstream);
  });
  server.on('error', (error) => {
    // Os dois aplicativos podem rodar juntos: o segundo aproveita o repassador do primeiro.
    if (error.code === 'EADDRINUSE') console.log(`Repassador já ligado na porta ${port}.`);
    else throw error;
  });
  server.listen(port, '0.0.0.0', () => console.log(`API do laboratório (${target.origin}) disponível para o celular na porta ${port}.`));
}

if (import.meta.url === `file://${process.argv[1]}`) startRelay();
