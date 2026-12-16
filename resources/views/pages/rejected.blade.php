@extends('layouts.app')
@section('title', 'Đơn bị từ chối')
@section('content')
<p class="hint">Đơn thiếu tồn ở bất kỳ dòng nào bị từ chối cả đơn và không trừ tồn.</p>
<div class="table-wrap">
<table>
    <thead><tr><th>Thời gian đặt</th><th>Mã đơn</th><th>Kênh</th><th>Kho</th><th>Sản phẩm trong đơn</th><th>Lý do</th></tr></thead>
    <tbody>
    @forelse ($orders as $order)
        @php($short = array_column($order->shortages, 'sku'))
        <tr class="is-rejected">
            <td class="nowrap">{{ $order->ordered_at->format('d/m/Y H:i') }}</td>
            <td class="code">{{ $order->external_id }}</td>
            <td class="nowrap">{{ \App\Models\Order::CHANNELS[$order->channel] }}</td>
            <td class="nowrap">{{ $warehouses[$order->warehouse] }}</td>
            <td class="items">
                @foreach ($order->items as $item)
                    <span @class(['nowrap', 'short' => in_array($item->sku, $short)])>{{ $item->sku }} × {{ $item->qty }}</span>@if (! $loop->last), @endif
                @endforeach
            </td>
            <td class="reason">
                @foreach ($order->shortages as $shortage)
                    <div>{{ $shortage['sku'] }}: cần {{ $shortage['need'] }}, còn {{ $shortage['available'] }}</div>
                @endforeach
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Không có đơn nào bị từ chối.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $orders->links() }}

@if ($invalid->isNotEmpty())
    <h2>Lượt gửi không đọc được</h2>
    <div class="table-wrap">
    <table>
        <thead><tr><th>Lúc nạp</th><th>Kênh</th><th>Mã đơn</th><th>Lỗi</th></tr></thead>
        <tbody>
        @foreach ($invalid as $row)
            <tr>
                <td class="nowrap">{{ \Carbon\CarbonImmutable::parse($row->created_at)->format('d/m/Y H:i') }}</td>
                <td>{{ \App\Models\Order::CHANNELS[$row->channel] }}</td>
                <td>{{ $row->external_id ?? '–' }}</td>
                <td>{{ $row->reason }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
@endif
@endsection
