@extends('layouts.app')
@section('title', 'Đơn hàng')
@section('content')
<nav class="quick" aria-label="Lọc theo trạng thái">
    @foreach (['' => 'Tất cả'] + \App\Models\Order::STATUSES as $value => $text)
        <a class="{{ $value }}" href="{{ request()->fullUrlWithQuery(['status' => $value ?: null, 'page' => null]) }}" @if ((string) request('status') === $value) aria-current="true" @endif>{{ $text }}</a>
    @endforeach
</nav>
<form class="filters" method="get">
    @if (request('status')) <input type="hidden" name="status" value="{{ request('status') }}"> @endif
    <label>Mã đơn <input type="search" name="q" value="{{ request('q') }}" maxlength="50"></label>
    <label>Ngày đặt <input type="date" name="date" value="{{ request('date') }}" @class(['is-set' => request('date')])></label>
    @foreach (['channel' => ['Kênh', \App\Models\Order::CHANNELS], 'warehouse' => ['Kho', $warehouses]] as $field => [$label, $options])
        <label>{{ $label }}
            <select name="{{ $field }}" @class(['is-set' => request($field)])>
                <option value="">Tất cả</option>
                @foreach ($options as $value => $text)
                    <option value="{{ $value }}" @selected(request($field) === $value)>{{ $text }}</option>
                @endforeach
            </select>
        </label>
    @endforeach
    <button>Lọc</button>
    @if (request()->hasAny(['q', 'date', 'channel', 'warehouse', 'status'])) <a href="{{ route('orders') }}">Bỏ lọc</a> @endif
</form>
<div class="table-wrap">
<table>
    <thead><tr><th>Thời gian đặt</th><th>Mã đơn</th><th>Kênh</th><th>Kho</th><th>Sản phẩm</th><th class="num">Tổng tiền</th><th>Trạng thái</th></tr></thead>
    <tbody>
    @forelse ($orders as $order)
        <tr @class(['is-rejected' => $order->status === 'rejected'])>
            <td class="nowrap">{{ $order->ordered_at->format('d/m/Y H:i') }}</td>
            <td class="code">{{ $order->external_id }}</td>
            <td class="nowrap">{{ \App\Models\Order::CHANNELS[$order->channel] }}</td>
            <td class="nowrap">{{ $warehouses[$order->warehouse] }}</td>
            <td class="items">{{ $order->items->map(fn ($item) => "{$item->sku} × {$item->qty}")->join(', ') }}</td>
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
