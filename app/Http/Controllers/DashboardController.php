<?php

namespace App\Http\Controllers;

use App\Channels\ShopeeAdapter;
use App\Channels\TiktokAdapter;
use App\Channels\WebsiteAdapter;
use App\Models\Order;
use App\Services\OrderProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Các trang chỉ đọc. Tồn kho chỉ thay đổi qua OrderProcessor. */
class DashboardController extends Controller
{
    private const PER_PAGE = 25;

    public function inventory(Request $request): View
    {
        $request->validate(['q' => ['nullable', 'string', 'max:50']]);
        $search = trim((string) $request->query('q'));

        $products = DB::table('inventory as i')
            ->join('products as p', 'p.sku', '=', 'i.sku')
            ->when($search !== '', fn ($query) => $query->where(
                fn ($q) => $q->whereLike('p.sku', "%{$search}%")->orWhereLike('p.name', "%{$search}%"),
            ))
            ->orderBy('p.sku')
            ->get(['p.sku', 'p.name', 'p.price', 'i.warehouse', 'i.qty', 'i.min_qty'])
            ->groupBy('sku')
            ->map(fn ($rows) => $rows->keyBy('warehouse'));

        return view('pages.inventory', ['products' => $products, 'warehouses' => $this->warehouses()]);
    }

    public function orders(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'channel' => ['nullable', Rule::in(array_keys(Order::CHANNELS))],
            'warehouse' => ['nullable', Rule::in(array_keys($this->warehouses()))],
            'status' => ['nullable', Rule::in(array_keys(Order::STATUSES))],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $day = isset($filters['date']) ? CarbonImmutable::parse($filters['date']) : null;

        $orders = Order::with('items')
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->whereLike('external_id', "%{$q}%"))
            ->when($filters['channel'] ?? null, fn ($query, $value) => $query->where('channel', $value))
            ->when($filters['warehouse'] ?? null, fn ($query, $value) => $query->where('warehouse', $value))
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->when($day, fn ($query) => $query->where('ordered_at', '>=', $day)->where('ordered_at', '<', $day->addDay()))
            ->orderByDesc('ordered_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('pages.orders', ['orders' => $orders, 'warehouses' => $this->warehouses()]);
    }

    public function rejected(): View
    {
        return view('pages.rejected', [
            'orders' => Order::with('items')->where('status', 'rejected')
                ->orderByDesc('ordered_at')->orderByDesc('id')->paginate(self::PER_PAGE),
            'invalid' => DB::table('import_log')->where('result', 'invalid')->latest('id')->limit(50)->get(),
            'warehouses' => $this->warehouses(),
        ]);
    }

    public function skipped(): View
    {
        $log = DB::table('import_log')->whereIn('result', [OrderProcessor::DUPLICATE, OrderProcessor::IGNORED]);
        $adapters = ['shopee' => new ShopeeAdapter, 'tiktok' => new TiktokAdapter, 'web' => new WebsiteAdapter];

        return view('pages.skipped', [
            'counts' => (clone $log)->selectRaw('result, COUNT(*) AS total')->groupBy('result')->pluck('total', 'result'),
            // Đọc giờ và loại từ nội dung gốc: các dòng nạp trước khi có cột event_type, occurred_at để trống hai cột đó.
            'rows' => $log->orderByDesc('id')->paginate(self::PER_PAGE)->through(fn ($row) => [
                'event' => $adapters[$row->channel]->toEvent(json_decode($row->raw, true)),
                'result' => $row->result,
                'reason' => $row->reason,
            ]),
        ]);
    }

    public function alerts(): View
    {
        return view('pages.alerts', [
            'alerts' => DB::table('low_stock')->orderByRaw('qty - min_qty')->orderBy('sku')->orderBy('warehouse')->get(),
            'warehouses' => $this->warehouses(),
        ]);
    }

    public function revenue(): View
    {
        $rows = DB::table('revenue_daily')->orderBy('day')->get();

        return view('pages.revenue', [
            'days' => $rows->groupBy('day')->map(fn ($day) => $day->keyBy('channel')),
            'totals' => $rows->groupBy('channel')->map(fn ($channel) => $channel->sum('revenue')),
        ]);
    }

    /** @return array<string, string> */
    private function warehouses(): array
    {
        return DB::table('warehouses')->orderByDesc('code')->pluck('name', 'code')->all();
    }
}
