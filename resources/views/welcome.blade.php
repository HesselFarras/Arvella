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
  <section class="memory-stage" aria-label="Pratinjau photo strip">
    <span class="sparkle sparkle-left">✦</span><span class="sparkle sparkle-right">✦</span><span class="stamp">souvenir<br><i>for later</i></span>
    <div class="strip strip-one"><div class="memory m1"></div><div class="memory m2"></div><div class="memory m3"></div><div class="memory m4"></div><b>Arvella</b></div>
    <div class="strip strip-two"><div class="memory m5"></div><div class="memory m6"></div><div class="memory m7"></div><div class="memory m8"></div><b>Arvella</b></div>
  </section>
  <nav class="landing-actions" aria-label="Pilihan mulai"><a class="action-primary" href="{{ url('/start') }}">Mulai dari kamera</a><a class="action-secondary" href="{{ url('/duo') }}">Buat ruang duo</a><a class="action-link" href="{{ url('/how-it-works') }}">Bagaimana cara kerjanya?</a></nav>
</main>
<footer class="landing-footer">ARVELLA ATELIER · MOMENTS MADE TO MEET</footer>
</body>
</html>
