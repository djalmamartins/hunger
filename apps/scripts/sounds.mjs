/**
 * Gera os sons dos avisos do pedido (cliente/assets/sounds). Notas da mesma família das letras da abertura (dó, mi, sol).
 * Uso: node scripts/sounds.mjs [pasta]
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const RATE = 22050;
const G5 = 783.99, C6 = 1046.5, E6 = 1318.51, G6 = 1567.98, E5 = 659.26, C5 = 523.25;

/** [frequência, início em segundos, duração] */
const sounds = {
  accepted: [[C6, 0, 0.3], [E6, 0.11, 0.3], [G6, 0.22, 0.55]],
  step: [[E6, 0, 0.22], [G6, 0.13, 0.5]],
  review: [[G5, 0, 0.3], [C6, 0.12, 0.3], [E6, 0.24, 0.3], [C6, 0.4, 0.6]],
  cancelled: [[E5, 0, 0.35], [C5, 0.22, 0.6]],
};

function wav(notes) {
  const samples = new Float64Array(Math.ceil(RATE * Math.max(...notes.map(([, at, length]) => at + length))));
  for (const [pitch, at, length] of notes) {
    const from = Math.round(at * RATE);
    for (let i = 0; i < length * RATE && from + i < samples.length; i++) {
      const t = i / RATE;
      const shape = Math.min(1, t / 0.004) * Math.exp((-5 * t) / length) * Math.min(1, (length - t) / 0.02);
      const wave = Math.sin(2 * Math.PI * pitch * t) + 0.25 * Math.exp(-18 * t) * Math.sin(8 * Math.PI * pitch * t) + 0.12 * Math.sin(4 * Math.PI * pitch * t);
      samples[from + i] += shape * wave;
    }
  }
  const peak = samples.reduce((max, s) => Math.max(max, Math.abs(s)), 0);
  const data = Buffer.alloc(44 + samples.length * 2);
  data.write('RIFF', 0);
  data.writeUInt32LE(36 + samples.length * 2, 4);
  data.write('WAVEfmt ', 8);
  data.writeUInt32LE(16, 16);
  data.writeUInt16LE(1, 20);
  data.writeUInt16LE(1, 22);
  data.writeUInt32LE(RATE, 24);
  data.writeUInt32LE(RATE * 2, 28);
  data.writeUInt16LE(2, 32);
  data.writeUInt16LE(16, 34);
  data.write('data', 36);
  data.writeUInt32LE(samples.length * 2, 40);
  samples.forEach((s, i) => data.writeInt16LE(Math.round((s / peak) * 0.6 * 32767), 44 + i * 2));
  return data;
}

const folder = process.argv[2] ?? fileURLToPath(new URL('../cliente/assets/sounds', import.meta.url));
mkdirSync(folder, { recursive: true });
for (const [name, notes] of Object.entries(sounds)) writeFileSync(join(folder, `${name}.wav`), wav(notes));
