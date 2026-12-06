<!doctype html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">@vite(['resources/css/app.css','resources/js/app.js'])<title>Reports — Arvella</title></head><body class="min-h-screen bg-[#fcf9f3] text-[#241e1a]"><main class="mx-auto max-w-4xl px-5 py-8"><h1 class="font-serif text-5xl text-[#6e2509]">Duo reports</h1><div id="reports" class="mt-8 grid gap-3">Memuat...</div></main><script>
const box = document.querySelector('#reports');
const text = (tag, value, className) => { const el = document.createElement(tag); if (className) el.className = className; el.textContent = value; return el; };
fetch('/api/reports', { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((rows) => {
    box.replaceChildren();
    if (!Array.isArray(rows) || !rows.length) { box.append(text('p', 'Belum ada laporan.')); return; }
    rows.forEach((row) => {
        const article = document.createElement('article');
        article.className = 'border border-[#e3d8c8] bg-white p-5';
        article.append(text('b', row.room_token || ''), text('p', row.reason || '', 'mt-2'), text('small', `${row.reporter_name || 'Anonymous'} · ${row.created_at || ''}`));
        box.append(article);
    });
}).catch(() => { box.replaceChildren(text('p', 'Laporan gagal dimuat.')); });
</script></body></html>
