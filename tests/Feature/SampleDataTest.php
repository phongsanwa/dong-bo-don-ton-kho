<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Database\Seeders\InitialStockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Chạy toàn bộ dữ liệu mẫu. Số đối chiếu lấy từ một bản mô phỏng viết riêng
 * bằng JavaScript, không phải đáp án của công ty.
 */
class SampleDataTest extends TestCase
{
    use RefreshDatabase;

    private const FINAL_STOCK = [ // HN, HCM
        'SP001' => [18, 24], 'SP002' => [36, 16], 'SP003' => [20, 14], 'SP004' => [24, 36],
        'SP005' => [0, 0], 'SP006' => [39, 39], 'SP007' => [32, 42], 'SP008' => [27, 25],
        'SP009' => [40, 36], 'SP010' => [11, 32], 'SP011' => [0, 0], 'SP012' => [37, 26],
        'SP013' => [30, 11], 'SP014' => [19, 16], 'SP015' => [14, 29], 'SP016' => [35, 35],
        'SP017' => [20, 24], 'SP018' => [16, 15], 'SP019' => [16, 9], 'SP020' => [18, 31],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(InitialStockSeeder::class);
        $this->artisan('orders:import')->assertSuccessful();
    }

    private function stock(): array
    {
        $stock = [];
        foreach (DB::table('inventory')->orderBy('sku')->get() as $row) {
            $stock[$row->sku][$row->warehouse === 'HN' ? 0 : 1] = $row->qty;
        }

        return array_map(function ($pair) {
            ksort($pair);

            return $pair;
        }, $stock);
    }

    public function test_final_stock_and_results(): void
    {
        $this->assertSame(self::FINAL_STOCK, $this->stock());

        $this->assertEquals(
            ['accepted' => 187, 'rejected' => 23, 'duplicate' => 12, 'restocked' => 23, 'ignored' => 5],
            DB::table('import_log')->selectRaw('result, COUNT(*) AS n')->groupBy('result')->pluck('n', 'result')->all(),
        );
        $this->assertEquals(
            ['accepted' => 164, 'rejected' => 23, 'cancelled' => 16, 'returned' => 7],
            Order::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->all(),
        );
    }

    /** SP005 và SP011 chỉ có 3 cái mỗi kho, dùng để thử luật từ chối cả đơn. */
    public function test_rejections_come_only_from_sp005_and_sp011_and_take_nothing(): void
    {
        $scarce = ['SP005', 'SP011'];

        $this->assertSame([3, 3, 3, 3], DB::table('stock_movements')
            ->where('reason', 'opening')->whereIn('sku', $scarce)->pluck('delta')->all());

        $rejected = Order::with('items')->where('status', 'rejected')->get();
        $this->assertCount(23, $rejected);
        foreach ($rejected as $order) {
            $this->assertNotEmpty($order->shortages);
            $this->assertSame([], array_diff(array_column($order->shortages, 'sku'), $scarce), $order->external_id);
        }

        // 19 đơn có cả mã đủ hàng: những mã đó cũng không được trừ.
        $this->assertCount(19, $rejected->filter(fn ($o) => $o->items->whereNotIn('sku', $scarce)->isNotEmpty()));
        $this->assertSame(0, DB::table('stock_movements')->whereIn('order_id', $rejected->pluck('id'))->count());
    }

    public function test_closing_rejected_orders_adds_nothing_back(): void
    {
        $expected = ['261200075SPX', '261200093SPX', '5800000042', '5800000061', 'WEB-0008'];

        $this->assertSame($expected, DB::table('import_log')
            ->where('result', 'ignored')->orderByRaw('external_id COLLATE "C"')->pluck('external_id')->all());

        $orders = Order::whereIn('external_id', $expected)->get();
        $this->assertCount(5, $orders);
        $this->assertSame(['rejected'], $orders->pluck('status')->unique()->values()->all());
        $this->assertSame(0, DB::table('stock_movements')->whereIn('order_id', $orders->pluck('id'))->count());
    }

    /** Cả 250 lượt gửi, kể cả 12 bản trùng, được lưu đủ nội dung như trong 3 file. */
    public function test_original_content_of_every_event_is_kept(): void
    {
        foreach (['shopee', 'tiktok', 'web'] as $channel) {
            $sent = json_decode(file_get_contents(database_path("data/don_{$channel}.json")), true);
            $saved = DB::table('import_log')->where('channel', $channel)->pluck('raw')->map(fn ($raw) => json_decode($raw, true));

            $this->assertSame(self::comparable($sent), self::comparable($saved), $channel);
        }
        $this->assertSame(250, DB::table('import_log')->count());
    }

    /** Bản gửi trùng cách bản đầu từ 1 phút (261200026SPX) đến 30 phút (WEB-0002). */
    public function test_orders_sent_twice_take_stock_once(): void
    {
        $codes = DB::table('import_log')->where('result', 'duplicate')->orderByRaw('external_id COLLATE "C"')->pluck('external_id')->all();

        $this->assertSame([
            '261200007SPX', '261200016SPX', '261200026SPX', '261200047SPX', '261200064SPX', '261200076SPX',
            '5800000013', '5800000014', '5800000029', '5800000039', '5800000046', 'WEB-0002',
        ], $codes);

        $orders = Order::with('items')->whereIn('external_id', $codes)->get();
        $this->assertCount(12, $orders);
        foreach ($orders as $order) {
            $this->assertEquals(
                $order->items->pluck('qty', 'sku')->map(fn ($qty) => -$qty)->sortKeys()->all(),
                DB::table('stock_movements')->where('order_id', $order->id)->where('reason', 'order')
                    ->orderBy('sku')->pluck('delta', 'sku')->all(),
                $order->external_id,
            );
        }
    }

    /** Bản trùng của 5800000046 đến đúng 17:10, cùng lúc với đơn mới 5800000047. */
    public function test_duplicate_at_the_same_minute_does_not_hide_another_order(): void
    {
        $results = fn (string $code) => DB::table('import_log')->where('external_id', $code)->orderBy('id')->pluck('result')->all();

        $this->assertSame(['accepted', 'duplicate'], $results('5800000046'));
        $this->assertSame(['accepted'], $results('5800000047'));
        $this->assertSame(
            ['5800000046' => '16:50', '5800000047' => '17:10'],
            Order::whereIn('external_id', ['5800000046', '5800000047'])->orderBy('external_id')->get()
                ->mapWithKeys(fn ($o) => [$o->external_id => $o->ordered_at->format('H:i')])->all(),
        );
    }

    /** TikTok gửi giá dạng chuỗi ("3290000"), Shopee và website gửi dạng số. */
    public function test_tiktok_text_prices_become_numbers(): void
    {
        $lines = collect(json_decode(file_get_contents(database_path('data/don_tiktok.json')), true))->pluck('data.line_items')->flatten(1);
        $this->assertCount(153, $lines);
        $this->assertTrue($lines->every(fn ($line) => is_string($line['sale_price'])));

        // Đơn 5800000001: SP005 × 2 giá "3290000" và SP015 × 1 giá "390000".
        $order = Order::with('items')->where('external_id', '5800000001')->sole();
        $this->assertSame(6970000, $order->total);
        $this->assertSame(['SP005' => 3290000, 'SP015' => 390000], $order->items->pluck('price', 'sku')->sortKeys()->all());

        $this->assertSame(0, DB::table('order_items as i')->join('products as p', 'p.sku', '=', 'i.sku')->whereColumn('i.price', '<>', 'p.price')->count());
    }

    public function test_alerts(): void
    {
        $this->assertSame(
            ['SP005 HCM', 'SP005 HN', 'SP011 HCM', 'SP011 HN'],
            DB::table('low_stock')->orderBy('sku')->orderBy('warehouse')->get()->map(fn ($r) => "{$r->sku} {$r->warehouse}")->all(),
        );
    }

    public function test_ledger_matches_stock(): void
    {
        $mismatches = DB::select(<<<'SQL'
            SELECT i.sku FROM inventory i
            LEFT JOIN stock_movements m USING (sku, warehouse)
            GROUP BY i.sku, i.warehouse, i.qty
            HAVING i.qty <> COALESCE(SUM(m.delta), 0)
        SQL);

        $this->assertSame([], $mismatches);
    }

    public function test_running_everything_again_changes_nothing(): void
    {
        $this->seed(InitialStockSeeder::class);
        $this->artisan('orders:import')->assertSuccessful();

        $this->assertSame(self::FINAL_STOCK, $this->stock());
        $this->assertSame(210, Order::count());
    }

    public function test_missing_file_processes_nothing(): void
    {
        $before = DB::table('import_log')->count();

        $this->artisan('orders:import', ['dir' => __DIR__])->assertFailed();
        $this->assertSame($before, DB::table('import_log')->count());
    }

    /** AC-15: đi theo đúng liên kết trong ô 01/12 – Shopee của trang doanh thu. */
    public function test_revenue_cell_links_to_exactly_the_orders_it_counts(): void
    {
        $this->actingAs(User::factory()->create());

        $cell = '~<a href="([^"]+)">9 đơn</a>(?:(?!</td>).)*59\.340\.000 ₫~su';
        $this->assertSame(1, preg_match($cell, $this->get('/doanh-thu')->getContent(), $match), 'Ô doanh thu chưa có liên kết');

        $orders = $this->get(html_entity_decode($match[1]))->assertOk()->viewData('orders');

        $this->assertSame(9, $orders->total());
        $this->assertSame(59_340_000, (int) $orders->sum('total'));
        foreach ($orders as $order) {
            $this->assertSame(['2026-12-01', 'shopee', 'accepted'], [$order->ordered_at->format('Y-m-d'), $order->channel, $order->status]);
        }
    }
}
