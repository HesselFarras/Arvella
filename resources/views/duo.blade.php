<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="theme-color" content="#f4f3ef">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Duo - Arvella</title>

    @php($turnUrl = config('services.turn.url'))
    @php($turnUsername = config('services.turn.username'))
    @php($turnCredential = config('services.turn.credential'))

    @vite(['resources/css/app.css', 'resources/js/duo.js'])
    <script>
        window.ARVELLA_TURN_URL = @json($turnUrl);
        window.ARVELLA_TURN_USERNAME = @json($turnUsername);
        window.ARVELLA_TURN_CREDENTIAL = @json($turnCredential);
    </script>
</head>
<body class="duo-figma">
<main>
    <header>
        <a class="brand" href="/">arvella</a>
        <span class="edition" id="edition">DUO / BUAT RUANG</span>
    </header>

    {{-- 1. CREATE PANEL --}}
    <section id="create-panel">
        <a class="back" href="/">← Kembali</a>
        <h1>Miles apart,<br>one little strip.</h1>
        <p class="lead">Kirim undangan ke temanmu. Dua kamera, empat pose, satu kenangan bareng.</p>
        <figure class="hero">
            <img src="/assets/figma/classic-template.png" alt="Dua teman berpose di photobooth">
        </figure>
        <label class="field" for="name">
            NAMA TAMPILANMU
            <input id="name" type="text" placeholder="Nama tampilan" autocomplete="nickname">
        </label>
        <input id="room-code" type="text" class="hidden" maxlength="12">
        <button id="start" class="primary" type="button">Buat ruang & undang teman →</button>
        <p id="create-status" class="note"></p>
        <p class="fine">Hanya untuk 2 orang. Link berakhir setelah sesi selesai.<br>Kamera belum menyala sebelum kalian setuju.</p>
        <p class="kicker">NO SIGN-UP, JUST SHOW UP.</p>
    </section>

    {{-- 2. INVITE / CONSENT PANEL --}}
    <section id="invite-panel" class="hidden">
        <a class="back" href="/">← Kembali</a>
        <h1>A seat for<br>your person.</h1>
        <p class="lead" id="seat-copy">Ruang untuk satu orang tersayang. Undang temanmu, lalu masuk bersama.</p>

        <section class="room-card">
            <small>YOUR LITTLE ROOM &nbsp;/&nbsp; <span id="room-code-label"></span></small>
            <strong id="room-label">arvella / duo</strong>
            <input id="invite" readonly>
            <button id="copy" class="ghost" type="button">Salin tautan undangan</button>
        </section>

        {{-- Input nama khusus jika guest masuk langsung lewat link --}}
        <label class="field hidden" id="guest-name-field" for="guest-name-input">
            NAMA TAMPILANMU
            <input id="guest-name-input" type="text" placeholder="Masukkan namamu" autocomplete="nickname">
        </label>

        <h2>Sebelum kameranya tersambung...</h2>
        <p class="lead">Hanya nama tampilan yang dibagikan. Video live tidak direkam. Kalian berdua harus setuju dulu. Bisa keluar, blokir, atau lapor kapan saja.</p>
        <p id="guest-ready" class="demo hidden"></p>

        <label class="consent">
            <input id="consent" type="checkbox">
            <span>Aku berusia 17+ dan setuju menyalakan kamera serta terhubung untuk sesi ini.</span>
        </label>

        <button id="enter" class="primary" type="button">Setuju & masuk berdua →</button>
        <p id="invite-status" class="note"></p>
        <button id="upload-link" class="link" type="button">Kamera bermasalah? Ikut dengan unggah foto</button>
        <a class="link" href="/privacy">Baca kebijakan privasi</a>
    </section>

    {{-- 3. LIVE CAMERA PANEL --}}
    <section id="live-panel" class="hidden">
        <h1>Different places.<br>Same us.</h1>
        <p id="pair-status" class="pair"><i></i> Menunggu perangkat kedua.</p>

        <div class="stage">
            <video id="local" autoplay muted playsinline></video>
            <video id="remote" autoplay playsinline></video>
            <b class="pill">LOOK HERE · SMILE</b>
            <span id="name-local" class="tag tag-left"></span>
            <span id="name-remote" class="tag tag-right">Menunggu...</span>
        </div>

        <p class="script">four poses, one little strip</p>
        <div id="poses" class="poses">
            <span>1</span><span>2</span><span>3</span><span>4</span>
        </div>

        <button id="capture" class="primary" disabled type="button">Siap? Mulai foto bareng →</button>
        <p id="photo-progress" class="note"></p>

        <div class="links">
            <button id="copy-live" type="button">Salin undangan</button>
            <button id="upload-live" type="button">Unggah foto ↗</button>
        </div>

        <div class="actions">
            <button id="leave" type="button">← Keluar ruang</button>
            <button id="report" type="button">Blokir / lapor</button>
        </div>

        <button id="retry" class="ghost hidden" type="button">Coba sambungkan lagi</button>
        <p id="status" class="note"></p>
    </section>

    {{-- 4. COUNTDOWN PANEL --}}
    <section id="count-panel" class="hidden">
        <h1 id="count-title">Strike a little pose.</h1>
        <p id="count-copy" class="lead center">Lihat ke kamera. Jadi diri sendiri aja.</p>

        <div class="stage">
            <video id="local-count" autoplay muted playsinline></video>
            <video id="remote-count" autoplay playsinline></video>
            <b class="pill">LOOK HERE · SMILE</b>
            <span id="name-local-count" class="tag tag-left"></span>
            <span id="name-remote-count" class="tag tag-right">Tamu</span>
            <em id="count-num"></em>
        </div>

        <p class="shot"><small>FOTO</small> <strong id="shot-no">I</strong> <small>/ 4</small></p>
        <p id="shot-line" class="script">Empat momen, satu cerita.</p>
        <button id="cancel-count" class="ghost" type="button">Batalkan hitung mundur</button>

        <div class="actions">
            <button id="leave-count" type="button">← Keluar ruang</button>
            <button id="report-count" type="button">Blokir / lapor</button>
        </div>
    </section>

    {{-- 5. UPLOAD FALLBACK PANEL --}}
    <section id="upload-panel" class="hidden">
        <a class="back" id="upload-back" href="#">← Kembali</a>
        <h1>Bring your own memories.</h1>
        <p class="lead">Kamera ditolak atau sedang tidak tersedia? Pakai 4 foto dari galerimu. Tetap bisa ikut seru.</p>

        <div class="grid4">
            <label>1<input id="file-1" type="file" accept="image/jpeg,image/png"><img alt=""></label>
            <label>2<input id="file-2" type="file" accept="image/jpeg,image/png"><img alt=""></label>
            <label>3<input id="file-3" type="file" accept="image/jpeg,image/png"><img alt=""></label>
            <label>4<input id="file-4" type="file" accept="image/jpeg,image/png"><img alt=""></label>
        </div>

        <p class="kicker">JPG / PNG · MAKS. 10 MB PER FOTO</p>
        <button id="use-uploads" class="primary" type="button" disabled>Pakai 4 foto ini →</button>
        <p class="fine">Foto tetap diproses di browser, bukan di server.</p>
    </section>

    {{-- 6. RESULT PANEL --}}
    <section id="result-panel" class="hidden">
        <h1>Fresh from the booth.</h1>
        <p class="lead center">Empat pose, satu cerita. Ini punya kamu.</p>
        <div class="print"><canvas id="final-strip"></canvas></div>
        <p class="fine">Dekorasi & simpan versi kamu sendiri.</p>
        <div class="result-actions">
            <button id="decorate" class="primary" type="button">Beri sentuhan ◆</button>
            <button id="download" class="ghost" type="button">Unduh PNG ↓</button>
        </div>
        <button id="print" class="ghost" type="button">Cetak di booth ↗</button>
        <button id="retake" class="link" type="button">← Jepret ulang</button>
    </section>

    {{-- 7. DECOR PANEL --}}
    <section id="decor-panel" class="hidden">
        <a class="back" id="decor-back" href="#">← Batal edit</a>
        <h1>Make it yours.</h1>
        <div class="print"><canvas id="decor-preview"></canvas></div>
        <p class="kicker">SALINAN PRIBADI · PERUBAHAN LANGSUNG TERLIHAT</p>

        <p class="group">01 Bingkai</p>
        <div class="choices" id="frame-choices">
            <button type="button" data-frame="thin" aria-pressed="true">Classic thin</button>
            <button type="button" data-frame="thick">Vintage thick</button>
        </div>

        <p class="group">02 Nada foto</p>
        <div class="choices" id="tone-choices">
            <button type="button" data-tone="mono" aria-pressed="true">Original B&W</button>
            <button type="button" data-tone="soft">Soft matte</button>
            <button type="button" data-tone="contrast">High contrast</button>
        </div>

        <p class="group">03 Sentuhan akhir</p>
        <div class="choices">
            <button type="button" data-finish="none" aria-pressed="true">Apa adanya</button>
            <button type="button" data-finish="star">◆ Starry moments</button>
        </div>

        <button id="save-decor" class="primary" type="button">Simpan hasil ↓</button>
    </section>

    <div id="strip" class="hidden"></div>

    <dialog id="leave-dialog">
        <h2>Leave this little room?</h2>
        <p>Kameramu akan dimatikan dan temanmu diberi tahu bahwa kamu keluar.</p>
        <button id="leave-yes" class="primary" type="button">Ya, keluar ruang</button>
        <button id="leave-no" class="ghost" type="button">Tetap di sini</button>
    </dialog>

    <dialog id="report-dialog">
        <h2>Your comfort comes first.</h2>
        <p>Blokir akan mengakhiri sesi ini. Laporan diteruskan ke penyelenggara.</p>
        <button id="block-yes" class="primary" type="button">Blokir & keluar</button>
        <button id="report-yes" class="ghost" type="button">Laporkan & akhiri sesi</button>
        <button id="report-no" class="link" type="button">Batal</button>
    </dialog>
</main>

<script type="module">
const roman = ['I', 'II', 'III', 'IV'];
let token = @json($token);
const invited = @json($guest ?? false) || location.search.includes('guest');
let role = invited
    ? 'guest'
    : (token && sessionStorage.getItem('arvella_duo_host_key_' + token) ? 'host' : 'guest');

let pollTimeout = null;
let polling = false;
let isConnected = false;
let round = 0;
let counting = false;
let shootToken = 0;
let lastShootAt = 0;

const localPhotos = [];
const remotePhotos = {};
let lastCapturedFrameTime = -1;
const uploads = [null, null, null, null];
const decor = { frame: 'thin', tone: 'mono', finish: 'none' };

const $ = (selector) => document.querySelector(selector);
const panels = ['create-panel', 'invite-panel', 'live-panel', 'count-panel', 'upload-panel', 'result-panel', 'decor-panel'];

const waitForFreshFrame = async (video) => {
    const previousTime = video.currentTime;
    if (typeof video.requestVideoFrameCallback === 'function') {
        await Promise.race([
            new Promise((resolve) => video.requestVideoFrameCallback(resolve)),
            new Promise((resolve) => setTimeout(resolve, 1500)),
        ]);
    } else {
        const deadline = Date.now() + 1500;
        while (video.currentTime === previousTime && Date.now() < deadline) {
            await new Promise((resolve) => setTimeout(resolve, 50));
        }
    }
};

const show = (id) => {
    panels.forEach((panel) => $(`#${panel}`).classList.toggle('hidden', panel !== id));
};

const edition = (text) => { $('#edition').textContent = text; };

const status = (text) => {
    ['#status', '#create-status', '#invite-status'].forEach((sel) => {
        const el = $(sel);
        if (el) el.textContent = text;
    });
};

const myName = () => {
    const val = $('#name')?.value.trim() || $('#guest-name-input')?.value.trim();
    if (val) {
        sessionStorage.setItem('arvella_duo_my_name', val);
        return val;
    }
    return sessionStorage.getItem('arvella_duo_my_name') || (role === 'host' ? 'Host' : 'Tamu');
};

const record = (type) =>
    fetch('/api/metrics', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ metric_type: type, mode: 'invite' }),
    }).catch(() => {});

const markPose = () =>
    $('#poses').querySelectorAll('span').forEach((span, index) => span.classList.toggle('done', index < round));

const paintNames = () => {
    $('#name-local').textContent = $('#name-local-count').textContent = myName();
};

const mirror = () => {
    $('#local-count').srcObject = $('#local').srcObject;
    $('#remote-count').srcObject = $('#remote').srcObject;
};

const stopPolling = () => {
    if (pollTimeout) {
        clearTimeout(pollTimeout);
        pollTimeout = null;
    }
};

const schedulePoll = (delayMs) => {
    stopPolling();
    pollTimeout = setTimeout(runPollCycle, delayMs);
};

const fileToData = (file) =>
    new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });

const drawCell = (ctx, src, x, y, w, h) =>
    new Promise((resolve) => {
        if (!src) return resolve();
        const image = new Image();
        image.onload = () => {
            const scale = Math.max(w / image.width, h / image.height);
            const dw = image.width * scale;
            const dh = image.height * scale;
            ctx.save();
            if (decor.tone === 'mono') ctx.filter = 'grayscale(1)';
            if (decor.tone === 'soft') ctx.filter = 'sepia(.35) contrast(.9)';
            if (decor.tone === 'contrast') ctx.filter = 'grayscale(1) contrast(1.4)';
            ctx.drawImage(image, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh);
            ctx.restore();
            resolve();
        };
        image.onerror = resolve;
        image.src = src;
    });

const renderStrip = (canvas) => {
    const ctx = canvas.getContext('2d');
    const pad = decor.frame === 'thick' ? 28 : 14;
    const cellW = 220;
    const cellH = 150;
    canvas.width = cellW * 2 + pad * 2;
    canvas.height = cellH * 4 + pad * 2 + 36;
    ctx.fillStyle = '#242422';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    return Promise.all(
        [...Array(4)].flatMap((_, index) => [
            drawCell(ctx, localPhotos[index], pad, pad + index * cellH, cellW, cellH),
            drawCell(ctx, remotePhotos[index], pad + cellW, pad + index * cellH, cellW, cellH),
        ])
    ).then(() => {
        ctx.fillStyle = '#f4f3ef';
        ctx.font = '500 16px Georgia, serif';
        ctx.textAlign = 'center';
        ctx.fillText('arvella', canvas.width / 2, canvas.height - 14);
        if (decor.finish === 'star') {
            ctx.font = '20px Georgia, serif';
            ctx.fillText('◆', pad + 8, pad + 22);
            ctx.fillText('◆', canvas.width - pad - 8, canvas.height - 48);
        }
    });
};

const filled = (bag) => [0, 1, 2, 3].filter((index) => Boolean(bag[index])).length;

const photoCount = () => {
    const mine = filled(localPhotos);
    const theirs = filled(remotePhotos);
    const line = $('#photo-progress');
    if (line) {
        line.textContent = mine || theirs
            ? `Foto kamu: ${mine}/4 · Foto teman: ${theirs}/4${(mine === 4 && theirs < 4) || (theirs === 4 && mine < 4) ? ' · Menunggu foto terakhir dari teman.' : ''}`
            : role === 'guest' ? 'Menunggu host memulai hitung mundur...' : '';
    }
    return { mine, theirs };
};

let teardownTimer = null;
const renderFinal = () => {
    const { mine, theirs } = photoCount();
    if (mine !== 4 || theirs !== 4) return;
    const canvas = $('#final-strip');
    if (!canvas) return;
    renderStrip(canvas).then(() => {
        show('result-panel');
        edition('04 / FRESHLY PRINTED');
        if (!window.__duoStripRecorded) {
            window.__duoStripRecorded = true;
            record('strip_completed');
        }
        if (filled(localPhotos) === 4 && filled(remotePhotos) === 4) {
            clearTimeout(teardownTimer);
            status('Strip siap. Jepret ulang dalam 30 detik jika perlu; kamera lalu akan mati.');
            teardownTimer = setTimeout(() => {
                stopPolling();
                window.ArvellaDuo?.disconnectDuo();
                status('Empat foto selesai. Hasil tersimpan di perangkat ini.');
            }, 30000);
        }
    });
};

const resetShoot = () => {
    shootToken += 1;
    counting = false;
    round = 0;
    localPhotos.length = 0;
    lastCapturedFrameTime = -1;
    Object.keys(remotePhotos).forEach((key) => delete remotePhotos[key]);
    window.__duoStripRecorded = false;
    markPose();
    $('#capture').disabled = false;
    show('live-panel');
    edition('DUO / LIVE');
};

const shoot = async (activeToken) => {
    if (activeToken !== shootToken) return;
    const video = $('#local');
    if (!video.videoWidth || video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA) throw new Error('Frame kamera belum siap.');
    if (video.currentTime === lastCapturedFrameTime) await waitForFreshFrame(video);
    if (video.currentTime === lastCapturedFrameTime) throw new Error('Kamera belum menghasilkan frame baru untuk ronde ini.');
    const scale = Math.min(1, 720 / video.videoWidth);
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    const ctx = canvas.getContext('2d');
    ctx.save();
    ctx.translate(canvas.width, 0);
    ctx.scale(-1, 1);
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    ctx.restore();
    const data = canvas.toDataURL('image/jpeg', 0.72);
    if (!data) throw new Error('Gagal mengambil foto dari kamera.');

    const capturedRound = round;
    await window.ArvellaDuo.sendDuoPhoto(data, capturedRound);
    if (activeToken !== shootToken) return;
    localPhotos[capturedRound] = data;
    round += 1;
    lastCapturedFrameTime = video.currentTime;
    photoCount();
    markPose();
    renderFinal();
};

const runRound = async (activeToken, targetStartAt) => {
    if (activeToken !== shootToken || round >= 4) {
        counting = false;
        return;
    }

    counting = true;
    mirror();
    show('count-panel');
    edition('SESI BERLANGSUNG');

    const waitUntil = async (ts) => {
        const diff = ts - Date.now();
        if (diff > 0) {
            await new Promise((resolve) => setTimeout(resolve, diff));
        }
    };

    const baseStart = Number.isFinite(targetStartAt) ? targetStartAt : Date.now() + 700;
    await waitUntil(baseStart);

    for (let idx = 0; idx < 3; idx += 1) {
        if (!counting || activeToken !== shootToken) return;
        $('#count-num').textContent = 3 - idx;
        $('#count-title').textContent = 'Strike a little pose.';
        $('#count-copy').textContent = 'Lihat ke kamera. Jadi diri sendiri aja.';
        await waitUntil(baseStart + (idx + 1) * 700);
    }

    if (!counting || activeToken !== shootToken) return;
    $('#count-num').textContent = '';
    await shoot(activeToken);
    if (activeToken !== shootToken) return;

    counting = false;
    if (round >= 4) return;

    show('count-panel');
    $('#count-title').textContent = 'A little flash...';
    $('#count-copy').textContent = 'Jangan ke mana-mana, fotomu sedang diambil.';
    $('#shot-no').textContent = roman[round] ?? round + 1;
    $('#shot-line').textContent = `Jepretan ${round} tersimpan. Senyum lagi!`;
    await new Promise((resolve) => setTimeout(resolve, 900));

    if (round < 4 && activeToken === shootToken) {
        runRound(activeToken, baseStart + 3500);
    }
};

const startSyncedShoot = async (startInMs = 800) => {
    if (!window.ArvellaDuo?.triggerDuoShoot) {
        shootToken += 1;
        runRound(shootToken, Date.now() + startInMs);
        return;
    }
    await window.ArvellaDuo.triggerDuoShoot({ startInMs, rounds: 4 });
};

const runPollCycle = async () => {
    if (polling) return;
    polling = true;
    try {
        const room = await window.ArvellaDuo.pollDuo(token, role);
        if (room) {
            const partnerName = role === 'host'
                ? room.guest_name
                : (room.host_name || 'Host');

            const hasPartner = role === 'host'
                ? Boolean(room.guest_name || room.status === 'full')
                : Boolean(room.host_name || room.status === 'full' || (room.host_signals && room.host_signals.length > 0));

            if (hasPartner) {
                const label = partnerName || (role === 'host' ? 'Tamu' : 'Host');
                $('#name-remote').textContent = $('#name-remote-count').textContent = label;
                $('#pair-status').innerHTML = `<i class="on"></i> 2/2 TERSAMBUNG · ${myName().toUpperCase()} & ${label.toUpperCase()}`;
                $('#capture').disabled = role !== 'host';
            }
        }
    } catch (error) {
        console.warn('[DUO] poll cycle:', error.message);
    } finally {
        polling = false;
        schedulePoll(isConnected ? 1500 : 350);
    }
};

const connect = async () => {
    const button = $('#enter');
    show('invite-panel');
    if (!$('#consent').checked) {
        status('Setujui penggunaan kamera terlebih dahulu.');
        return;
    }
    if (!window.ArvellaDuo) {
        status('Script Duo belum dimuat. Refresh halaman, lalu coba lagi.');
        return;
    }
    if (!window.ArvellaDuo.duoSupport()) {
        status('Browser tidak mendukung kamera atau WebRTC.');
        return;
    }
    if (!token) {
        status('Ruang belum siap. Buat ruang dulu, atau buka tautan undangan.');
        return;
    }
    if (button?.disabled) return;

    const name = myName();
    const label = button?.textContent;
    if (button) {
        button.disabled = true;
        button.textContent = 'Menyambungkan kamera...';
    }
    status('Menyambungkan kamera...');
    isConnected = false;

    try {
        if (role === 'guest') {
            window.ArvellaDuo.joinDuoRoom(token, name);
        }

        const stream = await window.ArvellaDuo.connectDuo(
            token,
            role,
            name,
            (remote) => {
                $('#remote').srcObject = remote;
                $('#remote-count').srcObject = remote;
                $('#remote').play().catch(() => {});
                $('#capture').disabled = role !== 'host';
            },
            (local) => {
                $('#local').srcObject = local;
                $('#local-count').srcObject = local;
                status('Kamera siap.');
            }
        );

        if (!stream) throw new Error('Kamera tidak tersedia.');

        if (role === 'host') {
            const hk = window.ArvellaDuo.getHostKey() || sessionStorage.getItem('arvella_duo_host_key_' + token) || '';
            sessionStorage.setItem('arvella_duo_host_key_' + token, hk);
        }

        $('#local').srcObject = stream;
        paintNames();
        show('live-panel');
        edition('DUO / LIVE');
        $('#capture').classList.remove('hidden');
        $('#capture').disabled = role !== 'host';
        status(role === 'host' ? 'Menunggu perangkat kedua.' : 'Menunggu host memulai hitung mundur...');

        schedulePoll(150);
    } catch (error) {
        status(error?.message || 'Gagal masuk ruang. Coba lagi.');
        show('invite-panel');
    } finally {
        if (button) {
            button.disabled = false;
            button.textContent = label;
        }
    }
};

window.addEventListener('duo-shoot', (event) => {
    const startAt = Number(event.detail?.startAt);
    if (!Number.isFinite(startAt) || Math.round(startAt) === lastShootAt) return;
    lastShootAt = Math.round(startAt);
    shootToken += 1;
    counting = false;
    round = 0;
    localPhotos.length = 0;
    Object.keys(remotePhotos).forEach((key) => delete remotePhotos[key]);
    window.__duoStripRecorded = false;
    markPose();
    photoCount();
    runRound(shootToken, startAt);
});

window.addEventListener('duo-photo', (event) => {
    try {
        const photo = typeof event.detail === 'string' ? JSON.parse(event.detail) : event.detail;
        if (!photo || photo.type !== 'photo' || !Number.isInteger(photo.round) || photo.round < 0 || photo.round > 3) return;
        if (typeof photo.data !== 'string' || !photo.data.startsWith('data:image/')) return;
        if (remotePhotos[photo.round]) return;
        remotePhotos[photo.round] = photo.data;
        photoCount();
        renderFinal();
    } catch (error) {
        console.warn('[DUO] Foto partner tidak valid:', error.message);
    }
});

window.addEventListener('duo-connection-error', (event) => {
    isConnected = false;
    $('#capture').disabled = true;
    $('#retry').classList.remove('hidden');
    status(`Koneksi terputus (${event.detail}).`);
});

window.addEventListener('duo-connection-ready', () => {
    isConnected = true;
    $('#retry').classList.add('hidden');
    $('#capture').disabled = role !== 'host';
    status(role === 'host' ? 'Koneksi kamera siap.' : 'Menunggu host memulai hitung mundur...');
});

$('#start').onclick = async () => {
    const button = $('#start');
    const name = myName();
    if (!window.ArvellaDuo) {
        status('Script Duo belum termuat. Refresh halaman, lalu coba lagi.');
        return;
    }
    if (!window.ArvellaDuo.duoSupport()) {
        status('Browser tidak mendukung kamera atau WebRTC.');
        return;
    }
    if (button.disabled) return;
    button.disabled = true;
    const label = button.textContent;
    button.textContent = 'Membuat ruang...';
    status('Membuat ruang...');
    try {
        if (!token) {
            const room = await window.ArvellaDuo.createDuoRoom(name, '');
            if (!room?.token || !room?.host_key) throw new Error('Server tidak mengembalikan ruang.');
            token = room.token;
            role = 'host';
            sessionStorage.setItem('arvella_duo_host_key_' + room.token, room.host_key);
            history.replaceState({}, '', `/duo/${token}`);
            $('#invite').value = room.url || `${location.origin}/duo/${token}?guest=1`;
            $('#room-label').textContent = `arvella / duo / ${(room.room_code || token).toString().slice(0, 8)}`;
            $('#room-code-label').textContent = room.room_code || '';
        }
        $('#seat-copy').textContent = `Ruang untuk ${name} & satu orang tersayang. Undang temanmu, lalu masuk bersama.`;
        show('invite-panel');
        edition('DUO / RUANG SIAP');
        status('');
    } catch (error) {
        status(error.message || 'Gagal membuat ruang. Coba lagi.');
    } finally {
        button.disabled = false;
        button.textContent = label;
    }
};

$('#copy').onclick = $('#copy-live').onclick = async () => {
    try {
        await navigator.clipboard.writeText($('#invite').value);
        status('Tautan undangan tersalin.');
    } catch {
        status('Gagal menyalin. Salin tautan secara manual.');
    }
};

$('#enter').onclick = () => connect();
$('#capture').onclick = () => {
    if (role !== 'host') {
        status('Menunggu host memulai hitung mundur...');
        return;
    }
    startSyncedShoot(800).catch((error) => status(error.message || 'Gagal memulai sesi foto.'));
};
$('#cancel-count').onclick = () => {
    shootToken += 1;
    counting = false;
    show('live-panel');
    edition('DUO / LIVE');
};
$('#retry').onclick = () => window.location.reload();
$('#retake').onclick = () => {
    clearTimeout(teardownTimer);
    resetShoot();
};

const askLeave = () => $('#leave-dialog').showModal();
const doLeave = async () => {
    stopPolling();
    window.ArvellaDuo?.disconnectDuo();
    if (!token) { location.href = '/'; return; }
    try {
        const response = await fetch(`/api/duo/${token}`, {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                role,
                host_key: role === 'host' ? sessionStorage.getItem(`arvella_duo_host_key_${token}`) || '' : undefined,
                guest_key: role === 'guest' ? sessionStorage.getItem(`arvella_duo_guest_key_${token}`) || '' : undefined,
            }),
        });
        if (!response.ok) throw new Error('Sesi lokal sudah diputus, tetapi server gagal menutup room.');
    } catch (error) {
        status(error.message || 'Sesi lokal sudah diputus, tetapi request keluar gagal.');
    } finally {
        location.href = '/';
    }
};

$('#leave').onclick = $('#leave-count').onclick = askLeave;
$('#leave-yes').onclick = doLeave;
$('#leave-no').onclick = () => $('#leave-dialog').close();

const askReport = () => $('#report-dialog').showModal();
const sendReport = async (reason) => {
    try {
        const response = await fetch(`/api/duo/${token}/report`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({ reason }),
        });
        if (!response.ok) throw new Error('Laporan gagal dikirim.');
    } catch (error) {
        status(error.message);
    }
    doLeave();
};

$('#report').onclick = $('#report-count').onclick = askReport;
$('#block-yes').onclick = async () => {
    stopPolling();
    window.ArvellaDuo?.disconnectDuo();
    try {
        const response = await fetch(`/api/duo/${token}/block`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify({
                role,
                host_key: role === 'host' ? sessionStorage.getItem(`arvella_duo_host_key_${token}`) || '' : undefined,
                guest_key: role === 'guest' ? sessionStorage.getItem(`arvella_duo_guest_key_${token}`) || '' : undefined,
            }),
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(payload.message || 'Blokir gagal dicatat; sesi lokal sudah diputus.');
    } catch (error) {
        status(error.message || 'Blokir gagal dicatat; sesi lokal sudah diputus.');
    } finally {
        location.href = '/';
    }
};
$('#report-yes').onclick = () => sendReport('other');
$('#report-no').onclick = () => $('#report-dialog').close();

const openUpload = () => {
    show('upload-panel');
    edition('ALTERNATIF KAMERA');
};
$('#upload-link').onclick = $('#upload-live').onclick = openUpload;
$('#upload-back').onclick = (event) => {
    event.preventDefault();
    show(token ? 'live-panel' : 'invite-panel');
};

[1, 2, 3, 4].forEach((slot) => {
    $(`#file-${slot}`).onchange = async (event) => {
        const file = event.target.files[0];
        if (!file || file.size > 10 * 1024 * 1024) {
            status('Foto maksimal 10 MB.');
            return;
        }
        uploads[slot - 1] = await fileToData(file);
        event.target.parentElement.querySelector('img').src = uploads[slot - 1];
        $('#use-uploads').disabled = uploads.some((item) => !item);
    };
});

$('#use-uploads').onclick = () => {
    uploads.forEach((data, index) => { localPhotos[index] = data; });
    round = 4;
    renderFinal();
};

$('#decorate').onclick = () => {
    renderStrip($('#decor-preview'));
    show('decor-panel');
    edition('05 / YOUR FINAL TOUCH');
};
$('#decor-back').onclick = (event) => {
    event.preventDefault();
    show('result-panel');
    edition('04 / FRESHLY PRINTED');
};

document.querySelectorAll('.choices button').forEach((button) => {
    button.onclick = () => {
        button.parentElement.querySelectorAll('button').forEach((item) => item.setAttribute('aria-pressed', 'false'));
        button.setAttribute('aria-pressed', 'true');
        if (button.dataset.frame) decor.frame = button.dataset.frame;
        if (button.dataset.tone) decor.tone = button.dataset.tone;
        if (button.dataset.finish) decor.finish = button.dataset.finish;
        renderStrip($('#decor-preview'));
    };
});

$('#save-decor').onclick = () => {
    renderStrip($('#final-strip')).then(() => {
        show('result-panel');
        edition('04 / FRESHLY PRINTED');
    });
};

$('#download').onclick = () => {
    const link = document.createElement('a');
    link.download = 'arvella-duo-strip.png';
    link.href = $('#final-strip').toDataURL('image/png');
    link.click();
    record('strip_downloaded');
};

$('#print').onclick = () => window.print();

if (token) {
    $('#invite').value = `${location.origin}/duo/${token}?guest=1`;
    show('invite-panel');
    edition('DUO / RUANG SIAP');
    if (role === 'host') {
        $('#consent').checked = true;
    }
    if (invited) {
        $('#guest-name-field').classList.remove('hidden');
        $('#seat-copy').textContent = 'Ruang sudah siap. Isi namamu, setujui kamera, lalu masuk bersama.';
    }
}
</script>
</body>
</html>