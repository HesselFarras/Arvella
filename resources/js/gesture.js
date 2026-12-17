const countFingers = (landmarks) => {
    const tips = [8, 12, 16, 20];
    const extended = tips.filter((tip) => landmarks[tip].y < landmarks[tip - 2].y).length;
    const thumb = Math.abs(landmarks[4].x - landmarks[3].x) > .04;
    return extended + Number(thumb);
};

export const actionForGesture = (fingers) => fingers === 3 ? 'capture' : fingers === 5 ? 'timer' : null;

let active = null;
let pendingStart = null;
let generation = 0;

export function stop() {
    generation += 1;
    if (pendingStart) clearTimeout(pendingStart);
    pendingStart = null;
    if (!active) return;
    active.camera.stop?.();
    active.hands.close?.();
    active.video.removeEventListener('ended', active.stop);
    active.video.removeEventListener('emptied', active.stop);
    active = null;
}

export function start(video, onGesture) {
    stop();
    const currentGeneration = generation;
    if (!video || typeof onGesture !== 'function') return;
    if (!window.Hands || !window.Camera) {
        pendingStart = setTimeout(() => {
            pendingStart = null;
            if (generation === currentGeneration) start(video, onGesture);
        }, 1000);
        return;
    }

    const hands = new window.Hands({ locateFile: (file) => `https://cdn.jsdelivr.net/npm/@mediapipe/hands/${file}` });
    hands.setOptions({ maxNumHands: 1, modelComplexity: 0, minDetectionConfidence: .7, minTrackingConfidence: .7 });
    let last = 0;
    hands.onResults((results) => {
        if (generation !== currentGeneration || active?.hands !== hands) return;
        const landmarks = results.multiHandLandmarks?.[0];
        const fingers = landmarks ? countFingers(landmarks) : 0;
        if (fingers !== last) {
            last = fingers;
            onGesture(fingers);
        }
    });
    const camera = new window.Camera(video, { onFrame: async () => {
        if (generation === currentGeneration && active?.hands === hands) await hands.send({ image: video });
    }, width: 640, height: 480 });
    const handleStop = () => stop();
    active = { video, hands, camera, stop: handleStop };
    video.addEventListener('ended', handleStop, { once: true });
    video.addEventListener('emptied', handleStop, { once: true });
    Promise.resolve(camera.start()).catch(() => {
        if (generation === currentGeneration) stop();
    });
}

export function restart(video, onGesture) {
    stop();
    start(video, onGesture);
}

window.ArvellaGesture = { start, stop, restart, actionForGesture };
window.ARVELLA_GESTURE_DETECTOR = window.ArvellaGesture;
