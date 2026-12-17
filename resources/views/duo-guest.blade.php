<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <link rel="manifest" href="/manifest.webmanifest">
    @php($turnUrl = config('services.turn.url'))
    @php($turnUsername = config('services.turn.username'))
    @php($turnCredential = config('services.turn.credential'))
    @vite(['resources/css/app.css', 'resources/js/duo.js'])
    <script>
        window.ARVELLA_TURN_URL = @json($turnUrl);
        window.ARVELLA_TURN_USERNAME = @json($turnUsername);
        window.ARVELLA_TURN_CREDENTIAL = @json($turnCredential);
    </script>
    <title>Masuk Duo - Arvella</title>
</head>
<body class="duo-figma">
<main>
    <header><a class="brand" href="/">arvella</a><span class="edition">DUO / RUANG SIAP</span></header>
    <section id="join-panel">
        <h1>A seat for your person.</h1>
        <p class="lead">Ruang sudah siap. Setuju kamera, lalu masuk bersama.</p>
        <div id="layout-choice" class="poses">
            <button type="button" data-layout="strip" class="layout-choice">4 Strip</button>
            <button type="button" data-layout="grid" class="layout-choice">4 Grid</button>
        </div>
        <label class="field" for="name">NAMA TAMPILANMU<input id="name" type="text" placeholder="Nama tampilan" autocomplete="nickname"></label>
        <label class="field"><input id="consent" type="checkbox"> Saya 17+ dan setuju menyalakan kamera untuk sesi ini.</label>
        <button id="start" class="primary" type="button">Setuju & masuk berdua</button>
        <p id="status" class="note">Centang izin kamera untuk masuk.</p>
    </section>
    <section id="room-panel" class="hidden">
        <header><a class="brand" href="/">arvella</a><span class="edition">DUO / LIVE</span></header>
        <h1>Different places. Same us.</h1>
        <p id="pair-status" class="note">Menunggu host.</p>
        <div class="stage"><video id="local" autoplay muted playsinline></video><video id="remote" autoplay playsinline></video></div>
        <p class="lead">four poses, one little strip</p>
        <div id="poses" class="poses"><span>1</span><span>2</span><span>3</span><span>4</span></div>
        <section id="count-panel" class="hidden" aria-live="polite">
            <h2 id="count-num" class="count">3</h2>
            <p id="count-status" class="note">Menunggu host memulai hitung mundur...</p>
        </section>
        <button id="capture" class="primary" type="button" disabled hidden>Host memulai foto</button>
        <button id="retry" class="ghost hidden" type="button">Coba sambungkan lagi</button>
        <p id="photo-progress" class="note" aria-live="polite">Foto kamu: 0/4 · Foto teman: 0/4</p>
        <div class="print"><canvas id="final-strip" class="hidden"></canvas></div>
        <div class="result-actions"><button id="download" class="ghost hidden" type="button">Unduh PNG</button></div>
        <div class="actions"><button id="leave" type="button">Keluar ruang</button><button id="report" type="button">Blokir / lapor</button></div>
    </section>
</main>
<script type="module">
const token = @json($token);
const $ = (selector) => document.querySelector(selector);
let pollTimer = null;
let polling = false;
let shootToken = 0;
let round = 0;
let lastShootAt = 0;
let counting = false;
let connected = false;
const localPhotos = [];
const remotePhotos = {};
let downloadReady = false;
let lastCapturedFrameTime = -1;
const status = (message) => { $('#status').textContent = message; $('#count-status').textContent = message; };
const waitForFreshFrame = async (video) => {
    const previousTime = video.currentTime;
    if (typeof video.requestVideoFrameCallback === 'function') {
        await Promise.race([
            new Promise((resolve) => video.requestVideoFrameCallback(resolve)),
            new Promise((resolve) => setTimeout(resolve, 1500)),
        ]);
    } else {
        const deadline = Date.now() + 1500;
        while (video.currentTime === previousTime && Date.now() < deadline) await new Promise((resolve) => setTimeout(resolve, 50));
    }
};
const schedulePoll = () => {
    clearTimeout(pollTimer);
    pollTimer = setTimeout(runPoll, connected ? 1200 : 450);
};
const runPoll = async () => {
    if (polling) return;
    polling = true;
    try {
        await window.ArvellaDuo.pollDuo(token, 'guest');
    } catch (error) {
        console.warn('[DUO guest] poll error:', error.message);
    } finally {
        polling = false;
        schedulePoll();
    }
};
const drawCell = (ctx, src, x, y, w, h) => new Promise((resolve) => {
    const image = new Image();
    image.onload = () => {
        const scale = Math.max(w / image.width, h / image.height);
        const iw = image.width * scale;
        const ih = image.height * scale;
        ctx.drawImage(image, x + (w - iw) / 2, y + (h - ih) / 2, iw, ih);
        resolve();
    };
    image.onerror = resolve;
    image.src = src;
});
const photoCount = () => {
    const mine = [0, 1, 2, 3].filter((index) => typeof localPhotos[index] === 'string' && localPhotos[index].startsWith('data:image/')).length;
    const theirs = [0, 1, 2, 3].filter((index) => typeof remotePhotos[index] === 'string' && remotePhotos[index].startsWith('data:image/')).length;
    $('#photo-progress').textContent = `Foto kamu: ${mine}/4 · Foto host: ${theirs}/4${(mine === 4 && theirs < 4) || (theirs === 4 && mine < 4) ? ' · Menunggu foto terakhir.' : ''}`;
    return { mine, theirs };
};
const renderFinal = async () => {
    const { mine, theirs } = photoCount();
    if (mine !== 4 || theirs !== 4) return;
    const canvas = $('#final-strip');
    const ctx = canvas.getContext('2d');
    const cellW = 220;
    const cellH = 150;
    const pad = 14;
    canvas.width = cellW * 2 + pad * 2;
    canvas.height = cellH * 4 + pad * 2 + 36;
    ctx.fillStyle = '#242422';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    await Promise.all([0, 1, 2, 3].flatMap((index) => [
        drawCell(ctx, localPhotos[index], pad, pad + index * cellH, cellW, cellH),
        drawCell(ctx, remotePhotos[index], pad + cellW, pad + index * cellH, cellW, cellH),
    ]));
    ctx.fillStyle = '#f4f3ef';
    ctx.font = '500 16px Georgia, serif';
    ctx.textAlign = 'center';
    ctx.fillText('arvella', canvas.width / 2, canvas.height - 14);
    canvas.classList.remove('hidden');
    $('#download').classList.remove('hidden');
    $('#download').onclick = () => {
        const link = document.createElement('a');
        link.download = 'arvella-duo-strip.png';
        link.href = canvas.toDataURL('image/png');
        link.click();
    };
    if (!downloadReady) {
        downloadReady = true;
        fetch('/api/metrics', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ metric_type: 'strip_completed', mode: 'invite' }) }).catch(() => {});
    }
    if ([0, 1, 2, 3].every((index) => localPhotos[index] && remotePhotos[index])) {
        clearTimeout(pollTimer);
        window.ArvellaDuo.disconnectDuo();
        $('#count-status').textContent = 'Empat foto selesai. Hasil tersimpan di perangkat ini.';
    }
};
const shoot = async (activeToken) => {
    const video = $('#local');
    if (!video.videoWidth || video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA) throw new Error('Frame kamera belum siap.');
    if (video.currentTime === lastCapturedFrameTime) await waitForFreshFrame(video);
    if (video.currentTime === lastCapturedFrameTime) throw new Error('Kamera belum menghasilkan frame baru untuk ronde ini.');
    const scale = Math.min(1, 720 / video.videoWidth);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    const data = canvas.toDataURL('image/jpeg', .72);
    const capturedRound = round;
    await window.ArvellaDuo.sendDuoPhoto(data, capturedRound);
    if (activeToken !== shootToken) return;
    localPhotos[capturedRound] = data;
    round += 1;
    lastCapturedFrameTime = video.currentTime;
    $('#poses').querySelectorAll('span').forEach((item, index) => item.classList.toggle('done', index < round));
    photoCount();
    await renderFinal();
};
const runRound = async (activeToken, startAt) => {
    if (activeToken !== shootToken || round >= 4) { counting = false; return; }
    counting = true;
    $('#count-panel').classList.remove('hidden');
    $('#count-status').textContent = 'Lihat kamera. Hitung mundur bersama...';
    const waitUntil = async (time) => { const delay = time - Date.now(); if (delay > 0) await new Promise((resolve) => setTimeout(resolve, delay)); };
    await waitUntil(startAt);
    for (let index = 0; index < 3; index += 1) {
        if (!counting || activeToken !== shootToken) return;
        $('#count-num').textContent = String(3 - index);
        $('#count-status').textContent = 'Lihat kamera. Hitung mundur bersama...';
        await waitUntil(startAt + (index + 1) * 700);
    }
    if (!counting || activeToken !== shootToken) return;
    $('#count-num').textContent = '';
    try { await shoot(activeToken); } catch (error) { status(error.message || 'Foto gagal dikirim.'); counting = false; return; }
    counting = false;
    if (round < 4 && activeToken === shootToken) {
        $('#count-status').textContent = `Foto ${round}/4 tersimpan. Siap ronde berikutnya...`;
        await new Promise((resolve) => setTimeout(resolve, 900));
        runRound(activeToken, startAt + 3500);
    } else {
        $('#count-status').textContent = 'Empat foto selesai. Menunggu foto terakhir dari host...';
    }
};
window.addEventListener('duo-shoot', (event) => {
    const startAt = Number(event.detail?.startAt);
    if (!Number.isFinite(startAt) || Math.round(startAt) === lastShootAt) return;
    lastShootAt = Math.round(startAt);
    shootToken += 1;
    round = 0;
    counting = false;
    localPhotos.length = 0;
    lastCapturedFrameTime = -1;
    [0, 1, 2, 3].forEach((index) => delete remotePhotos[index]);
    $('#final-strip').classList.add('hidden');
    $('#download').classList.add('hidden');
    photoCount();
    console.info('[DUO guest] synced shoot-start:', startAt);
    runRound(shootToken, startAt);
});
window.addEventListener('duo-photo', (event) => {
    try {
        const photo = typeof event.detail === 'string' ? JSON.parse(event.detail) : event.detail;
        if (!photo || photo.type !== 'photo' || !Number.isInteger(photo.round) || photo.round < 0 || photo.round > 3 || typeof photo.data !== 'string' || !photo.data.startsWith('data:image/')) return;
        if (remotePhotos[photo.round]) return;
        remotePhotos[photo.round] = photo.data;
        console.info('[DUO guest] received partner photo:', photo.round);
        renderFinal();
    } catch (error) { console.warn('[DUO guest] invalid photo payload:', error.message); }
});
window.addEventListener('duo-connection-error', (event) => {
    connected = false;
    $('#retry').classList.remove('hidden');
    status(`Koneksi terputus (${event.detail}). Menyambung ulang...`);
});
window.addEventListener('duo-connection-ready', () => {
    connected = true;
    $('#retry').classList.add('hidden');
    $('#capture').disabled = true;
    $('#capture').classList.add('hidden');
    status('Koneksi siap. Menunggu host memulai hitung mundur...');
});
$('#start').onclick = async () => {
    if (!window.ArvellaDuo) { status('Module Duo belum siap. Refresh halaman.'); return; }
    if (!$('#consent').checked) { status('Izinkan kamera terlebih dahulu.'); return; }
    if (!window.ArvellaDuo.duoSupport()) { status('Browser tidak mendukung kamera atau WebRTC.'); return; }
    const name = $('#name').value.trim() || 'Guest';
    try {
        window.ArvellaDuo.joinDuoRoom(token, name);
        const stream = await window.ArvellaDuo.connectDuo(token, 'guest', name, (remote) => {
            $('#remote').srcObject = remote;
            $('#remote').play().catch(() => {});
        }, (local) => { $('#local').srcObject = local; });
        $('#local').srcObject = stream;
        $('#join-panel').classList.add('hidden');
        $('#room-panel').classList.remove('hidden');
        $('#capture').disabled = true;
        $('#capture').classList.add('hidden');
        status('Kamera siap. Menunggu host memulai hitung mundur...');
        schedulePoll();
    } catch (error) { status(error.message || 'Gagal masuk ruang.'); }
};
$('#retry').onclick = () => location.reload();
const closeLocalSession = () => { clearTimeout(pollTimer); window.ArvellaDuo.disconnectDuo(); };
$('#leave').onclick = async () => {
    closeLocalSession();
    try {
        const response = await fetch(`/api/duo/${token}`, {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ role: 'guest', guest_key: sessionStorage.getItem(`arvella_duo_guest_key_${token}`) || '' }),
        });
        if (!response.ok) throw new Error('Koneksi lokal diputus, tetapi server gagal menutup room.');
    } catch (error) { status(error.message || 'Koneksi lokal diputus, tetapi request keluar gagal.'); }
    finally { location.href = '/'; }
};
$('#report').onclick = async () => {
    const reason = prompt('Alasan laporan (harassment, nudity, spam, underage, other):');
    if (!['harassment', 'nudity', 'spam', 'underage', 'other'].includes(reason)) return;
    try {
        const response = await fetch(`/api/duo/${token}/report`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ reason }) });
        if (!response.ok) throw new Error('Laporan gagal dikirim.');
        status('Laporan dicatat untuk ditindaklanjuti.');
    } catch (error) { status(error.message || 'Laporan gagal dikirim. Periksa koneksi.'); }
};
</script>
</body>
</html>
