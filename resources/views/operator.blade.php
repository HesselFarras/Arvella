<!doctype html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">@vite(['resources/css/app.css','resources/js/app.js','resources/js/bluetooth-printer.js'])<title>Print Operator — Arvella</title></head>
<body class="min-h-screen bg-[#fcf9f3] text-[#241e1a]"><main class="mx-auto max-w-3xl px-5 py-8"><header class="flex items-center justify-between border-b border-[#e3d8c8] pb-5"><a href="/" class="font-serif text-3xl text-[#6e2509]">Arvella</a><form method="POST" action="/logout">@csrf<button class="font-bold text-[#8c3b1e]">Keluar</button></form></header><section class="py-10"><p class="text-xs font-bold uppercase tracking-[.2em] text-[#8c3b1e]">Print station</p><h1 class="mt-2 font-serif text-5xl text-[#6e2509]">Antrean cetak</h1><div class="mt-8 flex gap-2"><input id="event-code" class="min-w-0 flex-1 border border-[#e3d8c8] bg-white p-3 uppercase" placeholder="Kode event"><button id="load" class="bg-[#8c3b1e] px-5 font-bold text-white">Muat</button></div><p id="error" class="mt-4 hidden text-red-700"></p><div id="queue" class="mt-6 grid gap-3"></div></section></main><script>
const csrf = document.querySelector('input[name="_token"]').value;
const api = (url, options = {}) => fetch(url, { headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, ...options }).then(async (r) => { const d = await r.json(); if (!r.ok) throw Error(d.message || 'Request gagal'); return d; });
const error = document.querySelector('#error');
const queue = document.querySelector('#queue');
const btn = (className, label, id) => { const el = document.createElement('button'); el.className = className; el.textContent = label; el.dataset.id = id; return el; };
let code = '';
const load = async () => {
    try {
        const jobs = await api(`/api/events/${encodeURIComponent(code)}/print-queue`);
        queue.replaceChildren();
        jobs.forEach((job) => {
            const el = document.createElement('article');
            el.className = 'border border-[#e3d8c8] bg-white p-5';
            if (job.photo_url && /^https?:\/\//.test(job.photo_url)) {
                const img = document.createElement('img');
                img.src = job.photo_url;
                img.alt = 'Foto antrean';
                img.className = 'mb-4 aspect-square w-32 object-cover';
                el.append(img);
            }
            const title = document.createElement('b');
            title.textContent = job.id;
            const meta = document.createElement('p');
            meta.className = 'mt-2 text-sm';
            meta.textContent = `Status: ${job.status} · Percobaan: ${job.attempts}`;
            el.append(title, meta);
            if (job.error_message) {
                const note = document.createElement('p');
                note.className = 'mt-2 text-sm text-red-700';
                note.textContent = job.error_message;
                el.append(note);
            }
            const actions = document.createElement('div');
            actions.className = 'mt-4 flex gap-2';
            if (job.status === 'queued') actions.append(btn('claim bg-[#8c3b1e] px-4 py-2 font-bold text-white', 'Ambil job', job.id));
            if (job.status === 'printing') {
                const print = document.createElement('button');
                print.className = 'print bg-[#8c3b1e] px-4 py-2 font-bold text-white';
                print.textContent = 'Cetak browser';
                print.dataset.url = job.photo_url || '';
                const bluetooth = document.createElement('button');
                bluetooth.className = 'bluetooth border border-[#8c3b1e] px-4 py-2 font-bold text-[#8c3b1e]';
                bluetooth.textContent = 'Hubungkan Bluetooth';
                actions.append(print, bluetooth, btn('done bg-emerald-800 px-4 py-2 font-bold text-white', 'Selesai', job.id), btn('failed border border-red-700 px-4 py-2 font-bold text-red-700', 'Gagal', job.id));
            }
            el.append(actions);
            queue.append(el);
        });
        error.classList.add('hidden');
    } catch (e) { error.textContent = e.message; error.classList.remove('hidden'); }
};
document.querySelector('#load').onclick = () => { code = document.querySelector('#event-code').value.trim(); if (code) load(); };
queue.onclick = async (e) => {
    const target = e.target;
    if (target.matches('.print')) {
        if (!/^https?:\/\//.test(target.dataset.url || '')) return;
        const win = window.open('', '_blank');
        const img = win.document.createElement('img');
        img.src = target.dataset.url;
        img.style.maxWidth = '100%';
        img.onload = () => win.print();
        win.document.body.append(img);
        return;
    }
    if (target.matches('.bluetooth')) { try { const response = await fetch(target.closest('[data-job]')?.dataset.url || target.previousElementSibling?.dataset.url); const bytes = new Uint8Array(await response.arrayBuffer()); await window.ArvellaBluetooth.printEscPos(bytes); alert('Data foto terkirim ke printer.'); } catch (err) { alert(err.message); } return; }
    if (!target.matches('.claim,.done,.failed')) return;
    try {
        const id = target.dataset.id;
        if (target.matches('.claim')) await api(`/api/print-jobs/${id}/claim`, { method: 'POST' });
        if (target.matches('.done')) await api(`/api/print-jobs/${id}/done`, { method: 'POST' });
        if (target.matches('.failed')) { const reason = prompt('Alasan gagal cetak:'); if (!reason) return; await api(`/api/print-jobs/${id}/failed`, { method: 'POST', body: JSON.stringify({ error_message: reason }) }); }
        await load();
    } catch (err) { error.textContent = err.message; error.classList.remove('hidden'); }
};
</script></body></html>
