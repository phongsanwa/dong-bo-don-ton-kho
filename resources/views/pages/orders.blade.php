@extends('layouts.app')
@section('title', 'Đơn hàng')
@section('content')
<form class="filters" method="get">
    <label>Mã đơn <input type="search" name="q" value="{{ request('q') }}" maxlength="50"></label>
    @foreach (['channel' => ['Kênh', \App\Models\Order::CHANNELS], 'warehouse' => ['Kho', $warehouses], 'status' => ['Trạng thái', \App\Models\Order::STATUSES]] as $field => [$label, $options])
        <label>{{ $label }}
            <select name="{{ $field }}">
                <option value="">Tất cả</option>
                @foreach ($options as $value => $text)
                    <option value="{{ $value }}" @selected(request($field) === $value)>{{ $text }}</option>
                @endforeach
            </select>
        </label>
    @endforeach
    <button>Lọc</button>
    @if (request()->hasAny(['q', 'channel', 'warehouse', 'status'])) <a href="{{ route('orders') }}">Bỏ lọc</a> @endif
</form>
<div class="table-wrap">
<table>
    <thead><tr><th>Thời gian đặt</th><th>Mã đơn</th><th>Kênh</th><th>Kho</th><th>Sản phẩm</th><th class="num">Tổng tiền</th><th>Trạng thái</th></tr></thead>
    <tbody>
    @forelse ($orders as $order)
        <tr>
            <td class="nowrap">{{ $order->ordered_at->format('d/m/Y H:i') }}</td>
            <td class="nowrap">{{ $order->external_id }}</td>
            <td>{{ \App\Models\Order::CHANNELS[$order->channel] }}</td>
            <td class="nowrap">{{ $warehouses[$order->warehouse] }}</td>
            <td>{{ $order->items->map(fn ($item) => "{$item->sku} × {$item->qty}")->join(', ') }}</td>
            <td class="num">{{ number_format($order->total, 0, ',', '.') }} ₫</td>
            <td class="nowrap">
                <span class="status {{ $order->status }}">{{ \App\Models\Order::STATUSES[$order->status] }}</span>
                @if ($order->closed_at) <small>{{ $order->closed_at->format('d/m/Y H:i') }}</small> @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Không có đơn phù hợp.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $orders->links() }}
@endsection
