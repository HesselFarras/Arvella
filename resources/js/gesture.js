const countFingers = (landmarks) => {
    const tips = [8, 12, 16, 20];
    const extended = tips.filter((tip) => landmarks[tip].y < landmarks[tip - 2].y).length;
    const thumb = Math.abs(landmarks[4].x - landmarks[3].x) > .04;
    return extended + Number(thumb);
};

export function start(video, onGesture) {
    if (!window.Hands || !window.Camera) { setTimeout(() => start(video, onGesture), 1000); return; }
    const hands = new window.Hands({ locateFile: (file) => `https://cdn.jsdelivr.net/npm/@mediapipe/hands/${file}` });
    hands.setOptions({ maxNumHands: 1, modelComplexity: 0, minDetectionConfidence: .7, minTrackingConfidence: .7 });
    let last = 0;
    hands.onResults((results) => { const fingers = results.multiHandLandmarks?.[0] ? countFingers(results.multiHandLandmarks[0]) : 0; if (fingers !== last) { last = fingers; onGesture(fingers); } });
    const camera = new window.Camera(video, { onFrame: async () => hands.send({ image: video }), width: 640, height: 480 });
    camera.start();
}
window.ArvellaGesture = { start };
window.ARVELLA_GESTURE_DETECTOR = window.ArvellaGesture;
