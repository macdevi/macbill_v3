<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.favicon')
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#030503">
<link rel="manifest" href="/manifest.webmanifest">
<title>Sesi dikunci | {{ config('app.name') }}</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#030503;color:#33ff66;font-family:'Courier New',Consolas,monospace}
.card{width:min(420px,92vw);padding:24px;border:1px solid #1f9e40;border-radius:8px;background:#0b0f0c;box-shadow:0 0 30px rgba(51,255,102,.15)}
h1{margin:0 0 8px;font-size:22px}
p{color:#1f9e40;line-height:1.5}
button{width:100%;margin-top:14px;padding:10px;border-radius:6px;font:inherit;font-weight:bold;cursor:pointer}
button.primary{background:#33ff66;border:1px solid #33ff66;color:#030503}
button.danger{background:transparent;border:1px solid #ff5555;color:#ff5555}
</style>
</head>
<body>
<main class="card">
  <h1>Sesi dikunci</h1>
  <p>Tidak ada aktivitas selama 10 menit. Lanjutkan sebagai <strong>{{ $user->username ?? $user->name }}</strong>?</p>
  <form method="POST" action="{{ route('lock.unlock') }}">
    @csrf
    <button type="submit" class="primary" autofocus>Masuk kembali</button>
  </form>
  <form method="POST" action="{{ route('logout') }}">
    @csrf
    <button type="submit" class="danger">Keluar</button>
  </form>
</main>
</body>
</html>
