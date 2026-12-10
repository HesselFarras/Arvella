<!doctype html>
<html lang="id">
<head><link rel="manifest" href="/manifest.webmanifest"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">@vite(['resources/css/app.css','resources/js/app.js'])<title>Organizer — Arvella</title></head>
<body class="min-h-screen bg-[#fcf9f3] text-[#241e1a]">
<main class="mx-auto max-w-3xl px-5 py-8">
<header class="flex items-center justify-between border-b border-[#e3d8c8] pb-5">
<a href="/" class="font-serif text-3xl text-[#6e2509]">Arvella</a>
<form method="POST" action="/logout">@csrf<button class="text-sm font-bold text-[#8c3b1e]">Keluar</button></form>
</header>
<section class="py-10">
<p class="text-xs font-bold uppercase tracking-[.2em] text-[#8c3b1e]">Organizer</p>
<h1 class="mt-2 font-serif text-5xl text-[#6e2509]">Buat event baru</h1>
<form id="event-form" class="mt-8 border border-[#e3d8c8] bg-[#fffdf9] p-6">
<label class="block text-sm font-bold">Nama event<input name="name" required maxlength="120" class="mt-2 w-full border border-[#e3d8c8] p-3"></label>
<label class="mt-4 block text-sm font-bold">Kode event<input name="event_code" required minlength="3" maxlength="40" pattern="[A-Za-z0-9_-]+" class="mt-2 w-full border border-[#e3d8c8] p-3 uppercase" placeholder="TECHFEST27"></label>
<p id="event-error" class="mt-4 hidden text-sm text-red-700"></p>
<button class="mt-6 bg-[#8c3b1e] px-5 py-3 font-bold text-white">Buat event</button>
</form>
<div id="event-result" class="mt-6 hidden border border-[#c28b38] bg-[#fffdf9] p-5"></div>
<section class="mt-12">
<p class="text-xs font-bold uppercase tracking-[.2em] text-[#8c3b1e]">Event kamu</p>
<div id="event-list" class="mt-4 grid gap-3"><p class="text-sm text-slate-500">Memuat...</p></div>
</section>
</section>
</main>
<script>
const csrf = document.querySelector('input[name="_token"]').value;
const eventList = document.querySelector('#event-list');
const loadEvents = async () => { try { const response = await fetch('/api/events', { headers: { Accept: 'application/json' } }); const rows = await response.json(); if (!response.ok) throw new Error(rows.message || 'Gagal memuat event.'); if (!Array.isArray(rows) || !rows.length) { eventList.innerHTML = '<p class="text-sm text-slate-500">Belum ada event.</p>'; return; } eventList.replaceChildren(); rows.forEach((row) => { const box = document.createElement('article'); box.className = 'border border-[#e3d8c8] bg-[#fffdf9] p-5'; const title = document.createElement('b'); title.textContent = `${row.name} · ${row.event_code}`; const status = document.createElement('small'); status.className = 'ml-2 text-[#63574e]'; status.textContent = row.status; const links = document.createElement('div'); links.className = 'mt-3 flex flex-wrap gap-3 text-sm font-bold'; [['dashboard', 'Dashboard'], ['settings', 'Settings'], ['booths', 'Booths'], ['radar', 'Radar']].forEach(([page, label]) => { const link = document.createElement('a'); link.className = 'text-[#8c3b1e] underline'; link.href = page === 'dashboard' ? `/dashboard/${row.event_code}` : `/dashboard/${row.event_code}/${page}`; link.textContent = label; links.append(link); }); box.append(title, status, links); eventList.append(box); }); } catch (error) { eventList.replaceChildren(); const message = document.createElement('p'); message.className = 'text-sm text-red-700'; message.textContent = error.message; eventList.append(message); } };
loadEvents();
document.querySelector('#event-form').addEventListener('submit', async (event) => { event.preventDefault(); const error = document.querySelector('#event-error'); const result = document.querySelector('#event-result'); error.classList.add('hidden'); try { const response = await fetch('/api/events', { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(Object.fromEntries(new FormData(event.target))) }); const data = await response.json(); if (!response.ok) throw new Error(data.message || Object.values(data.errors || {})[0]?.[0] || 'Event gagal dibuat.'); result.replaceChildren(); const text = document.createElement('span'); text.textContent = `Event ${data.event_code} berhasil dibuat. `; const link = document.createElement('a'); link.className = 'font-bold text-[#8c3b1e]'; link.href = `/dashboard/${data.event_code}`; link.textContent = 'Buka dashboard →'; result.append(text, link); result.classList.remove('hidden'); event.target.reset(); loadEvents(); } catch (e) { error.textContent = e.message; error.classList.remove('hidden'); } });
</script>
</body>
</html>
