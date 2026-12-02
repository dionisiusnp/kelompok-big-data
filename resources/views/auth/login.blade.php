<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Login Admin — Dashboard Pola Keluhan</title>
<style>
  body { margin:0; font-family: system-ui, sans-serif; background:#F6F5F1; color:#1F2421; display:flex; align-items:center; justify-content:center; min-height:100vh; }
  .card { background:#FFFFFF; border:1px solid #E5E3DD; border-radius:16px; padding:32px; width:320px; }
  label { display:block; font-size:13px; font-weight:600; margin-bottom:6px; }
  input { width:100%; padding:10px 12px; border:1px solid #E5E3DD; border-radius:8px; margin-bottom:14px; font-size:14px; }
  button { width:100%; padding:12px; border:none; border-radius:8px; background:#0F766E; color:#fff; font-weight:700; cursor:pointer; }
  .error { color:#991B1B; font-size:13px; margin-bottom:10px; }
</style>
</head>
<body>
  <div class="card">
    <h1 style="margin:0 0 20px; font-size:20px;">Login Admin</h1>

    @if($errors->any())
      <div class="error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('login.store') }}">
      @csrf
      <label for="email">Email</label>
      <input type="email" id="email" name="email" value="{{ old('email') }}" required>

      <label for="password">Password</label>
      <input type="password" id="password" name="password" required>

      <button type="submit">Masuk</button>
    </form>
  </div>
</body>
</html>
