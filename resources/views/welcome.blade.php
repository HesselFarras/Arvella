<!doctype html>
<html lang="id">
<head><link rel="manifest" href="/manifest.webmanifest">
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f4f3ef"><meta name="description" content="Arvella photo booth tanpa ribet.">@vite(['resources/css/app.css','resources/js/app.js'])<title>Arvella · Pembuka</title>
</head>
<body class="landing">
<header class="landing-header"><a class="wordmark" href="/">Arvella</a><span class="edition">EDISI DIGITAL · PHOTOBOOTH</span></header>
<main class="landing-main">
  <p class="eyebrow">SEBUAH KENANGAN, DALAM EMPAT BINGKAI</p>
  <h1>Pembuka<br><em>sebuah cerita.</em></h1>
  <p class="subtitle">Ambil foto. Temukan momen. Bawa pulang.</p>
  <div class="landing-badges" aria-label="Keunggulan"><span>Tanpa install aplikasi</span><span>Gratis untuk mulai</span><span>Privat by default</span></div>
  <section class="memory-stage" aria-label="Pratinjau photo strip">
    <span class="sparkle sparkle-left">✦</span><span class="sparkle sparkle-right">✦</span><span class="stamp">souvenir<br><i>for later</i></span>
    <div class="strip strip-one"><div class="memory m1"></div><div class="memory m2"></div><div class="memory m3"></div><div class="memory m4"></div><b>Arvella</b></div>
    <div class="strip strip-two"><div class="memory m5"></div><div class="memory m6"></div><div class="memory m7"></div><div class="memory m8"></div><b>Arvella</b></div>
  </section>
  <nav class="landing-actions" aria-label="Pilihan mulai"><a class="action-primary" href="{{ url('/start') }}">Mulai dari kamera</a><a class="action-secondary" href="{{ url('/duo') }}">Buat ruang duo</a><a class="action-link" href="{{ url('/how-it-works') }}">Bagaimana cara kerjanya?</a></nav>
  <section class="mode-grid" aria-label="Pilih pengalaman">
    <a class="mode-card mode-card-featured" href="{{ url('/duo') }}"><span class="mode-label">POPULAR - LIVE</span><h2>Duo Live</h2><p>Call dan pose bareng, dengan countdown yang sinkron.</p><strong>Mulai duo <span aria-hidden="true">↗</span></strong></a>
    <a class="mode-card" href="{{ url('/start') }}"><span class="mode-label">PORTRAIT</span><h2>Solo Mode</h2><p>Photo booth sederhana untuk satu momen terbaikmu.</p><strong>Ambil foto <span aria-hidden="true">↗</span></strong></a>
    <a class="mode-card" href="{{ url('/capture') }}"><span class="mode-label">SURPRISE</span><h2>Surprise Mode</h2><p>Ganti giliran, pose diam-diam, lalu lihat hasilnya bersama.</p><strong>Coba sekarang <span aria-hidden="true">↗</span></strong></a>
    <a class="mode-card" href="{{ url('/how-it-works') }}"><span class="mode-label">GALLERY</span><h2>Frames &amp; Stories</h2><p>Jelajahi cara kerja Arvella dan siapkan frame event-mu.</p><strong>Jelajahi <span aria-hidden="true">↗</span></strong></a>
  </section>
  <section class="landing-faq" aria-labelledby="faq-title"><p class="eyebrow">PERTANYAAN YANG SERING MUNCUL</p><h2 id="faq-title">Momen tidak perlu ribet.</h2><details><summary>Perlu install aplikasi?</summary><p>Tidak. Arvella berjalan langsung di browser dengan koneksi HTTPS.</p></details><details><summary>Apakah foto saya privat?</summary><p>Foto hanya diproses untuk sesi yang kamu mulai. Bagikan link Duo hanya ke orang yang kamu kenal.</p></details><details><summary>Bagaimana Duo bekerja?</summary><p>Buat room, bagikan link, izinkan kamera, lalu ambil foto bersama.</p></details></section>
</main>
<footer class="landing-footer">ARVELLA ATELIER · MOMENTS MADE TO MEET</footer>
</body>
</html>
