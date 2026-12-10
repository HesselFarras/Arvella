<!doctype html>
<html lang="id">
<head><link rel="manifest" href="/manifest.webmanifest"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">@vite(['resources/css/app.css','resources/js/app.js'])<title>Login — Arvella</title></head>
<body class="min-h-screen bg-[#fcf9f3] text-[#241e1a]">
<main class="mx-auto flex min-h-screen max-w-md items-center px-5">
<form method="POST" action="/login" class="w-full border border-[#e3d8c8] bg-[#fffdf9] p-7 shadow-sm">
@csrf
<h1 class="font-serif text-4xl text-[#6e2509]">Organizer login</h1>
<p class="mt-2 text-sm text-[#63574e]">Masuk untuk mengelola event Arvella.</p>
<label class="mt-7 block text-sm font-bold">Email<input name="email" type="email" value="{{ old('email') }}" required autofocus class="mt-2 w-full border border-[#e3d8c8] p-3"></label>
<label class="mt-4 block text-sm font-bold">Password<input name="password" type="password" required class="mt-2 w-full border border-[#e3d8c8] p-3"></label>
@if($errors->any())<p class="mt-4 text-sm text-red-700">{{ $errors->first() }}</p>@endif
<button class="mt-6 w-full bg-[#8c3b1e] p-3 font-bold text-white">Masuk</button>
</form>
</main>
</body>
</html>
