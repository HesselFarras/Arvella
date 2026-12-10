<!doctype html><html lang="id"><head><link rel="manifest" href="/manifest.webmanifest"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">@vite(['resources/css/app.css','resources/js/app.js'])<title>Reports — Arvella</title></head><body class="min-h-screen bg-[#fcf9f3] text-[#241e1a]"><main class="mx-auto max-w-4xl px-5 py-8"><header class="flex items-center justify-between"><h1 class="font-serif text-5xl text-[#6e2509]">Duo reports</h1><a href="/organizer" class="text-sm font-bold text-[#8c3b1e]">Organizer →</a></header><div id="reports" class="mt-8 grid gap-3">Memuat...</div></main><script>
const box = document.querySelector('#reports');
const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
const text = (tag, value, className) => { const el = document.createElement(tag); if (className) el.className = className; el.textContent = value; return el; };
const load = () => fetch('/api/reports', { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((rows) => {
    box.replaceChildren();
    if (!Array.isArray(rows) || !rows.length) { box.append(text('p', 'Belum ada laporan.')); return; }
    rows.forEach((row) => {
        const article = document.createElement('article');
        article.className = 'border border-[#e3d8c8] bg-white p-5';
        const remove = text('button', 'Hapus laporan', 'mt-3 text-sm font-bold text-red-700');
        remove.type = 'button';
        remove.onclick = async () => { if (!confirm('Hapus laporan ini?')) return; const response = await fetch(`/api/reports/${row.id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }); if (response.ok) load(); else alert('Gagal menghapus laporan.'); };
        article.append(text('b', row.room_token || ''), text('p', row.reason || '', 'mt-2'), text('small', `${row.reporter_name || 'Anonymous'} · ${row.created_at || ''}`), remove);
        box.append(article);
    });
}).catch(() => { box.replaceChildren(text('p', 'Laporan gagal dimuat.')); });
load();
</script></body></html>
