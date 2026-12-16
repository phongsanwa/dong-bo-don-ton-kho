<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<header class="topbar">
    <strong class="brand">{{ config('app.name') }}</strong>
    <nav>
        @foreach (['inventory' => 'Tồn kho', 'orders' => 'Đơn hàng', 'rejected' => 'Đơn bị từ chối', 'skipped' => 'Sự kiện bị bỏ qua', 'alerts' => 'Cảnh báo', 'revenue' => 'Doanh thu'] as $name => $label)
            <a href="{{ route($name) }}" @if (request()->routeIs($name)) aria-current="page" @endif>
                {{ $label }}@if ($name === 'alerts' && $alertCount) <span class="count">{{ $alertCount }}</span>@endif
            </a>
        @endforeach
    </nav>
    <form method="post" action="{{ route('logout') }}">
        @csrf
        <button class="link">Đăng xuất</button>
    </form>
</header>
<main>
    <h1>@yield('title')</h1>
    @yield('content')
</main>
</body>
</html>
