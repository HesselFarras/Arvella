import assert from 'node:assert/strict';
import { setTimeout as delay } from 'node:timers/promises';
let cameras = [];
let handsInstances = [];

class FakeHands {
    constructor() { handsInstances.push(this); }
    setOptions() {}
    onResults(callback) { this.callback = callback; }
    async send() {}
    close() { this.closed = true; }
}

class FakeCamera {
    constructor(video, options) { this.video = video; this.options = options; cameras.push(this); }
    start() { this.started = true; }
    stop() { this.stopped = true; }
}

globalThis.window = { Hands: FakeHands, Camera: FakeCamera };
const { actionForGesture, restart, start, stop } = await import('../resources/js/gesture.js');
const listeners = new Map();
const video = {
    addEventListener(name, callback) { listeners.set(name, callback); },
    removeEventListener(name, callback) { if (listeners.get(name) === callback) listeners.delete(name); },
};
const actionCounts = { capture: 0, timer: 0 };
const onGesture = (fingers) => {
    if (fingers === 3) actionCounts.capture += 1;
    if (fingers === 5) actionCounts.timer += 1;
};
const resultFor = (fingers) => {
    if (!fingers) return { multiHandLandmarks: [] };
    const landmarks = Array.from({ length: 21 }, () => ({ x: 0, y: .8 }));
    const extendedTips = fingers === 5 ? [8, 12, 16, 20] : [8, 12, 16];
    extendedTips.forEach((tip) => {
        landmarks[tip - 2].y = .5;
        landmarks[tip].y = .2;
    });
    landmarks[3].x = 0;
    landmarks[4].x = fingers === 5 ? .1 : 0;
    return { multiHandLandmarks: [landmarks] };
};

try {
    delete window.Hands;
    start(video, onGesture);
    stop();
    await delay(1050);
    assert.equal(handsInstances.length, 0, 'stop cancels dependency retry');

    window.Hands = FakeHands;
    start(video, onGesture);
    const stale = handsInstances.at(-1);
    restart(video, onGesture);
    const current = handsInstances.at(-1);
    stale.callback(resultFor(3));
    current.callback(resultFor(3));
    current.callback(resultFor(5));
    current.callback(resultFor(0));
    assert.deepEqual(actionCounts, { capture: 1, timer: 1 }, '3 and 5 fingers map once per transition');
    assert.equal(actionForGesture(3), 'capture');
    assert.equal(actionForGesture(5), 'timer');
    assert.equal(actionForGesture(4), null);
    assert.equal(cameras[0].stopped, true, 'restart stops previous camera loop');
    assert.equal(stale.closed, true, 'restart closes previous hand detector');
    assert.equal(cameras[1].started, true, 'restart starts fresh camera loop');

    stop();
    assert.equal(cameras[1].stopped, true, 'stop ends active camera loop');
    assert.equal(current.closed, true, 'stop closes active hand detector');
} finally {
    stop();
    delete globalThis.window;
}

console.log('Gesture lifecycle checks passed.');
