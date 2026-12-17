import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const worker = await readFile(new URL('../public/sw.js', import.meta.url), 'utf8');

assert.match(worker, /catch\(async\s*\(\)\s*=>\s*\(await caches\.match\(event\.request\)\)\s*\|\|\s*offlineResponse\(\)\)/);
assert.match(worker, /catch\(\(\)\s*=>\s*offlineResponse\(\)\)/);
assert.match(worker, /if\s*\(event\.request\.url\.includes\('\/api\/'\)\)\s*return/);

console.log('Service worker fetch fallback checks passed.');
