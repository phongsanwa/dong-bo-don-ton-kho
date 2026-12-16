<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body class="login-page">
<main class="login">
<div class="tag">
    <h1>{{ config('app.name') }}</h1>
    <form method="post" action="{{ route('login') }}">
        @csrf
        @if ($errors->any()) <p class="error" role="alert">{{ $errors->first() }}</p> @endif
        <label>Email <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
        <label>Mật khẩu <input type="password" name="password" autocomplete="current-password" required></label>
        <button>Đăng nhập</button>
    </form>
</div>
</main>
</body>
</html>
