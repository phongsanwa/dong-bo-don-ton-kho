@extends('layouts.app')
@section('title', 'Tồn kho')
@section('content')
<form class="filters" method="get">
    <label>Tìm mã hoặc tên <input type="search" name="q" value="{{ request('q') }}"></label>
    <button>Lọc</button>
    @if (request('q')) <a href="{{ route('inventory') }}">Bỏ lọc</a> @endif
</form>
<div class="table-wrap">
<table>
    <thead>
    <tr>
        <th>Mã</th><th>Tên sản phẩm</th><th class="num">Giá bán</th>
        @foreach ($warehouses as $name) <th class="num">{{ $name }}</th> @endforeach
        <th class="num">Tổng</th>
    </tr>
    </thead>
    <tbody>
    @forelse ($products as $sku => $stock)
        <tr>
            <td>{{ $sku }}</td>
            <td>{{ $stock->first()->name }}</td>
            <td class="num">{{ number_format($stock->first()->price, 0, ',', '.') }} ₫</td>
            @foreach ($warehouses as $code => $name)
                @php($row = $stock->get($code))
                <td class="num">
                    @if ($row)
                        <span @class(['low' => $row->qty < $row->min_qty])>{{ $row->qty }}</span>
                        <small>tối thiểu {{ $row->min_qty }}</small>
                    @else – @endif
                </td>
            @endforeach
            <td class="num"><strong>{{ $stock->sum('qty') }}</strong></td>
        </tr>
    @empty
        <tr><td colspan="{{ 4 + count($warehouses) }}" class="empty">Không có sản phẩm phù hợp.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
