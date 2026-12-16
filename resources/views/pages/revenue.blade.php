@extends('layouts.app')
@section('title', 'Doanh thu theo ngày và kênh')
@section('content')
<p class="hint">Tính theo ngày đặt, giờ Việt Nam. Không tính đơn bị từ chối, đã huỷ hoặc đã hoàn.</p>
<div class="table-wrap pin">
<table>
    <thead>
    <tr>
        <th>Ngày</th>
        @foreach (\App\Models\Order::CHANNELS as $label) <th class="num">{{ $label }}</th> @endforeach
        <th class="num">Tổng</th>
    </tr>
    </thead>
    <tbody>
    @forelse ($days as $day => $channels)
        <tr>
            <td class="code">{{ \Carbon\CarbonImmutable::parse($day)->format('d/m/Y') }}</td>
            @foreach (\App\Models\Order::CHANNELS as $code => $label)
                <td class="num">
                    @if ($row = $channels->get($code))
                        <small><a href="{{ route('orders', ['date' => $day, 'channel' => $code, 'status' => 'accepted']) }}">{{ $row->orders }} đơn</a></small>&ensp;{{ number_format($row->revenue, 0, ',', '.') }} ₫
                    @else – @endif
                </td>
            @endforeach
            <td class="num"><strong>{{ number_format($channels->sum('revenue'), 0, ',', '.') }} ₫</strong></td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Chưa có doanh thu.</td></tr>
    @endforelse
    </tbody>
    @if ($days->isNotEmpty())
        <tfoot>
        <tr>
            <th>Cộng</th>
            @foreach (\App\Models\Order::CHANNELS as $code => $label)
                <th class="num">{{ number_format($totals->get($code, 0), 0, ',', '.') }} ₫</th>
            @endforeach
            <th class="num">{{ number_format($totals->sum(), 0, ',', '.') }} ₫</th>
        </tr>
        </tfoot>
    @endif
</table>
</div>
@endsection
