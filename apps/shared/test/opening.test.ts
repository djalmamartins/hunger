import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const saved = JSON.parse(readFileSync(new URL('../assets/opening.json', import.meta.url), 'utf8'));

test('a abertura dura menos de 2 segundos', () => {
  assert.ok((saved.op - saved.ip) / saved.fr < 2);
});

test('opening.json é o que o gerador produz', () => {
  const out = join(tmpdir(), `opening-${process.pid}.json`);
  execFileSync(process.execPath, [fileURLToPath(new URL('../../scripts/opening.mjs', import.meta.url)), out]);
  assert.deepEqual(JSON.parse(readFileSync(out, 'utf8')), saved);
});
