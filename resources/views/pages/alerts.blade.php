@extends('layouts.app')
@section('title', 'Cảnh báo tồn thấp')
@section('content')
<p class="hint">Các mã có tồn tại một kho dưới mức tối thiểu của kho đó.</p>
<div class="table-wrap pin">
<table>
    <thead><tr><th>Mã</th><th>Tên sản phẩm</th><th>Kho</th><th class="num">Tồn</th><th class="num">Tối thiểu</th><th class="num">Thiếu</th></tr></thead>
    <tbody>
    @forelse ($alerts as $alert)
        <tr class="is-low">
            <td class="code">{{ $alert->sku }}</td>
            <td class="name">{{ $alert->name }}</td>
            <td class="nowrap">{{ $warehouses[$alert->warehouse] }}</td>
            <td class="num">{{ $alert->qty }}</td>
            <td class="num">{{ $alert->min_qty }}</td>
            <td class="num"><span class="qty low">{{ $alert->min_qty - $alert->qty }}</span></td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Không có mã nào dưới mức tối thiểu.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
