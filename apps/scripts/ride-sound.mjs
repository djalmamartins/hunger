/**
 * Gera o som de corrida nova (entregador/assets/sounds/ride.wav): sino duas vezes e a voz dizendo "Hunger".
 * Bem diferente dos apitos do cliente, porque o entregador pode estar com os dois aplicativos ou longe do celular.
 * Uso: node scripts/ride-sound.mjs
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const RATE = 44100;
const path = (name) => fileURLToPath(new URL(name, import.meta.url));
const mix = new Float64Array(Math.ceil(RATE * 2.45));

/** Parciais de sino, fora da escala harmônica: [múltiplo, força, queda]. */
const PARTIALS = [[1, 1, 3.2], [2, 0.6, 4], [2.4, 0.45, 5], [3, 0.35, 6], [4.5, 0.3, 9], [6.8, 0.2, 14]];
const bell = (at, pitch) => {
  for (let i = 0, from = Math.round(at * RATE); from + i < mix.length; i++) {
    const t = i / RATE;
    for (const [ratio, force, fall] of PARTIALS) mix[from + i] += 0.3 * Math.min(1, t / 0.002) * force * Math.exp(-fall * t) * Math.sin(2 * Math.PI * pitch * ratio * t);
  }
};
bell(0, 880);
bell(0.42, 880);

const voice = readFileSync(path('voz-hunger.wav'));
const start = voice.indexOf('data') + 8;
const samples = Math.floor(voice.readUInt32LE(start - 4) / 2);
let loudest = 1;
for (let i = 0; i < samples; i++) loudest = Math.max(loudest, Math.abs(voice.readInt16LE(start + i * 2)));
const from = Math.round(1.25 * RATE);
// O sino abaixa para a voz ser entendida.
for (let i = Math.round(1.1 * RATE); i < mix.length; i++) mix[i] *= Math.max(0.2, 1 - (i / RATE - 1.1) * 5);
for (let i = 0; i < samples && from + i < mix.length; i++) mix[from + i] += voice.readInt16LE(start + i * 2) / loudest;
for (let i = 0; i < 0.08 * RATE; i++) mix[mix.length - 1 - i] *= i / (0.08 * RATE);

const peak = mix.reduce((max, s) => Math.max(max, Math.abs(s)), 0);
const data = Buffer.alloc(44 + mix.length * 2);
data.write('RIFF', 0);
data.writeUInt32LE(36 + mix.length * 2, 4);
data.write('WAVEfmt ', 8);
data.writeUInt32LE(16, 16);
data.writeUInt16LE(1, 20);
data.writeUInt16LE(1, 22);
data.writeUInt32LE(RATE, 24);
data.writeUInt32LE(RATE * 2, 28);
data.writeUInt16LE(2, 32);
data.writeUInt16LE(16, 34);
data.write('data', 36);
data.writeUInt32LE(mix.length * 2, 40);
mix.forEach((s, i) => data.writeInt16LE(Math.round((s / peak) * 0.95 * 32767), 44 + i * 2));
mkdirSync(path('../entregador/assets/sounds'), { recursive: true });
writeFileSync(path('../entregador/assets/sounds/ride.wav'), data);
