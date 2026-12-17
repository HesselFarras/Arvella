<!doctype html><html lang="id"><head><link rel="manifest" href="/manifest.webmanifest"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">@vite(['resources/css/app.css','resources/js/app.js'])<title>Reports — Arvella</title></head><body class="admin-page"><main class="admin-shell admin-wide"><header class="admin-header"><h1 class="admin-title">Duo reports</h1><a href="/organizer" class="text-sm font-bold text-[#8c3b1e]">Organizer →</a></header><p id="reports-status" class="mt-4 text-sm text-slate-600" role="status" aria-live="polite">Memuat laporan...</p><div id="reports" class="mt-8 grid gap-3"></div></main><script>
const box = document.querySelector('#reports');
const status = document.querySelector('#reports-status');
const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
const text = (tag, value, className) => { const el = document.createElement(tag); if (className) el.className = className; el.textContent = value; return el; };
const load = async () => {
    status.textContent = 'Memuat laporan...';
    try {
        const response = await fetch('/api/reports', { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Laporan gagal dimuat. Periksa akses admin dan koneksi.');
        const rows = await response.json();
        box.replaceChildren();
        if (!Array.isArray(rows) || !rows.length) { status.textContent = 'Belum ada laporan.'; return; }
        status.textContent = `${rows.length} laporan dimuat.`;
    rows.forEach((row) => {
        const article = document.createElement('article');
        article.className = 'border border-[#e3d8c8] bg-white p-5';
        const remove = text('button', 'Hapus laporan', 'mt-3 text-sm font-bold text-red-700');
        remove.type = 'button';
        remove.onclick = async () => {
            if (!confirm('Hapus laporan ini?')) return;
            try {
                const response = await fetch(`/api/reports/${row.id}`, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
                if (!response.ok) throw new Error('Gagal menghapus laporan. Periksa akses admin dan koneksi.');
                await load();
            } catch (error) {
                status.textContent = error.message || 'Gagal menghapus laporan.';
            }
        };
        article.append(text('b', row.room_token || ''), text('p', row.reason || '', 'mt-2'), text('small', `${row.reporter_name || 'Anonymous'} · ${row.created_at || ''}`), remove);
        box.append(article);
    });
    } catch (error) {
        box.replaceChildren();
        status.textContent = error.message || 'Laporan gagal dimuat.';
    }
};
load();
</script></body></html>
