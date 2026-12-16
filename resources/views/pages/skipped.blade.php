@extends('layouts.app')
@section('title', 'Sự kiện bị bỏ qua')
@section('content')
<p class="hint">Các sự kiện không làm đổi tồn: {{ $counts['duplicate'] ?? 0 }} bản trùng, {{ $counts['ignored'] ?? 0 }} sự kiện bỏ qua vì đơn không giữ tồn.</p>
<div class="table-wrap">
<table>
    <thead><tr><th>Thời gian</th><th>Mã đơn</th><th>Kênh</th><th>Sự kiện</th><th>Kết quả</th><th>Lý do</th></tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>
            <td class="nowrap">{{ $row['event']->occurredAt->format('d/m/Y H:i') }}</td>
            <td class="code">{{ $row['event']->externalId }}</td>
            <td class="nowrap">{{ \App\Models\Order::CHANNELS[$row['event']->channel] }}</td>
            <td class="nowrap">{{ ['new' => 'Tạo', 'cancelled' => 'Huỷ', 'returned' => 'Hoàn'][$row['event']->type->value] }}</td>
            <td class="nowrap">{{ $row['result'] === 'duplicate' ? 'Bản trùng' : 'Bỏ qua' }}</td>
            <td class="items">{{ $row['reason'] }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Chưa có sự kiện nào bị bỏ qua.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $rows->links() }}
@endsection
