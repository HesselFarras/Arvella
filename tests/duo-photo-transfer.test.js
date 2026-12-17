import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../resources/js/duo.js', import.meta.url), 'utf8');
const hostView = await readFile(new URL('../resources/views/duo.blade.php', import.meta.url), 'utf8');
const guestView = await readFile(new URL('../resources/views/duo-guest.blade.php', import.meta.url), 'utf8');

assert.match(source, /MAX_PHOTO_CHUNK_LENGTH = 12000/);
assert.match(source, /type: 'photo-chunk'/);
assert.match(source, /transfer\.chunks\.join\(''\)/);
assert.match(source, /signal\.type === 'photo-chunk'/);
assert.match(hostView, /video\.requestVideoFrameCallback/);
assert.match(guestView, /video\.requestVideoFrameCallback/);
assert.match(hostView, /lastCapturedFrameTime = video\.currentTime/);
assert.match(guestView, /lastCapturedFrameTime = video\.currentTime/);
assert.match(hostView, /if \(remotePhotos\[photo\.round\]\) return/);
assert.match(guestView, /if \(remotePhotos\[photo\.round\]\) return/);

console.log('Duo photo transfer and per-round capture checks passed.');
