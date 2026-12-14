import QRCode from 'qrcode';

if ('serviceWorker' in navigator) window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));

if (document.querySelector('#access-start') && window.ARVELLA_ACCESS === undefined) window.ARVELLA_ACCESS = null;
if (document.querySelector('#access-start')) {
    let selectedEvent = window.ARVELLA_ACCESS || new URLSearchParams(location.search).get('event');
    let selectedMode = 'booth';
    let selectedLayout = 'strip';
    document.querySelectorAll('[data-mode]').forEach((button) => button.setAttribute('aria-pressed', button.dataset.mode === selectedMode));
    document.querySelectorAll('.template-card').forEach((card) => card.addEventListener('click', () => {
        selectedLayout = card.dataset.template === 'grid4' ? 'grid4' : card.dataset.template === 'postcard' ? 'postcard' : 'strip';
        document.querySelectorAll('.template-card').forEach((item) => {
            const selected = item === card;
            item.classList.toggle('template-selected', selected);
            const mark = item.querySelector('b');
            if (mark) mark.textContent = selected ? '✓' : '○';
        });
    }));
    const applyEventModes = (event) => { const radar = document.querySelector('#access-radar'); if (radar && event.enable_radar === false) { radar.checked = false; radar.disabled = true; radar.closest('label')?.classList.add('opacity-50'); } };
    fetch(selectedEvent ? `/api/events/${selectedEvent}` : '/api/events/default', { headers: { Accept: 'application/json' } }).then((response) => response.json()).then((data) => data.event && applyEventModes(data.event)).catch(() => {});
    const cameraConsent = document.querySelector('#access-camera');
    document.querySelector('#event-code-btn')?.addEventListener('click', async () => { const code = document.querySelector('#event-code-input').value.trim(); const status = document.querySelector('#event-code-status'); if (!code) return; try { const found = await api(`/api/events/resolve/${encodeURIComponent(code)}`); selectedEvent = found.event.event_code; status.textContent = `${found.event.name} · live match ${found.event.live_match_enabled === false ? 'tidak tersedia' : 'tersedia'}`; status.className = 'mt-2 text-sm text-[#35402d]'; status.classList.remove('hidden'); applyEventModes(found.event); } catch (e) { status.textContent = 'Kode event tidak ditemukan atau event belum live.'; status.className = 'mt-2 text-sm text-[#ba1a1a]'; status.classList.remove('hidden'); selectedEvent = null; } });
    document.querySelectorAll('[data-mode]').forEach((button) => button.addEventListener('click', () => { selectedMode = button.dataset.mode; document.querySelectorAll('[data-mode]').forEach((item) => item.setAttribute('aria-pressed', item === button)); })); document.querySelector('#access-radar')?.closest('label')?.addEventListener('click', () => { selectedMode = 'match'; });
    const start = document.querySelector('#access-start');
    const error = document.querySelector('#access-error');
    cameraConsent?.addEventListener('change', () => { start.disabled = !cameraConsent.checked; });
    start?.addEventListener('click', async () => {
        try {
            start.disabled = true; start.textContent = 'Membuka viewfinder…';
            const eventData = await api(selectedEvent ? `/api/events/${selectedEvent}` : '/api/events/default');
            const eventCode = eventData.event.event_code;
            const data = await api(`/api/events/${eventCode}/sessions`, { method: 'POST', body: JSON.stringify({ consent_public_display: document.querySelector('#access-radar').checked, consent_retention: document.querySelector('#access-retention').checked, display_name: 'Guest', booth_code: new URLSearchParams(location.search).get('booth'), mode: selectedMode === 'match' ? 'radar_match' : 'single' }) });
            sessionStorage.setItem('arvella_session', JSON.stringify({ session_id: data.session_id, session_token: data.session_token, event_code: eventCode, mode: selectedMode, layout: selectedLayout, consent_public_display: document.querySelector('#access-radar').checked, consent_retention: document.querySelector('#access-retention').checked, display_name: data.display_name || 'Guest' }));
            window.location.href = window.ARVELLA_ACCESS ? `/event/${eventCode}/capture` : '/capture';
        } catch (e) { error.textContent = e.message; error.classList.remove('hidden'); start.disabled = false; start.textContent = 'Mulai photobooth →'; }
    });
}

const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
const api = (url, options = {}) => { let session = {}; try { session = JSON.parse(sessionStorage.getItem('arvella_session') || '{}'); } catch {} const { headers: extra = {}, ...rest } = options; const headers = { Accept: 'application/json', ...(window.ARVELLA_FRAME ? { 'X-Frame-Id': window.ARVELLA_FRAME.split('/').pop() } : {}), ...(rest.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }), ...(session.session_token ? { 'X-Session-Token': session.session_token } : {}), ...(session.session_id ? { 'X-Session-Id': session.session_id } : {}), ...extra }; return fetch(url, { ...rest, headers }).then(async (response) => { const data = await response.json().catch(() => ({})); if (!response.ok) throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'Request gagal'); return data; }); };
const recordMetric = (metricType, stripId = null) => { let stored = {}; try { stored = JSON.parse(sessionStorage.getItem('arvella_session') || '{}'); } catch {} const mode = stored.mode === 'match' ? 'radar_match' : stored.mode === 'invite' ? 'invite' : 'single'; api('/api/metrics', { method: 'POST', body: JSON.stringify({ metric_type: metricType, mode, event_code: stored.event_code || window.ARVELLA_EVENT || null, session_id: stored.session_id || null, strip_id: stripId }) }).catch(() => {}); };
document.querySelector('#download-photo')?.addEventListener('click', () => recordMetric('strip_downloaded'));
let deferredPrompt;
window.addEventListener('beforeinstallprompt', (event) => { event.preventDefault(); deferredPrompt = event; document.querySelector('#install-app')?.classList.remove('hidden'); });
document.querySelector('#install-app')?.addEventListener('click', async () => { if (!deferredPrompt) return; deferredPrompt.prompt(); deferredPrompt = null; });


const showError = (error) => { const target = document.querySelector('#error'); if (target) { target.textContent = error.message || 'Terjadi kendala. Coba lagi.'; target.classList.remove('hidden'); target.focus?.(); } }; const sessionExpired = (error) => error?.message === 'Token sesi tidak valid.';

if (window.ARVELLA_EVENT || (() => { try { return JSON.parse(sessionStorage.getItem('arvella_session') || '{}').session_id; } catch { return null; } })()) {
    const storedSession = (() => { try { return JSON.parse(sessionStorage.getItem('arvella_session') || '{}'); } catch { return {}; } })();
    const eventCode = window.ARVELLA_EVENT || storedSession.event_code; let sessionId = storedSession.session_id || null; let photoReady = false; let stream; let facingMode = 'user'; let finalBlob; let mode = storedSession.mode || 'booth'; let layout = storedSession.layout || 'single'; let shots = []; let shotTarget = 1;
    const compress = async (blob) => { let quality = .82; const image = await createImageBitmap(blob); const canvas = document.createElement('canvas'); const max = 1280; const scale = Math.min(1, max / image.width); canvas.width = image.width * scale; canvas.height = image.height * scale; const ctx = canvas.getContext('2d'); ctx.drawImage(image, 0, 0, canvas.width, canvas.height); if (window.ARVELLA_FRAME) { try { const frame = await createImageBitmap(await fetch(window.ARVELLA_FRAME).then((response) => response.blob())); ctx.drawImage(frame, 0, 0, canvas.width, canvas.height); } catch {} } ctx.strokeStyle = '#d9f99d'; ctx.lineWidth = Math.max(8, canvas.width * .012); ctx.strokeRect(ctx.lineWidth, ctx.lineWidth, canvas.width - ctx.lineWidth * 2, canvas.height - ctx.lineWidth * 2); ctx.fillStyle = 'rgba(16,27,23,.78)'; ctx.fillRect(0, canvas.height - Math.max(56, canvas.height * .09), canvas.width, Math.max(56, canvas.height * .09)); ctx.fillStyle = '#d9f99d'; ctx.font = `bold ${Math.max(20, canvas.width * .035)}px sans-serif`; ctx.fillText('ARVELLA  ✦  MAKE MOMENTS MEET', Math.max(20, canvas.width * .035), canvas.height - Math.max(22, canvas.height * .035)); do { finalBlob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality)); if (!finalBlob) throw new Error('Foto gagal dikompres. Coba lagi.'); quality -= .08; } while (finalBlob.size > 500 * 1024 && quality > .3); return finalBlob; };
    const step = (name) => { ['consent', 'capture', 'tags', 'radar', 'result'].forEach((id) => document.querySelector(`#${id}-step`)?.classList.toggle('hidden', id !== name)); document.querySelector('#decorate-panel')?.classList.toggle('hidden', name !== 'result'); document.querySelector('#error')?.classList.add('hidden'); document.querySelector('#step-label') && (document.querySelector('#step-label').textContent = ({ consent: 'Langkah 1 dari 3', capture: 'Langkah 2 dari 3', tags: 'Langkah 2 dari 3', radar: 'Live Match Radar', result: 'Langkah 3 dari 3' }[name] || '')); };
    const layoutCount = { single: 1, strip: 4, grid4: 4, postcard: 4, grid3: 3, portrait: 4, classic: 4, grid2: 4 }; shotTarget = layoutCount[layout] || 1;
    document.querySelectorAll('.mode-btn').forEach((button) => button.onclick = () => { mode = button.dataset.mode; document.querySelectorAll('.mode-btn').forEach((item) => item.classList.toggle('bg-lime-200', item === button)); });
    document.querySelectorAll('.layout-btn').forEach((button) => button.onclick = () => { layout = button.dataset.layout; shotTarget = layoutCount[layout] || 1; document.querySelectorAll('.layout-btn').forEach((item) => { const selected = item === button; item.classList.toggle('bg-white', selected); item.classList.toggle('active', selected); item.setAttribute('aria-pressed', selected); }); });
     api(`/api/events/${eventCode}`).then((data) => { const frames = data.frames || []; const panel = document.querySelector('#frame-picker'); if (!panel || !frames.length) return; panel.innerHTML = frames.map((frame) => `<button type="button" class="frame-choice border p-2" data-frame="${frame.id}"></button>`).join(''); panel.querySelectorAll('.frame-choice').forEach((button, index) => { button.textContent = frames[index].name + (frames[index].sponsor_name ? ` · ${frames[index].sponsor_name}` : ''); }); panel.querySelectorAll('.frame-choice').forEach((button) => button.onclick = () => { window.ARVELLA_FRAME = `/api/frames/${button.dataset.frame}`; panel.querySelectorAll('button').forEach((item) => item.classList.toggle('bg-lime-200', item === button)); }); });
    const mergeShots = async () => { const images = await Promise.all(shots.map((blob) => createImageBitmap(blob))); const cols = layout === 'strip' ? 1 : layout === 'grid3' ? 1 : layout === 'grid4' ? 2 : layout === 'postcard' ? 4 : 1; const rows = Math.ceil(images.length / cols); const width = 900; const height = layout === 'single' ? 900 : Math.round(width * .75); const canvas = document.createElement('canvas'); canvas.width = width * cols; canvas.height = height * rows + 80; const ctx = canvas.getContext('2d'); ctx.fillStyle = '#101b17'; ctx.fillRect(0, 0, canvas.width, canvas.height); images.forEach((image, index) => { const x = (index % cols) * width; const y = Math.floor(index / cols) * height; const scale = Math.max(width / image.width, height / image.height); const w = image.width * scale; const h = image.height * scale; ctx.drawImage(image, x + (width - w) / 2, y + (height - h) / 2, w, h); }); ctx.fillStyle = '#d9f99d'; ctx.font = 'bold 28px sans-serif'; ctx.fillText('ARVELLA  ✦  MAKE MOMENTS MEET', 24, canvas.height - 28); return new Promise((resolve, reject) => canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('Foto gabungan gagal dibuat.')), 'image/jpeg', .88)); };
    api(`/api/events/${eventCode}`).then((data) => { document.querySelector('#event-name').textContent = data.event.name; document.querySelector('#tags').innerHTML = data.tags.map((tag) => `<button data-tag="${tag.id}" class="tag rounded-full border border-slate-300 bg-white px-4 py-3 text-sm font-bold"></button>`).join(''); document.querySelectorAll('.tag').forEach((button, index) => { button.textContent = data.tags[index].tag_name; }); document.querySelectorAll('.tag').forEach((button) => button.onclick = () => { const selected = [...document.querySelectorAll('.tag.selected')]; if (!button.classList.contains('selected') && selected.length >= 3) return; button.classList.toggle('selected'); button.classList.toggle('bg-lime-200'); button.classList.toggle('border-emerald-500'); }); }).catch(showError);
    const startCamera = async (deviceId = null) => { stream?.getTracks().forEach((track) => track.stop()); const status = document.querySelector('#camera-status'); const captureStep = document.querySelector('#capture-step'); captureStep?.classList.remove('camera-unavailable'); if (!navigator.mediaDevices?.getUserMedia) throw new Error('Browser tidak mendukung kamera. Gunakan upload foto.'); try { try { stream = await navigator.mediaDevices.getUserMedia({ video: deviceId ? { deviceId: { exact: deviceId } } : { facingMode, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false }); } catch (error) { if (deviceId) stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode }, audio: false }); else throw error; } const cameraElement = document.querySelector('#camera'); cameraElement.srcObject = stream; cameraElement.classList.toggle('camera-environment', facingMode === 'environment'); if (status) { status.textContent = 'Kamera aktif. Siap memotret.'; status.className = 'mt-2 text-center text-xs font-bold text-[#35402d]'; } captureStep?.classList.remove('camera-unavailable'); await setupCameraPicker(); } catch { if (status) { status.textContent = 'Kamera belum aktif. Upload foto tetap tersedia.'; status.className = 'mt-2 text-center text-xs font-bold text-[#8c3b1e]'; } throw new Error('Kamera tidak dapat diakses. Izinkan kamera atau gunakan upload foto.'); } };
const setupCameraPicker = async () => { const video = document.querySelector('#camera'); if (!video) return; const devices = (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput'); if (devices.length < 2) return; let picker = document.querySelector('#camera-picker'); if (!picker) { picker = document.createElement('select'); picker.id = 'camera-picker'; picker.className = 'mt-2 w-full rounded-lg border border-slate-300 bg-white p-2 text-sm'; video.closest('div')?.append(picker); } picker.replaceChildren(...devices.map((device, index) => new Option(device.label || `Kamera ${index + 1}`, device.deviceId))); picker.value = video.srcObject?.getVideoTracks()[0]?.getSettings().deviceId || devices[0].deviceId; picker.onchange = () => startCamera(picker.value).catch(showError); };
    if (location.pathname === '/capture' || location.pathname.endsWith('/capture')) { step('capture'); startCamera().catch((error) => { showError(error); document.querySelector('#capture-step')?.classList.add('camera-unavailable'); }); }
    document.querySelector('#start-btn')?.addEventListener('click', async () => { try { if (!sessionId || !storedSession.session_token || storedSession.event_code !== eventCode) { const data = await api(`/api/events/${eventCode}/sessions`, { method: 'POST', body: JSON.stringify({ consent_public_display: mode === 'match' && document.querySelector('#public-consent').checked, consent_retention: document.querySelector('#retention-consent').checked, display_name: document.querySelector('#guest-display-name')?.value.trim() || 'Guest', mode: mode === 'match' || mode === 'radar_match' ? 'radar_match' : mode === 'invite' ? 'invite' : 'single' }) }); sessionId = data.session_id; storedSession.session_token = data.session_token; storedSession.event_code = eventCode; sessionStorage.setItem('arvella_session', JSON.stringify({ ...storedSession, session_id: sessionId, mode, layout })); } step('capture'); await startCamera(); } catch (error) { showError(error); } });
    document.querySelector('#switch-camera')?.addEventListener('click', async () => { facingMode = facingMode === 'user' ? 'environment' : 'user'; await startCamera().catch(showError); });
    const upload = async (blob, retry = true) => { try { const compressed = await compress(blob); const form = new FormData(); form.append('photo', new File([compressed], 'moment.jpg', { type: 'image/jpeg' })); const saved = await api(`/api/sessions/${sessionId}/photo`, { method: 'POST', body: form }); photoReady = true; recordMetric('strip_completed', crypto.randomUUID?.() || `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`); const url = saved.photo_url; sessionStorage.setItem('arvella_session', JSON.stringify({ ...JSON.parse(sessionStorage.getItem('arvella_session') || '{}'), photo_url: url })); document.querySelector('#preview').src = url; document.querySelector('#result-photo').src = url; document.querySelector('#download-photo').href = url; document.querySelector('#preview').classList.remove('hidden'); document.querySelector('#result-photo').classList.remove('hidden'); document.querySelector('#download-photo').classList.remove('hidden'); document.querySelector('#to-tags').classList.remove('hidden'); document.querySelector('#retake-btn').classList.remove('hidden'); document.querySelector('#photo-size').textContent = `Ukuran foto: ${Math.round(compressed.size / 1024)} KB`; } catch (error) { if (retry && error.message === 'Token sesi tidak valid.') { const fresh = await api(`/api/events/${eventCode}/sessions`, { method: 'POST', body: JSON.stringify({ consent_public_display: false, consent_retention: false }) }); sessionId = fresh.session_id; sessionStorage.setItem('arvella_session', JSON.stringify({ ...JSON.parse(sessionStorage.getItem('arvella_session') || '{}'), session_id: fresh.session_id, session_token: fresh.session_token, event_code: eventCode })); return upload(blob, false); } showError(error); } };
    const capturePhoto = async () => { if (!shotTarget) shotTarget = layoutCount[layout] || 1; if (shots.length >= shotTarget) return; const captureButton = document.querySelector('#capture-btn'); if (captureButton?.disabled) return; if (captureButton) { captureButton.disabled = true; captureButton.textContent = 'Menyiapkan foto…'; } const countdown = document.querySelector('#countdown'); countdown.classList.remove('hidden'); countdown.classList.add('grid'); for (const value of [3, 2, 1]) { countdown.textContent = value; await new Promise((resolve) => setTimeout(resolve, 700)); } countdown.classList.add('hidden'); const video = document.querySelector('#camera'); const canvas = document.querySelector('#canvas'); if (!video?.videoWidth || !video.videoHeight) { if (captureButton) { captureButton.disabled = false; captureButton.textContent = 'Ambil foto'; } throw new Error('Kamera belum siap. Tunggu sebentar lalu coba lagi.'); } canvas.width = video.videoWidth; canvas.height = video.videoHeight; const context = canvas.getContext('2d'); if (facingMode === 'user') { context.save(); context.translate(canvas.width, 0); context.scale(-1, 1); } context.drawImage(video, 0, 0); if (facingMode === 'user') context.restore(); canvas.toBlob(async (blob) => { if (!blob) { if (captureButton) { captureButton.disabled = false; captureButton.textContent = 'Ambil foto'; } throw new Error('Foto gagal dibuat. Coba lagi.'); } shots.push(blob); const slot = document.querySelector(`#photo-strip .photo-slot:nth-child(${shots.length})`); if (slot) { const image = document.createElement('img'); image.src = URL.createObjectURL(blob); image.alt = `Foto ${shots.length}`; slot.replaceChildren(image); slot.classList.add('is-ready'); } document.querySelector('#photo-progress').textContent = `${shots.length}/${shotTarget} foto diambil`; if (shots.length === shotTarget) await upload(await mergeShots()); const captureButton = document.querySelector('#capture-btn'); if (captureButton) { captureButton.disabled = false; captureButton.textContent = 'Ambil foto'; } }, 'image/jpeg', .9); };
     document.querySelector('#capture-btn')?.addEventListener('click', capturePhoto); const gestureVideo = document.querySelector('#camera'); let gestureTimer = null; const gestureStatus = document.querySelector('#gesture-status'); let gestureProgress = null; const detectGesture = (fingers) => { if (fingers === 3) { if (gestureProgress) clearInterval(gestureProgress); gestureProgress = null; if (gestureStatus) gestureStatus.textContent = '3 jari terdeteksi — memotret'; capturePhoto().catch(showError); return; } if (fingers === 5 && !gestureTimer) { const started = Date.now(); gestureProgress = setInterval(() => { const percent = Math.min(100, Math.round((Date.now() - started) / 10)); if (gestureStatus) gestureStatus.textContent = `Tahan 5 jari… ${percent}%`; }, 50); gestureTimer = setTimeout(() => { gestureTimer = null; if (gestureProgress) clearInterval(gestureProgress); gestureProgress = null; capturePhoto().catch(showError); }, 1000); } if (fingers !== 5) { if (gestureTimer) clearTimeout(gestureTimer); if (gestureProgress) clearInterval(gestureProgress); gestureTimer = null; gestureProgress = null; if (gestureStatus) { gestureStatus.textContent = ''; gestureStatus.classList.add('hidden'); } } else gestureStatus?.classList.remove('hidden'); }; gestureVideo?.addEventListener('gesture', (event) => detectGesture(event.detail?.fingers)); if (window.ARVELLA_GESTURE_DETECTOR?.start) window.ARVELLA_GESTURE_DETECTOR.start(gestureVideo, (fingers) => detectGesture(Number(fingers)));
    document.querySelector('#file-input')?.addEventListener('change', async (event) => { const files = [...event.target.files].slice(0, 4); if (!files.length) return; if (files.some((file) => !['image/jpeg', 'image/png'].includes(file.type) || file.size > 10 * 1024 * 1024)) return showError(new Error('Pilih JPG/PNG maksimal 10 MB per foto.')); shots = files; shotTarget = files.length; layout = storedSession.layout || layout; const grid = document.querySelector('#upload-preview-grid'); if (grid) { grid.replaceChildren(...files.map((file, index) => { const image = document.createElement('img'); image.src = URL.createObjectURL(file); image.alt = `Foto ${index + 1}`; image.onload = () => URL.revokeObjectURL(image.src); return image; })); grid.classList.remove('hidden'); } const meta = document.querySelector('#upload-meta'); if (meta) meta.textContent = `${files.length} foto dipilih · JPG / PNG`; if (files.length === 1) await upload(files[0]); else await upload(await mergeShots()); });
    document.querySelector('#retake-btn')?.addEventListener('click', () => { decorationSource = null; photoReady = false; shots = []; const fileInput = document.querySelector('#file-input'); if (fileInput) fileInput.value = ''; const saved = JSON.parse(sessionStorage.getItem('arvella_session') || '{}'); delete saved.photo_url; sessionStorage.setItem('arvella_session', JSON.stringify(saved)); document.querySelector('#preview').classList.add('hidden'); document.querySelector('#upload-preview-grid')?.classList.add('hidden'); document.querySelector('#upload-meta').textContent = ''; document.querySelector('#to-tags').classList.add('hidden'); document.querySelector('#retake-btn').classList.add('hidden'); document.querySelector('#photo-size').textContent = ''; });
    if (location.pathname === '/result') { step('result'); const saved = JSON.parse(sessionStorage.getItem('arvella_session') || '{}'); if (saved.photo_url) { document.querySelector('#result-photo').src = saved.photo_url; document.querySelector('#result-photo').classList.remove('hidden'); document.querySelector('#download-photo').href = saved.photo_url; document.querySelector('#download-photo').classList.remove('hidden'); } }
    let selectedFrame = 'classic'; let selectedSticker = ''; let decorationSource = null; let decorationTimer; let decorationUploads = 0;
const persistDecoration = (blob) => { clearTimeout(decorationTimer); if (decorationUploads >= 4) return; decorationTimer = setTimeout(async () => { decorationUploads += 1; try { const form = new FormData(); form.append('photo', new File([blob], 'decorated.png', { type: 'image/png' })); const saved = await api(`/api/sessions/${sessionId}/photo`, { method: 'POST', body: form }); const stored = JSON.parse(sessionStorage.getItem('arvella_session') || '{}'); sessionStorage.setItem('arvella_session', JSON.stringify({ ...stored, photo_url: saved.photo_url })); } catch (error) { showError(error); } }, 800); };
const bakeDecoration = async (tone = 'normal') => { const image = document.querySelector('#result-photo'); if (!image?.src) return; if (!decorationSource) decorationSource = image.src; const bitmap = await createImageBitmap(await fetch(decorationSource).then((response) => response.blob())); const canvas = document.createElement('canvas'); canvas.width = bitmap.width; canvas.height = bitmap.height + 100; const ctx = canvas.getContext('2d'); if (tone === 'mono') ctx.filter = 'grayscale(1)'; if (tone === 'soft') ctx.filter = 'sepia(.2) saturate(.8)'; ctx.drawImage(bitmap, 0, 0); ctx.filter = 'none'; ctx.strokeStyle = selectedFrame === 'vintage' ? '#c28b38' : '#d9f99d'; ctx.lineWidth = selectedFrame === 'vintage' ? 24 : 12; ctx.strokeRect(ctx.lineWidth / 2, ctx.lineWidth / 2, bitmap.width - ctx.lineWidth, bitmap.height - ctx.lineWidth); if (selectedSticker) { ctx.fillStyle = '#c28b38'; ctx.font = 'bold 64px sans-serif'; ctx.fillText(selectedSticker, bitmap.width - 90, 80); } ctx.fillStyle = '#101b17'; ctx.fillRect(0, bitmap.height, canvas.width, 100); ctx.fillStyle = '#d9f99d'; ctx.font = 'bold 28px sans-serif'; ctx.fillText('ARVELLA ✦ MAKE MOMENTS MEET', 24, bitmap.height + 60); const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png')); const url = URL.createObjectURL(blob); image.src = url; const download = document.querySelector('#download-photo'); download.href = url; download.download = 'arvella-photo.png'; download.classList.remove('hidden'); persistDecoration(blob); };
     document.querySelectorAll('.tone-btn').forEach((button) => button.addEventListener('click', () => { document.querySelectorAll('.tone-btn').forEach((item) => item.classList.toggle('active', item === button)); bakeDecoration(button.dataset.tone).catch(showError); })); document.querySelectorAll('.frame-btn').forEach((button) => button.addEventListener('click', () => { selectedFrame = button.dataset.frame; document.querySelectorAll('.frame-btn').forEach((item) => item.classList.toggle('active', item === button)); bakeDecoration().catch(showError); })); document.querySelectorAll('.sticker-btn').forEach((button) => button.addEventListener('click', () => { selectedSticker = button.dataset.sticker; document.querySelectorAll('.sticker-btn').forEach((item) => item.classList.toggle('active', item === button)); bakeDecoration().catch(showError); }));
     document.querySelector('#to-tags')?.addEventListener('click', () => { if (!photoReady) return; if (mode === 'booth') { step('result'); document.querySelector('#result-title').textContent = 'Your moment is ready ✦'; document.querySelector('#result-copy').textContent = 'Foto booth berhasil dibuat. Kamu bisa langsung cetak kenang-kenangan.'; } else step('tags'); });
     const radarState = {
         poll: null,
         outgoingId: null,
         incomingId: null,
         incomingRequesterId: null,
         blockedIds: (() => { try { return JSON.parse(sessionStorage.getItem('arvella_blocked') || '[]'); } catch { return []; } })()
     };

     const loadRadarCandidates = async () => {
         const list = document.querySelector('#radar-candidates-list');
         if (!list) return;
         try {
             const data = await api(`/api/radar/candidates?blocked_ids=${encodeURIComponent(JSON.stringify(radarState.blockedIds))}`);
             const candidates = data.candidates || [];
             if (!candidates.length) {
                 list.innerHTML = '<p class="text-sm text-white/50">Belum ada kandidat lain di sekitar. Menunggu pengunjung bergabung…</p>';
                 return;
             }
             list.innerHTML = candidates.map((c) => `
                 <div class="flex items-center justify-between rounded-xl border border-white/10 bg-white/5 p-3" data-candidate-id="${esc(c.id)}">
                     <div>
                         <p class="font-bold text-white">${esc(c.display_name)}</p>
                         <p class="text-xs text-lime-200/70">${(c.interests || []).map(esc).join(' · ') || 'Tanpa minat spesifik'}</p>
                     </div>
                     ${c.status === 'busy'
                         ? '<span class="rounded-lg bg-white/10 px-3 py-1.5 text-xs text-white/50">Sedang match</span>'
                         : `<button type="button" class="invite-radar-btn rounded-xl bg-lime-300 px-3 py-1.5 text-xs font-black text-[#101b17]" data-id="${esc(c.id)}">Ajak Foto</button>`
                     }
                 </div>
             `).join('');
             list.querySelectorAll('.invite-radar-btn').forEach((btn) => {
                 btn.onclick = async () => {
                     const targetId = btn.dataset.id;
                     btn.disabled = true;
                     btn.textContent = 'Mengajak…';
                     try {
                         const res = await api('/api/radar/request', { method: 'POST', body: JSON.stringify({ target_id: targetId }) });
                         radarState.outgoingId = res.request_id;
                         const alert = document.querySelector('#radar-outgoing-alert');
                         if (alert) alert.classList.remove('hidden');
                     } catch (err) {
                         showError(err);
                         btn.disabled = false;
                         btn.textContent = 'Ajak Foto';
                     }
                 };
             });
         } catch (err) {
             showError(err);
         }
     };

     const checkRadarInbox = async () => {
         try {
             const inbox = await api('/api/radar/inbox');
             const incoming = inbox.incoming;
             const outgoing = inbox.outgoing;

             // Handle outgoing status
             const outAlert = document.querySelector('#radar-outgoing-alert');
             if (outgoing && outgoing.status === 'pending') {
                 if (outAlert) outAlert.classList.remove('hidden');
                 radarState.outgoingId = outgoing.request_id;
             } else if (outgoing && outgoing.status === 'accepted' && outgoing.room_token) {
                 if (outAlert) outAlert.classList.add('hidden');
                 clearInterval(radarState.poll);
                 window.location.href = `/duo/${outgoing.room_token}`;
                 return;
             } else {
                 if (outAlert) outAlert.classList.add('hidden');
                 radarState.outgoingId = null;
             }

             // Handle incoming modal
             const inModal = document.querySelector('#radar-incoming-modal');
             if (incoming && !radarState.blockedIds.includes(incoming.requester_id)) {
                 radarState.incomingId = incoming.request_id;
                 radarState.incomingRequesterId = incoming.requester_id;
                 const nameEl = document.querySelector('#incoming-name');
                 const tagsEl = document.querySelector('#incoming-interests');
                 const timerEl = document.querySelector('#incoming-timer');
                 if (nameEl) nameEl.textContent = incoming.display_name;
                 if (tagsEl) tagsEl.textContent = (incoming.interests || []).join(' · ');
                 if (timerEl) timerEl.textContent = incoming.expires_in;
                 if (inModal) inModal.classList.remove('hidden');
             } else {
                 if (inModal) inModal.classList.add('hidden');
                 radarState.incomingId = null;
                 radarState.incomingRequesterId = null;
             }
         } catch {}
     };

     document.querySelector('#cancel-request-btn')?.addEventListener('click', async () => {
         if (!radarState.outgoingId) return;
         try {
             await api('/api/radar/cancel', { method: 'POST', body: JSON.stringify({ request_id: radarState.outgoingId }) });
             radarState.outgoingId = null;
             document.querySelector('#radar-outgoing-alert')?.classList.add('hidden');
         } catch (err) {
             showError(err);
         }
     });

     document.querySelector('#accept-match-btn')?.addEventListener('click', async () => {
         if (!radarState.incomingId) return;
         const btn = document.querySelector('#accept-match-btn');
         if (btn) { btn.disabled = true; btn.textContent = 'Menghubungkan…'; }
         try {
             const res = await api('/api/radar/respond', { method: 'POST', body: JSON.stringify({ request_id: radarState.incomingId, action: 'accept' }) });
             clearInterval(radarState.poll);
             window.location.href = res.url || `/duo/${res.room_token}`;
         } catch (err) {
             showError(err);
             if (btn) { btn.disabled = false; btn.textContent = 'Setuju & Masuk Duo →'; }
         }
     });

     document.querySelector('#decline-match-btn')?.addEventListener('click', async () => {
         if (!radarState.incomingId) return;
         try {
             await api('/api/radar/respond', { method: 'POST', body: JSON.stringify({ request_id: radarState.incomingId, action: 'decline' }) });
             document.querySelector('#radar-incoming-modal')?.classList.add('hidden');
             radarState.incomingId = null;
         } catch (err) {
             showError(err);
         }
     });

     document.querySelector('#block-match-btn')?.addEventListener('click', async () => {
         if (radarState.incomingRequesterId) {
             radarState.blockedIds.push(radarState.incomingRequesterId);
             sessionStorage.setItem('arvella_blocked', JSON.stringify(radarState.blockedIds));
         }
         if (radarState.incomingId) {
             await api('/api/radar/respond', { method: 'POST', body: JSON.stringify({ request_id: radarState.incomingId, action: 'decline' }) }).catch(() => {});
         }
         document.querySelector('#radar-incoming-modal')?.classList.add('hidden');
         radarState.incomingId = null;
         loadRadarCandidates().catch(showError);
     });

     document.querySelector('#refresh-radar-btn')?.addEventListener('click', () => loadRadarCandidates().catch(showError)); document.querySelector('#skip-radar-btn')?.addEventListener('click', () => { clearInterval(radarState.poll); step('result'); }); document.querySelector('#match-btn')?.addEventListener('click', async () => { const ids = [...document.querySelectorAll('.tag.selected')].map((button) => Number(button.dataset.tag)); if (!ids.length) return showError(new Error('Pilih minimal 1 interest.')); try { await api(`/api/sessions/${sessionId}/interests`, { method: 'POST', body: JSON.stringify({ tag_ids: ids }) }); if (mode === 'match' || mode === 'radar_match') { step('radar'); await loadRadarCandidates(); clearInterval(radarState.poll); radarState.poll = setInterval(checkRadarInbox, 2000); await checkRadarInbox(); return; } step('result'); } catch (error) { showError(error); } });
    const pollPrintStatus = async () => { try { const jobs = await api(`/api/sessions/${sessionId}/print-status`); const latest = jobs[0]; if (!latest) return; const labels = { queued: 'Menunggu operator.', printing: 'Sedang dicetak.', done: 'Selesai dicetak ✓', failed: 'Cetak gagal. Hubungi operator.' }; document.querySelector('#print-status').textContent = labels[latest.status] || latest.status; if (!['done', 'failed'].includes(latest.status)) setTimeout(pollPrintStatus, 3000); } catch (error) { showError(error); } };
    document.querySelector('#print-btn')?.addEventListener('click', async () => { const button = document.querySelector('#print-btn'); try { button.disabled = true; button.textContent = 'Mengirim ke printer…'; const keyName = `arvella_print_key_${sessionId}`; const key = sessionStorage.getItem(keyName) || (crypto.randomUUID?.() || `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`).replace(/[^A-Za-z0-9_-]/g, '').slice(0, 100); sessionStorage.setItem(keyName, key); const data = await api(`/api/sessions/${sessionId}/print`, { method: 'POST', headers: { 'Idempotency-Key': key }, body: JSON.stringify({ bluetooth_supported: 'bluetooth' in navigator }) }); document.querySelector('#print-status').textContent = data.fallback ? 'Masuk antrean. Tunjukkan kode ke stasiun cetak.' : 'Masuk antrean cetak.'; button.textContent = 'Terkirim ✓'; pollPrintStatus(); } catch (error) { button.disabled = false; button.textContent = 'Cetak foto'; showError(error); } });
    document.querySelector('#delete-session')?.addEventListener('click', async () => { if (!confirm('Hapus foto dan semua data sesi ini?')) return; try { await api(`/api/sessions/${sessionId}`, { method: 'DELETE' }); stream?.getTracks().forEach((track) => track.stop()); sessionStorage.removeItem('arvella_session'); sessionStorage.removeItem(`arvella_print_key_${sessionId}`); window.location.href = eventCode === 'demo' ? '/start' : `/event/${eventCode}`; } catch (error) { showError(error); } });
}

function renderDashboardPanel(data) {
    const panel = document.querySelector('#dashboard-panel');
    const page = window.ARVELLA_DASHBOARD_PAGE;
    if (!panel) return;
    if (page === 'radar') panel.innerHTML = `<div class="grid gap-4 sm:grid-cols-3"><div class="border border-[#e3d8c8] p-4"><small>Guests</small><strong class="mt-2 block text-3xl">${esc(data.guests)}</strong></div><div class="border border-[#e3d8c8] p-4"><small>Matches</small><strong class="mt-2 block text-3xl">${esc(data.matches)}</strong></div><div class="border border-[#e3d8c8] p-4"><small>Print queue</small><strong class="mt-2 block text-3xl">${esc(data.queued_prints)}</strong></div></div><p class="mt-4 text-sm text-slate-500">Radar memperbarui otomatis setiap 5 detik.</p>`;
    if (page === 'analytics') { const a = data.analytics || {}; panel.innerHTML = `<div class="grid gap-4 sm:grid-cols-3"><div class="border border-[#e3d8c8] p-4"><small>Strip selesai hari ini</small><strong class="mt-2 block text-3xl">${esc(a.strip_completed || 0)}</strong></div><div class="border border-[#e3d8c8] p-4"><small>Match terbentuk hari ini</small><strong class="mt-2 block text-3xl">${esc(a.match_formed || 0)}</strong></div><div class="border border-[#e3d8c8] p-4"><small>Strip diunduh hari ini</small><strong class="mt-2 block text-3xl">${esc(a.strip_downloaded || 0)}</strong></div></div><p class="mt-4 text-sm text-slate-500">Penghitung agregat anonim harian, tanpa data pribadi.</p><div class="mt-4">${(data.frames || []).map((frame) => `<div class="flex justify-between border-b py-2"><span>${esc(frame.name)}${frame.sponsor_name ? ` · ${esc(frame.sponsor_name)}` : ''}</span><b>${esc(frame.usage_count)}</b></div>`).join('')}</div>`; }
}
if (window.ARVELLA_DASHBOARD) {
    const loadMetrics = () => api(`/api/events/${window.ARVELLA_DASHBOARD}/metrics`).then((data) => { document.querySelector('#dashboard-event').textContent = data.event.name; Object.entries(data).forEach(([key, value]) => document.querySelector(`#metric-${key}`) && (document.querySelector(`#metric-${key}`).textContent = Array.isArray(value) ? value.length : value !== null && typeof value === 'object' ? '' : value)); if (document.querySelector('#frame-metrics')) document.querySelector('#frame-metrics').innerHTML = (data.frames || []).map((frame) => `<div class="flex justify-between border-b py-2"><span>${esc(frame.name)}${frame.sponsor_name ? ` · ${esc(frame.sponsor_name)}` : ''}</span><b>${esc(frame.usage_count)}</b></div>`).join(''); renderDashboardPanel(data); }).catch(showError);
    loadMetrics(); api(`/api/events/${window.ARVELLA_DASHBOARD}/qr`).then(async (data) => { const image = await QRCode.toDataURL(data.url, { width: 600, margin: 2 }); const svg = await QRCode.toString(data.url, { type: 'svg' }); document.querySelector('#event-qr-image').src = image; document.querySelector('#event-qr-url').textContent = data.url; const png = document.querySelector('#event-qr-png'); if (png) { png.href = image; png.download = `qr-${data.event_code}.png`; } const svgLink = document.querySelector('#event-qr-svg'); if (svgLink) { svgLink.href = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' })); svgLink.download = `qr-${data.event_code}.svg`; } document.querySelector('#event-qr').classList.remove('hidden'); }).catch(showError); setInterval(loadMetrics, 5000);
    const panel = document.querySelector('#dashboard-panel');
    const code = window.ARVELLA_DASHBOARD;
    const csrf = document.querySelector('input[name="_token"]')?.value;
    const authed = (url, options = {}) => api(url, { ...options, headers: { ...(options.headers || {}), 'X-CSRF-TOKEN': csrf } });
    const note = (form, message) => { let el = form.querySelector('.form-note'); if (!el) { el = document.createElement('p'); el.className = 'form-note text-sm'; form.append(el); } el.textContent = message; };
    if (panel && window.ARVELLA_DASHBOARD_PAGE === 'settings') {
        panel.innerHTML = `<form id="event-form" class="grid gap-4"><input name="name" class="border border-[#e3d8c8] bg-[#faf7f2] p-3" placeholder="Nama event" required><select name="status" class="border border-[#e3d8c8] bg-[#faf7f2] p-3"><option value="draft">Draft</option><option value="live">Live</option><option value="ended">Ended</option><option value="archived">Archived</option></select><label class="flex items-center gap-2 text-sm font-bold"><input name="live_match_enabled" type="checkbox"> Live match aktif</label><fieldset class="grid gap-2 border border-[#e3d8c8] p-3"><legend class="px-1 text-sm font-bold">Mode event</legend><label class="flex items-center gap-2 text-sm"><input name="enable_single" type="checkbox"> Single Mode</label><label class="flex items-center gap-2 text-sm"><input name="enable_invite" type="checkbox"> Duo Invite Link</label><label class="flex items-center gap-2 text-sm"><input name="enable_radar" type="checkbox"> Event Radar Matching</label></fieldset><label class="text-sm font-bold">Mulai<input name="starts_at" type="datetime-local" class="mt-2 w-full border border-[#e3d8c8] bg-[#faf7f2] p-3"></label><label class="text-sm font-bold">Selesai<input name="ends_at" type="datetime-local" class="mt-2 w-full border border-[#e3d8c8] bg-[#faf7f2] p-3"></label><input name="print_limit_per_guest" type="number" min="1" max="10" value="1" class="border border-[#e3d8c8] p-3" required><input name="retention_days" type="number" min="1" max="365" value="7" class="border border-[#e3d8c8] bg-[#faf7f2] p-3" required><button class="bg-[#8c3b1e] p-3 font-bold text-white">Simpan event</button></form>`;
        const localTime = (value) => value ? String(value).slice(0, 16) : '';
        api(`/api/events/${code}/metrics`).then((data) => { const form = document.querySelector('#event-form'); const event = data.event; form.name.value = event.name; form.status.value = event.status; form.live_match_enabled.checked = Boolean(event.live_match_enabled); form.enable_single.checked = event.enable_single !== false; form.enable_invite.checked = event.enable_invite !== false; form.enable_radar.checked = event.enable_radar !== false; form.starts_at.value = localTime(event.starts_at); form.ends_at.value = localTime(event.ends_at); form.print_limit_per_guest.value = event.print_limit_per_guest; form.retention_days.value = event.retention_days; });
        document.querySelector('#event-form').onsubmit = async (e) => { e.preventDefault(); const form = e.target; const body = Object.fromEntries(new FormData(form)); body.print_limit_per_guest = Number(body.print_limit_per_guest); body.retention_days = Number(body.retention_days); body.live_match_enabled = form.live_match_enabled.checked; body.enable_single = form.enable_single.checked; body.enable_invite = form.enable_invite.checked; body.enable_radar = form.enable_radar.checked; body.starts_at = form.starts_at.value || null; body.ends_at = form.ends_at.value || null; try { await authed(`/api/events/${code}`, { method: 'PUT', body: JSON.stringify(body) }); note(form, 'Event tersimpan.'); loadMetrics(); } catch (err) { note(form, err.message); } };
    }
    if (panel && window.ARVELLA_DASHBOARD_PAGE === 'booths') { panel.innerHTML = `<form id="booth-form" class="flex gap-2"><input name="name" class="min-w-0 flex-1 border border-[#e3d8c8] p-3" placeholder="Nama booth" required><button class="bg-[#8c3b1e] px-4 font-bold text-white">Tambah</button></form><div id="booth-list" class="mt-6 grid gap-3"></div>`; const load = () => api(`/api/events/${window.ARVELLA_DASHBOARD}/booths`).then((rows) => { const list = document.querySelector('#booth-list'); list.innerHTML = rows.map((row) => `<div class="border-b border-[#e3d8c8] py-3"><b>${esc(row.name)}</b><br><small>${esc(row.qr_code)}</small><br><a class="text-[#8c3b1e] underline" href="${esc(row.url || `/event/${window.ARVELLA_DASHBOARD}?booth=${row.qr_code}`)}" target="_blank" rel="noopener">Buka booth</a> <button type="button" class="booth-delete text-sm font-bold text-red-700" data-id="${esc(row.id)}">Hapus</button></div>`).join(''); list.querySelectorAll('.booth-delete').forEach((button) => button.onclick = async () => { if (!confirm('Hapus booth ini?')) return; try { await authed(`/api/events/${window.ARVELLA_DASHBOARD}/booths/${button.dataset.id}`, { method: 'DELETE' }); load(); } catch (err) { note(document.querySelector('#booth-form'), err.message); } }); }); load(); document.querySelector('#booth-form').onsubmit = async (e) => { e.preventDefault(); await api(`/api/events/${window.ARVELLA_DASHBOARD}/booths`, { method: 'POST', body: JSON.stringify({ name: new FormData(e.target).get('name') }) }); e.target.reset(); load(); }; }
    if (panel && window.ARVELLA_DASHBOARD_PAGE === 'tags') {
        panel.innerHTML = `<form id="tag-form" class="flex gap-2"><input name="tag_name" class="min-w-0 flex-1 border border-[#e3d8c8] p-3" placeholder="Interest tag" required maxlength="40"><button class="bg-[#8c3b1e] px-4 font-bold text-white">Tambah tag</button></form><div id="tag-list" class="mt-6 grid gap-2"></div>`;
        const loadTags = () => api(`/api/events/${code}`).then((data) => { const list = document.querySelector('#tag-list'); list.replaceChildren(); data.tags.forEach((tag) => { const row = document.createElement('div'); row.className = 'flex items-center justify-between border-b border-[#e3d8c8] py-2'; const name = document.createElement('span'); name.textContent = tag.tag_name; const del = document.createElement('button'); del.type = 'button'; del.className = 'text-sm font-bold text-red-700'; del.textContent = 'Hapus'; del.onclick = async () => { try { await authed(`/api/events/${code}/tags/${tag.id}`, { method: 'DELETE' }); loadTags(); } catch (err) { note(document.querySelector('#tag-form'), err.message); } }; row.append(name, del); list.append(row); }); });
        loadTags();
        document.querySelector('#tag-form').onsubmit = async (e) => { e.preventDefault(); try { await authed(`/api/events/${code}/tags`, { method: 'POST', body: JSON.stringify({ tag_name: new FormData(e.target).get('tag_name') }) }); e.target.reset(); loadTags(); } catch (err) { note(e.target, err.message); } };
    }
    if (panel && window.ARVELLA_DASHBOARD_PAGE === 'frames') {
        panel.innerHTML = `<form id="frame-form" class="grid gap-4"><p class="text-slate-500">Upload frame PNG transparan maksimal 5 MB, sisi terpanjang 600–4000 px.</p><input name="name" class="border border-[#e3d8c8] p-3" placeholder="Nama frame" maxlength="80"><input name="sponsor_name" class="border border-[#e3d8c8] p-3" placeholder="Sponsor" maxlength="100"><input name="frame" type="file" accept="image/png" required><button class="bg-[#8c3b1e] p-3 font-bold text-white">Upload frame</button></form><form id="sponsor-form" class="mt-6 grid gap-3 border-t border-[#e3d8c8] pt-4"><p class="text-slate-500">Logo sponsor PNG/WebP maksimal 2 MB.</p><input name="logo" type="file" accept="image/png,image/webp" required><button class="bg-[#8c3b1e] p-3 font-bold text-white">Upload logo sponsor</button></form><div id="frame-list" class="mt-6 grid gap-2"></div>`;
        const loadFrames = () => api(`/api/events/${code}/frames`).then((rows) => { const list = document.querySelector('#frame-list'); list.innerHTML = rows.length ? rows.map((frame) => `<div class="flex items-center justify-between border-b border-[#e3d8c8] py-2"><span>${esc(frame.name)}${frame.sponsor_name ? ` · ${esc(frame.sponsor_name)}` : ''} <small class="text-slate-500">(${esc(frame.usage_count)})</small></span><span class="flex gap-2"><button type="button" class="frame-toggle text-sm font-bold" data-id="${esc(frame.id)}">${frame.is_active ? 'Nonaktifkan' : 'Aktifkan'}</button><button type="button" class="frame-delete text-sm font-bold text-red-700" data-id="${esc(frame.id)}">Hapus</button></span></div>`).join('') : '<p class="text-sm text-slate-500">Belum ada frame.</p>'; list.querySelectorAll('.frame-toggle').forEach((button) => button.onclick = async () => { try { await authed(`/api/events/${code}/frames/${button.dataset.id}/toggle`, { method: 'POST' }); loadFrames(); } catch (err) { note(document.querySelector('#frame-form'), err.message); } }); list.querySelectorAll('.frame-delete').forEach((button) => button.onclick = async () => { if (!confirm('Hapus frame ini?')) return; try { await authed(`/api/events/${code}/frames/${button.dataset.id}`, { method: 'DELETE' }); loadFrames(); } catch (err) { note(document.querySelector('#frame-form'), err.message); } }); }); loadFrames();
        document.querySelector('#frame-form').onsubmit = async (e) => { e.preventDefault(); const body = new FormData(e.target); try { await authed(`/api/events/${code}/frame`, { method: 'POST', body }); note(e.target, 'Frame terunggah.'); e.target.reset(); loadFrames(); } catch (err) { note(e.target, err.message); } };
        document.querySelector('#sponsor-form').onsubmit = async (e) => { e.preventDefault(); try { await authed(`/api/events/${code}/sponsor-logo`, { method: 'POST', body: new FormData(e.target) }); note(e.target, 'Logo sponsor terunggah.'); e.target.reset(); } catch (err) { note(e.target, err.message); } };
    }
}


